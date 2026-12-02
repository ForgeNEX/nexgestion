<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../src/AI/AIEngine.php';
require_once __DIR__ . '/_guard.php';

$guard = proposals_action_bootstrap(__FILE__, ['proposals_create.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

use App\AI\AIEngine;

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$prompt = $data['prompt'] ?? '';
$context = $data['context'] ?? ''; 
$mode = $data['mode'] ?? 'text'; 

if (empty($prompt)) {
    echo json_encode(['status' => 'error', 'message' => 'El prompt o texto es obligatorio']);
    exit;
}

try {
    if ($mode === 'extract_prices') {
        $messages = [
            [
                'role' => 'system',
                'content' => 'Eres un extractor de datos financieros preciso. 
                Tu tarea es leer un texto de una propuesta comercial y extraer los CONCEPTOS y PRECIOS mencionados.
                REGLAS:
                1. Devuelve EXCLUSIVAMENTE un JSON con formato: [{"desc": "Nombre", "price": 100.00}]
                2. Usa el valor más representativo o total.
                3. Sin texto explicativo, solo el JSON.
                4. Si no hay precios, devuelve [].'
            ],
            [
                'role' => 'user',
                'content' => "Extrae los conceptos y precios: $prompt"
            ]
        ];
    } else {
        $messages = [
            [
                'role' => 'system',
                'content' => 'Eres el consultor comercial senior de NEXGestión. 
                Tu tarea es generar el CUERPO descriptivo de una propuesta comercial en formato HTML.
                REGLAS:
                1. No uses placeholders. Usa el nombre real del contexto.
                2. Empieza con un saludo profesional y ve al grano.
                3. Usa formato HTML simple (p, strong, ul, li).
                4. NO incluyas tabla de precios al final.'
            ],
            [
                'role' => 'user',
                'content' => "Genera una propuesta descriptiva. IDEA: $prompt. CONTEXTO: $context"
            ]
        ];
    }

    $engine = new AIEngine($pdo);
    $taskType = $mode === 'extract_prices' ? 'summary' : 'html_generation';
    $aiResult = $engine->chatTask($messages, $taskType, [
        'temperature' => ($mode === 'extract_prices' ? 0.1 : 0.7),
        'max_tokens' => ($mode === 'extract_prices' ? 500 : 1400),
    ]);

    if (!(bool) ($aiResult['ok'] ?? false)) {
        $msg = (string) ($aiResult['error'] ?? 'Error en IA Core');
        echo json_encode(['status' => 'error', 'message' => $msg]);
        exit;
    }

    $content = (string) ($aiResult['content'] ?? '');

    if ($mode === 'extract_prices') {
        $content = preg_replace('/```json|```/', '', $content);
        $json = json_decode(trim($content), true);
        echo json_encode(['status' => 'success', 'items' => is_array($json) ? $json : []]);
        exit;
    } else {
        echo json_encode(['status' => 'success', 'content' => $content]);
        exit;
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}

exit;
