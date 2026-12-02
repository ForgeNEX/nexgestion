import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';

class WorkReportsRepository {
  const WorkReportsRepository();

  Future<List<Map<String, dynamic>>> dashboard(
    SessionData session, {
    required String moduleSlug,
  }) async {
    final data = await _call(
      session,
      moduleSlug: moduleSlug,
      operation: 'dashboard',
      method: 'GET',
    );
    final items = data['items'];
    return items is List
        ? items
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList(growable: false)
        : const [];
  }

  Future<Map<String, dynamic>> task(
    SessionData session, {
    required String moduleSlug,
    required int planId,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'task',
    method: 'POST',
    body: {'plan_id': planId},
  );

  Future<List<Map<String, dynamic>>> freeTemplates(
    SessionData session, {
    required String moduleSlug,
  }) async {
    final data = await _call(
      session,
      moduleSlug: moduleSlug,
      operation: 'free_templates',
      method: 'GET',
    );
    final templates = data['templates'];
    return templates is List
        ? templates
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false)
        : const [];
  }

  Future<List<Map<String, dynamic>>> freeReports(
    SessionData session, {
    required String moduleSlug,
  }) async {
    final data = await _call(
      session,
      moduleSlug: moduleSlug,
      operation: 'free_reports',
      method: 'GET',
    );
    final reports = data['reports'];
    return reports is List
        ? reports
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false)
        : const [];
  }

  Future<Map<String, dynamic>> uploadFreeAttachment(
    SessionData session, {
    required String moduleSlug,
    required int templateId,
    required String filename,
    required String mimeType,
    required String contentBase64,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'upload_free_attachment',
    method: 'POST',
    body: {
      'template_id': templateId,
      'filename': filename,
      'mime_type': mimeType,
      'content_base64': contentBase64,
    },
  );

  Future<void> submitFreeReport(
    SessionData session, {
    required String moduleSlug,
    required int templateId,
    required Map<String, dynamic> header,
    required List<Map<String, dynamic>> data,
  }) async => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'submit_free_report',
    method: 'POST',
    body: {'template_id': templateId, ...header, 'data': data},
  );

  Future<void> saveDraft(
    SessionData session, {
    required String moduleSlug,
    required int planId,
    required int assignmentId,
    required List<Map<String, dynamic>> data,
  }) async => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'save_draft',
    method: 'POST',
    body: {'plan_id': planId, 'assignment_id': assignmentId, 'data': data},
  );

  Future<void> submitDelivery(
    SessionData session, {
    required String moduleSlug,
    required int planId,
    required int assignmentId,
    required List<Map<String, dynamic>> data,
  }) async => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'submit_delivery',
    method: 'POST',
    body: {
      'plan_id': planId,
      'assignment_id': assignmentId,
      'data': data,
    },
  );

  Future<Map<String, dynamic>> uploadAttachment(
    SessionData session, {
    required String moduleSlug,
    required int planId,
    required int assignmentId,
    required String filename,
    required String mimeType,
    required String contentBase64,
  }) => _call(
    session,
    moduleSlug: moduleSlug,
    operation: 'upload_attachment',
    method: 'POST',
    body: {
      'plan_id': planId,
      'assignment_id': assignmentId,
      'filename': filename,
      'mime_type': mimeType,
      'content_base64': contentBase64,
    },
  );

  Future<Map<String, dynamic>> _call(
    SessionData session, {
    required String moduleSlug,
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
