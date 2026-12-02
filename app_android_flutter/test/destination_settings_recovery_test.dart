import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/models/crm_destination.dart';
import 'package:forgenex_mobile/features/auth/destination_settings_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('muestra el alta inicial sin ocupar el footer', (tester) async {
    SharedPreferences.setMockInitialValues({});

    await tester.pumpWidget(
      const MaterialApp(home: DestinationSettingsScreen()),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('14 días'), findsOneWidget);
    expect(
      find.byKey(const Key('destination-settings-footer')),
      findsNothing,
    );
  });

  testWidgets('mantiene visible la lista sobre un footer de altura acotada', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(900, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    const destination = CrmDestination(
      id: 'forgenex-staff',
      label: 'forgenex',
      crmUrl: 'https://forgenex.nexgestion.es',
    );
    SharedPreferences.setMockInitialValues({
      'forgenex_mobile_destinations_v1': jsonEncode([destination.toJson()]),
      'forgenex_mobile_active_destination_v1': destination.id,
    });

    await tester.pumpWidget(
      const MaterialApp(home: DestinationSettingsScreen()),
    );
    await tester.pumpAndSettle();

    expect(find.text('forgenex'), findsOneWidget);
    expect(find.text('Destinos CRM'), findsWidgets);
    expect(
      tester.getSize(find.byKey(const Key('destination-settings-footer'))).height,
      lessThan(100),
    );
  });
}
