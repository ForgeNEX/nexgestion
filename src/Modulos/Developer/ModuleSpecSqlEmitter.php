<?php
declare(strict_types=1);
namespace App\Modulos\Developer;

final class ModuleSpecSqlEmitter
{
    /** @return array{mysql:string,sqlite:string} */
    public function emit(array $spec): array
    {
        $table = (string) ($spec['identifiers']['table'] ?? '');
        $fields = (array) ($spec['entity']['fields'] ?? []);
        $types = (array) ($spec['sql_types'] ?? []);
        $out = [];
        foreach (['mysql', 'sqlite'] as $driver) {
            $columns = [$driver === 'mysql' ? 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT' : 'id INTEGER PRIMARY KEY AUTOINCREMENT'];
            foreach ($fields as $field) {
                $type = $types[$driver][$field['type'] ?? ''] ?? 'TEXT';
                $columns[] = $field['key'] . ' ' . $type . (!empty($field['required']) ? ' NOT NULL' : ' NULL');
            }
            if ($driver === 'mysql') $columns[] = 'PRIMARY KEY (id)';
            $out[$driver] = 'CREATE TABLE IF NOT EXISTS ' . $table . " (\n    " . implode(",\n    ", $columns) . "\n)" . ($driver === 'mysql' ? ' ENGINE=InnoDB;' : ';') . "\n";
        }
        return $out;
    }
}
