<?php

/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

namespace App\Modulos;

use RuntimeException;
use Throwable;

/**
 * Ejecuta acciones de capabilities a través del contrato del core.
 *
 * Un consumidor resuelve una capability y una operación; nunca carga el PHP
 * del módulo proveedor ni depende de su slug o de su estructura interna.
 */
final class CapabilityInvoker
{
    public function __construct(private GestorModulos $gestorModulos)
    {
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $serverOverrides
     * @return array<string, mixed>
     */
    public function invoke(
        string $capability,
        string $actionId,
        array $query = [],
        array $post = [],
        string $method = 'POST',
        array $serverOverrides = []
    ): array {
        $method = strtoupper(trim($method));
        if ($method === '') {
            $method = 'POST';
        }

        $groupId = $this->resolveCurrentGroupId();
        $action = $this->gestorModulos->obtenerAccionPorCapacidad($capability, $actionId, $groupId);
        if ($action === null) {
            throw new RuntimeException('La capability solicitada no está disponible para este grupo.');
        }

        $allowedMethods = is_array($action['methods'] ?? null) ? $action['methods'] : [];
        if ($allowedMethods !== [] && !in_array($method, $allowedMethods, true)) {
            throw new RuntimeException('El método HTTP no está permitido por la capability.');
        }

        $permission = trim((string) ($action['permission'] ?? ''));
        $slug = trim((string) ($action['slug'] ?? ''));
        if ($permission !== '' && !$this->gestorModulos->tienePermiso($slug, $permission, $groupId)) {
            throw new RuntimeException('El usuario no tiene permiso para esta operación de capability.');
        }

        $path = (string) ($action['path'] ?? '');
        if ($path === '' || !is_file($path)) {
            throw new RuntimeException('La acción de capability no existe en disco.');
        }

        $previousGet = $_GET;
        $previousPost = $_POST;
        $previousServer = $_SERVER;
        $_GET = array_merge($_GET, $query, ['action' => strtolower(trim($actionId))]);
        $_POST = $post;
        $_SERVER['REQUEST_METHOD'] = $method;
        foreach ($serverOverrides as $key => $value) {
            $_SERVER[(string) $key] = (string) $value;
        }

        if (!defined('ROUTER_MODULE_CONTEXT')) {
            define('ROUTER_MODULE_CONTEXT', true);
        }

        $output = '';
        try {
            ob_start();
            $result = require $path;
            $output = (string) ob_get_clean();
        } catch (Throwable $exception) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            throw $exception;
        } finally {
            $_GET = $previousGet;
            $_POST = $previousPost;
            $_SERVER = $previousServer;
        }

        if (trim($output) !== '') {
            $decoded = json_decode($output, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('La capability devolvió una respuesta no válida.');
            }
            return $decoded;
        }

        if (!is_array($result ?? null)) {
            throw new RuntimeException('La capability no devolvió un resultado válido.');
        }

        return $result;
    }

    private function resolveCurrentGroupId(): ?int
    {
        if (isset($GLOBALS['current_group_id'])) {
            return (int) $GLOBALS['current_group_id'];
        }

        $currentUser = $GLOBALS['current_user'] ?? null;
        if (is_array($currentUser) && isset($currentUser['group_id'])) {
            return (int) $currentUser['group_id'];
        }

        return null;
    }
}
