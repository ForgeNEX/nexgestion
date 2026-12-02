<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/import.php - Lógica de importación de clientes FINAL y DEPURADA

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$results = [
    'success' => 0,
    'errors' => [],
    'files' => []
];

// Limpiar tabla antes de re-importar
$pdo->exec("DELETE FROM clients");
$pdo->exec("DELETE FROM sqlite_sequence WHERE name='clients'");

$import_files = [
    [
        'path' => __DIR__ . '/../../PROMPTS/clientes_particulares_utf8.csv',
        'type' => 'particulares',
        'mapping' => [
            'name' => 1,
            'province' => 2,
            'email' => 3
        ]
    ],
    [
        'path' => __DIR__ . '/../../PROMPTS/clientes_tienda_utf8.csv',
        'type' => 'tienda',
        'mapping' => [
            'name' => 1,
            'dni' => 2,
            'address' => 3,
            'zip_code' => 4,
            'city' => 5,
            'province' => 6,
            'phone' => 7,
            'email' => 8
        ]
    ]
];

foreach ($import_files as $file_info) {
    if (!file_exists($file_info['path'])) {
        $results['errors'][] = "Archivo no encontrado: " . basename($file_info['path']);
        continue;
    }

    if (($handle = fopen($file_info['path'], "r")) !== FALSE) {
        // Saltar encabezado
        fgets($handle); 
        
        $count = 0;
        while (($line = fgets($handle)) !== FALSE) {
            // Limpiar BOM de UTF-8 si existe en la primera línea de datos
            if ($count === 0) {
                $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
            }

            $data = str_getcsv($line, ";");
            if (empty($data)) continue;

            $name = isset($data[$file_info['mapping']['name']]) ? trim($data[$file_info['mapping']['name']]) : '';
            
            // VALIDACIÓN CRÍTICA: Si el nombre está vacío o es solo un ID numérico (en el caso de tienda index 0 es ID)
            // nos aseguramos de que realmente estamos capturando el nombre.
            if (empty($name) || $name === 'N/A') continue;

            $client_data = [
                ':name' => $name,
                ':dni' => isset($file_info['mapping']['dni']) ? trim($data[$file_info['mapping']['dni']] ?? '') : null,
                ':address' => isset($file_info['mapping']['address']) ? trim($data[$file_info['mapping']['address']] ?? '') : null,
                ':zip_code' => isset($file_info['mapping']['zip_code']) ? trim($data[$file_info['mapping']['zip_code']] ?? '') : null,
                ':city' => isset($file_info['mapping']['city']) ? trim($data[$file_info['mapping']['city']] ?? '') : null,
                ':province' => isset($file_info['mapping']['province']) ? trim($data[$file_info['mapping']['province']] ?? '') : null,
                ':country' => 'España',
                ':phone' => isset($file_info['mapping']['phone']) ? trim($data[$file_info['mapping']['phone']] ?? '') : null,
                ':email' => isset($file_info['mapping']['email']) ? trim($data[$file_info['mapping']['email']] ?? '') : null
            ];

            // Limpieza de campos vacíos a NULL
            foreach ($client_data as $key => $value) {
                if ($value === '') $client_data[$key] = null;
            }

            // Normalización de email
            if ($client_data[':email']) {
                $client_data[':email'] = filter_var($client_data[':email'], FILTER_SANITIZE_EMAIL);
                if (!filter_var($client_data[':email'], FILTER_VALIDATE_EMAIL)) {
                    $client_data[':email'] = null;
                }
            }

            try {
                $sql = "INSERT INTO clients (name, dni, address, zip_code, city, province, country, phone, email) 
                        VALUES (:name, :dni, :address, :zip_code, :city, :province, :country, :phone, :email)";
                
                // Usamos una verificación manual para evitar duplicados si DNI o EMAIL ya existen
                // (SQLite INSERT OR IGNORE es más simple si los campos son UNIQUE)
                
                $check_sql = "SELECT id FROM clients WHERE (dni IS NOT NULL AND dni = :dni) OR (email IS NOT NULL AND email = :email) LIMIT 1";
                $check_stmt = $pdo->prepare($check_sql);
                $check_stmt->execute([':dni' => $client_data[':dni'], ':email' => $client_data[':email']]);
                
                if (!$check_stmt->fetch()) {
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($client_data);
                    $count++;
                    $results['success']++;
                }
            } catch (PDOException $e) {
                error_log("Error importando fila: " . $e->getMessage());
            }
        }
        fclose($handle);
        $results['files'][] = [
            'name' => basename($file_info['path']),
            'imported' => $count
        ];
    }
}

return $results;
