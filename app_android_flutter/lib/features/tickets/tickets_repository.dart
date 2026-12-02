import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import 'ticket.dart';

class TicketsRepository {
  const TicketsRepository();
  static const _cache = CachedCollectionStore();

  Future<List<Ticket>> list(SessionData session) async {
    try {
      final payload = await CrmApi.requestJson(session, route: '/staff/tickets?limit=100', method: 'GET');
      final rows = (payload['items'] ?? payload['data']) is List
          ? (payload['items'] ?? payload['data']) as List
          : const [];
      final items = rows.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList(growable: false);
      await _cache.write(session, 'tickets', items);
      return decode(items);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return decode(await _cache.read(session, 'tickets'));
    }
  }

  static List<Ticket> decode(List<Map<String, dynamic>> items) => items
      .map(Ticket.fromJson)
      .where((ticket) => ticket.id > 0)
      .toList(growable: false);
}
