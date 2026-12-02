import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/models/session_data.dart';
import 'package:forgenex_mobile/core/services/mutation_outbox.dart';
import 'package:forgenex_mobile/core/widgets/mutation_outbox_status.dart';

void main() {
  const session = SessionData(
    destinationId: 'tenant-outbox-test',
    crmUrl: 'https://tenant.nexgestion.es',
    email: 'staff@example.com',
    accessToken: 'token',
    userId: 8,
  );

  testWidgets('shows pending and review state without exposing payload data', (
    tester,
  ) async {
    final mutation = PendingMutation(
      operationId: 'operation-1',
      method: 'POST',
      route: '/staff/tasks',
      body: const {'private_note': 'must-not-be-rendered'},
      createdAt: DateTime.utc(2026, 8, 11, 10, 30),
      attempts: 1,
      lastError: 'El registro cambió en el servidor.',
      requiresReview: true,
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: MutationOutboxStatus(
            session: session,
            revision: 0,
            online: true,
            loader: (_) async => [mutation],
            onRetry: () async {},
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('1 pendientes · 1 requieren revisión'), findsOneWidget);
    await tester.tap(find.text('Sincronización'));
    await tester.pumpAndSettle();

    expect(find.text('Tarea'), findsOneWidget);
    expect(find.textContaining('Requiere revisión'), findsOneWidget);
    expect(find.textContaining('must-not-be-rendered'), findsNothing);
    expect(find.text('Revisión necesaria'), findsOneWidget);
  });

  testWidgets('discards a reviewed local change after confirmation', (
    tester,
  ) async {
    final items = <PendingMutation>[
      PendingMutation(
        operationId: 'operation-to-discard',
        method: 'POST',
        route: '/staff/notes',
        body: const {'title': 'Nota local'},
        createdAt: DateTime.utc(2026, 8, 11, 10, 30),
        requiresReview: true,
      ),
    ];
    var changed = false;

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: MutationOutboxStatus(
            session: session,
            revision: 0,
            online: true,
            loader: (_) async => List.of(items),
            discard: (_, operationId) async {
              items.removeWhere((item) => item.operationId == operationId);
            },
            onChanged: () => changed = true,
            onRetry: () async {},
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sincronización'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Descartar cambio local'));
    await tester.pumpAndSettle();

    expect(find.text('Descartar cambio local'), findsOneWidget);
    await tester.tap(find.widgetWithText(FilledButton, 'Descartar'));
    await tester.pumpAndSettle();

    expect(items, isEmpty);
    expect(changed, isTrue);
    expect(find.text('Sin cambios pendientes'), findsOneWidget);
  });
}
