import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';

class WorkshopRepository {
  const WorkshopRepository();

  Future<Map<String, dynamic>> dashboard(
    SessionData session, {
    required String moduleSlug,
    String scope = 'active',
    String query = '',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'dashboard',
    method: 'GET',
    query: {
      'scope': scope,
      if (query.trim().isNotEmpty) 'q': query.trim(),
    },
  );

  Future<Map<String, dynamic>> order(
    SessionData session, {
    required String moduleSlug,
    required int orderId,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'order',
    method: 'GET',
    query: {'id': '$orderId'},
  );

  Future<Map<String, dynamic>> receptionOptions(
    SessionData session, {
    required String moduleSlug,
    String query = '',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'reception_options',
    method: 'GET',
    query: query.trim().isEmpty ? null : {'q': query.trim()},
  );

  Future<Map<String, dynamic>> createReception(
    SessionData session, {
    required String moduleSlug,
    required Map<String, dynamic> values,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'create_reception',
    method: 'POST',
    body: values,
  );

  Future<Map<String, dynamic>> updateStatus(
    SessionData session, {
    required String moduleSlug,
    required int orderId,
    required String status,
    required String expectedStatus,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'update_status',
    method: 'POST',
    body: {
      'id': orderId,
      'status': status,
      'expected_status': expectedStatus,
    },
  );

  Future<Map<String, dynamic>> updatePlanning(
    SessionData session, {
    required String moduleSlug,
    required int orderId,
    required String priority,
    required int assignedUserId,
    String? promisedDeliveryAt,
    String? expectedUpdatedAt,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'update_planning',
    method: 'POST',
    body: {
      'id': orderId,
      'priority': priority,
      'assigned_user_id': assignedUserId,
      'promised_delivery_at': promisedDeliveryAt ?? '',
      if (expectedUpdatedAt != null) 'expected_updated_at': expectedUpdatedAt,
    },
  );

  Future<Map<String, dynamic>> addNote(
    SessionData session, {
    required String moduleSlug,
    required int orderId,
    required String title,
    required String description,
    bool isPublic = false,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'add_note',
    method: 'POST',
    body: {
      'id': orderId,
      'title': title,
      'description': description,
      'is_public': isPublic,
    },
  );

  Future<Map<String, dynamic>> updatePartSupply(
    SessionData session, {
    required String moduleSlug,
    required int orderId,
    required int partId,
    required String supplyStatus,
    String? expectedAt,
    String? supplyNotes,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'update_part_supply',
    method: 'POST',
    body: {
      'id': orderId,
      'part_id': partId,
      'supply_status': supplyStatus,
      'expected_at': expectedAt ?? '',
      'supply_notes': supplyNotes ?? '',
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
