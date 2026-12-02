<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\UI;

/**
 * Local, curated Line MD navigation glyphs.
 *
 * The paths originate from Line MD (MIT). The original SMIL loading sequences
 * are adapted to a static initial state here; CSS replays their sequential
 * stroke construction after pointer or keyboard interaction.
 *
 * A partir del lote "icono identificativo por módulo", self::paths() tiene DOS
 * bloques y la procedencia de cada uno está anotada in situ:
 *
 * 1. Los quince glifos de navegación originales (hasta 'menu'), de Line MD.
 * 2. Los glifos de NEGOCIO que siguen, dibujados a mano sobre esta misma
 *    retícula y con el mismo `$stroke`, para que un módulo externo pueda
 *    declarar en su manifiesto un icono que de verdad lo identifique
 *    (vehículos, obra, seguros, salud, formación, almacén, restauración,
 *    comercio, finanzas, legal, comunicación, energía...). No se añadió
 *    ninguna librería ni fichero de terceros: consolidar Lucide y
 *    FontAwesome es un trabajo aparte ya identificado.
 */
final class LineMdSidebarIcons
{
    private const TOTAL_DRAW_DURATION_MS = 900;
    private const PILOT_STROKE_DURATION_MS = 300;
    private const PILOT_STAGGER_MS = 200;

    private const VIEW_ICONS = [
        'dashboard' => 'home',
        'more' => 'menu',
        'espacios' => 'folder',
        'clientes' => 'account',
        'prospectos' => 'account-add',
        'calendario' => 'calendar',
        'booking_panel' => 'calendar',
        'tareas' => 'clipboard-check',
        'notas' => 'document',
        'whiteboards' => 'edit',
        'tickets' => 'chat',
        'media' => 'image',
        'intranet' => 'document-list',
        'knowledge' => 'book',
        'formularios_submissions' => 'file-document',
        'gestion' => 'briefcase',
    ];

    /** @return array<string, string> */
    private static function paths(): array
    {
        $fill = ' fill="var(--ds-component-sidebar-animatediconbackground, transparent)" data-line-md-fill="1"';
        $stroke = ' fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"';

        return [
            'home' => '<path' . $fill . ' d="M5 8.5l7-5.5l7 5.5v12.5h-4v-8l-1-1h-4l-1 1v8H5v-12.5Z"/><g' . $stroke . '><path d="M4.5 21.5h15"/><path d="M4.5 21.5v-13.5M19.5 21.5v-13.5"/><path d="M2 10l10-8l10 8"/><path d="M9.5 21.5v-9h5v9"/></g>',
            'folder' => '<path' . $fill . ' d="M12 7h8c.55 0 1 .45 1 1v10c0 .55-.45 1-1 1H4c-.55 0-1-.45-1-1V6c0-.55.45-1 1-1h6Z"/><g' . $stroke . '><path d="M12 7h8c.55 0 1 .45 1 1v10c0 .55-.45 1-1 1H4c-.55 0-1-.45-1-1V6c0-.55.45-1 1-1h6Z"/><path d="M12 7H3V6c0-.55.45-1 1-1h6Z"/></g>',
            'account' => '<g' . $stroke . '><path d="M4 21v-1c0-3.31 2.69-6 6-6h4c3.31 0 6 2.69 6 6v1"/><path d="M12 11c-2.21 0-4-1.79-4-4s1.79-4 4-4s4 1.79 4 4s-1.79 4-4 4Z"/></g>',
            'account-add' => '<g' . $stroke . '><path d="M3 21v-1c0-2.21 1.79-4 4-4h4c2.21 0 4 1.79 4 4v1"/><path d="M9 13c-1.66 0-3-1.34-3-3s1.34-3 3-3s3 1.34 3 3s-1.34 3-3 3Z"/><path d="M15 6h6M18 3v6"/></g>',
            'calendar' => '<path' . $fill . ' d="M5 4h14c.55 0 1 .45 1 1v14c0 .55-.45 1-1 1H5c-.55 0-1-.45-1-1V5c0-.55.45-1 1-1Z"/><g' . $stroke . '><path d="M5 4h14c.55 0 1 .45 1 1v14c0 .55-.45 1-1 1H5c-.55 0-1-.45-1-1V5c0-.55.45-1 1-1Z"/><path d="M7 4V2M17 4V2M5 8h14M7 12h10M7 16h7"/></g>',
            'clipboard-check' => '<path' . $fill . ' d="M6 4h4v2h4V4h4v16H6Z"/><g' . $stroke . '><path d="M12 3h7v18H5V3h7Z"/><path d="M14.5 3.5v3h-5v-3"/><path d="m9 13l2 2l4-4"/></g>',
            'document' => '<path' . $fill . ' d="M5 3h7.5v5.5H19V21H5Z"/><g' . $stroke . '><path d="m13 3l6 6v12H5V3h8"/><path d="M12.5 3v5.5H19"/></g>',
            'edit' => '<path' . $fill . ' d="m14 6l4 4l3-3l-4-4Z"/><g' . $stroke . '><path d="M7 17v-4L17 3l4 4L11 17Z"/><path d="M3 21h18M14 6l4 4"/></g>',
            'chat' => '<path' . $fill . ' d="M3 19.5V4c0-.55.45-1 1-1h16c.55 0 1 .45 1 1v12c0 .55-.45 1-1 1H5.5Z"/><g' . $stroke . '><path d="M3 19.5V4c0-.55.45-1 1-1h16c.55 0 1 .45 1 1v12c0 .55-.45 1-1 1H5.5Z"/><path d="M8 7h8M8 10h8M8 13h4"/></g>',
            'image' => '<path' . $fill . ' d="m3 16l4-3l3 2l6-5l5 4v5H3Z"/><g' . $stroke . '><path d="M3 14V5h18v14H3v-5"/><path d="m3 16l4-3l3 2l6-5l5 4"/></g><circle cx="7.5" cy="9.5" r="1.5" fill="currentColor"/>',
            'document-list' => '<path' . $fill . ' d="M5 3h7.5v5.5H19V21H5Z"/><g' . $stroke . '><path d="m13 3l6 6v12H5V3h8"/><path d="M12.5 3v5.5H19M8 13h7M8 17h5"/></g>',
            'book' => '<path' . $fill . ' d="M5 4h6c1.1 0 2 .9 2 2v14c0-1.1-.9-2-2-2H5Z"/><g' . $stroke . '><path d="M5 4h6c1.1 0 2 .9 2 2v14c0-1.1-.9-2-2-2H5Z"/><path d="M19 4h-6c-1.1 0-2 .9-2 2v14c0-1.1.9-2 2-2h6Z"/></g>',
            'file-document' => '<path' . $fill . ' d="M5 4c0-.55.45-1 1-1h7.5L19 8.5V20c0 .55-.45 1-1 1H6c-.55 0-1-.45-1-1Z"/><g' . $stroke . '><path d="M13.5 3L19 8.5V20c0 .55-.45 1-1 1H6c-.55 0-1-.45-1-1V4c0-.55.45-1 1-1Z"/><path d="M14 3.5V8h4.5M9 13h6M9 17h3"/></g>',
            'briefcase' => '<path' . $fill . ' d="M9 7V4c0-.55.45-1 1-1h4c.55 0 1 .45 1 1v3h5c.55 0 1 .45 1 1v11c0 .55-.45 1-1 1H4c-.55 0-1-.45-1-1V8c0-.55.45-1 1-1Z"/><g' . $stroke . '><path d="M9 7V4c0-.55.45-1 1-1h4c.55 0 1 .45 1 1v3"/><path d="M4 7h16c.55 0 1 .45 1 1v11c0 .55-.45 1-1 1H4c-.55 0-1-.45-1-1V8c0-.55.45-1 1-1Z"/></g>',
            'menu' => '<g' . $stroke . '><path d="M5 7h14M5 12h14M5 17h14"/></g>',

            // ---------------------------------------------------------------
            // Glifos de NEGOCIO (lote "icono identificativo por módulo").
            //
            // Procedencia de los trazados: dibujados AQUÍ, a mano, sobre la
            // misma retícula y el mismo estilo que los quince glifos de
            // arriba -viewBox 24x24, `$stroke` compartido (trazo 2, extremos y
            // uniones redondeados), sin `fill` de silueta, como ya hacen
            // 'account', 'account-add' y 'menu'-. NO se ha importado ninguna
            // librería nueva ni ningún fichero de terceros: el arranque ya
            // carga Lucide y esta familia, y consolidarlos es un trabajo
            // aparte ya identificado. Cuando una forma es la convención
            // universal del concepto y ya existe en Line MD o en Lucide (MIT)
            // -'wrench', 'search', 'bolt'- el trazado sigue esa geometría
            // clásica; el resto son construcciones geométricas propias.
            //
            // Criterio para AÑADIR uno nuevo: que exista un módulo real cuyo
            // `name`/`description` lo pida. No se declaran glifos "por si
            // acaso": cada clave de aquí abajo la reclama al menos un
            // `modules/<slug>/manifest.json` con su campo `icon`.
            //
            // Vehículos y taller
            'car' => '<g' . $stroke . '><path d="M4 16v-3.4c0-.3.06-.6.19-.87l1.7-3.4c.34-.68 1.03-1.1 1.79-1.1h8.64c.76 0 1.45.42 1.79 1.1l1.7 3.4c.13.27.19.57.19.87V16"/><path d="M2 16h20"/><path d="M6.5 12.5h11"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="16.5" cy="17.5" r="1.5"/></g>',
            'wrench' => '<g' . $stroke . '><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z"/></g>',
            'screwdriver' => '<g' . $stroke . '><path d="M14 3.5 20.5 10l-3 3-6.5-6.5 3-3Z"/><path d="M11.5 9.5 4.5 16.5 3 21l4.5-1.5 7-7"/></g>',
            'route' => '<g' . $stroke . '><circle cx="6" cy="18" r="3"/><circle cx="18" cy="6" r="3"/><path d="M9 18h4a4 4 0 0 0 4-4V9"/></g>',
            'truck' => '<g' . $stroke . '><path d="M3 6h10v10H3V6Z"/><path d="M13 9h4l3 3v4h-7V9Z"/><circle cx="7" cy="18" r="1.5"/><circle cx="17" cy="18" r="1.5"/></g>',
            // Captación / embudo comercial
            'funnel' => '<g' . $stroke . '><path d="M3 4h18l-7 8v7l-4 2v-9L3 4Z"/></g>',
            // Inmobiliaria, obra y banca
            'building' => '<g' . $stroke . '><path d="M4 21V4a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v17"/><path d="M15 10h4a1 1 0 0 1 1 1v10"/><path d="M3 21h18"/><path d="M7.5 7h4M7.5 11h4M7.5 15h4"/></g>',
            'bank' => '<g' . $stroke . '><path d="M3 10 12 4l9 6"/><path d="M5.5 10v8M9.5 10v8M14.5 10v8M18.5 10v8"/><path d="M4 18h16M3 21h18"/></g>',
            'hard-hat' => '<g' . $stroke . '><path d="M4 16a8 8 0 0 1 16 0"/><path d="M9 16V6.5A1.5 1.5 0 0 1 10.5 5h3A1.5 1.5 0 0 1 15 6.5V16"/><path d="M3 16h18a1 1 0 0 1 1 1v1a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1v-1a1 1 0 0 1 1-1Z"/></g>',
            'crane' => '<g' . $stroke . '><path d="M7 21V3"/><path d="M3 21h8"/><path d="M4 7h16"/><path d="M7 3l6 4"/><path d="M17 7v4"/><path d="M15 11h4v4h-4v-4Z"/></g>',
            'key' => '<g' . $stroke . '><circle cx="7.5" cy="15.5" r="4"/><path d="M10.4 12.6 20 3"/><path d="M16 7l2.5 2.5M18.5 4.5 21 7"/></g>',
            // Seguros y legal
            'shield' => '<g' . $stroke . '><path d="M12 3l8 3v5.5c0 4.6-3.2 8.4-8 9.5-4.8-1.1-8-4.9-8-9.5V6l8-3Z"/><path d="m8.5 12 2.5 2.5 4.5-4.5"/></g>',
            'scale' => '<g' . $stroke . '><path d="M12 3v18M7 21h10"/><path d="M4 7h16M6.5 7 12 5.5 17.5 7"/><path d="M3 13a3.5 3.5 0 0 0 7 0L6.5 7 3 13Z"/><path d="M14 13a3.5 3.5 0 0 0 7 0L17.5 7 14 13Z"/></g>',
            'signature' => '<g' . $stroke . '><path d="M3 16c2 0 3-1.5 3.5-4S7.5 6 9 6s1.8 1.8 1.5 4.5C10.1 14 8.5 16 11 16c1.8 0 2.8-1.5 4-3"/><path d="M15 13c1.5 2 2.5 3 4 3h2"/><path d="M3 20h18"/></g>',
            // Salud y clínica
            'eye' => '<g' . $stroke . '><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="3"/></g>',
            'glasses' => '<g' . $stroke . '><circle cx="6" cy="14" r="3.5"/><circle cx="18" cy="14" r="3.5"/><path d="M9.5 14c0-1.4 1.1-2 2.5-2s2.5.6 2.5 2"/><path d="M2.5 13 5 7h3M21.5 13 19 7h-3"/></g>',
            'pill' => '<g' . $stroke . '><path d="M10.5 3.5a4.95 4.95 0 0 1 7 7l-7 7a4.95 4.95 0 0 1-7-7l7-7Z"/><path d="M7 7l7 7"/></g>',
            'flask' => '<g' . $stroke . '><path d="M9 3h6M10 3v6.5L4.8 18a2 2 0 0 0 1.7 3h11a2 2 0 0 0 1.7-3L14 9.5V3"/><path d="M7.5 14h9"/></g>',
            'microscope' => '<g' . $stroke . '><path d="M9 4h3v9H9V4Z"/><path d="M12 6a5.5 5.5 0 0 1 1 10.9"/><path d="M7.5 13h6"/><path d="M4 21h16"/><path d="M7 21a6 6 0 0 1 10-4.4"/></g>',
            'droplet' => '<g' . $stroke . '><path d="M12 3s6 5.7 6 10a6 6 0 0 1-12 0c0-4.3 6-10 6-10Z"/><path d="M9 14c0 1.7 1.3 3 3 3"/></g>',
            'paw' => '<g' . $stroke . '><ellipse cx="7" cy="8.5" rx="2" ry="2.5"/><ellipse cx="12" cy="6.5" rx="2" ry="2.5"/><ellipse cx="17" cy="8.5" rx="2" ry="2.5"/><path d="M12 11c2.8 0 5 2.2 5 4.6 0 1.9-1.5 3.4-3.4 3.4-.6 0-1.1-.2-1.6-.4-.5.2-1 .4-1.6.4A3.4 3.4 0 0 1 7 15.6C7 13.2 9.2 11 12 11Z"/></g>',
            'scissors' => '<g' . $stroke . '><circle cx="6" cy="18" r="2.5"/><circle cx="6" cy="6" r="2.5"/><path d="M8.1 7.4 20 19M8.1 16.6 20 5"/></g>',
            // Formación
            'graduation-cap' => '<g' . $stroke . '><path d="M2 8.5 12 4l10 4.5-10 4.5L2 8.5Z"/><path d="M6 10.5V16c0 1.7 2.7 3 6 3s6-1.3 6-3v-5.5"/><path d="M21 9v6"/></g>',
            'waves' => '<g' . $stroke . '><path d="M2 7c2.5 0 2.5 2 5 2s2.5-2 5-2 2.5 2 5 2 2.5-2 5-2"/><path d="M2 13c2.5 0 2.5 2 5 2s2.5-2 5-2 2.5 2 5 2 2.5-2 5-2"/><path d="M2 19c2.5 0 2.5 2 5 2s2.5-2 5-2 2.5 2 5 2 2.5-2 5-2"/></g>',
            // Almacén, logística y comercio
            'package' => '<g' . $stroke . '><path d="M12 3 3 7.5v9L12 21l9-4.5v-9L12 3Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/><path d="M7.5 5.2 16.5 9.8"/></g>',
            'warehouse' => '<g' . $stroke . '><path d="M2 10 12 4l10 6v11H2V10Z"/><path d="M6 21v-7h12v7"/><path d="M6 17h12"/></g>',
            'barcode' => '<g' . $stroke . '><path d="M3 5v14M7 5v14M11 5v14M17 5v14M21 5v14"/><path d="M14 5v14"/></g>',
            'cart' => '<g' . $stroke . '><path d="M2 4h2.5l2.5 11h11"/><path d="M6.2 7H21l-1.8 6H7.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="17.5" cy="19" r="1.5"/></g>',
            'store' => '<g' . $stroke . '><path d="M4 10v10h16V10"/><path d="M3 4h18l1 5a3 3 0 0 1-3 3 3 3 0 0 1-3-2.2A3 3 0 0 1 12 12a3 3 0 0 1-3-2.2A3 3 0 0 1 6 12a3 3 0 0 1-3-3l1-5Z"/><path d="M9.5 20v-5h5v5"/></g>',
            'shopping-bag' => '<g' . $stroke . '><path d="M4 7h16l-1.2 13.1a1 1 0 0 1-1 .9H6.2a1 1 0 0 1-1-.9L4 7Z"/><path d="M8.5 10V6.5a3.5 3.5 0 0 1 7 0V10"/></g>',
            'tag' => '<g' . $stroke . '><path d="M3 11V4a1 1 0 0 1 1-1h7l9.3 9.3a1.5 1.5 0 0 1 0 2.1l-6.9 6.9a1.5 1.5 0 0 1-2.1 0L3 11Z"/><circle cx="7.5" cy="7.5" r="1.5"/></g>',
            // Restauración y hospedaje
            'utensils' => '<g' . $stroke . '><path d="M5.5 3v5.5a3 3 0 0 0 6 0V3"/><path d="M8.5 8.5V21"/><path d="M5.5 3v4M11.5 3v4"/><path d="M18 3c1.3 1.6 2 3.6 2 5.6 0 1.9-.8 3.2-2 3.6V21"/></g>',
            'bed' => '<g' . $stroke . '><path d="M3 6v14"/><path d="M3 11h13a5 5 0 0 1 5 5v4"/><path d="M3 16h18"/><circle cx="7.5" cy="8" r="1.8"/></g>',
            // Finanzas
            'wallet' => '<g' . $stroke . '><path d="M3 7a2 2 0 0 1 2-2h12v3"/><path d="M3 7v11a2 2 0 0 0 2 2h14a1 1 0 0 0 1-1v-9a1 1 0 0 0-1-1H4"/><circle cx="16.5" cy="13.5" r="1.2"/></g>',
            'coins' => '<g' . $stroke . '><circle cx="8.5" cy="8.5" r="5.5"/><path d="M10.6 13.8a5.5 5.5 0 1 0 3.2-9.6"/><path d="M10.5 6.5a2.5 2.5 0 1 0 0 4M6.5 7.5h3.5M6.5 9.5h3.5"/></g>',
            'receipt' => '<g' . $stroke . '><path d="M5 21V3.5l2.5 1.5L10 3.5 12 5l2-1.5L16.5 5 19 3.5V21l-2.5-1.5L14 21l-2-1.5L10 21l-2.5-1.5L5 21Z"/><path d="M8.5 9h7M8.5 13h7"/></g>',
            'calculator' => '<g' . $stroke . '><path d="M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M8 6h8v3H8V6Z"/><path d="M8.5 12.5h.01M12 12.5h.01M15.5 12.5h.01M8.5 16.5h.01M12 16.5h.01M15.5 16.5h.01"/></g>',
            'chart-bar' => '<g' . $stroke . '><path d="M3 3v18h18"/><path d="M7 17v-5M11.5 17V7M16 17v-8M20.5 17v-3"/></g>',
            // Comunicación y presencia digital
            'mail' => '<g' . $stroke . '><path d="M3 6h18a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1Z"/><path d="m2.5 7 9.5 6.5L21.5 7"/></g>',
            'phone' => '<g' . $stroke . '><path d="M4.5 4h4l2 5-2.5 1.5a12 12 0 0 0 5.5 5.5L15 13.5l5 2v4a1.5 1.5 0 0 1-1.5 1.5C10.5 21 3 13.5 3 5.5A1.5 1.5 0 0 1 4.5 4Z"/></g>',
            'message-circle' => '<g' . $stroke . '><path d="M12 3.5c5 0 9 3.4 9 7.6 0 4.2-4 7.6-9 7.6-1 0-2-.14-2.9-.4L4 20.5l1.3-3.6C3.9 15.5 3 13.4 3 11.1c0-4.2 4-7.6 9-7.6Z"/><path d="M8.5 11h7"/></g>',
            'megaphone' => '<g' . $stroke . '><path d="M3 10v4a1 1 0 0 0 1 1h3l9 4.5V5.5L7 10H4a1 1 0 0 0-1 1Z"/><path d="M19 9a3.5 3.5 0 0 1 0 6"/><path d="M7 15v4a1 1 0 0 0 1 1h2a1 1 0 0 0 1-1v-1.8"/></g>',
            'map-pin' => '<g' . $stroke . '><path d="M12 21s7-6.3 7-11a7 7 0 1 0-14 0c0 4.7 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></g>',
            'rss' => '<g' . $stroke . '><path d="M5 11a8 8 0 0 1 8 8"/><path d="M5 5a14 14 0 0 1 14 14"/><circle cx="5.5" cy="18.5" r="1.5"/></g>',
            'bell' => '<g' . $stroke . '><path d="M6 16V10.5a6 6 0 0 1 12 0V16l2 2.5H4L6 16Z"/><path d="M10 19a2 2 0 0 0 4 0"/></g>',
            // Energía, sistemas y producción técnica
            'bolt' => '<g' . $stroke . '><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/></g>',
            'server' => '<g' . $stroke . '><path d="M4 4h16a1 1 0 0 1 1 1v4a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z"/><path d="M4 14h16a1 1 0 0 1 1 1v4a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-4a1 1 0 0 1 1-1Z"/><path d="M7 7h.01M7 17h.01"/></g>',
            'monitor' => '<g' . $stroke . '><path d="M3 5h18a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z"/><path d="M12 16v4M8 20h8"/></g>',
            'printer' => '<g' . $stroke . '><path d="M7 9V3h10v6"/><path d="M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><path d="M7 14h10v7H7v-7Z"/></g>',
            'plug' => '<g' . $stroke . '><path d="M9 3v5M15 3v5"/><path d="M6 8h12v3a6 6 0 0 1-12 0V8Z"/><path d="M12 17v4"/></g>',
            'qr' => '<g' . $stroke . '><path d="M3 3h6v6H3V3ZM15 3h6v6h-6V3ZM3 15h6v6H3v-6Z"/><path d="M15 15h2v2h-2v-2ZM19 15h2v2h-2v-2ZM15 19h2v2h-2v-2ZM19 19h2v2h-2v-2Z"/></g>',
            'database' => '<g' . $stroke . '><ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></g>',
            'sitemap' => '<g' . $stroke . '><path d="M9 3h6v4H9V3ZM3 17h6v4H3v-4ZM15 17h6v4h-6v-4Z"/><path d="M12 7v4M6 17v-4h12v4"/></g>',
            'flag' => '<g' . $stroke . '><path d="M5 21V4"/><path d="M5 4.5h12l-2.2 3.5L17 11.5H5V4.5Z"/></g>',
            'layout' => '<g' . $stroke . '><path d="M3 4h18a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z"/><path d="M2 9h20"/><path d="M9 9v11"/></g>',
            'refresh' => '<g' . $stroke . '><path d="M3 12a9 9 0 0 1 15.3-6.4L21 8"/><path d="M21 4v4h-4"/><path d="M21 12a9 9 0 0 1-15.3 6.4L3 16"/><path d="M3 20v-4h4"/></g>',
            'sliders' => '<g' . $stroke . '><path d="M4 7h5M13 7h7M4 12h11M19 12h1M4 17h3M11 17h9"/><circle cx="11" cy="7" r="2"/><circle cx="17" cy="12" r="2"/><circle cx="9" cy="17" r="2"/></g>',
            // Personas, tiempo y archivo
            'users' => '<g' . $stroke . '><circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a6 6 0 0 1 12 0v1"/><path d="M16 5.2a3.5 3.5 0 0 1 0 6.6"/><path d="M17 14.3A6 6 0 0 1 21 20v1"/></g>',
            'id-card' => '<g' . $stroke . '><path d="M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z"/><circle cx="8.5" cy="10.5" r="2.5"/><path d="M4.5 16.5a4 4 0 0 1 8 0"/><path d="M15 9.5h4M15 13h4"/></g>',
            'clock' => '<g' . $stroke . '><circle cx="12" cy="12" r="9"/><path d="M12 6.5V12l4 2.5"/></g>',
            'timer' => '<g' . $stroke . '><path d="M9.5 2.5h5"/><path d="M12 2.5v3"/><circle cx="12" cy="13.5" r="8"/><path d="M12 9.5v4h3"/><path d="M18.5 7.5 20 6"/></g>',
            'archive' => '<g' . $stroke . '><path d="M3 4h18v4H3V4Z"/><path d="M5 8v12h14V8"/><path d="M9.5 12h5"/></g>',
            // Analítica y objetivo
            'search' => '<g' . $stroke . '><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.2 15.2 5.3 5.3"/></g>',
            'sparkles' => '<g' . $stroke . '><path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8L12 3Z"/><path d="M18 15l.9 2.1 2.1.9-2.1.9L18 21l-.9-2.1-2.1-.9 2.1-.9L18 15Z"/></g>',
            'target' => '<g' . $stroke . '><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></g>',
        ];
    }

    /**
     * Resuelve una clave lógica (id de vista o clave de grupo del rail) al
     * glifo Line MD que dibuja. Dos entradas:
     *
     * 1. Alias semántico: self::VIEW_ICONS (p.ej. 'clientes' -> 'account').
     * 2. Clave directa: si $viewId coincide con una clave del catálogo de
     *    glifos (self::paths()), se usa tal cual. CRMUI-020h se apoya en esta
     *    segunda vía para asignar un glifo del catálogo por su propio nombre
     *    -p.ej. 'briefcase', 'folder'- cuando ClickupSidebarCatalog reparte
     *    icono de área: mismo catálogo, sin declarar un alias por cada glifo.
     *
     * @return string|null la CLAVE de glifo (no el SVG); null si no resuelve.
     */
    public static function glyphKeyFor(string $viewId): ?string
    {
        $key = strtolower(trim($viewId));
        if ($key === '') {
            return null;
        }
        if (isset(self::VIEW_ICONS[$key])) {
            return self::VIEW_ICONS[$key];
        }

        return isset(self::paths()[$key]) ? $key : null;
    }

    /**
     * Catálogo completo de glifos Line MD disponibles, en el orden de
     * declaración de self::paths(). ClickupSidebarCatalog lo usa como reserva
     * determinista para reasignar el icono de un área del rail cuando
     * colisiona con otra o no resuelve (CRMUI-020h): misma fuente que ya
     * dibuja cada glifo, ninguna lista duplicada.
     *
     * @return list<string>
     */
    public static function glyphKeys(): array
    {
        return array_keys(self::paths());
    }

    public static function forView(string $viewId, string $classes = 'w-5 h-5'): ?string
    {
        $icon = self::glyphKeyFor($viewId);
        if ($icon === null) {
            return null;
        }

        $paths = self::paths();
        $body = $paths[$icon];
        [$duration, $stagger] = self::timingForStrokeCount(self::countStrokeSegments($body));

        return '<svg class="clickup-line-md-icon ' . $classes . '" aria-hidden="true" viewBox="0 0 24 24"'
            . ' style="--clickup-line-md-duration:' . self::formatMilliseconds($duration)
            . ';--clickup-line-md-stagger:' . self::formatMilliseconds($stagger) . '">'
            . self::prepareStrokeSequence($body)
            . '</svg>';
    }

    private static function countStrokeSegments(string $body): int
    {
        preg_match_all(
            '/<(path|circle|ellipse|line|polyline|polygon|rect)([^>]*)\/>/',
            $body,
            $matches,
            PREG_SET_ORDER
        );

        $count = 0;
        foreach ($matches as $match) {
            if (!str_contains((string) ($match[2] ?? ''), 'data-line-md-fill=')) {
                $count++;
            }
        }

        return max(1, $count);
    }

    /** @return array{0: float, 1: float} */
    private static function timingForStrokeCount(int $strokeCount): array
    {
        $strokeCount = max(1, $strokeCount);
        $staggerRatio = self::PILOT_STAGGER_MS / self::PILOT_STROKE_DURATION_MS;
        $duration = self::TOTAL_DRAW_DURATION_MS / (1 + (($strokeCount - 1) * $staggerRatio));
        $stagger = $strokeCount > 1
            ? (self::TOTAL_DRAW_DURATION_MS - $duration) / ($strokeCount - 1)
            : 0.0;

        return [$duration, $stagger];
    }

    private static function formatMilliseconds(float $milliseconds): string
    {
        $formatted = rtrim(rtrim(number_format($milliseconds, 3, '.', ''), '0'), '.');
        return $formatted . 'ms';
    }

    private static function prepareStrokeSequence(string $body): string
    {
        $order = 0;
        return (string) preg_replace_callback(
            '/<(path|circle|ellipse|line|polyline|polygon|rect)([^>]*)\/>/',
            static function (array $match) use (&$order): string {
                $attributes = (string) ($match[2] ?? '');
                if (str_contains($attributes, 'data-line-md-fill=')) {
                    return (string) $match[0];
                }

                $currentOrder = $order++;
                return '<' . $match[1]
                    . ' class="clickup-line-md-stroke" pathLength="1"'
                    . ' style="--clickup-line-md-order:' . $currentOrder . '"'
                    . $attributes
                    . '/>';
            },
            $body
        );
    }
}
