import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/services/mutation_outbox.dart';
import 'budget.dart';

class BudgetsRepository {
  const BudgetsRepository({
    this.cache = const CachedCollectionStore(),
    this.outbox = const MutationOutbox(),
  });

  final CachedCollectionStore cache;
  final MutationOutbox outbox;

  Future<List<Budget>> list(
    SessionData session, {
    int? clientId,
    int? prospectId,
  }) async => (await load(
    session,
    clientId: clientId,
    prospectId: prospectId,
  )).items;

  Future<CachedCollectionLoad<Budget>> load(
    SessionData session, {
    int? clientId,
    int? prospectId,
  }) async {
    final client = clientId ?? 0;
    final prospect = prospectId ?? 0;
    final relationQuery = client > 0
        ? '&client_id=$client'
        : prospect > 0
        ? '&prospect_id=$prospect'
        : '';
    final cacheKey = client > 0
        ? 'budgets_client_$client'
        : prospect > 0
        ? 'budgets_prospect_$prospect'
        : 'budgets';
    try {
      final payload = await CrmApi.requestJson(
        session,
        route:
            '/staff/commercial-documents?document_type=budget&limit=50$relationQuery',
        method: 'GET',
      );
      final items = _maps(payload['items'] ?? payload['data']);
      await cache.write(session, cacheKey, items);
      return CachedCollectionLoad(
        items: await _mergePending(
          session,
          _decode(items),
          clientId: client,
          prospectId: prospect,
        ),
      );
    } on CrmApiException catch (error) {
      if (error.kind == CrmApiErrorKind.network ||
          error.kind == CrmApiErrorKind.timeout) {
        final snapshot = await cache.readSnapshot(session, cacheKey);
        return CachedCollectionLoad(
          items: await _mergePending(
            session,
            _decode(snapshot?.items ?? const []),
            clientId: client,
            prospectId: prospect,
          ),
          isCached: true,
          savedAt: snapshot?.savedAt,
        );
      }
      rethrow;
    }
  }

  Future<Budget> detail(SessionData session, int id) async {
    final key = 'budget_$id';
    try {
      final payload = await CrmApi.requestJson(session, route: '/staff/commercial-documents/budget/$id', method: 'GET');
      final data = payload['data'];
      if (data is! Map) throw const CrmApiException('El CRM no devolvió el presupuesto.', kind: CrmApiErrorKind.invalidResponse);
      final row = Map<String, dynamic>.from(data);
      await cache.write(session, key, [row]);
      return Budget.fromJson(row);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      final rows = await cache.read(session, key);
      if (rows.isEmpty) rethrow;
      return Budget.fromJson(rows.first);
    }
  }

  Future<List<int>> downloadPdf(SessionData session, int id) =>
      CrmApi.downloadBytes(
        session,
        route: '/staff/commercial-documents/budget/$id/pdf',
      );

  Future<Budget> send(
    SessionData session,
    int id,
    String email, {
    String subject = '',
    String message = '',
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/commercial-documents/budget/$id/send-email',
      method: 'POST',
      body: {
        'to_email': email.trim(),
        'source': 'mobile_app',
        if (subject.trim().isNotEmpty) 'subject': subject.trim(),
        if (message.trim().isNotEmpty) 'message': message.trim(),
      },
    );
    final data = payload['data'];
    if (data is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió el estado del envío.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return Budget.fromJson(Map<String, dynamic>.from(data));
  }

  Future<Budget> createDraft(
    SessionData session, {
    required String title,
    required List<Map<String, dynamic>> items,
    int? clientId,
    int? prospectId,
    String currency = 'EUR',
    String description = '',
    String footerTerms = '',
    DateTime? validUntil,
  }) async {
    final body = {
      'document_type': 'budget',
      'title': title,
      'status': 'draft',
      'currency': currency,
      if ((clientId ?? 0) > 0) 'client_id': clientId,
      if ((prospectId ?? 0) > 0) 'prospect_id': prospectId,
      'description': description,
      'footer_terms': footerTerms,
      if (validUntil != null)
        'valid_until': validUntil.toIso8601String().substring(0, 10),
      'items': items,
    };
    final operationId = CrmApi.newClientOperationId();
    try {
      final payload = await CrmApi.requestJson(
        session,
        route: '/staff/commercial-documents',
        method: 'POST',
        body: body,
        idempotencyKey: operationId,
      );
      final data = payload['data'];
      if (data is! Map)
        throw const CrmApiException(
          'El CRM no devolvió el presupuesto creado.',
          kind: CrmApiErrorKind.invalidResponse,
        );
      return Budget.fromJson(Map<String, dynamic>.from(data));
    } on CrmApiException catch (error) {
      if (error.kind != CrmApiErrorKind.network &&
          error.kind != CrmApiErrorKind.timeout)
        rethrow;
      final pending = await outbox.enqueue(
        session,
        method: 'POST',
        route: '/staff/commercial-documents',
        body: body,
        operationId: operationId,
      );
      return Budget.pending(
        localMutation: pending.localState,
        title: title,
        concept: items.isNotEmpty
            ? items.first['concept']?.toString() ?? 'Línea'
            : 'Línea',
        unitPrice: double.tryParse(
              items.isNotEmpty ? items.first['unit_price']?.toString() ?? '' : '',
            ) ??
            0,
      );
    }
  }

  Future<Budget> updateDraft(
    SessionData session,
    int budgetId, {
    required String title,
    required List<Map<String, dynamic>> items,
    int? clientId,
    int? prospectId,
    String description = '',
    String footerTerms = '',
    DateTime? validUntil,
  }) async {
    final body = <String, dynamic>{
      'title': title,
      'description': description,
      'footer_terms': footerTerms,
      'client_id': clientId ?? 0,
      'prospect_id': prospectId ?? 0,
      if (validUntil != null) 'valid_until': validUntil.toIso8601String().substring(0, 10),
      'items': items,
    };
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/commercial-documents/budget/$budgetId',
      method: 'PUT',
      body: body,
    );
    final data = payload['data'];
    if (data is! Map) {
      throw const CrmApiException(
          'El CRM no devolvió el presupuesto actualizado.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return Budget.fromJson(Map<String, dynamic>.from(data));
  }

  Future<List<Budget>> _mergePending(
    SessionData session,
    List<Budget> budgets, {
    int clientId = 0,
    int prospectId = 0,
  }) async {
    final pending = await outbox.list(session);
    final local = pending
        .where(
          (item) =>
              item.method == 'POST' &&
              item.route == '/staff/commercial-documents' &&
              item.body['document_type'] == 'budget' &&
              (clientId <= 0 || item.body['client_id'] == clientId) &&
              (prospectId <= 0 || item.body['prospect_id'] == prospectId),
        )
        .map((item) {
          final rawItems = item.body['items'];
          final line = rawItems is List && rawItems.isNotEmpty
              ? rawItems.first
              : null;
          final map = line is Map
              ? Map<String, dynamic>.from(line)
              : const <String, dynamic>{};
          return Budget.pending(
            localMutation: item.localState,
            title: item.body['title']?.toString() ?? 'Presupuesto sin título',
            concept: map['concept']?.toString() ?? 'Linea',
            unitPrice:
                double.tryParse(map['unit_price']?.toString() ?? '') ?? 0,
          );
        });
    return [...local, ...budgets];
  }

  List<Budget> _decode(List<Map<String, dynamic>> items) => items
      .map(Budget.fromJson)
      .where((budget) => budget.id > 0)
      .toList(growable: false);

  List<Map<String, dynamic>> _maps(dynamic items) => items is List
      ? items
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false)
      : const [];
}
