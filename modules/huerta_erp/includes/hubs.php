<?php
/**
 * Grupo Huerta · huerta_erp — AGRUPACIÓN DE PANTALLAS DE REFORMAS Y ADMINISTRACIÓN.
 *
 * Única fuente de la verdad de cómo se agrupan las pantallas hue_* según el
 * organigrama del cliente (Reformas · Materiales-Compras · Administración ·
 * Cobros). La usa el enlace de sidebar del módulo (mounts/sidebar_link.php).
 * Ya NO existen vistas de mosaico (hub_*) ni portada propia: cada pantalla
 * cuelga directamente del menú, así que el breadcrumb «Volver a…» está apagado
 * (hue_hub_back devuelve null). Facturación y fichador son los DEL CORE.
 */

require_once __DIR__ . '/ui.php';

if (!function_exists('hue_hubs')) {
    /**
     * Grupos de pantallas por área del organigrama.
     * Cada tarjeta: view (id de la vista), icon (lucide), title, desc y color.
     *
     * @return array<string, array{title:string, icon:string, subtitle:string, tiles:array<int,array<string,string>>}>
     */
    function hue_hubs(): array {
        return [
            'reformas' => [
                'title'    => 'Reformas',
                'icon'     => 'hard-hat',
                'subtitle' => 'Clientes de reforma, presupuestos con precios reales y ejecución de obra.',
                'tiles'    => [
                    ['view' => 'hue_clientes',      'icon' => 'users',            'color' => 'emerald', 'title' => 'Clientes',                'desc' => 'Ficha de cada cliente con sus obras, presupuestos y cobros.'],
                    ['view' => 'hue_presupuestos',  'icon' => 'calculator',       'color' => 'indigo',  'title' => 'Presupuestos de reforma', 'desc' => 'Presupuestos por capítulos y partidas con el precio trazado a su fuente.'],
                    ['view' => 'hue_proyectos',     'icon' => 'hard-hat',         'color' => 'amber',   'title' => 'Obras',                   'desc' => 'Cronograma, tareas, subcontratas, incidencias y costes de cada obra.'],
                    ['view' => 'hue_banco_precios', 'icon' => 'database',         'color' => 'blue',    'title' => 'Banco de precios',        'desc' => 'Precios de referencia propios e importados (BC3, FIEBDC).'],
                    ['view' => 'hue_catalogo',      'icon' => 'book-open',        'color' => 'emerald', 'title' => 'Catálogo de partidas',    'desc' => 'Partidas tipo con precio cerrado para presupuestar rápido.'],
                    ['view' => 'hue_plantillas',    'icon' => 'layout-template',  'color' => 'purple',  'title' => 'Plantillas de presupuesto', 'desc' => 'Plantillas por tipo de obra (baño, cocina, reforma integral…).'],
                ],
            ],
            'compras' => [
                'title'    => 'Materiales · Compras',
                'icon'     => 'package',
                'subtitle' => 'Proveedores, tarifas de materiales, compras por obra y facturas recibidas.',
                'tiles'    => [
                    ['view' => 'hue_proveedores',        'icon' => 'building-2', 'color' => 'indigo',  'title' => 'Proveedores',             'desc' => 'Ficha de cada proveedor con puntualidad, calidad y compras.'],
                    ['view' => 'hue_tarifas',            'icon' => 'tags',       'color' => 'blue',    'title' => 'Materiales · Tarifas',    'desc' => 'Precio por material y proveedor con su histórico.'],
                    ['view' => 'hue_comparador',         'icon' => 'scale',      'color' => 'emerald', 'title' => 'Materiales · Comparador', 'desc' => 'Mismo material, todos los proveedores: elige el preferido.'],
                    ['view' => 'hue_pedidos',            'icon' => 'package',    'color' => 'amber',   'title' => 'Materiales · Compras',    'desc' => 'Pedidos por obra; al recibirlos imputan el coste de materiales.'],
                    ['view' => 'hue_facturas_proveedor', 'icon' => 'file-input', 'color' => 'purple',  'title' => 'Facturas de proveedor',   'desc' => 'Facturas recibidas, conciliadas con su pedido e imputadas a la obra.'],
                ],
            ],
            'administracion' => [
                'title'    => 'Administración',
                'icon'     => 'users-round',
                'subtitle' => 'Equipo de obra: partes, coste/hora real, ausencias y prevención. Las horas de presencia salen del fichador del core.',
                'tiles'    => [
                    ['view' => 'hue_trabajadores', 'icon' => 'users-round',    'color' => 'indigo',  'title' => 'Trabajadores', 'desc' => 'Plantilla de reformas con categoría, coste/hora y enlace al fichador del core.'],
                    ['view' => 'hue_partes',       'icon' => 'clipboard-list', 'color' => 'emerald', 'title' => 'Partes',       'desc' => 'Parte diario de obra; al validarlo imputa el coste de mano de obra.'],
                    ['view' => 'hue_costes_mo',    'icon' => 'coins',          'color' => 'amber',   'title' => 'Coste/hora',   'desc' => 'Coste real por categoría calculado desde los partes validados.'],
                    ['view' => 'hue_ausencias',    'icon' => 'calendar-off',   'color' => 'purple',  'title' => 'Ausencias',    'desc' => 'Vacaciones, bajas y permisos del equipo en calendario.'],
                    ['view' => 'hue_prl',          'icon' => 'shield-check',   'color' => 'red',     'title' => 'PRL / EPI',    'desc' => 'Entrega de EPIs y formación en prevención con caducidades.'],
                ],
            ],
            'cobros' => [
                'title'    => 'Control financiero y cobros',
                'icon'     => 'wallet',
                'subtitle' => 'Coste real frente a contratado, certificaciones y cobros. Las facturas a cliente se emiten en la facturación del core.',
                'tiles'    => [
                    ['view' => 'hue_finanzas',        'icon' => 'trending-up',     'color' => 'indigo',  'title' => 'Control financiero', 'desc' => 'Coste real acumulado contra el contratado, obra a obra.'],
                    ['view' => 'hue_certificaciones', 'icon' => 'clipboard-check', 'color' => 'blue',    'title' => 'Certificaciones',    'desc' => 'Certificación por hitos; se factura en la facturación del core.'],
                    ['view' => 'hue_tesoreria',       'icon' => 'wallet',          'color' => 'emerald', 'title' => 'Tesorería y cobros', 'desc' => 'Cobros previstos y realizados por cliente, obra y certificación; vencidos y previsión.'],
                    ['view' => 'hue_config',          'icon' => 'settings',        'color' => 'slate',   'title' => 'Configuración · Reformas', 'desc' => 'Datos de empresa, parámetros del motor de precios y enlace a la facturación del core.'],
                ],
            ],
        ];
    }
}

if (!function_exists('hue_secciones')) {
    /**
     * Secciones (una por grupo de hue_hubs) en orden de menú.
     * @return array<int, array<string,string>> [['view'=>clave de grupo, 'icon', 'title', 'desc']]
     */
    function hue_secciones(): array {
        $out = [];
        foreach (hue_hubs() as $k => $h) {
            $out[] = ['view' => $k, 'icon' => $h['icon'], 'color' => 'slate', 'title' => $h['title'], 'desc' => $h['subtitle']];
        }
        return $out;
    }
}

if (!function_exists('hue_hub_de_vista')) {
    /**
     * Mosaico al que pertenece una pantalla, o null si es de las que siguen
     * colgando directamente del menú (obras, IA, configuración y los detalles).
     *
     * @return array{id:string, title:string}|null
     */
    function hue_hub_de_vista(string $viewId): ?array {
        static $indice = null;
        if ($indice === null) {
            $indice = [];
            foreach (hue_hubs() as $hubId => $hub) {
                foreach ($hub['tiles'] as $t) {
                    $indice[$t['view']] = ['id' => $hubId, 'title' => $hub['title']];
                }
            }
        }
        return $indice[$viewId] ?? null;
    }
}

if (!function_exists('hue_hub_back')) {
    /**
     * Breadcrumb «← Volver a …» hacia un mosaico: ya no hay mosaicos (las
     * vistas hub_* se podaron), así que siempre [null, ''] y
     * `hue_page_header()` no pinta enlace de vuelta salvo que la vista lo pida.
     *
     * @return array{0:?string, 1:string}
     */
    function hue_hub_back(string $viewId): array {
        return [null, ''];
    }
}

if (!function_exists('hue_puede_ver')) {
    /**
     * ¿Puede el grupo del usuario ver esta pantalla? Se usa para ocultar las
     * tarjetas del mosaico que el usuario no podría abrir. Fuera del core
     * (harness de preview) no hay sistema de permisos: se ve todo. Nunca lanza:
     * un fallo del comprobador no puede dejar un mosaico vacío.
     */
    function hue_puede_ver(string $viewId, string $permiso = 'ver'): bool {
        if (!class_exists('\\App\\Modulos\\GestorModulos')) return true;
        try {
            $user    = function_exists('hue_current_user') ? hue_current_user() : null;
            $groupId = isset($user['group_id']) ? (int) $user['group_id'] : null;
            $pdo     = $GLOBALS['pdo'] ?? null;
            $gestor  = method_exists(\App\Modulos\GestorModulos::class, 'compartido')
                ? \App\Modulos\GestorModulos::compartido($pdo, realpath(__DIR__ . '/../../../') ?: null)
                : new \App\Modulos\GestorModulos($pdo, realpath(__DIR__ . '/../../../') ?: null);
            return (bool) $gestor->tienePermiso('huerta_erp', $viewId . '.' . $permiso, $groupId);
        } catch (Throwable $e) {
            return true;
        }
    }
}
