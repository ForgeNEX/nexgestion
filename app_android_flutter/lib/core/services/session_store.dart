import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../models/session_data.dart';

class OfflineSession {
  const OfflineSession({required this.session, required this.validatedAt});

  final SessionData session;
  final DateTime validatedAt;
}

class SessionStore {
  static const offlineValidity = Duration(days: 7);
  static const _offlineKeyPrefix = 'forgenex_mobile_offline_session_v1_';
  static const _sessionKeyPrefix = 'forgenex_mobile_session_v3_';
  static const _pinKeyPrefix = 'forgenex_mobile_app_lock_v1_';
  static const _legacySecureKey = 'forgenex_mobile_session_v2';
  static const _legacyKey = 'forgenex_mobile_session';

  final FlutterSecureStorage _secureStorage;

  SessionStore({FlutterSecureStorage? secureStorage})
      : _secureStorage = secureStorage ?? const FlutterSecureStorage();

  Future<void> saveOffline(SessionData session) => _secureStorage.write(
    key: '$_offlineKeyPrefix${session.destinationId}',
    value: jsonEncode({
      'validated_at': DateTime.now().toUtc().toIso8601String(),
      'session': session.toJson(),
    }),
  );

  Future<OfflineSession?> loadOffline(String destinationId, {DateTime? now}) async {
    final raw = await _secureStorage.read(key: '$_offlineKeyPrefix$destinationId');
    if (raw == null) return null;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! Map || decoded['session'] is! Map) return null;
      final validatedAt = DateTime.tryParse('${decoded['validated_at'] ?? ''}');
      if (validatedAt == null) return null;
      final age = (now ?? DateTime.now()).toUtc().difference(validatedAt.toUtc());
      if (age.isNegative || age > offlineValidity) return null;
      final session = SessionData.fromJson(
        Map<String, dynamic>.from(decoded['session'] as Map),
      );
      if (session.destinationId != destinationId || session.accessToken.isEmpty ||
          session.userId <= 0) return null;
      return OfflineSession(session: session, validatedAt: validatedAt);
    } catch (_) {
      return null;
    }
  }

  Future<void> clear(String destinationId) async {
    await _secureStorage.delete(key: '$_offlineKeyPrefix$destinationId');
    await clearOldForDestination(destinationId);
    await clearLegacy();
  }

  Future<void> clearOldForDestination(String destinationId) async {
    await _secureStorage.delete(key: '$_sessionKeyPrefix$destinationId');
    await _secureStorage.delete(key: '$_pinKeyPrefix$destinationId');
  }

  Future<void> clearLegacy() async {
    await _secureStorage.delete(key: _legacySecureKey);
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_legacyKey);
  }
}
