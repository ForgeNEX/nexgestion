import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/models/crm_destination.dart';

void main() {
  group('CrmDestination.fromJson', () {
    test('recupera los destinos guardados antes del campo audience', () {
      final destination = CrmDestination.fromJson({
        'id': 'forgenex-staff',
        'crmUrl': 'https://forgenex.nexgestion.es',
        'label': 'forgenex',
      });

      expect(destination.audience, CrmAudience.staff);
    });

    test('mantiene el acceso de portal cuando viene indicado', () {
      final destination = CrmDestination.fromJson({
        'id': 'forgenex-portal',
        'crmUrl': 'https://forgenex.nexgestion.es',
        'label': 'forgenex',
        'audience': 'portal',
      });

      expect(destination.audience, CrmAudience.portal);
    });
  });
}
