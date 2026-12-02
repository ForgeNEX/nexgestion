import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/widgets/cached_data_notice.dart';

void main() {
  testWidgets('shows when cached data was last synchronized', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: CachedDataNotice(savedAt: null),
        ),
      ),
    );

    expect(find.textContaining('Datos guardados'), findsOneWidget);
    expect(find.textContaining('sin fecha disponible'), findsOneWidget);
    expect(find.byIcon(Icons.history), findsOneWidget);
  });
}
