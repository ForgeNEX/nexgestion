import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/network/crm_api.dart';

void main() {
  group('normalizeDestinationUrl', () {
    test('completa un slug de tenant con el dominio NEXGestion', () {
      expect(
        CrmApi.normalizeDestinationUrl('forgenex'),
        'https://forgenex.nexgestion.es',
      );
    });

    test('conserva una URL completa externa', () {
      expect(
        CrmApi.normalizeDestinationUrl('https://crm.example.test/demo/'),
        'https://crm.example.test/demo',
      );
    });
  });
}
