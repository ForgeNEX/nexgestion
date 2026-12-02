import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/presentation/ui_text.dart';

void main() {
  test('traduce campos técnicos y valores operativos', () {
    expect(UiText.fieldLabel('created_at'), 'Creado');
    expect(UiText.fieldLabel('reminder_policy'), 'Política de recordatorios');
    expect(UiText.value('task_kind', 'standard'), 'Estándar');
    expect(UiText.value('reminder_policy', 'inherit'), 'Heredada');
    expect(UiText.value('due_at', '2026-08-07T02:05:00'), contains('07/08/2026'));
  });

  test('oculta identificadores internos del detalle visible', () {
    expect(UiText.isTechnicalField('step_id'), isTrue);
    expect(UiText.isTechnicalField('automation_last_escalation_key'), isTrue);
    expect(UiText.isTechnicalField('title'), isFalse);
  });
}
