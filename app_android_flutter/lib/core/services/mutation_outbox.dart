import 'dart:async';
import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../models/local_mutation_state.dart';
import '../models/session_data.dart';
import '../network/crm_api.dart';

class PendingMutation {
  const PendingMutation({
    required this.operationId,
    required this.method,
    required this.route,
    required this.body,
    required this.createdAt,
    this.attempts = 0,
    this.lastError,
    this.requiresReview = false,
  });

  final String operationId;
  final String method;
  final String route;
  final Map<String, dynamic> body;
  final DateTime createdAt;
  final int attempts;
  final String? lastError;
  final bool requiresReview;

  LocalMutationState get localState => LocalMutationState(
    operationId: operationId,
    createdAt: createdAt,
    attempts: attempts,
    lastError: lastError,
    requiresReview: requiresReview,
  );

  PendingMutation copyWith({
    int? attempts,
    String? lastError,
    bool? requiresReview,
  }) => PendingMutation(
    operationId: operationId,
    method: method,
    route: route,
    body: body,
    createdAt: createdAt,
    attempts: attempts ?? this.attempts,
    lastError: lastError ?? this.lastError,
    requiresReview: requiresReview ?? this.requiresReview,
  );

  Map<String, dynamic> toJson() => {
    'operation_id': operationId,
    'method': method,
    'route': route,
    'body': body,
    'created_at': createdAt.toUtc().toIso8601String(),
    'attempts': attempts,
    'last_error': lastError,
    'requires_review': requiresReview,
  };

  factory PendingMutation.fromJson(Map<String, dynamic> json) =>
      PendingMutation(
        operationId: json['operation_id']?.toString() ?? '',
        method: json['method']?.toString() ?? 'POST',
        route: json['route']?.toString() ?? '',
        body: json['body'] is Map
            ? Map<String, dynamic>.from(json['body'] as Map)
            : const {},
        createdAt:
            DateTime.tryParse(json['created_at']?.toString() ?? '') ??
            DateTime.fromMillisecondsSinceEpoch(0, isUtc: true),
        attempts: int.tryParse(json['attempts']?.toString() ?? '') ?? 0,
        lastError: json['last_error']?.toString(),
        requiresReview: json['requires_review'] == true,
      );
}

class MutationOutbox {
  const MutationOutbox({FlutterSecureStorage? storage})
    : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;
  static final Map<String, Future<void>> _writes = {};
  static final Set<String> _syncing = {};

  Future<PendingMutation> enqueue(
    SessionData session, {
    required String method,
    required String route,
    required Map<String, dynamic> body,
    String? operationId,
  }) async {
    final mutation = PendingMutation(
      operationId: operationId ?? CrmApi.newClientOperationId(),
      method: method,
      route: route,
      body: body,
      createdAt: DateTime.now().toUtc(),
    );
    await _locked(session, () async {
      final current = await list(session);
      if (current.any((item) => item.operationId == mutation.operationId)) return;
      await _save(session, [...current, mutation]);
    });
    return mutation;
  }

  Future<List<PendingMutation>> list(SessionData session) async {
    final currentKey = _key(session);
    var raw = await _storage.read(key: currentKey);
    var legacy = false;
    if ((raw == null || raw.isEmpty) && session.audience == 'staff') {
      raw = await _storage.read(key: _legacyKey(session));
      legacy = raw != null && raw.isNotEmpty;
    }
    if (raw == null || raw.isEmpty) return const [];
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! List) throw const FormatException('Cola local corrupta.');
      final items = decoded
          .whereType<Map>()
          .map(
            (item) => PendingMutation.fromJson(Map<String, dynamic>.from(item)),
          )
          .where((item) => item.operationId.isNotEmpty && item.route.isNotEmpty)
          .toList(growable: false);
      if (items.length != decoded.length) {
        throw const FormatException('Cola local con operaciones incompletas.');
      }
      if (legacy && items.isNotEmpty) {
        await _storage.write(
          key: currentKey,
          value: jsonEncode(items.map((item) => item.toJson()).toList()),
        );
        await _storage.delete(key: _legacyKey(session));
      }
      return items;
    } catch (_) {
      throw const FormatException(
        'No se pudo leer la cola local. No se sobrescribirá hasta revisarla.',
      );
    }
  }

  Future<int> sync(SessionData session) async {
    if (session.audience != 'staff' || !session.hasCapabilities) return 0;
    final key = _key(session);
    if (!_syncing.add(key)) return 0;
    try {
      return await _sync(session);
    } finally {
      _syncing.remove(key);
    }
  }

  Future<int> _sync(SessionData session) async {
    var changes = 0;
    final pending = await list(session);
    for (final mutation in pending) {
      if (mutation.requiresReview) continue;
      if (!mutation.route.startsWith('/staff/')) {
        await _replace(
          session,
          mutation.copyWith(
            attempts: mutation.attempts + 1,
            lastError: 'Operación fuera del ámbito staff.',
            requiresReview: true,
          ),
        );
        changes++;
        continue;
      }
      try {
        await CrmApi.requestJson(
          session,
          route: mutation.route,
          method: mutation.method,
          body: mutation.body,
          idempotencyKey: mutation.operationId,
        );
        await _remove(session, mutation.operationId);
        changes++;
      } on CrmApiException catch (error) {
        if (error.kind == CrmApiErrorKind.network ||
            error.kind == CrmApiErrorKind.timeout) {
          return changes;
        }
        final requiresReview =
            error.statusCode == 401 ||
            error.statusCode == 403 ||
            error.statusCode == 409 ||
            error.statusCode == 422;
        await _replace(
          session,
          mutation.copyWith(
            attempts: mutation.attempts + 1,
            lastError: error.message,
            requiresReview: requiresReview,
          ),
        );
        changes++;
        if (error.statusCode == 401) return changes;
      }
    }
    return changes;
  }

  Future<void> discard(SessionData session, String operationId) async {
    if (operationId.trim().isEmpty) return;
    await _remove(session, operationId);
  }

  Future<void> _remove(SessionData session, String operationId) async {
    await _locked(session, () async {
      final current = await list(session);
      await _save(session, current.where((item) => item.operationId != operationId).toList());
    });
  }

  Future<void> _replace(SessionData session, PendingMutation mutation) async {
    await _locked(session, () async {
      final current = await list(session);
      await _save(session, current.map((item) =>
          item.operationId == mutation.operationId ? mutation : item).toList());
    });
  }

  Future<T> _locked<T>(SessionData session, Future<T> Function() action) async {
    final key = _key(session);
    final previous = _writes[key] ?? Future<void>.value();
    final done = Completer<void>();
    final current = done.future;
    _writes[key] = current;
    try {
      await previous;
      return await action();
    } finally {
      done.complete();
      if (identical(_writes[key], current)) _writes.remove(key);
    }
  }

  Future<void> _save(SessionData session, List<PendingMutation> items) =>
      _storage.write(
        key: _key(session),
        value: jsonEncode(items.map((item) => item.toJson()).toList()),
      );

  String _key(SessionData session) =>
      'outbox_v2_${base64Url.encode(utf8.encode('${session.destinationId}|${session.crmUrl}|${session.audience}|${session.userId}|${session.email}')).replaceAll('=', '')}';

  String _legacyKey(SessionData session) =>
      'outbox_v1_${base64Url.encode(utf8.encode('${session.crmUrl}|${session.email}')).replaceAll('=', '')}';
}
