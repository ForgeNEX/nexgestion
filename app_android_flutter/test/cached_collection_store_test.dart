import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/models/session_data.dart';
import 'package:forgenex_mobile/core/services/cached_collection_store.dart';

void main() {
  const session = SessionData(
    destinationId: 'tenant-cache-test',
    crmUrl: 'https://tenant.nexgestion.es',
    email: 'staff@example.com',
    accessToken: 'token',
    userId: 12,
  );

  test('persists and restores an encrypted-storage snapshot', () async {
    final values = <String, String>{};
    final writer = CachedCollectionStore(
      useMemoryCache: false,
      writer: (key, value) async {
        values[key] = value;
      },
    );
    final reader = CachedCollectionStore(
      useMemoryCache: false,
      reader: (key) async => values[key],
    );

    await writer.write(session, 'tasks', const [
      {'id': 7, 'title': 'Visita'},
    ]);
    final snapshot = await reader.readSnapshot(session, 'tasks');

    expect(snapshot?.items, const [
      {'id': 7, 'title': 'Visita'},
    ]);
    expect(snapshot?.savedAt, isNotNull);
  });

  test('ignores malformed persisted snapshots', () async {
    final store = CachedCollectionStore(
      useMemoryCache: false,
      reader: (_) async => '{invalid-json',
    );

    expect(await store.readSnapshot(session, 'notes'), isNull);
  });

  test('storage failures never block collection reads or writes', () async {
    final store = CachedCollectionStore(
      useMemoryCache: false,
      reader: (_) async => throw StateError('read failed'),
      writer: (_, __) async => throw StateError('write failed'),
    );

    await expectLater(store.write(session, 'budgets', const []), completes);
    expect(await store.read(session, 'budgets'), isEmpty);
  });
}
