<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Validation;

use Valitron\Validator as BaseValidator;

class Validator
{
    private BaseValidator $v;

    public function __construct(array $data)
    {
        BaseValidator::langDir(dirname(__DIR__, 2) . '/resources/lang');
        BaseValidator::lang('es');
        $this->v = new BaseValidator($data);
    }

    /**
     * Factoría estática para uso fluido:
     *   Validator::make($_POST)->rules(fn($r) => $r->rule('required', 'email'))
     */
    public static function make(array $data): static
    {
        return new static($data);
    }

    /**
     * Define reglas usando el Valitron nativo:
     *   ->rules(function($r) {
     *       $r->rule('required', ['name', 'email']);
     *       $r->rule('email', 'email');
     *   })
     */
    public function rules(callable $fn): static
    {
        $fn($this->v);
        return $this;
    }

    /**
     * Etiquetas en español para los campos (reemplaza el nombre técnico en los mensajes):
     *   ->labels(['email' => 'Correo electrónico', 'name' => 'Nombre'])
     */
    public function labels(array $labels): static
    {
        $this->v->labels($labels);
        return $this;
    }

    public function passes(): bool
    {
        return $this->v->validate();
    }

    /** Todos los errores por campo: ['email' => ['no es válido', ...]] */
    public function errors(): array
    {
        return $this->v->errors();
    }

    /** Primer error de cada campo: ['email' => 'no es válido'] */
    public function firstErrors(): array
    {
        return array_map(static fn($msgs) => $msgs[0] ?? '', $this->v->errors());
    }

    /**
     * Termina la request con 422 JSON si hay errores. Noop si pasa.
     * Útil en actions/:
     *   Validator::make($_POST)->rules(...)->failFast();
     */
    public function failFast(int $status = 422): void
    {
        if ($this->passes()) {
            return;
        }
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'errors' => $this->firstErrors()]);
        exit;
    }
}
