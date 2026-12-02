<?php
declare(strict_types=1);

namespace App\Booking;

use App\CRM\CommercialIdentity;
use PDO;
use Throwable;

/**
 * Vincula una reserva confirmada con la identidad comercial existente.
 *
 * La reserva conserva el contacto escrito por el invitado; client_id y
 * prospect_id son solamente su relación CRM. El orden es intencional:
 * cliente por email, prospecto único por email y, como último recurso,
 * prospecto nuevo. Las coincidencias ambiguas no se adivinan.
 */
final class BookingCommercialLinker
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array{client_id:int,prospect_id:int,created_prospect:bool,needs_review:bool} */
    public function linkReservation(int $reservationId, bool $createProspect = true): array
    {
        $empty = ['client_id' => 0, 'prospect_id' => 0, 'created_prospect' => false, 'needs_review' => false];
        if ($reservationId <= 0) {
            return $empty;
        }

        $reservation = $this->reservation($reservationId);
        if ($reservation === null) {
            return $empty;
        }

        $email = $this->normalizeEmail((string) ($reservation['guest_email'] ?? ''));
        if ($email === '') {
            $this->persistLink($reservationId, 0, 0, null);
            return $empty;
        }

        $clients = $this->matches('clients', $email);
        if (count($clients) === 1) {
            $clientId = (int) $clients[0];
            $this->persistLink($reservationId, $clientId, 0, null);
            return array_replace($empty, ['client_id' => $clientId]);
        }
        if (count($clients) > 1) {
            $this->persistLink($reservationId, 0, 0, 'ambiguous_client_email');
            return array_replace($empty, ['needs_review' => true]);
        }

        $prospects = $this->matches('prospects', $email);
        if (count($prospects) === 1) {
            $prospectId = (int) $prospects[0];
            $this->persistLink($reservationId, 0, $prospectId, null);
            return array_replace($empty, ['prospect_id' => $prospectId]);
        }
        if (count($prospects) > 1) {
            $this->persistLink($reservationId, 0, 0, 'ambiguous_prospect_email');
            return array_replace($empty, ['needs_review' => true]);
        }
        if (!$createProspect) {
            $this->persistLink($reservationId, 0, 0, null);
            return $empty;
        }

        $prospectId = $this->createProspect($reservation, $email);
        $this->persistLink($reservationId, 0, $prospectId, null);

        return array_replace($empty, ['prospect_id' => $prospectId, 'created_prospect' => true]);
    }

    private function reservation(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, guest_name, guest_email, guest_phone FROM booking_reservations WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $reservationId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<int> */
    private function matches(string $table, string $email): array
    {
        if (!in_array($table, ['clients', 'prospects'], true)) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE LOWER(TRIM(email)) = :email ORDER BY id ASC LIMIT 2");
        $stmt->execute([':email' => $email]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    private function createProspect(array $reservation, string $email): int
    {
        $name = trim((string) ($reservation['guest_name'] ?? ''));
        $phone = trim((string) ($reservation['guest_phone'] ?? ''));
        if ($name === '') {
            $name = $email;
        }

        $insert = $this->pdo->prepare('
            INSERT INTO prospects (name, prospect_type, email, phone, source, status, avatar_seed)
            VALUES (:name, :prospect_type, :email, :phone, :source, :status, :avatar_seed)
        ');
        $insert->execute([
            ':name' => $name,
            ':prospect_type' => 'persona',
            ':email' => $email,
            ':phone' => $phone !== '' ? $phone : null,
            ':source' => 'Reservas online',
            ':status' => 'nuevo',
            ':avatar_seed' => null,
        ]);
        $prospectId = (int) $this->pdo->lastInsertId();
        if ($prospectId <= 0) {
            throw new \RuntimeException('No se pudo crear el prospecto de la reserva.');
        }

        // Mantiene la misma identidad visual determinista que las altas CRM.
        try {
            $seed = CommercialIdentity::seedFor('prospect', $prospectId, $name);
            $seedUpdate = $this->pdo->prepare('UPDATE prospects SET avatar_seed = :seed WHERE id = :id');
            $seedUpdate->execute([':id' => $prospectId, ':seed' => $seed]);
        } catch (Throwable $e) {
            error_log('booking commercial linker avatar seed warning: ' . $e->getMessage());
        }

        return $prospectId;
    }

    private function persistLink(int $reservationId, int $clientId, int $prospectId, ?string $review): void
    {
        $update = $this->pdo->prepare('
            UPDATE booking_reservations
            SET client_id = :client_id,
                prospect_id = :prospect_id,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':id' => $reservationId,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
        ]);
        $this->persistReviewMeta($reservationId, $review);
    }

    private function persistReviewMeta(int $reservationId, ?string $review): void
    {
        $select = $this->pdo->prepare("SELECT id FROM booking_reservation_meta WHERE reservation_id = :reservation_id AND meta_key = 'commercial_link_review' LIMIT 1");
        $select->execute([':reservation_id' => $reservationId]);
        $metaId = (int) ($select->fetchColumn() ?: 0);
        if ($review === null) {
            if ($metaId > 0) {
                $delete = $this->pdo->prepare('DELETE FROM booking_reservation_meta WHERE id = :id');
                $delete->execute([':id' => $metaId]);
            }
            return;
        }
        if ($metaId > 0) {
            $update = $this->pdo->prepare('UPDATE booking_reservation_meta SET meta_value = :value, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $update->execute([':id' => $metaId, ':value' => $review]);
            return;
        }
        $insert = $this->pdo->prepare("INSERT INTO booking_reservation_meta (reservation_id, meta_key, meta_value, created_at, updated_at) VALUES (:reservation_id, 'commercial_link_review', :value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        $insert->execute([':reservation_id' => $reservationId, ':value' => $review]);
    }

    private function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }
}
