import 'dart:async';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:package_info_plus/package_info_plus.dart';

import '../models/session_data.dart';
import '../network/crm_api.dart';
import 'app_messenger.dart';

@pragma('vm:entry-point')
Future<void> firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  await Firebase.initializeApp();
}

/// Gestiona el ciclo de vida del token de un único tenant autenticado.
/// El token FCM nunca se persiste en la app: queda asociado al usuario en el
/// CRM del tenant y puede ser revocado al cerrar sesión.
class MobilePushService {
  MobilePushService._();

  static final MobilePushService instance = MobilePushService._();

  StreamSubscription<String>? _refreshSubscription;
  bool _started = false;
  SessionData? _session;

  bool get _supported => Platform.isAndroid || Platform.isIOS;

  Future<void> start() async {
    if (_started || !_supported) return;
    try {
      await Firebase.initializeApp();
      FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);
      FirebaseMessaging.onMessage.listen(_showForegroundMessage);
      FirebaseMessaging.onMessageOpenedApp.listen(_showOpenedMessage);
      _started = true;
    } catch (_) {
      // La configuración Firebase de una plataforma ausente no bloquea el CRM.
    }
  }

  Future<void> enableForSession(SessionData session) async {
    if (session.audience != 'staff' || !_supported) return;
    await start();
    if (!_started) return;
    _session = session;

    try {
      await FirebaseMessaging.instance.requestPermission(
        alert: true,
        badge: true,
        sound: true,
      );
      final token = await FirebaseMessaging.instance.getToken();
      if (token != null && token.isNotEmpty) {
        await _register(session, token);
      }
      await _refreshSubscription?.cancel();
      _refreshSubscription = FirebaseMessaging.instance.onTokenRefresh.listen(
        (token) {
          final activeSession = _session;
          if (activeSession != null) {
            unawaited(_register(activeSession, token));
          }
        },
      );

      final initialMessage = await FirebaseMessaging.instance.getInitialMessage();
      if (initialMessage != null) {
        _showOpenedMessage(initialMessage);
      }
    } catch (_) {
      // El acceso al CRM debe seguir funcionando aunque FCM no esté disponible.
    }
  }

  Future<void> disableForSession(SessionData session) async {
    _session = null;
    final refreshSubscription = _refreshSubscription;
    _refreshSubscription = null;
    try {
      await refreshSubscription?.cancel();
    } catch (_) {
      // La desvinculación local ya se aplicó; continúa con la revocación remota.
    }
    if (!_started || session.audience != 'staff') return;
    try {
      final token = await FirebaseMessaging.instance.getToken();
      if (token != null && token.isNotEmpty) {
        await CrmApi.requestJson(
          session,
          route: '/staff/mobile-push/devices',
          method: 'DELETE',
          body: {'token': token},
        );
      }
    } catch (_) {
      // El servidor expira y desactiva tokens inválidos como segunda barrera.
    }
  }

  Future<void> _register(SessionData session, String token) async {
    final packageInfo = await PackageInfo.fromPlatform();
    await CrmApi.requestJson(
      session,
      route: '/staff/mobile-push/devices',
      method: 'POST',
      body: {
        'token': token,
        'platform': Platform.isIOS ? 'ios' : 'android',
        'app_version': '${packageInfo.version}+${packageInfo.buildNumber}',
      },
    );
  }

  void _showForegroundMessage(RemoteMessage message) {
    final notification = message.notification;
    final title = notification?.title?.trim().isNotEmpty == true
        ? notification!.title!
        : 'Nueva notificación';
    final body = notification?.body?.trim() ?? '';
    appMessengerKey.currentState?.hideCurrentSnackBar();
    appMessengerKey.currentState?.showSnackBar(
      SnackBar(
        content: Text(body.isEmpty ? title : '$title\n$body'),
        behavior: SnackBarBehavior.floating,
      ),
    );
  }

  void _showOpenedMessage(RemoteMessage message) {
    final title = message.notification?.title?.trim() ?? 'Notificación CRM';
    appMessengerKey.currentState?.showSnackBar(
      SnackBar(
        content: Text(title),
        behavior: SnackBarBehavior.floating,
      ),
    );
  }
}
