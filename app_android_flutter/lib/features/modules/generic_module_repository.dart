import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';

class GenericModuleRepository {
  const GenericModuleRepository();
  static const _cache = CachedCollectionStore();

  Future<List<Map<String, dynamic>>> list(
    SessionData session,
    StaffMobileModule module,
  ) async {
    final ui = module.listUi;
    if (ui == null || !module.allows(ui.operation, 'GET')) return const [];
    final key = 'module_${module.slug}_${ui.operation}';
    try {
      final payload = await _call(session, module: module, operation: ui.operation, method: 'GET');
      final raw = payload['items'] ?? payload['data'];
      final items = raw is List
          ? raw.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
          : const <Map<String, dynamic>>[];
      await _cache.write(session, key, items);
      return items;
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return _cache.read(session, key);
    }
  }

  Future<Map<String, dynamic>> save(
    SessionData session,
    StaffMobileModule module,
    Map<String, dynamic> values,
  ) async {
    final form = module.formUi;
    if (form == null) throw _invalidContract();
    final method = module.methodFor(
      form.saveOperation,
      preferred: const ['POST', 'PUT', 'PATCH'],
    );
    if (method == null) throw _invalidContract();
    final payload = await _call(
      session,
      module: module,
      operation: form.saveOperation,
      method: method,
      body: values,
    );
    final data = payload['item'] ?? payload['data'];
    return data is Map ? Map<String, dynamic>.from(data) : const {};
  }

  Future<Map<String, dynamic>> _call(
    SessionData session, {
    required StaffMobileModule module,
    required String operation,
    required String method,
    Map<String, dynamic>? body,
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/modules/${module.slug}/$operation',
      method: method,
      body: body,
    );
    final data = payload['data'];
    return data is Map ? Map<String, dynamic>.from(data) : payload;
  }

  CrmApiException _invalidContract() => const CrmApiException(
    'El módulo móvil no tiene un contrato válido para esta acción.',
    kind: CrmApiErrorKind.invalidResponse,
  );
}
