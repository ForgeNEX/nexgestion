<?php
/**
 * CORECONS · crm_gestion_obras — MOSAICOS POR OBJETIVO.
 *
 * El menú del CRM mostraba 27 entradas planas del módulo. Ahora muestra un
 * puñado de MOSAICOS por objetivo («Presupuestos», «Seguimiento comercial»…) y
 * cada mosaico abre una rejilla de tarjetas con las pantallas de ese objetivo.
 *
 * Este fichero es la ÚNICA fuente de la verdad de esa agrupación: lo usan tanto
 * las vistas de mosaico (`views/hub_*.php`) como el enlace «← Volver a …» de las
 * pantallas agrupadas, así que menú y breadcrumb no se pueden desincronizar.
 *
 * NO cambia nada del enrutado: las pantallas conservan su id, su fichero, sus
 * acciones y sus permisos; solo dejan de aparecer sueltas en el menú lateral
 * (`"menu": false` en el manifest, igual que las 10 vistas de detalle que el
 * módulo ya tenía así).
 */

require_once __DIR__ . '/ui.php';

if (!function_exists('go_hubs')) {
    /**
     * Definición de los mosaicos.
     *
     * Cada tarjeta: view (id de la vista destino), icon (lucide), title, desc y
     * color (token de go_color_classes). El `stat` lo calcula en caliente
     * go_hub_stats() y se inyecta al pintar.
     *
     * @return array<string, array{title:string, icon:string, subtitle:string, tiles:array<int,array<string,string>>}>
     */
    function go_hubs(): array {
        return [
            'obras_hub_comercial' => [
                'title'    => 'Seguimiento comercial',
                'icon'     => 'target',
                'subtitle' => 'Del primer contacto a la reserva firmada: pipeline, preventas y el historial completo de cada cliente.',
                'tiles'    => [
                    ['view' => 'obras_pipeline',  'icon' => 'kanban',        'color' => 'indigo',  'title' => 'Seguimientos',        'desc' => 'Pipeline de oportunidades por etapas, con scoring de leads y tareas de seguimiento.'],
                    ['view' => 'obras_preventas', 'icon' => 'file-signature', 'color' => 'amber',  'title' => 'Preventas y reservas', 'desc' => 'Reservas con señal, condiciones y contrato preliminar antes de presupuestar.'],
                    ['view' => 'obras_clientes',  'icon' => 'users',         'color' => 'emerald', 'title' => 'Clientes 360°',        'desc' => 'Cartera de clientes con su historial de obras, presupuestos, facturas e incidencias.'],
                ],
            ],
            'obras_hub_presupuestos' => [
                'title'    => 'Presupuestos',
                'icon'     => 'calculator',
                'subtitle' => 'El motor de precios del CRM: presupuestos con precios reales consolidados, y las fuentes de las que beben.',
                'tiles'    => [
                    ['view' => 'obras_presupuestos',  'icon' => 'file-spreadsheet', 'color' => 'indigo',  'title' => 'Presupuestos IA',   'desc' => 'Presupuestos por capítulos y partidas, con el precio de cada partida trazado a su fuente real.'],
                    ['view' => 'obras_banco_precios', 'icon' => 'database',         'color' => 'blue',    'title' => 'Banco de precios',  'desc' => 'Precios de referencia propios e importados (BC3, FIEBDC, PREOC) para las partidas sin tarifa.'],
                    ['view' => 'obras_catalogo',      'icon' => 'book-open',        'color' => 'emerald', 'title' => 'Catálogo de precios', 'desc' => 'Tu catálogo de partidas tipo con precio cerrado: la segunda fuente del motor tras las tarifas.'],
                    ['view' => 'obras_plantillas',    'icon' => 'layout-template',  'color' => 'purple',  'title' => 'Plantillas',        'desc' => 'Plantillas por tipo de obra para arrancar un presupuesto completo en un clic.'],
                ],
            ],
            'obras_hub_finanzas' => [
                'title'    => 'Control financiero',
                'icon'     => 'landmark',
                'subtitle' => 'Del coste real de cada obra al cobro: desviaciones, certificaciones, facturación y tesorería.',
                'tiles'    => [
                    ['view' => 'obras_finanzas',        'icon' => 'trending-up',  'color' => 'indigo',  'title' => 'Desviaciones',    'desc' => 'Coste real acumulado contra el presupuesto contratado, obra a obra, con alertas por umbral.'],
                    ['view' => 'obras_certificaciones', 'icon' => 'clipboard-check', 'color' => 'blue', 'title' => 'Certificaciones', 'desc' => 'Certificación por hitos y porcentaje de avance, paso previo a la factura parcial.'],
                    ['view' => 'obras_facturas',        'icon' => 'receipt',      'color' => 'emerald', 'title' => 'Facturación',     'desc' => 'Facturas emitidas al cliente, rectificativas y control de vencimientos.'],
                    ['view' => 'obras_tesoreria',       'icon' => 'wallet',       'color' => 'amber',   'title' => 'Tesorería',       'desc' => 'Previsión de cobros y pagos, avales y fianzas con sus vencimientos.'],
                ],
            ],
            'obras_hub_rrhh' => [
                'title'    => 'RRHH y partes',
                'icon'     => 'hard-hat',
                'subtitle' => 'El equipo a pie de obra: horas imputadas, coste/hora real, ausencias y prevención.',
                'tiles'    => [
                    ['view' => 'obras_trabajadores', 'icon' => 'users-round',   'color' => 'indigo',  'title' => 'Trabajadores',   'desc' => 'Plantilla con categoría, coste/hora, jefes de obra y ficha individual.'],
                    ['view' => 'obras_fichajes',     'icon' => 'clock',         'color' => 'blue',    'title' => 'Fichajes de horas', 'desc' => 'Horas por trabajador y obra; cada fichaje imputa coste al libro mayor de la obra.'],
                    ['view' => 'obras_partes',       'icon' => 'clipboard-list', 'color' => 'emerald', 'title' => 'Partes diarios', 'desc' => 'Parte de trabajo diario con tareas y materiales, pendiente de validar por el jefe de obra.'],
                    ['view' => 'obras_costes_mo',    'icon' => 'coins',         'color' => 'amber',   'title' => 'Coste/hora real', 'desc' => 'Coste real por categoría recalculado desde los fichajes, que alimenta el motor de precios.'],
                    ['view' => 'obras_ausencias',    'icon' => 'calendar-off',  'color' => 'purple',  'title' => 'Ausencias',      'desc' => 'Vacaciones, bajas y permisos del equipo en calendario.'],
                    ['view' => 'obras_prl',          'icon' => 'shield-check',  'color' => 'red',     'title' => 'EPIs y PRL',     'desc' => 'Entrega de EPIs y formación en prevención, con aviso de caducidades.'],
                ],
            ],
            'obras_hub_compras' => [
                'title'    => 'Compras y proveedores',
                'icon'     => 'truck',
                'subtitle' => 'A quién compras y a qué precio: tarifas comparadas, pedidos de obra y facturas de proveedor.',
                'tiles'    => [
                    ['view' => 'obras_proveedores',        'icon' => 'building-2', 'color' => 'indigo',  'title' => 'Proveedores',        'desc' => 'Ficha de cada proveedor con puntualidad, calidad y su histórico de pedidos.'],
                    ['view' => 'obras_tarifas',            'icon' => 'tags',       'color' => 'blue',    'title' => 'Tarifas de materiales', 'desc' => 'Precio por material y proveedor con histórico: la primera fuente del motor de precios.'],
                    ['view' => 'obras_comparador',         'icon' => 'scale',      'color' => 'emerald', 'title' => 'Comparador de precios', 'desc' => 'Mismo material, todos los proveedores: elige el preferido para tus presupuestos.'],
                    ['view' => 'obras_pedidos',            'icon' => 'package',    'color' => 'amber',   'title' => 'Pedidos de compra',  'desc' => 'Pedidos por obra; al recibirlos imputan el coste de materiales automáticamente.'],
                    ['view' => 'obras_facturas_proveedor', 'icon' => 'file-input', 'color' => 'purple',  'title' => 'Facturas de proveedor', 'desc' => 'Facturas recibidas, conciliadas con su pedido e imputadas a la obra.'],
                ],
            ],
            'obras_hub_postventa' => [
                'title'    => 'Postventa y garantías',
                'icon'     => 'life-buoy',
                'subtitle' => 'Después de entregar: incidencias del cliente y coberturas legales de la LOE.',
                'tiles'    => [
                    ['view' => 'obras_postventa', 'icon' => 'wrench',       'color' => 'indigo',  'title' => 'Incidencias de postventa', 'desc' => 'Avisos del cliente tras la entrega, con responsable, acciones y plazo de resolución.'],
                    ['view' => 'obras_garantias', 'icon' => 'shield-check', 'color' => 'emerald', 'title' => 'Garantías',                'desc' => 'Garantías LOE por obra: acabados (1 año), instalaciones (3) y estructura (10).'],
                ],
            ],
        ];
    }
}

if (!function_exists('go_secciones')) {
    /**
     * Portada del módulo (vista obras_inicio): UN MOSAICO POR SECCIÓN.
     *
     * Son las 9 entradas `"menu": true` del manifest. Existe porque el carril
     * lateral del core solo lleva a una vista del módulo: desde aquí se llega a
     * todas las secciones sin depender del sidebar.
     *
     * @return array<int, array<string,string>>
     */
    function go_secciones(): array {
        return [
            ['view' => 'obras_hub_comercial',    'icon' => 'target',     'color' => 'indigo',  'title' => 'Seguimiento comercial', 'desc' => 'Pipeline de oportunidades, preventas y reservas, y el historial 360° de cada cliente.'],
            ['view' => 'obras_hub_presupuestos', 'icon' => 'calculator', 'color' => 'blue',    'title' => 'Presupuestos',          'desc' => 'Presupuestos IA con precios reales, banco de precios, catálogo y plantillas.'],
            ['view' => 'obras_proyectos',        'icon' => 'hard-hat',   'color' => 'amber',   'title' => 'Obras y proyectos',     'desc' => 'Ejecución de obra: cronograma, tareas, subcontratas, incidencias y costes.'],
            ['view' => 'obras_hub_finanzas',     'icon' => 'landmark',   'color' => 'emerald', 'title' => 'Control financiero',    'desc' => 'Desviaciones de coste, certificaciones, facturación y tesorería.'],
            ['view' => 'obras_hub_rrhh',         'icon' => 'users-round', 'color' => 'orange', 'title' => 'RRHH y partes',         'desc' => 'Trabajadores, fichajes, partes diarios, coste/hora real, ausencias y PRL.'],
            ['view' => 'obras_hub_compras',      'icon' => 'truck',      'color' => 'teal',    'title' => 'Compras y proveedores', 'desc' => 'Proveedores, tarifas, comparador de precios, pedidos y facturas de proveedor.'],
            ['view' => 'obras_hub_postventa',    'icon' => 'life-buoy',  'color' => 'red',     'title' => 'Postventa y garantías', 'desc' => 'Incidencias del cliente tras la entrega y garantías LOE por obra.'],
            ['view' => 'obras_ia_paneles',       'icon' => 'sparkles',   'color' => 'purple',  'title' => 'IA y Analítica',        'desc' => 'Paneles de analítica y asistentes de IA sobre los datos de tus obras.'],
            ['view' => 'obras_config',           'icon' => 'settings',   'color' => 'slate',   'title' => 'Configuración',         'desc' => 'Datos de empresa, parámetros del motor de precios y marca en documentos.'],
        ];
    }
}

if (!function_exists('go_hub_de_vista')) {
    /**
     * Mosaico al que pertenece una pantalla, o null si es de las que siguen
     * colgando directamente del menú (obras, IA, configuración y los detalles).
     *
     * @return array{id:string, title:string}|null
     */
    function go_hub_de_vista(string $viewId): ?array {
        static $indice = null;
        if ($indice === null) {
            $indice = [];
            foreach (go_hubs() as $hubId => $hub) {
                foreach ($hub['tiles'] as $t) {
                    $indice[$t['view']] = ['id' => $hubId, 'title' => $hub['title']];
                }
            }
        }
        return $indice[$viewId] ?? null;
    }
}

if (!function_exists('go_hub_back')) {
    /**
     * [$url, $etiqueta] para el breadcrumb «← Volver a …» de una pantalla
     * agrupada. Devuelve [null, ''] si la pantalla no está en ningún mosaico,
     * de modo que `go_page_header(..., $u, $l)` se comporta como antes.
     *
     * @return array{0:?string, 1:string}
     */
    function go_hub_back(string $viewId): array {
        // Navegación sin mosaicos (21-sep): todas las pantallas están fijas en
        // el sidebar, así que ya no se pinta el breadcrumb hacia un mosaico.
        return [null, ''];
    }
}

if (!function_exists('go_puede_ver')) {
    /**
     * ¿Puede el grupo del usuario ver esta pantalla? Se usa para ocultar las
     * tarjetas del mosaico que el usuario no podría abrir. Fuera del core
     * (harness de preview) no hay sistema de permisos: se ve todo. Nunca lanza:
     * un fallo del comprobador no puede dejar un mosaico vacío.
     */
    function go_puede_ver(string $viewId, string $permiso = 'ver'): bool {
        if (!class_exists('\\App\\Modulos\\GestorModulos')) return true;
        try {
            $user    = function_exists('go_current_user') ? go_current_user() : null;
            $groupId = isset($user['group_id']) ? (int) $user['group_id'] : null;
            $pdo     = $GLOBALS['pdo'] ?? null;
            $gestor  = method_exists(\App\Modulos\GestorModulos::class, 'compartido')
                ? \App\Modulos\GestorModulos::compartido($pdo, realpath(__DIR__ . '/../../../') ?: null)
                : new \App\Modulos\GestorModulos($pdo, realpath(__DIR__ . '/../../../') ?: null);
            return (bool) $gestor->tienePermiso('crm_gestion_obras', $viewId . '.' . $permiso, $groupId);
        } catch (Throwable $e) {
            return true;
        }
    }
}

if (!function_exists('go_hub_stats')) {
    /**
     * Dato vivo de cada tarjeta (una línea corta, ya formateada). Todo va en un
     * try/catch por tarjeta: si una tabla falta o una consulta falla, la tarjeta
     * se pinta igual, solo que sin su cifra.
     *
     * @return array<string, string> viewId => texto
     */
    function go_hub_stats(string $hubId): array {
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return [];

        /** Ejecuta una consulta de una sola celda y la devuelve como entero. */
        $n = static function (string $sql) use ($pdo): ?int {
            try { return (int) $pdo->query($sql)->fetchColumn(); } catch (Throwable $e) { return null; }
        };
        /** Compone «12 abiertas · 3 vencidas» saltándose las cifras que no se pudieron leer. */
        $linea = static function (array $partes): string {
            $out = [];
            foreach ($partes as $texto => $valor) {
                if ($valor === null) continue;
                $out[] = str_replace('%d', (string) $valor, $texto);
            }
            return implode(' · ', $out);
        };
        $hoy = date('Y-m-d');

        switch ($hubId) {
            case 'obras_inicio':
                return [
                    'obras_hub_comercial'    => $linea(['%d oportunidad(es) abierta(s)' => $n("SELECT COUNT(*) FROM go_oportunidades WHERE estado = 'abierta'")]),
                    'obras_hub_presupuestos' => $linea(['%d presupuesto(s) enviado(s)' => $n("SELECT COUNT(*) FROM go_presupuestos WHERE estado = 'enviado'")]),
                    'obras_proyectos'        => $linea(['%d obra(s) en ejecución' => $n("SELECT COUNT(*) FROM go_obras WHERE estado = 'ejecucion'")]),
                    'obras_hub_finanzas'     => $linea(['%d factura(s) sin cobrar' => $n("SELECT COUNT(*) FROM go_facturas WHERE estado IN ('emitida','vencida')")]),
                    'obras_hub_rrhh'         => $linea(['%d trabajador(es) en activo' => $n("SELECT COUNT(*) FROM go_trabajadores WHERE estado = 'activo'")]),
                    'obras_hub_compras'      => $linea(['%d proveedor(es) activo(s)' => $n("SELECT COUNT(*) FROM go_proveedores WHERE estado = 'activo'")]),
                    'obras_hub_postventa'    => $linea(['%d incidencia(s) abierta(s)' => $n("SELECT COUNT(*) FROM go_incidencias WHERE ambito = 'postventa' AND estado IN ('abierta','en_curso')")]),
                ];

            case 'obras_hub_comercial':
                return [
                    'obras_pipeline'  => $linea([
                        '%d oportunidad(es) abierta(s)' => $n("SELECT COUNT(*) FROM go_oportunidades WHERE estado = 'abierta'"),
                        '%d lead(s) sin contactar'      => $n("SELECT COUNT(*) FROM go_leads WHERE estado = 'nuevo'"),
                    ]),
                    'obras_preventas' => $linea([
                        '%d confirmada(s)' => $n("SELECT COUNT(*) FROM go_preventas WHERE estado = 'confirmada'"),
                        '%d pendiente(s)'  => $n("SELECT COUNT(*) FROM go_preventas WHERE estado = 'pendiente'"),
                    ]),
                    'obras_clientes'  => $linea([
                        '%d cliente(s) en cartera' => $n('SELECT COUNT(*) FROM clients'),
                    ]),
                ];

            case 'obras_hub_presupuestos':
                return [
                    'obras_presupuestos'  => $linea([
                        '%d en borrador' => $n("SELECT COUNT(*) FROM go_presupuestos WHERE estado = 'borrador'"),
                        '%d enviado(s)'  => $n("SELECT COUNT(*) FROM go_presupuestos WHERE estado = 'enviado'"),
                        '%d aceptado(s)' => $n("SELECT COUNT(*) FROM go_presupuestos WHERE estado = 'aceptado'"),
                    ]),
                    'obras_banco_precios' => $linea(['%d precio(s) de referencia' => $n('SELECT COUNT(*) FROM go_precios')]),
                    'obras_catalogo'      => $linea(['%d partida(s) en catálogo' => $n('SELECT COUNT(*) FROM go_catalogo')]),
                    'obras_plantillas'    => $linea(['%d plantilla(s)' => $n('SELECT COUNT(*) FROM go_plantillas')]),
                ];

            case 'obras_hub_finanzas':
                return [
                    'obras_finanzas'        => $linea(['%d obra(s) en ejecución' => $n("SELECT COUNT(*) FROM go_obras WHERE estado = 'ejecucion'")]),
                    'obras_certificaciones' => $linea([
                        '%d emitida(s)'   => $n("SELECT COUNT(*) FROM go_certificaciones WHERE estado = 'emitida'"),
                        '%d facturada(s)' => $n("SELECT COUNT(*) FROM go_certificaciones WHERE estado = 'facturada'"),
                    ]),
                    'obras_facturas'        => $linea([
                        '%d sin cobrar' => $n("SELECT COUNT(*) FROM go_facturas WHERE estado IN ('emitida','vencida')"),
                        '%d vencida(s)' => $n("SELECT COUNT(*) FROM go_facturas WHERE estado = 'vencida'"),
                    ]),
                    'obras_tesoreria'       => $linea([
                        '%d movimiento(s) previsto(s)' => $n("SELECT COUNT(*) FROM go_tesoreria WHERE estado = 'previsto'"),
                        '%d aval(es) activo(s)'        => $n("SELECT COUNT(*) FROM go_avales WHERE estado = 'activo'"),
                    ]),
                ];

            case 'obras_hub_rrhh':
                return [
                    'obras_trabajadores' => $linea(['%d en activo' => $n("SELECT COUNT(*) FROM go_trabajadores WHERE estado = 'activo'")]),
                    'obras_fichajes'     => $linea(['%d fichaje(s) registrado(s)' => $n('SELECT COUNT(*) FROM go_fichajes')]),
                    'obras_partes'       => $linea([
                        '%d parte(s) por validar' => $n("SELECT COUNT(*) FROM go_partes WHERE estado = 'pendiente'"),
                    ]),
                    'obras_costes_mo'    => $linea(['%d categoría(s) de convenio' => $n('SELECT COUNT(*) FROM go_categorias')]),
                    'obras_ausencias'    => $linea(['%d ausencia(s) en curso' => $n("SELECT COUNT(*) FROM go_ausencias WHERE fecha_inicio <= '$hoy' AND fecha_fin >= '$hoy'")]),
                    'obras_prl'          => $linea([
                        '%d formación(es) vigente(s)' => $n("SELECT COUNT(*) FROM go_prl WHERE estado = 'vigente'"),
                        '%d caducada(s)'              => $n("SELECT COUNT(*) FROM go_prl WHERE estado = 'caducada'"),
                    ]),
                ];

            case 'obras_hub_compras':
                return [
                    'obras_proveedores'        => $linea(['%d proveedor(es) activo(s)' => $n("SELECT COUNT(*) FROM go_proveedores WHERE estado = 'activo'")]),
                    'obras_tarifas'            => $linea(['%d tarifa(s) vigente(s)' => $n('SELECT COUNT(*) FROM go_tarifas')]),
                    'obras_comparador'         => $linea(['%d material(es) en catálogo' => $n('SELECT COUNT(*) FROM go_materiales')]),
                    'obras_pedidos'            => $linea([
                        '%d en borrador' => $n("SELECT COUNT(*) FROM go_pedidos WHERE estado = 'borrador'"),
                        '%d enviado(s)'  => $n("SELECT COUNT(*) FROM go_pedidos WHERE estado = 'enviado'"),
                    ]),
                    'obras_facturas_proveedor' => $linea(['%d factura(s) de proveedor' => $n('SELECT COUNT(*) FROM go_facturas WHERE proveedor_id IS NOT NULL')]),
                ];

            case 'obras_hub_postventa':
                return [
                    'obras_postventa' => $linea([
                        '%d incidencia(s) abierta(s)' => $n("SELECT COUNT(*) FROM go_incidencias WHERE ambito = 'postventa' AND estado IN ('abierta','en_curso')"),
                    ]),
                    'obras_garantias' => $linea([
                        '%d garantía(s) activa(s)' => $n("SELECT COUNT(*) FROM go_garantias WHERE estado = 'activa'"),
                    ]),
                ];
        }
        return [];
    }
}

if (!function_exists('go_hub_render')) {
    /**
     * Pinta un mosaico completo: cabecera del módulo + rejilla de tarjetas.
     * Las tarjetas llevan el patrón de navegación obligatorio del ecosistema
     * (href navegable + hx-get sobre #main-content + hx-push-url); con solo
     * href, el hx-boost del shell del core saca al usuario al Dashboard.
     */
    function go_hub_render(string $hubId): string {
        $hubs = go_hubs();
        $hubs['obras_inicio'] = [
            'title'    => 'CORECONS Construcción',
            'icon'     => 'hard-hat',
            'subtitle' => 'Todas las secciones del CRM de obra: elige un mosaico para entrar.',
            'tiles'    => go_secciones(),
        ];
        if (!isset($hubs[$hubId])) return '';
        $hub   = $hubs[$hubId];
        $stats = go_hub_stats($hubId);

        $h  = go_page_header($hub['icon'], $hub['title'], $hub['subtitle']);
        $h .= '<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3.5">';

        $visibles = 0;
        foreach ($hub['tiles'] as $t) {
            if (!go_puede_ver($t['view'])) continue;
            $visibles++;
            $color = go_color_classes($t['color'] ?? 'indigo');
            $url   = 'router.php?view=' . $t['view'];
            $stat  = (string) ($stats[$t['view']] ?? '');
            $h .= '<a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'
                . ' class="group bg-surface rounded-xl border border-slate-200 p-4 flex flex-col gap-2 hover:border-indigo-300 hover:shadow-xs transition-all">'
                . '<div class="flex items-start justify-between gap-2">'
                . '<span class="w-9 h-9 rounded-lg border ' . $color['badge'] . ' flex items-center justify-center shrink-0">'
                . '<i data-lucide="' . s($t['icon']) . '" style="width:18px;height:18px"></i></span>'
                . '<i data-lucide="arrow-right" class="w-4 h-4 text-slate-300 group-hover:text-indigo-500 shrink-0"></i>'
                . '</div>'
                . '<p class="text-[13.5px] font-bold text-primary leading-tight">' . s($t['title']) . '</p>'
                . '<p class="text-[11.5px] text-secondary leading-snug">' . s($t['desc']) . '</p>'
                . ($stat !== ''
                    ? '<p class="text-[11px] font-semibold ' . $color['text'] . ' mt-auto pt-1">' . s($stat) . '</p>'
                    : '')
                . '</a>';
        }

        if ($visibles === 0) {
            $h .= '<div class="sm:col-span-2 xl:col-span-3 bg-surface rounded-xl border border-dashed border-slate-300 p-8 text-center">'
                . '<i data-lucide="lock" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>'
                . '<p class="text-[12.5px] text-secondary">Tu grupo no tiene acceso a ninguna pantalla de este apartado.</p>'
                . '</div>';
        }

        return $h . '</div>';
    }
}
