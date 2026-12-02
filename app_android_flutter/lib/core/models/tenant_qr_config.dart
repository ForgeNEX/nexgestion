import 'dart:convert';

import '../network/crm_api.dart';

/// Configuración no sensible compartida por QR al añadir un tenant.
class TenantQrConfig {
  const TenantQrConfig({required this.tenantUrl, required this.tenantName});

  static const type = 'nexgestion.tenant-config';
  static const version = 1;

  final String tenantUrl;
  final String tenantName;

  static TenantQrConfig? tryParse(String rawValue) {
    try {
      final decoded = jsonDecode(rawValue);
      if (decoded is! Map) return null;
      final payload = Map<String, dynamic>.from(decoded);
      if (payload['type']?.toString() != type || payload['version'] != version) return null;
      final tenantUrl = CrmApi.normalizeDestinationUrl(payload['tenant_url']?.toString() ?? '');
      if (tenantUrl.isEmpty) return null;
      final tenantName = payload['tenant_name']?.toString().trim() ?? '';
      return TenantQrConfig(tenantUrl: tenantUrl, tenantName: tenantName.isEmpty ? 'NEXGestion CRM' : tenantName);
    } catch (_) {
      return null;
    }
  }
}
