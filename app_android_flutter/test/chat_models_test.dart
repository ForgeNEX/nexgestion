import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/features/chat/chat_models.dart';

void main() {
  test('respeta el permiso de crear temas devuelto por CoreChat', () {
    final allowed = ChatChannel.fromJson({
      'id': 7,
      'name': 'Operaciones',
      'slug': 'operaciones',
      'permissions': {'can_create_topic': true},
    });
    final denied = ChatChannel.fromJson({
      'id': 8,
      'name': 'Solo lectura',
      'slug': 'solo-lectura',
      'permissions': {'can_create_topic': false},
    });

    expect(allowed.canCreateTopic, isTrue);
    expect(denied.canCreateTopic, isFalse);
  });
}
