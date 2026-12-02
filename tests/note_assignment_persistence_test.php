<?php

declare(strict_types=1);

if (!function_exists('table_exists')) {
    function table_exists(PDO $pdo, string $driver, string $table): bool
    {
        if ($driver !== 'sqlite') {
            return false;
        }
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
        $stmt->execute([':table' => $table]);
        return (bool) $stmt->fetchColumn();
    }
}

require_once dirname(__DIR__) . '/actions/notas/_note_utils.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE core_note_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    note_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    UNIQUE(note_id, user_id)
)');

notas_sync_asignados($pdo, 24, [8, 4, 8]);
$saved = $pdo->query('SELECT user_id FROM core_note_assignments WHERE note_id = 24 ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
if (array_map('intval', $saved) !== [4, 8]) {
    fwrite(STDERR, "Las asignaciones de nota no se persistieron de forma consistente.\n");
    exit(1);
}

notas_sync_asignados($pdo, 24, [11]);
$replaced = $pdo->query('SELECT user_id FROM core_note_assignments WHERE note_id = 24 ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
if (array_map('intval', $replaced) !== [11]) {
    fwrite(STDERR, "La reasignación de nota no sustituyó el conjunto anterior.\n");
    exit(1);
}

notas_upsert_categoria($pdo, 'Urgente', '#DC2626', 4, 1);
notas_upsert_categoria($pdo, 'Urgente');
$category = $pdo->query("SELECT color, sort_order, is_active FROM core_note_categories WHERE name = 'Urgente'")->fetch(PDO::FETCH_ASSOC);
if (!$category || (string) $category['color'] !== '#DC2626' || (int) $category['sort_order'] !== 4 || (int) $category['is_active'] !== 1) {
    fwrite(STDERR, "Guardar una nota alteró la configuración de su categoría.\n");
    exit(1);
}

echo "note_assignment_persistence_test: OK\n";
