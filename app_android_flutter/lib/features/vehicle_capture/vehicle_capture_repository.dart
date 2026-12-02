import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';

class VehicleCaptureRepository {
  const VehicleCaptureRepository();

  Future<Map<String, dynamic>> board(
    SessionData session, {
    required String moduleSlug,
    String query = '',
    String state = '',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'board',
    method: 'GET',
    query: {
      if (query.trim().isNotEmpty) 'q': query.trim(),
      if (state.trim().isNotEmpty) 'estado': state.trim(),
    },
  );

  Future<Map<String, dynamic>> detail(
    SessionData session, {
    required String moduleSlug,
    required int id,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'detail',
    method: 'GET',
    query: {'id': '$id'},
  );

  Future<Map<String, dynamic>> newSchema(
    SessionData session, {
    required String moduleSlug,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'new_schema',
    method: 'GET',
  );

  Future<Map<String, dynamic>> activitySchema(
    SessionData session, {
    required String moduleSlug,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'activity_schema',
    method: 'GET',
  );

  Future<Map<String, dynamic>> duplicateCheck(
    SessionData session, {
    required String moduleSlug,
    required Map<String, dynamic> values,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'duplicate_check',
    method: 'POST',
    body: values,
  );

  Future<Map<String, dynamic>> duplicateConfirm(
    SessionData session, {
    required String moduleSlug,
    required Map<String, dynamic> values,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'duplicate_confirm',
    method: 'POST',
    body: values,
  );

  Future<Map<String, dynamic>> create(
    SessionData session, {
    required String moduleSlug,
    required Map<String, dynamic> values,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'create',
    method: 'POST',
    body: values,
  );

  Future<Map<String, dynamic>> updateStatus(
    SessionData session, {
    required String moduleSlug,
    required int id,
    required String state,
    String reason = '',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'update_status',
    method: 'POST',
    body: {
      'id': id,
      'estado': state,
      if (reason.trim().isNotEmpty) 'motivo_rechazo': reason.trim(),
    },
  );

  Future<Map<String, dynamic>> claim(
    SessionData session, {
    required String moduleSlug,
    required int id,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'claim',
    method: 'POST',
    body: {'id': id},
  );

  Future<Map<String, dynamic>> transferRequest(
    SessionData session, {
    required String moduleSlug,
    required int id,
    required String reason,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'transfer_request',
    method: 'POST',
    body: {'id': id, 'motivo': reason.trim()},
  );

  Future<Map<String, dynamic>> createContact(
    SessionData session, {
    required String moduleSlug,
    required int id,
    required Map<String, dynamic> values,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'contact_create',
    method: 'POST',
    body: {'captacion_id': id, ...values},
  );

  Future<Map<String, dynamic>> createFollowup(
    SessionData session, {
    required String moduleSlug,
    required int id,
    required Map<String, dynamic> values,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'followup_create',
    method: 'POST',
    body: {'captacion_id': id, ...values},
  );

  Future<Map<String, dynamic>> completeFollowup(
    SessionData session, {
    required String moduleSlug,
    required int id,
    required int followupId,
    required String result,
    String newDate = '',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'followup_complete',
    method: 'POST',
    body: {
      'captacion_id': id,
      'seguimiento_id': followupId,
      'resultado': result.trim(),
      if (newDate.trim().isNotEmpty) 'nueva_fecha': newDate.trim(),
    },
  );

  Future<Map<String, dynamic>> _call(
    SessionData session, {
    required String moduleSlug,
    required String operation,
    required String method,
    Map<String, dynamic>? body,
    Map<String, String>? query,
  }) async {
    final suffix = query == null || query.isEmpty
        ? ''
        : '?${query.entries.map((entry) => '${Uri.encodeQueryComponent(entry.key)}=${Uri.encodeQueryComponent(entry.value)}').join('&')}';
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/modules/$moduleSlug/$operation$suffix',
      method: method,
      body: body,
    );
    final data = payload['data'];
    return data is Map ? Map<String, dynamic>.from(data) : payload;
  }
}
