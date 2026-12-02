import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:package_info_plus/package_info_plus.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';

import 'app_messenger.dart';

/// Comprueba una versión pública de NEXGestión sin necesitar sesión ni tenant.
///
/// El fichero se publica en el dominio corporativo para que Android, iOS y las
/// versiones de escritorio compartan la misma fuente de verdad:
/// https://www.nexgestion.es/apps/nexgestion-version.json
class AppUpdateService {
  AppUpdateService._();

  static final AppUpdateService instance = AppUpdateService._();

  static final Uri manifestUri = Uri.parse(
    'https://www.nexgestion.es/apps/nexgestion-version.json',
  );

  static const _lastCheckKey = 'app_update_last_check_at';
  static const _lastNoticeBuildKey = 'app_update_last_notice_build';
  static const _lastNoticeAtKey = 'app_update_last_notice_at';
  static const _checkInterval = Duration(hours: 12);
  static const _noticeInterval = Duration(hours: 24);

  AppUpdateCheck? _lastCheck;
  Future<AppUpdateCheck?>? _pendingCheck;

  Future<AppUpdateCheck?> check({bool force = false}) {
    final pending = _pendingCheck;
    if (pending != null) return pending;

    final request = _checkInternal(force: force);
    _pendingCheck = request;
    unawaited(
      request.then<void>(
        (_) => _pendingCheck = null,
        onError: (Object _, StackTrace __) {
          _pendingCheck = null;
        },
      ),
    );
    return request;
  }

  Future<AppUpdateCheck?> _checkInternal({required bool force}) async {
    try {
      final preferences = await SharedPreferences.getInstance();
      final now = DateTime.now().toUtc();
      final lastCheckAt = _dateFromEpoch(preferences.getInt(_lastCheckKey));
      if (!force &&
          lastCheckAt != null &&
          now.difference(lastCheckAt) < _checkInterval) {
        return _lastCheck;
      }

      final packageInfo = await PackageInfo.fromPlatform();
      final response = await http
          .get(
            manifestUri,
            headers: const {
              'Accept': 'application/json',
              'Cache-Control': 'no-cache',
            },
          )
          .timeout(const Duration(seconds: 6));

      await preferences.setInt(_lastCheckKey, now.millisecondsSinceEpoch);
      if (response.statusCode < 200 || response.statusCode >= 300) {
        return null;
      }

      final decoded = jsonDecode(response.body);
      if (decoded is! Map) return null;
      final manifest = AppUpdateManifest.fromJson(
        Map<String, dynamic>.from(decoded),
      );
      final currentBuild = int.tryParse(packageInfo.buildNumber) ??
          _buildFromVersion(packageInfo.version);
      final platform = _currentPlatform();
      final release = manifest.releaseFor(platform);
      if (release.build <= 0) return null;
      final update = AppUpdateCheck(
        currentVersion: packageInfo.version,
        currentBuild: currentBuild,
        manifest: manifest,
        platform: platform,
        release: release,
      );
      _lastCheck = update;
      return update.isAvailable ? update : null;
    } catch (_) {
      // La comprobación es auxiliar: nunca debe impedir abrir el CRM.
      return null;
    }
  }

  Future<bool> shouldNotify(AppUpdateCheck update) async {
    if (update.release.build <= update.currentBuild) return false;
    if (update.isMandatory) return true;

    final preferences = await SharedPreferences.getInstance();
    final lastBuild = preferences.getInt(_lastNoticeBuildKey);
    final lastNoticeAt = _dateFromEpoch(
      preferences.getInt(_lastNoticeAtKey),
    );
    if (lastBuild != update.release.build || lastNoticeAt == null) {
      return true;
    }
    return DateTime.now().toUtc().difference(lastNoticeAt) >= _noticeInterval;
  }

  Future<void> markNotified(int build) async {
    final preferences = await SharedPreferences.getInstance();
    await preferences.setInt(_lastNoticeBuildKey, build);
    await preferences.setInt(
      _lastNoticeAtKey,
      DateTime.now().toUtc().millisecondsSinceEpoch,
    );
  }

  Future<void> openUpdate(AppUpdateCheck update) async {
    final url = update.release.url;
    if (url == null) return;
    await launchUrl(url, mode: LaunchMode.externalApplication);
  }

  String _currentPlatform() {
    if (Platform.isAndroid) return 'android';
    if (Platform.isIOS) return 'ios';
    if (Platform.isWindows) return 'windows';
    if (Platform.isMacOS) return 'macos';
    if (Platform.isLinux) return 'linux';
    return 'unknown';
  }

  static int _buildFromVersion(String version) {
    final match = RegExp(r'^(\d+)').firstMatch(version.trim());
    return int.tryParse(match?.group(1) ?? '') ?? 0;
  }

  static DateTime? _dateFromEpoch(int? epoch) {
    if (epoch == null || epoch <= 0) return null;
    return DateTime.fromMillisecondsSinceEpoch(epoch, isUtc: true);
  }
}

class AppUpdateManifest {
  const AppUpdateManifest({
    required this.version,
    required this.build,
    required this.minimumBuild,
    required this.platforms,
    required this.defaultUrl,
    this.message,
  });

  final String version;
  final int build;
  final int minimumBuild;
  final String? message;
  final Map<String, Map<String, dynamic>> platforms;
  final Uri? defaultUrl;

  factory AppUpdateManifest.fromJson(Map<String, dynamic> json) {
    final rawPlatforms = <String, Map<String, dynamic>>{};
    final platformBlock = json['platforms'];
    if (platformBlock is Map) {
      for (final entry in platformBlock.entries) {
        if (entry.value is Map) {
          rawPlatforms[entry.key.toString()] =
              Map<String, dynamic>.from(entry.value as Map);
        }
      }
    }
    for (final platform in const [
      'android',
      'ios',
      'windows',
      'macos',
      'linux',
    ]) {
      final value = json[platform];
      if (value is Map) {
        rawPlatforms[platform] = Map<String, dynamic>.from(value);
      }
    }

    return AppUpdateManifest(
      version: json['version']?.toString() ?? '',
      build: _intValue(json['build']),
      minimumBuild: _intValue(json['minimum_build']),
      message: json['message']?.toString(),
      platforms: rawPlatforms,
      defaultUrl: _urlFrom(
        json['store_url'] ?? json['download_url'] ?? json['url'],
      ),
    );
  }

  AppUpdateRelease releaseFor(String platform) {
    final data = platforms[platform] ?? const <String, dynamic>{};
    final platformBuild = _intValue(data['build']);
    final platformMinimumBuild = _intValue(data['minimum_build']);
    return AppUpdateRelease(
      version: data['version']?.toString().trim().isNotEmpty == true
          ? data['version']!.toString()
          : version,
      build: platformBuild > 0 ? platformBuild : build,
      minimumBuild: platformMinimumBuild > 0
          ? platformMinimumBuild
          : minimumBuild,
      url: _urlFor(data) ?? defaultUrl,
    );
  }

  Uri? _urlFor(Map<String, dynamic> data) {
    final rawUrl =
        data['store_url'] ?? data['download_url'] ?? data['url'];
    final value = rawUrl?.toString().trim() ?? '';
    return value.isEmpty ? null : Uri.tryParse(value);
  }

  static int _intValue(Object? value) => int.tryParse('$value') ?? 0;

  static Uri? _urlFrom(Object? value) {
    final stringValue = value?.toString().trim() ?? '';
    return stringValue.isEmpty ? null : Uri.tryParse(stringValue);
  }
}

class AppUpdateRelease {
  const AppUpdateRelease({
    required this.version,
    required this.build,
    required this.minimumBuild,
    required this.url,
  });

  final String version;
  final int build;
  final int minimumBuild;
  final Uri? url;
}

class AppUpdateCheck {
  const AppUpdateCheck({
    required this.currentVersion,
    required this.currentBuild,
    required this.manifest,
    required this.platform,
    required this.release,
  });

  final String currentVersion;
  final int currentBuild;
  final AppUpdateManifest manifest;
  final String platform;
  final AppUpdateRelease release;

  bool get isAvailable => release.build > currentBuild;
  bool get isMandatory => currentBuild < release.minimumBuild;
}

class AppUpdateHost extends StatefulWidget {
  const AppUpdateHost({required this.child, super.key});

  final Widget child;

  @override
  State<AppUpdateHost> createState() => _AppUpdateHostState();
}

class _AppUpdateHostState extends State<AppUpdateHost>
    with WidgetsBindingObserver {
  bool _checking = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    WidgetsBinding.instance.addPostFrameCallback((_) => _checkForUpdate());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      unawaited(_checkForUpdate());
    }
  }

  Future<void> _checkForUpdate() async {
    if (_checking) return;
    _checking = true;
    try {
      final update = await AppUpdateService.instance.check();
      if (!mounted || update == null) {
        return;
      }
      final shouldNotify =
          await AppUpdateService.instance.shouldNotify(update);
      if (!mounted || !shouldNotify) {
        return;
      }
      final messenger = appMessengerKey.currentState;
      if (messenger == null) return;
      messenger.hideCurrentSnackBar();
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            update.manifest.message?.trim().isNotEmpty == true
                ? update.manifest.message!
                : 'Hay una nueva versión de NEXGestión (${update.release.version}).',
          ),
          behavior: SnackBarBehavior.floating,
          duration: update.isMandatory
              ? const Duration(seconds: 20)
              : const Duration(seconds: 10),
          action: update.release.url == null
              ? null
              : SnackBarAction(
                  label: 'Actualizar',
                  onPressed: () {
                    unawaited(AppUpdateService.instance.openUpdate(update));
                  },
          ),
        ),
      );
      await AppUpdateService.instance.markNotified(update.release.build);
    } finally {
      _checking = false;
    }
  }

  @override
  Widget build(BuildContext context) => widget.child;
}
