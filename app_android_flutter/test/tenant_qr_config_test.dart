import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/models/tenant_qr_config.dart';

void main() {
  test('acepta el contrato QR de tenant y normaliza la URL', () {
    final config = TenantQrConfig.tryParse(
      '{"type":"nexgestion.tenant-config","version":1,"tenant_url":"https://crm.example.test/demo/","tenant_name":"Demo"}',
    );

    expect(config, isNotNull);
    expect(config!.tenantUrl, 'https://crm.example.test/demo');
    expect(config.tenantName, 'Demo');
  });

  test('rechaza QR con tipo o esquema no permitido', () {
    expect(TenantQrConfig.tryParse('{"type":"other","version":1,"tenant_url":"https://crm.example.test"}'), isNull);
    expect(TenantQrConfig.tryParse('{"type":"nexgestion.tenant-config","version":1,"tenant_url":"ftp://crm.example.test"}'), isNull);
    expect(TenantQrConfig.tryParse('{"type":"nexgestion.tenant-config","version":1,"tenant_url":"http://crm.example.test"}'), isNull);
  });
}
