import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:http/http.dart' as http;

import '../models/session_data.dart';
import '../models/crm_destination.dart';
import '../services/session_recovery_coordinator.dart';

enum CrmApiErrorKind {
  unauthorized,
  forbidden,
  twoFactorRequired,
  network,
  timeout,
  server,
  invalidResponse,
}

class CrmApiException implements Exception {
  const CrmApiException(this.message, {required this.kind, this.statusCode});

  final String message;
  final CrmApiErrorKind kind;
  final int? statusCode;

  bool get isUnauthorized => kind == CrmApiErrorKind.unauthorized;

  bool get isTransient {
    if (kind == CrmApiErrorKind.network || kind == CrmApiErrorKind.timeout) {
      return true;
    }
    return statusCode == 408 ||
        statusCode == 429 ||
        (statusCode != null && statusCode! >= 500 && statusCode! <= 599);
  }

  @override
  String toString() => message;
}

class _ApiCandidate {
  const _ApiCandidate({required this.index, required this.uri});

  final int index;
  final Uri uri;
}

class CrmApi {
  static const _requestTimeout = Duration(seconds: 8);
  static const _maxRequestAttempts = 2;
  static final Map<String, int> _preferredCandidateByDestination = {};
  static final Set<String> _offlineSessions = {};

  static String _sessionKey(SessionData session) =>
      '${session.destinationId}|${session.audience}|${session.userId}|${session.crmUrl}';

  static void setOffline(SessionData session, bool offline) {
    final key = _sessionKey(session);
    if (offline) {
      _offlineSessions.add(key);
    } else {
      _offlineSessions.remove(key);
    }
  }

  static void _requireOnline(SessionData session) {
    if (_offlineSessions.contains(_sessionKey(session))) {
      throw const CrmApiException(
        'Sin conexión. Se mostrarán los datos guardados cuando estén disponibles.',
        kind: CrmApiErrorKind.network,
      );
    }
  }

  static List<Uri> buildApiCandidates(String crmUrl, String route) {
    final cleanUrl = crmUrl.trim().replaceFirst(RegExp(r'/+$'), '');
    final cleanRoute = '/${route.replaceFirst(RegExp(r'^/+'), '')}';

    return [
      Uri.parse('$cleanUrl/api/v1$cleanRoute'),
      Uri.parse('$cleanUrl/api/index.php?route=$cleanRoute'),
    ];
  }

  static List<_ApiCandidate> _orderedApiCandidates(
    String crmUrl,
    String route,
  ) {
    final candidates = buildApiCandidates(crmUrl, route);
    final preferred = _preferredCandidateByDestination[_destinationKey(crmUrl)];
    final ordered = <_ApiCandidate>[
      for (var index = 0; index < candidates.length; index++)
        _ApiCandidate(index: index, uri: candidates[index]),
    ];
    if (preferred == null || preferred < 0 || preferred >= ordered.length) {
      return ordered;
    }
    final preferredCandidate = ordered.removeAt(preferred);
    return [preferredCandidate, ...ordered];
  }

  static void _rememberWorkingCandidate(String crmUrl, int index) {
    _preferredCandidateByDestination[_destinationKey(crmUrl)] = index;
  }

  static String _destinationKey(String crmUrl) =>
      crmUrl.trim().replaceFirst(RegExp(r'/+$'), '').toLowerCase();

  static String buildCrmUrl({
    required String mode,
    required String slug,
    required String otherUrl,
  }) {
    if (mode == 'tenant') {
      final normalized = slug
          .trim()
          .toLowerCase()
          .replaceFirst(RegExp(r'^https?://'), '')
          .replaceFirst(RegExp(r'\.nexgestion\.es$', caseSensitive: false), '')
          .replaceFirst(RegExp(r'^/+'), '')
          .replaceFirst(RegExp(r'/+$'), '')
          .replaceFirst(RegExp(r'\.+$'), '');
      return normalized.isEmpty ? '' : 'https://$normalized.nexgestion.es';
    }

    return normalizeDestinationUrl(otherUrl);
  }

  static String normalizeDestinationUrl(String value) {
    var normalized = value.trim();
    if (normalized.isEmpty) return '';
    if (!normalized.contains('://')) {
      final bareHost = normalized
          .replaceFirst(RegExp(r'/+$'), '')
          .toLowerCase();
      final isTenantSlug = RegExp(
        r'^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$',
      ).hasMatch(bareHost);
      normalized = isTenantSlug
          ? 'https://$bareHost.nexgestion.es'
          : 'https://$normalized';
    }
    try {
      final uri = Uri.parse(normalized);
      if (!uri.hasScheme || uri.host.isEmpty || uri.scheme != 'https')
        return '';
      return uri
          .replace(path: uri.path.replaceFirst(RegExp(r'/+$'), ''))
          .toString()
          .replaceFirst(RegExp(r'/+$'), '');
    } catch (_) {
      return '';
    }
  }

  static String extractTenant(String crmUrl) {
    try {
      final uri = Uri.parse(crmUrl);
      final host = uri.host.toLowerCase();
      if (host.endsWith('.nexgestion.es')) {
        return host.replaceFirst(RegExp(r'\.nexgestion\.es$'), '');
      }
    } catch (_) {}
    return '';
  }

  static Future<Map<String, dynamic>> _request(
    Uri uri, {
    required String method,
    String? accessToken,
    Map<String, dynamic>? body,
    String? idempotencyKey,
    String? tokenHeader,
  }) async {
    CrmApiException? lastError;
    for (var attempt = 0; attempt < _maxRequestAttempts; attempt++) {
      try {
        return await _requestOnce(
          uri,
          method: method,
          accessToken: accessToken,
          body: body,
          idempotencyKey: idempotencyKey,
          tokenHeader: tokenHeader,
        );
      } on CrmApiException catch (error) {
        lastError = error;
        if (!error.isTransient ||
            error.kind == CrmApiErrorKind.network ||
            error.kind == CrmApiErrorKind.timeout ||
            attempt == _maxRequestAttempts - 1) {
          rethrow;
        }
        await Future<void>.delayed(_retryDelay(attempt));
      }
    }

    throw lastError ??
        const CrmApiException(
          'No fue posible completar la petición al CRM.',
          kind: CrmApiErrorKind.server,
        );
  }

  static Duration _retryDelay(int attempt) => Duration(
    milliseconds: 500 * (1 << attempt),
  );

  static Future<Map<String, dynamic>> _requestOnce(
    Uri uri, {
    required String method,
    String? accessToken,
    Map<String, dynamic>? body,
    String? idempotencyKey,
    String? tokenHeader,
  }) async {
    final headers = <String, String>{
      'Content-Type': 'application/json',
      'Accept': 'application/json',
    };

    if (accessToken != null && accessToken.isNotEmpty) {
      headers['Authorization'] = 'Bearer $accessToken';
      if (tokenHeader != null && tokenHeader.isNotEmpty) {
        headers[tokenHeader] = accessToken;
      }
    }
    if (idempotencyKey != null && idempotencyKey.isNotEmpty) {
      headers['Idempotency-Key'] = idempotencyKey;
    }

    final request = http.Request(method, uri);
    request.headers.addAll(headers);
    if (body != null) {
      request.body = jsonEncode(body);
    }

    http.Response response;
    try {
      final streamed = await request.send().timeout(_requestTimeout);
      response = await http.Response.fromStream(
        streamed,
      ).timeout(_requestTimeout);
    } on SocketException {
      throw const CrmApiException(
        'No hay conexión con el CRM. Comprueba tu red e inténtalo de nuevo.',
        kind: CrmApiErrorKind.network,
      );
    } on http.ClientException {
      throw const CrmApiException(
        'No fue posible conectar con el CRM. Intentalo de nuevo.',
        kind: CrmApiErrorKind.network,
      );
    } on TimeoutException {
      throw const CrmApiException(
        'El CRM ha tardado demasiado en responder. Intentalo de nuevo.',
        kind: CrmApiErrorKind.timeout,
      );
    }
    final text = response.body.trim();

    Map<String, dynamic> payload = <String, dynamic>{};
    if (text.isNotEmpty) {
      try {
        final decoded = jsonDecode(text);
        if (decoded is! Map) {
          throw const FormatException('La respuesta JSON no es un objeto.');
        }
        payload = Map<String, dynamic>.from(decoded);
      } catch (_) {
        if (response.statusCode >= 400) {
          throw CrmApiException(
            'El CRM respondio un formato no JSON (${response.statusCode}).',
            kind: CrmApiErrorKind.invalidResponse,
            statusCode: response.statusCode,
          );
        }
        throw CrmApiException(
          'El CRM respondió un formato JSON no válido (${response.statusCode}).',
          kind: CrmApiErrorKind.invalidResponse,
          statusCode: response.statusCode,
        );
      }
    }

    if (response.statusCode >= 400) {
      final contentType = response.headers['content-type']?.toLowerCase() ?? '';
      if (contentType.contains('html')) {
        throw CrmApiException(
          'El CRM respondio HTML en lugar de JSON. La API parece no estar expuesta en ese dominio.',
          kind: response.statusCode == 401
              ? CrmApiErrorKind.unauthorized
              : response.statusCode == 403
              ? CrmApiErrorKind.forbidden
              : CrmApiErrorKind.invalidResponse,
          statusCode: response.statusCode,
        );
      }

      final rawError = payload['error'];
      final nestedMessage = rawError is Map
          ? rawError['message']?.toString()
          : null;
      final message =
          payload['message']?.toString() ??
          nestedMessage ??
          rawError?.toString() ??
          'HTTP ${response.statusCode}';
      throw CrmApiException(
        message,
        kind: payload['error_code']?.toString() == 'two_factor_required'
            ? CrmApiErrorKind.twoFactorRequired
            : response.statusCode == 401
            ? CrmApiErrorKind.unauthorized
            : response.statusCode == 403
            ? CrmApiErrorKind.forbidden
            : CrmApiErrorKind.server,
        statusCode: response.statusCode,
      );
    }

    return payload;
  }

  static Future<SessionData> login({
    required String destinationId,
    required String crmUrl,
    required String email,
    required String password,
    String otp = '',
    CrmAudience audience = CrmAudience.staff,
  }) async {
    CrmApiException? lastError;

    for (final candidate in _orderedApiCandidates(
      crmUrl,
      audience == CrmAudience.portal
          ? '/portal/auth/login'
          : '/staff/auth/login',
    )) {
      try {
        final payload = await _request(
          candidate.uri,
          method: 'POST',
          body: {
            'email': email.trim(),
            'password': password,
            if (otp.trim().isNotEmpty) 'otp': otp.trim(),
          },
        );

        final token =
            payload['data']?['access_token']?.toString() ??
            payload['access_token']?.toString() ??
            '';

        final displayName =
            payload['data']?['user']?['name']?.toString() ??
            payload['data']?['client']?['name']?.toString() ??
            payload['data']?['name']?.toString();

        if (token.isEmpty) {
          throw const CrmApiException(
            'No se recibió token de acceso.',
            kind: CrmApiErrorKind.invalidResponse,
          );
        }
        _rememberWorkingCandidate(crmUrl, candidate.index);

        return SessionData(
          destinationId: destinationId,
          crmUrl: crmUrl,
          email: email.trim(),
          accessToken: token,
          displayName: displayName,
          audience: audience.storageValue,
        );
      } on CrmApiException catch (error) {
        lastError = error;
        if (!_shouldTryAlternateCandidate(error)) break;
      }
    }

    throw lastError ??
        const CrmApiException(
          'No fue posible autenticar contra el CRM.',
          kind: CrmApiErrorKind.server,
        );
  }

  static Future<Map<String, dynamic>> me(SessionData session) async {
    CrmApiException? lastError;
    var unauthorizedSeen = false;
    for (final candidate in _orderedApiCandidates(
      session.crmUrl,
      session.audience == 'portal' ? '/portal/auth/me' : '/staff/auth/me',
    )) {
      try {
        final payload = await _request(
          candidate.uri,
          method: 'GET',
          accessToken: session.accessToken,
          tokenHeader: _tokenHeader(session),
        );
        _rememberWorkingCandidate(session.crmUrl, candidate.index);
        return payload;
      } on CrmApiException catch (error) {
        lastError = error;
        unauthorizedSeen = unauthorizedSeen || error.isUnauthorized;
        if (!_shouldTryAlternateCandidate(error)) break;
      }
    }

    if (unauthorizedSeen) {
      SessionRecoveryCoordinator.notify(session);
    }

    throw lastError ??
        const CrmApiException(
          'No fue posible validar la sesion actual.',
          kind: CrmApiErrorKind.server,
        );
  }

  static Future<void> heartbeat(SessionData session) async {
    if (session.audience != 'staff') return;
    await requestJson(
      session,
      route: '/staff/auth/heartbeat',
      method: 'POST',
    );
  }

  static Future<List<dynamic>> fetchCollection(
    SessionData session,
    String route,
  ) async {
    _requireOnline(session);
    CrmApiException? lastError;
    var unauthorizedSeen = false;

    for (final candidate in _orderedApiCandidates(session.crmUrl, route)) {
      try {
        final payload = await _request(
          candidate.uri,
          method: 'GET',
          accessToken: session.accessToken,
          tokenHeader: _tokenHeader(session),
        );

        final data = payload['data'];
        _rememberWorkingCandidate(session.crmUrl, candidate.index);
        if (data is List) {
          return data;
        }
        if (data is Map<String, dynamic> && data['items'] is List) {
          return data['items'] as List<dynamic>;
        }
        if (payload['items'] is List) {
          return payload['items'] as List<dynamic>;
        }
        return const [];
      } on CrmApiException catch (error) {
        lastError = error;
        unauthorizedSeen = unauthorizedSeen || error.isUnauthorized;
        if (!_shouldTryAlternateCandidate(error)) break;
      }
    }

    if (unauthorizedSeen) {
      SessionRecoveryCoordinator.notify(session);
    }

    throw lastError ??
        CrmApiException(
          'No fue posible cargar la coleccion $route.',
          kind: CrmApiErrorKind.server,
        );
  }

  static Future<Map<String, dynamic>> requestJson(
    SessionData session, {
    required String route,
    required String method,
    Map<String, dynamic>? body,
    String? idempotencyKey,
  }) async {
    _requireOnline(session);
    CrmApiException? lastError;
    var unauthorizedSeen = false;
    final isMutation = const {
      'POST',
      'PUT',
      'PATCH',
      'DELETE',
    }.contains(method.toUpperCase());
    final operationId = isMutation
        ? (idempotencyKey ?? newClientOperationId())
        : null;
    final requestBody = body == null
        ? null
        : <String, dynamic>{
            ...body,
            if (operationId != null) 'client_operation_id': operationId,
          };
    for (final candidate in _orderedApiCandidates(session.crmUrl, route)) {
      try {
        final payload = await _request(
          candidate.uri,
          method: method,
          accessToken: session.accessToken,
          body: requestBody,
          idempotencyKey: operationId,
          tokenHeader: _tokenHeader(session),
        );
        _rememberWorkingCandidate(session.crmUrl, candidate.index);
        return payload;
      } on CrmApiException catch (error) {
        lastError = error;
        unauthorizedSeen = unauthorizedSeen || error.isUnauthorized;
        if (!_shouldTryAlternateCandidate(error)) break;
      }
    }

    if (unauthorizedSeen) {
      SessionRecoveryCoordinator.notify(session);
    }
    throw lastError ??
        CrmApiException(
          'No fue posible completar la operacion solicitada.',
          kind: CrmApiErrorKind.server,
        );
  }

  static Future<List<int>> downloadBytes(
    SessionData session, {
    required String route,
  }) async {
    _requireOnline(session);
    CrmApiException? lastError;
    var unauthorizedSeen = false;
    for (final candidate in _orderedApiCandidates(session.crmUrl, route)) {
      try {
        final response = await _downloadBytesWithRetry(
          candidate.uri,
          accessToken: session.accessToken,
          tokenHeader: _tokenHeader(session),
        );
        _rememberWorkingCandidate(session.crmUrl, candidate.index);
        return response;
      } on CrmApiException catch (error) {
        lastError = error;
        unauthorizedSeen = unauthorizedSeen || error.isUnauthorized;
        if (!_shouldTryAlternateCandidate(error)) break;
      }
    }
    if (unauthorizedSeen) {
      SessionRecoveryCoordinator.notify(session);
    }
    throw lastError ??
        const CrmApiException(
          'No fue posible descargar el PDF.',
          kind: CrmApiErrorKind.server,
        );
  }

  static Future<List<int>> _downloadBytesWithRetry(
    Uri uri, {
    required String accessToken,
    required String tokenHeader,
  }) async {
    CrmApiException? lastError;
    for (var attempt = 0; attempt < _maxRequestAttempts; attempt++) {
      try {
        return await _downloadBytesOnce(
          uri,
          accessToken: accessToken,
          tokenHeader: tokenHeader,
        );
      } on CrmApiException catch (error) {
        lastError = error;
        if (!error.isTransient || attempt == _maxRequestAttempts - 1) {
          rethrow;
        }
        await Future<void>.delayed(_retryDelay(attempt));
      }
    }
    throw lastError ??
        const CrmApiException(
          'No fue posible descargar el PDF.',
          kind: CrmApiErrorKind.server,
        );
  }

  static Future<List<int>> _downloadBytesOnce(
    Uri uri, {
    required String accessToken,
    required String tokenHeader,
  }) async {
    final request = http.Request('GET', uri);
    request.headers.addAll({
      'Accept': 'application/pdf',
      'Authorization': 'Bearer $accessToken',
      tokenHeader: accessToken,
    });

    http.Response response;
    try {
      response = await http.Response.fromStream(
        await request.send().timeout(_requestTimeout),
      ).timeout(_requestTimeout);
    } on SocketException {
      throw const CrmApiException(
        'No hay conexión con el CRM.',
        kind: CrmApiErrorKind.network,
      );
    } on http.ClientException {
      throw const CrmApiException(
        'No fue posible conectar con el CRM.',
        kind: CrmApiErrorKind.network,
      );
    } on TimeoutException {
      throw const CrmApiException(
        'El CRM ha tardado demasiado en responder.',
        kind: CrmApiErrorKind.timeout,
      );
    }

    if (response.statusCode >= 400) {
      final unauthorized = response.statusCode == 401;
      throw CrmApiException(
        unauthorized
            ? 'La sesión ya no es válida.'
            : response.statusCode == 403
            ? 'No tienes permiso para descargar este documento.'
            : 'No fue posible generar el PDF.',
        kind: unauthorized
            ? CrmApiErrorKind.unauthorized
            : response.statusCode == 403
            ? CrmApiErrorKind.forbidden
            : CrmApiErrorKind.server,
        statusCode: response.statusCode,
      );
    }
    return response.bodyBytes;
  }

  static String newClientOperationId() {
    final random = Random.secure();
    final values = List<int>.generate(4, (_) => random.nextInt(0x100000000));
    return 'mob-${values.map((value) => value.toRadixString(16).padLeft(8, '0')).join()}';
  }

  static String _tokenHeader(SessionData session) =>
      session.audience == 'portal' ? 'X-Portal-Token' : 'X-Staff-Token';

  static bool _shouldTryAlternateCandidate(CrmApiException error) {
    if (error.statusCode == 401 ||
        error.statusCode == 403 ||
        error.statusCode == 409 ||
        error.statusCode == 422 ||
        error.statusCode == 429) {
      return false;
    }
    return error.kind == CrmApiErrorKind.invalidResponse ||
        error.statusCode == 404 ||
        error.statusCode == 405;
  }
}
