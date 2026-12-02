import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import 'portal_knowledge_page.dart';
import 'portal_ticket.dart';

class PortalRepository {
  const PortalRepository({this.preferCache = false});

  final bool preferCache;
  static const _cache = CachedCollectionStore();

  Future<Map<String, dynamic>> getPayload(SessionData session, String route) =>
      _cachedPayload(session, route: route);

  Future<Map<String, dynamic>> summary(SessionData session) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/summary',
    );
    final data = payload['data'];
    return data is Map<String, dynamic>
        ? data
        : data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
  }

  Future<List<PortalTicket>> tickets(SessionData session) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/tickets',
    );
    final data = payload['data'];
    final items = data is Map ? data['items'] : null;
    if (items is! List) return const [];
    return items
        .whereType<Map>()
        .map((item) => PortalTicket.fromJson(Map<String, dynamic>.from(item)))
        .where((ticket) => ticket.id > 0)
        .toList(growable: false);
  }

  Future<Map<String, dynamic>> ticket(SessionData session, int ticketId) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/tickets/$ticketId',
    );
    final data = payload['data'];
    return data is Map<String, dynamic>
        ? data
        : data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
  }

  Future<void> createTicket(
    SessionData session, {
    required String subject,
    required String message,
    required String priority,
  }) async {
    await CrmApi.requestJson(
      session,
      route: '/portal/tickets',
      method: 'POST',
      body: {'subject': subject, 'message': message, 'priority': priority},
    );
  }

  Future<void> replyTicket(
    SessionData session,
    int ticketId,
    String message,
  ) async {
    await CrmApi.requestJson(
      session,
      route: '/portal/tickets/$ticketId/messages',
      method: 'POST',
      body: {'message': message},
    );
  }

  Future<List<Map<String, dynamic>>> meetings(SessionData session) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/meetings',
    );
    final data = payload['data'];
    final items = data is Map ? data['items'] : null;
    return items is List
        ? items
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList(growable: false)
        : const [];
  }

  Future<List<Map<String, dynamic>>> energyContracts(
    SessionData session,
  ) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/modules/energia/contracts',
    );
    final data = payload['data'];
    final items = data is Map ? data['items'] : null;
    return items is List
        ? items
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList(growable: false)
        : const [];
  }

  Future<Map<String, dynamic>> energyContract(
    SessionData session,
    int contractId,
  ) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/modules/energia/contract?id=$contractId',
    );
    final data = payload['data'];
    return data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
  }

  Future<List<PortalKnowledgePage>> knowledgePages(SessionData session) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/knowledge/pages',
    );
    final data = payload['data'];
    final items = data is Map ? data['items'] : null;
    if (items is! List) return const [];
    return items
        .whereType<Map>()
        .map(
          (item) =>
              PortalKnowledgePage.fromJson(Map<String, dynamic>.from(item)),
        )
        .where((page) => page.id > 0)
        .toList(growable: false);
  }

  Future<Map<String, dynamic>> knowledgePage(
    SessionData session,
    int pageId,
  ) async {
    final payload = await _cachedPayload(
      session,
      route: '/portal/knowledge/pages/$pageId',
    );
    final data = payload['data'];
    return data is Map<String, dynamic>
        ? data
        : data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
  }

  Future<Map<String, dynamic>> _cachedPayload(
    SessionData session, {
    required String route,
  }) async {
    final cacheKey = 'portal_$route';
    if (preferCache) {
      final snapshot = await _cache.readSnapshot(session, cacheKey);
      if (snapshot != null && snapshot.items.isNotEmpty) return snapshot.items.first;
    }
    try {
      final payload = await CrmApi.requestJson(session, route: route, method: 'GET');
      await _cache.write(session, cacheKey, [payload]);
      return payload;
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      final snapshot = await _cache.readSnapshot(session, cacheKey);
      if (snapshot != null && snapshot.items.isNotEmpty) return snapshot.items.first;
      rethrow;
    }
  }
}
