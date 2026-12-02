<?php

declare(strict_types=1);

namespace App\Billing\Verifactu;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class FiscalLifecycleService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function runtimeMode(): string
    {
        $environment = strtolower(trim((string) app_env('APP_ENV', 'development')));
        return match ($environment) {
            'local' => 'local',
            'production', 'prod' => 'production',
            default => 'development',
        };
    }

    /**
     * @param array<string,mixed> $profile
     * @return array{exercise_id:int,series_id:int,series_code:string,invoice_number:string,profile_json:string,mode:string}
     */
    public function reserveNumber(DateTimeImmutable $issueDate, string $seriesCode, string $startNumber, array $profile): array
    {
        $year = (int) $issueDate->format('Y');
        $mode = self::runtimeMode();
        $seriesCode = strtoupper(trim($seriesCode));
        if ($seriesCode === '') {
            throw new RuntimeException('La serie fiscal no puede estar vacía.');
        }

        $start = $this->numericStart($startNumber);
        // The fiscal exercise freezes taxpayer/SIF identity. Each series owns
        // its own counter and may be introduced later without opening a
        // parallel fiscal exercise or changing its original profile.
        unset($profile['series_code'], $profile['start_number']);
        $profileJson = $this->encodeProfile($profile);

        $exercise = $this->lockExercise($year, $mode, $profileJson);
        $series = $this->lockSeries((int) $exercise['id'], $seriesCode, $start, strlen(trim($startNumber)));
        $number = (int) $series['next_number'];
        $width = max(4, (int) $series['number_width']);

        $advance = $this->pdo->prepare('UPDATE billing_fiscal_series SET next_number = :next_number, locked_at = COALESCE(locked_at, CURRENT_TIMESTAMP), updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $advance->execute([':next_number' => $number + 1, ':id' => (int) $series['id']]);

        return [
            'exercise_id' => (int) $exercise['id'],
            'series_id' => (int) $series['id'],
            'series_code' => $seriesCode,
            'invoice_number' => str_pad((string) $number, $width, '0', STR_PAD_LEFT),
            'profile_json' => (string) $exercise['profile_snapshot_json'],
            'mode' => $mode,
        ];
    }

    /**
     * Development and production never allow removing an issued invoice.
     * Local may only remove the current tail of its series/exercise.
     */
    public function assertLocalTailDeletion(array $invoice): void
    {
        if (self::runtimeMode() !== 'local') {
            throw new RuntimeException('Las facturas emitidas solo se pueden revertir en el entorno local.');
        }
        $seriesId = (int) ($invoice['fiscal_series_id'] ?? 0);
        if ($seriesId <= 0) {
            throw new RuntimeException('La factura no pertenece a una cadena fiscal local reversible.');
        }
        $stmt = $this->pdo->prepare('SELECT last_invoice_id FROM billing_fiscal_series WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $seriesId]);
        if ((int) $stmt->fetchColumn() !== (int) ($invoice['id'] ?? 0)) {
            throw new RuntimeException('Solo se puede borrar la última factura emitida de esta serie local.');
        }
    }

    public function assertCurrentExerciseConfigurationMutable(): void
    {
        $year = (int) date('Y');
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM billing_fiscal_exercises WHERE fiscal_year = :year LIMIT 1');
            $stmt->execute([':year' => $year]);
            if ((int) ($stmt->fetchColumn() ?: 0) > 0) {
                throw new RuntimeException('El ejercicio fiscal ' . $year . ' ya tiene emisiones: no se pueden cambiar series, numeración ni identidad fiscal.');
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            // La migración se ejecuta antes de cualquier emisión. Mientras se actualiza
            // un tenant antiguo, la pantalla de configuración sigue siendo accesible.
        }
    }

    /** @return array<string,mixed> */
    private function lockExercise(int $year, string $mode, string $profileJson): array
    {
        $select = $this->pdo->prepare('SELECT * FROM billing_fiscal_exercises WHERE fiscal_year = :year LIMIT 1 FOR UPDATE');
        $select->execute([':year' => $year]);
        $exercise = $select->fetch(PDO::FETCH_ASSOC);
        if (!is_array($exercise)) {
            $insert = $this->pdo->prepare('INSERT INTO billing_fiscal_exercises (fiscal_year, environment_mode, profile_snapshot_json, locked_at) VALUES (:year, :mode, :profile, CURRENT_TIMESTAMP)');
            $insert->execute([':year' => $year, ':mode' => $mode, ':profile' => $profileJson]);
            $select->execute([':year' => $year]);
            $exercise = $select->fetch(PDO::FETCH_ASSOC);
        }
        if (!is_array($exercise)) {
            throw new RuntimeException('No se pudo bloquear el ejercicio fiscal.');
        }
        if ((string) $exercise['environment_mode'] !== $mode) {
            throw new RuntimeException('El ejercicio fiscal ya está iniciado en otro entorno y no puede cambiarse.');
        }
        if ((string) $exercise['profile_snapshot_json'] !== $profileJson) {
            throw new RuntimeException('El ejercicio fiscal ya está bloqueado: no se pueden cambiar serie, identidad fiscal ni datos del SIF.');
        }
        return $exercise;
    }

    /** @return array<string,mixed> */
    private function lockSeries(int $exerciseId, string $seriesCode, int $startNumber, int $width): array
    {
        $select = $this->pdo->prepare('SELECT * FROM billing_fiscal_series WHERE exercise_id = :exercise_id AND series_code = :series_code LIMIT 1 FOR UPDATE');
        $select->execute([':exercise_id' => $exerciseId, ':series_code' => $seriesCode]);
        $series = $select->fetch(PDO::FETCH_ASSOC);
        if (!is_array($series)) {
            $insert = $this->pdo->prepare('INSERT INTO billing_fiscal_series (exercise_id, series_code, start_number, next_number, number_width, locked_at) VALUES (:exercise_id, :series_code, :start_number, :next_number, :number_width, CURRENT_TIMESTAMP)');
            $insert->execute([
                ':exercise_id' => $exerciseId,
                ':series_code' => $seriesCode,
                ':start_number' => $startNumber,
                ':next_number' => $startNumber,
                ':number_width' => max(4, $width),
            ]);
            $select->execute([':exercise_id' => $exerciseId, ':series_code' => $seriesCode]);
            $series = $select->fetch(PDO::FETCH_ASSOC);
        }
        if (!is_array($series)) {
            throw new RuntimeException('No se pudo bloquear la serie fiscal.');
        }
        return $series;
    }

    private function numericStart(string $value): int
    {
        $value = trim($value);
        if (!preg_match('/^\d+$/', $value) || (int) $value < 1) {
            throw new RuntimeException('El primer número de la serie debe ser un entero positivo.');
        }
        return (int) $value;
    }

    /** @param array<string,mixed> $profile */
    private function encodeProfile(array $profile): string
    {
        ksort($profile);
        $json = json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('No se pudo crear el snapshot fiscal del ejercicio.');
        }
        return $json;
    }
}
