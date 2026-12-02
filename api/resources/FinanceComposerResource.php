<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Response;
use App\Api\StaffCapabilities;
use App\Api\StaffSession;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Contrato de composición financiera para clientes móviles.
 *
 * La aplicación no debe inventar categorías, contactos, impuestos ni valores
 * iniciales. Este recurso expone únicamente metadatos de presentación; los
 * servicios de Gastos y Documentos Comerciales siguen siendo la autoridad al
 * validar y guardar la operación.
 */
final class FinanceComposerResource
{
    public function __construct(private PDO $pdo, private array $apiKey)
    {
    }

    public function schema(string $type): never
    {
        $type = strtolower(trim($type));
        if (!in_array($type, ['expense', 'budget'], true)) {
            Response::notFound('Compositor financiero');
        }

        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $capabilities = new StaffCapabilities($this->pdo);
        $capabilities->require($session, $type === 'expense' ? 'expenses' : 'proposals', $type === 'expense' ? 'create' : 'write');
        $groupId = max(0, (int) ($session['group_id'] ?? 0));

        Response::json([
            'ok' => true,
            'schema' => $type === 'expense'
                ? $this->expenseSchema($groupId)
                : $this->budgetSchema($groupId),
        ]);
    }

    private function expenseSchema(int $groupId): array
    {
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $categories = $this->categories($groupId);

        return [
            'version' => 1,
            'document_type' => 'expense',
            'title' => 'Nuevo gasto',
            'submit_label' => 'Guardar gasto',
            'defaults' => ['currency' => 'EUR', 'expense_date' => $today, 'category' => $categories[0] ?? 'General'],
            'fields' => [
                $this->field('title', 'text', 'Concepto', true, ['max_length' => 190]),
                $this->field('category', 'select', 'Categoría', true, ['options' => $this->options($categories)]),
                $this->field('amount', 'money', 'Importe', true, ['minimum' => 0.01, 'currency' => 'EUR']),
                $this->field('expense_date', 'date', 'Fecha', true, ['default' => $today]),
                $this->field('client_id', 'entity_select', 'Cliente', false, ['entity' => 'clients', 'exclusive_with' => 'prospect_id']),
                $this->field('prospect_id', 'entity_select', 'Prospecto', false, ['entity' => 'prospects', 'exclusive_with' => 'client_id']),
                $this->field('description', 'textarea', 'Notas', false, ['max_length' => 4000]),
                $this->field('lines', 'line_items', 'Líneas de gasto', true, [
                    'minimum_items' => 1,
                    'maximum_items' => 50,
                    'default_item' => ['title' => '', 'category' => $categories[0] ?? 'General', 'amount' => 0, 'currency' => 'EUR'],
                ]),
            ],
            'references' => $this->references($groupId),
        ];
    }

    private function budgetSchema(int $groupId): array
    {
        $today = new DateTimeImmutable('today');
        $taxRates = $this->taxRates($groupId);
        $defaultTax = in_array(21.0, $taxRates, true) ? 21.0 : ($taxRates[0] ?? 0.0);

        return [
            'version' => 1,
            'document_type' => 'budget',
            'title' => 'Nuevo presupuesto',
            'submit_label' => 'Guardar borrador',
            'defaults' => [
                'currency' => 'EUR',
                'valid_until' => $today->modify('+15 days')->format('Y-m-d'),
                'footer_terms' => $this->documentTerms($groupId),
                'tax_percent' => $defaultTax,
            ],
            'fields' => [
                $this->field('title', 'text', 'Título', true, ['max_length' => 190]),
                $this->field('client_id', 'entity_select', 'Cliente', false, ['entity' => 'clients', 'exclusive_with' => 'prospect_id']),
                $this->field('prospect_id', 'entity_select', 'Prospecto', false, ['entity' => 'prospects', 'exclusive_with' => 'client_id']),
                $this->field('valid_until', 'date', 'Válido hasta', false, ['default' => $today->modify('+15 days')->format('Y-m-d')]),
                $this->field('description', 'textarea', 'Notas para el cliente', false, ['max_length' => 4000]),
                $this->field('footer_terms', 'textarea', 'Condiciones', false, ['max_length' => 8000]),
                $this->field('items', 'line_items', 'Líneas del presupuesto', true, [
                    'minimum_items' => 1,
                    'maximum_items' => 50,
                    'tax_rates' => $taxRates,
                    'default_item' => ['concept' => '', 'qty' => 1, 'unit_price' => 0, 'tax_percent' => $defaultTax, 'line_discount_pct' => 0],
                ]),
            ],
            'references' => $this->references($groupId),
        ];
    }

    private function field(string $key, string $type, string $label, bool $required, array $extra = []): array
    {
        return ['key' => $key, 'type' => $type, 'label' => $label, 'required' => $required] + $extra;
    }

    private function options(array $values): array
    {
        return array_map(static fn(string $value): array => ['value' => $value, 'label' => $value], $values);
    }

    private function categories(int $groupId): array
    {
        $configured = $this->settingStringList('gastos_categories_v1_group_' . $groupId);
        if ($configured !== []) {
            return $configured;
        }

        return ['General', 'Software', 'Marketing', 'Viajes', 'Material', 'Servicios', 'Personal', 'Impuestos', 'Otros'];
    }

    private function taxRates(int $groupId): array
    {
        $configured = $this->settingNumbers('commercial_tax_rates_v1_group_' . $groupId);
        return $configured !== [] ? $configured : [0.0, 4.0, 10.0, 21.0];
    }

    private function documentTerms(int $groupId): string
    {
        $custom = trim($this->settingString('commercial_document_terms_v1_group_' . $groupId));
        if ($custom !== '') {
            return $custom;
        }
        return 'Este presupuesto, al ser aceptado, requiere el abono del 50% antes de comenzar los trabajos y el 50% restante a la finalización. El pago se realizará mediante transferencia bancaria al IBAN indicado por la empresa. La validez de este documento queda sujeta a la fecha indicada y a la disponibilidad de recursos.';
    }

    private function references(int $groupId): array
    {
        return [
            'clients' => $this->entities('clients', $groupId),
            'prospects' => $this->entities('prospects', $groupId),
        ];
    }

    private function entities(string $table, int $groupId): array
    {
        if (!in_array($table, ['clients', 'prospects'], true) || $groupId <= 0) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare("SELECT id, name FROM {$table} WHERE group_id = :group_id ORDER BY name ASC, id ASC LIMIT 500");
            $stmt->execute([':group_id' => $groupId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($rows === [] && $this->usesLegacyUnscopedEntities($table)) {
                $rows = $this->allEntities($table);
            }
        } catch (Throwable) {
            // Instalaciones anteriores a la migración de aislamiento aún no
            // tienen group_id en estas tablas. Es el mismo fallback que usa
            // Gestión hasta que su estructura se actualice.
            $rows = $this->allEntities($table);
        }
        return array_map(static fn(array $row): array => [
            'id' => (int) ($row['id'] ?? 0),
            'label' => trim((string) ($row['name'] ?? '')),
        ], $rows);
    }

    private function usesLegacyUnscopedEntities(string $table): bool
    {
        try {
            $count = $this->pdo->query("SELECT COUNT(*) FROM {$table} WHERE group_id IS NOT NULL AND group_id <> 0")?->fetchColumn();
            return (int) $count === 0;
        } catch (Throwable) {
            return true;
        }
    }

    private function allEntities(string $table): array
    {
        try {
            return $this->pdo->query("SELECT id, name FROM {$table} ORDER BY name ASC, id ASC LIMIT 500")?->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    private function settingString(string $key): string
    {
        try {
            $stmt = $this->pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => $key]);
            return (string) ($stmt->fetchColumn() ?: '');
        } catch (Throwable) {
            return '';
        }
    }

    private function settingStringList(string $key): array
    {
        $decoded = json_decode($this->settingString($key), true);
        if (!is_array($decoded)) {
            return [];
        }
        $values = [];
        foreach ($decoded as $value) {
            $value = mb_substr(trim((string) $value), 0, 80);
            if ($value !== '' && !in_array($value, $values, true)) {
                $values[] = $value;
            }
        }
        return $values;
    }

    private function settingNumbers(string $key): array
    {
        $decoded = json_decode($this->settingString($key), true);
        if (!is_array($decoded)) {
            return [];
        }
        $values = [];
        foreach ($decoded as $value) {
            if (!is_numeric($value)) {
                continue;
            }
            $number = max(0.0, min(100.0, round((float) $value, 2)));
            if (!in_array($number, $values, true)) {
                $values[] = $number;
            }
        }
        sort($values, SORT_NUMERIC);
        return $values;
    }
}
