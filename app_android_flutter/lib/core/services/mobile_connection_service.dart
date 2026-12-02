import '../models/session_data.dart';
import '../network/crm_api.dart';
import 'mutation_outbox.dart';

typedef SessionProbe = Future<Map<String, dynamic>> Function(
  SessionData session,
);
typedef PendingMutationSync = Future<int> Function(SessionData session);

enum MobileConnectionStatus { online, offline }

class MobileConnectionResult {
  const MobileConnectionResult({
    required this.status,
    this.outboxChanges = 0,
  });

  final MobileConnectionStatus status;
  final int outboxChanges;
}

/// Revalida la sesión y entrega la cola local cuando vuelve la conectividad.
///
/// La comprobación mantiene la autoridad en el CRM: una sesión rechazada o un
/// error no transitorio se propagan para que el shell aplique su recuperación.
class MobileConnectionService {
  MobileConnectionService({
    SessionProbe? probe,
    PendingMutationSync? syncPending,
  }) : _probe = probe ?? CrmApi.me,
       _syncPending = syncPending ?? const MutationOutbox().sync;

  final SessionProbe _probe;
  final PendingMutationSync _syncPending;

  Future<MobileConnectionResult> recover(SessionData session) async {
    try {
      await _probe(session);
    } on CrmApiException catch (error) {
      if (error.isTransient) {
        CrmApi.setOffline(session, true);
        return const MobileConnectionResult(
          status: MobileConnectionStatus.offline,
        );
      }
      rethrow;
    }

    CrmApi.setOffline(session, false);

    var outboxChanges = 0;
    if (session.audience == 'staff') {
      try {
        outboxChanges = await _syncPending(session);
      } catch (_) {
        // La cola no debe convertir una sesión online en un fallo de arranque.
      }
    }
    return MobileConnectionResult(
      status: MobileConnectionStatus.online,
      outboxChanges: outboxChanges,
    );
  }
}
