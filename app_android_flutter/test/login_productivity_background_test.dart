import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/features/auth/login_productivity_background.dart';

void main() {
  testWidgets('el fondo de productividad es decorativo y no recibe interacción', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: LoginProductivityBackground()),
      ),
    );
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.byType(IgnorePointer), findsOneWidget);
    expect(find.byType(ExcludeSemantics), findsOneWidget);
    expect(find.byType(RepaintBoundary), findsWidgets);
    expect(find.byKey(const Key('login-productivity-canvas')), findsOneWidget);
  });
}
