import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/services/destination_store.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  const destinationsKey = 'forgenex_mobile_destinations_v1';

  test('migra destinos guardados antes del campo audience', () async {
    SharedPreferences.setMockInitialValues({
      destinationsKey: jsonEncode([
        {
          'id': 'forgenex-staff',
          'crmUrl': 'forgenex',
          'label': 'forgenex',
        },
      ]),
    });

    final destinations = await DestinationStore().loadAll();

    expect(destinations, hasLength(1));
    expect(destinations.single.crmUrl, 'https://forgenex.nexgestion.es');
    expect(destinations.single.audience.storageValue, 'staff');

    final preferences = await SharedPreferences.getInstance();
    final stored = jsonDecode(preferences.getString(destinationsKey)!);
    expect(stored.single['audience'], 'staff');
  });
}
