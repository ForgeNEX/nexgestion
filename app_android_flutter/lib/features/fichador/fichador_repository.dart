import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';

class FichadorRepository {
  const FichadorRepository();

  Future<Map<String, dynamic>> dashboard(
    SessionData session, {
    String moduleSlug = 'fichador',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'dashboard',
    method: 'GET',
  );

  Future<Map<String, dynamic>> clock(
    SessionData session,
    Map<String, dynamic> body, {
    String moduleSlug = 'fichador',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'clock',
    method: 'POST',
    body: body,
  );

  Future<Map<String, dynamic>> createAbsence(
    SessionData session,
    Map<String, dynamic> body, {
    String moduleSlug = 'fichador',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'absence_create',
    method: 'POST',
    body: body,
  );

  Future<Map<String, dynamic>> report(
    SessionData session, {
    String moduleSlug = 'fichador',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'report',
    method: 'GET',
  );

  Future<Map<String, dynamic>> records(
    SessionData session, {
    required String from,
    required String until,
    String moduleSlug = 'fichador',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'records',
    method: 'POST',
    body: {'from': from, 'until': until, 'limit': 200},
  );

  Future<Map<String, dynamic>> createIncident(
    SessionData session,
    Map<String, dynamic> body, {
    String moduleSlug = 'fichador',
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'incident_create',
    method: 'POST',
    body: body,
  );

  Future<Map<String, dynamic>> _call(
    SessionData session, {
    String moduleSlug = 'fichador',
    required String operation,
    required String method,
    Map<String, dynamic>? body,
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/modules/$moduleSlug/$operation',
      method: method,
      body: body,
    );
    final data = payload['data'];
    return data is Map ? Map<String, dynamic>.from(data) : const {};
  }
}
