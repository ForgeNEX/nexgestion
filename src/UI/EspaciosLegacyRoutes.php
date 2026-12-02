<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\UI;

/**
 * Alias de compatibilidad de la vista contenedora `espacios`.
 *
 * MD4-500 retira Espacios como contenedor: sus siete áreas dejan de alojarse en
 * un shell propio y vuelven a ser vistas sueltas de primer nivel. Esta clase es
 * el ÚNICO sitio donde se declara la equivalencia histórica, para que
 * `admin.php` (carga completa) y `router.php` (fragmento HTMX) resuelvan la
 * misma URL al mismo destino sin duplicar el mapa.
 *
 * No concede acceso: recibe el comprobador de permisos de la petición y sólo
 * puede aterrizar en un área que el usuario ya podía abrir dentro del
 * contenedor, con exactamente el mismo permiso.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§5).
 */
final class EspaciosLegacyRoutes
{
    /** Vista contenedora retirada. */
    public const LEGACY_VIEW = 'espacios';

    /**
     * Área histórica → vista suelta que la sustituye, en el orden en que
     * Espacios las presentaba. El orden fija también la caída "primera área
     * visible del usuario".
     *
     * @var array<string,string>
     */
    public const AREA_VIEWS = [
        'tareas' => 'tareas',
        'pizarras' => 'whiteboards',
        'notas' => 'notas',
        'anuncios' => 'intranet',
        'formularios' => 'formularios_submissions',
        'conocimiento' => 'knowledge',
    ];

    /**
     * Permiso exacto que el contenedor exigía para abrir cada área: nadie gana
     * ni pierde acceso al retirarlo.
     *
     * @var array<string,array{0:string,1:string}>
     */
    public const AREA_PERMISSIONS = [
        'tareas' => ['crm_core', 'tareas.ver'],
        'pizarras' => ['crm_core', 'whiteboards.ver'],
        'notas' => ['crm_core', 'notas.ver'],
        'anuncios' => ['crm_core', 'intranet.ver'],
        'formularios' => ['formularios', 'formularios_submissions.ver'],
        'conocimiento' => ['crm_core', 'knowledge.ver'],
    ];

    /**
     * `default_mode` que el contenedor inyectaba en cada área. Se conserva para
     * que una URL histórica sin `modo` siga aterrizando en la misma superficie
     * que mostraba Espacios.
     *
     * @var array<string,string>
     */
    private const AREA_DEFAULT_MODES = [
        'tareas' => 'lista',
        'pizarras' => 'lista',
        'notas' => 'lista',
        'anuncios' => 'intranet',
        'conocimiento' => 'lista',
    ];

    /**
     * El área `formularios` cambiaba de vista según `modo`. Cada valor tiene
     * hoy su propia vista de primer nivel.
     *
     * @var array<string,string>
     */
    private const FORM_MODE_VIEWS = [
        'gestionar' => 'formularios_manage',
        'builder' => 'formularios_builder',
    ];

    /**
     * Destino cuando el usuario no puede abrir ninguna área. `dashboard` es el
     * destino por defecto del CRM (router.php lo usa cuando no llega `view`),
     * así que nunca produce un 404 ni una pantalla vacía.
     */
    public const FALLBACK_VIEW = 'dashboard';

    /** Parámetros del contenedor que no deben sobrevivir al alias. */
    private const LEGACY_PARAMS = ['view', 'area', 'espacios_embed', 'espacios_area'];

    public static function isLegacyView(string $view): bool
    {
        return strtolower(trim($view)) === self::LEGACY_VIEW;
    }

    /**
     * Resuelve una URL histórica de Espacios en su vista suelta equivalente.
     *
     * @param array<string,mixed>          $query   parámetros de la petición (normalmente $_GET)
     * @param callable(string,string):bool $canOpen (slug de módulo, permiso) → bool
     * @return array{view:string, query:array<string,mixed>}
     *         `query` ya lleva `view` resuelto y conserva el resto de parámetros.
     */
    public static function resolve(array $query, callable $canOpen): array
    {
        $area = strtolower(trim((string) ($query['area'] ?? '')));
        foreach (self::LEGACY_PARAMS as $legacyParam) {
            unset($query[$legacyParam]);
        }
        $query = array_filter($query, static fn ($value): bool => !is_array($value));

        if (!isset(self::AREA_VIEWS[$area]) || !self::canOpenArea($area, $canOpen)) {
            $area = self::firstVisibleArea($canOpen);
        }

        if ($area === '') {
            // Sin ningún área autorizada la URL no puede quedarse en una
            // pantalla vacía: cae al Dashboard global, que es el destino por
            // defecto del CRM para cualquier usuario autenticado.
            unset($query['modo']);
            return [
                'view' => self::FALLBACK_VIEW,
                'query' => array_merge(['view' => self::FALLBACK_VIEW], $query),
            ];
        }

        $mode = strtolower(trim((string) ($query['modo'] ?? '')));
        $view = self::AREA_VIEWS[$area];

        if ($area === 'formularios') {
            // `modo` era una pestaña del contenedor, no un parámetro de la
            // bandeja: se traduce a la vista real y no se propaga.
            $view = self::FORM_MODE_VIEWS[$mode] ?? $view;
            unset($query['modo']);
        } elseif ($mode === '' && isset(self::AREA_DEFAULT_MODES[$area])) {
            $query['modo'] = self::AREA_DEFAULT_MODES[$area];
        }

        return [
            'view' => $view,
            'query' => array_merge(['view' => $view], $query),
        ];
    }

    /**
     * @param callable(string,string):bool $canOpen
     */
    private static function canOpenArea(string $area, callable $canOpen): bool
    {
        [$slug, $permission] = self::AREA_PERMISSIONS[$area] ?? ['', ''];
        if ($slug === '' || $permission === '') {
            return false;
        }

        return (bool) $canOpen($slug, $permission);
    }

    /**
     * @param callable(string,string):bool $canOpen
     */
    private static function firstVisibleArea(callable $canOpen): string
    {
        foreach (array_keys(self::AREA_VIEWS) as $candidate) {
            if (self::canOpenArea($candidate, $canOpen)) {
                return $candidate;
            }
        }

        return '';
    }
}
