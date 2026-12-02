import '../models/session_data.dart';
import '../models/staff_member.dart';
import '../network/crm_api.dart';
import 'cached_collection_store.dart';

class StaffMembersRepository {
  const StaffMembersRepository({this.cache = const CachedCollectionStore()});

  final CachedCollectionStore cache;

  Future<List<StaffMember>> list(SessionData session, String resource) async {
    try {
      final payload = await CrmApi.requestJson(
        session,
        route: '/staff/members?for=$resource',
        method: 'GET',
      );
      final rows = _rows(payload);
      await cache.write(session, 'members_$resource', rows);
      return _members(rows);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return _members(await cache.read(session, 'members_$resource'));
    }
  }

  List<Map<String, dynamic>> _rows(Map<String, dynamic> payload) {
    final rows = payload['items'] is List
        ? payload['items'] as List
        : (payload['data'] is List ? payload['data'] as List : const []);
    return rows
        .whereType<Map>()
        .map((row) => Map<String, dynamic>.from(row))
        .toList(growable: false);
  }

  List<StaffMember> _members(List<Map<String, dynamic>> rows) {
    return rows
        .map(StaffMember.fromJson)
        .where((member) => member.id > 0)
        .toList(growable: false);
  }
}
