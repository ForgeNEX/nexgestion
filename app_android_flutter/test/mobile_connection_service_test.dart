import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/models/session_data.dart';
import 'package:forgenex_mobile/core/network/crm_api.dart';
import 'package:forgenex_mobile/core/services/mobile_connection_service.dart';

void main() {
  const session = SessionData(
    destinationId: 'tenant-1',
    crmUrl: 'https://tenant.nexgestion.es',
    email: 'staff@example.com',
    accessToken: 'token',
    capabilities: {
      'tasks': {'read': true},
    },
  );

  test('marks the runtime online and synchronizes pending mutations', () async {
    var syncCalls = 0;
    final service = MobileConnectionService(
      probe: (_) async => const {'ok': true},
      syncPending: (_) async {
        syncCalls++;
        return 2;
      },
    );

    final result = await service.recover(session);

    expect(result.status, MobileConnectionStatus.online);
    expect(result.outboxChanges, 2);
    expect(syncCalls, 1);
  });

  test('keeps the runtime online when outbox synchronization fails', () async {
    final service = MobileConnectionService(
      probe: (_) async => const {'ok': true},
      syncPending: (_) async => throw StateError('storage unavailable'),
    );

    final result = await service.recover(session);

    expect(result.status, MobileConnectionStatus.online);
    expect(result.outboxChanges, 0);
  });

  test('does not synchronize the staff outbox for portal sessions', () async {
    var syncCalls = 0;
    final service = MobileConnectionService(
      probe: (_) async => const {'ok': true},
      syncPending: (_) async {
        syncCalls++;
        return 1;
      },
    );

    final result = await service.recover(
      session.copyWith(audience: 'portal'),
    );

    expect(result.status, MobileConnectionStatus.online);
    expect(syncCalls, 0);
  });

  test('maps transient API failures to offline without synchronizing', () async {
    var syncCalls = 0;
    final service = MobileConnectionService(
      probe: (_) async => throw const CrmApiException(
        'offline',
        kind: CrmApiErrorKind.network,
      ),
      syncPending: (_) async {
        syncCalls++;
        return 1;
      },
    );

    final result = await service.recover(session);

    expect(result.status, MobileConnectionStatus.offline);
    expect(syncCalls, 0);
  });

  test('propagates unauthorized failures to session recovery', () async {
    final service = MobileConnectionService(
      probe: (_) async => throw const CrmApiException(
        'expired',
        kind: CrmApiErrorKind.unauthorized,
        statusCode: 401,
      ),
    );

    await expectLater(
      service.recover(session),
      throwsA(
        isA<CrmApiException>().having(
          (error) => error.isUnauthorized,
          'isUnauthorized',
          isTrue,
        ),
      ),
    );
  });
}
