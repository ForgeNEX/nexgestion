import '../models/session_data.dart';
import '../models/staff_mobile_module.dart';
import '../network/crm_api.dart';
import 'cached_collection_store.dart';

class StaffModulesRepository {
  const StaffModulesRepository();
  static const _cache = CachedCollectionStore();

  Future<List<StaffMobileModule>> list(SessionData session, {bool preferCache = false}) async {
    if (preferCache) {
      final snapshot = await _cache.readSnapshot(session, 'staff_modules');
      return _decode(snapshot?.items ?? const []);
    }
    try {
      final payload = await CrmApi.requestJson(session, route: '/staff/modules', method: 'GET');
      final rows = payload['items'];
      final items = rows is List
          ? rows.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList(growable: false)
          : const <Map<String, dynamic>>[];
      await _cache.write(session, 'staff_modules', items);
      return _decode(items);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return _decode(await _cache.read(session, 'staff_modules'));
    }
  }

  List<StaffMobileModule> _decode(List<Map<String, dynamic>> items) => items
        .map(
          (row) => StaffMobileModule.fromJson(Map<String, dynamic>.from(row)),
        )
        .where(
          (module) => module.slug.isNotEmpty && module.screenType.isNotEmpty,
        )
        .toList(growable: false);
}
