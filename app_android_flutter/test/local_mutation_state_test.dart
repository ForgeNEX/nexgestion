import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/models/local_mutation_state.dart';

void main() {
  test('describes a pending local change without exposing its operation id', () {
    final createdAt = DateTime.utc(2026, 8, 11, 10, 30);
    const operationId = 'private-operation-id';
    final state = LocalMutationState(
      operationId: operationId,
      createdAt: createdAt,
    );

    final description = state.description(now: createdAt);

    expect(state.label, 'Pendiente de envío');
    expect(description, contains('Guardado localmente hoy'));
    expect(description, contains('Se enviará al recuperar conexión'));
    expect(description, isNot(contains(operationId)));
  });

  test('marks conflicts for review and sanitizes their visible error', () {
    final createdAt = DateTime.utc(2026, 8, 10, 9);
    final state = LocalMutationState(
      operationId: 'operation-2',
      createdAt: createdAt,
      attempts: 2,
      lastError: '  El registro\n cambió en el servidor.  ',
      requiresReview: true,
    );

    final description = state.description(
      now: DateTime.utc(2026, 8, 11, 9),
    );

    expect(state.label, 'Revisión necesaria');
    expect(description, contains('Revisa el error en Sincronización'));
    expect(description, contains('El registro cambió en el servidor.'));
    expect(description, isNot(contains('\n cambió')));
  });
}
