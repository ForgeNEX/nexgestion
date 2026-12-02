<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\UI;

/**
 * Catálogo de secciones del espacio de Configuración.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ EXISTE
 * ---------------------------------------------------------------------------
 * La navegación de ajustes era una LISTA PLANA de 21 entradas declarada dentro
 * de un partial de vista, sin grupo, sin icono y sin palabras por las que
 * buscar. En compacto, cada sección se reducía a su inicial. Encontrar algo
 * exigía saber ya dónde estaba, y tres piezas que el usuario piensa juntas
 * -API, agentes de IA y la conexión MCP- vivían en extremos opuestos de la
 * lista.
 *
 * El catálogo separa DATOS de RENDER exactamente como
 * `ClickupSidebarCatalog` hace para el shell: aquí se declara qué secciones
 * hay, a qué grupo pertenecen, con qué icono y por qué palabras se encuentran;
 * la vista sigue siendo la dueña del marcado, del estado activo y de HTMX.
 *
 * ---------------------------------------------------------------------------
 * LO QUE ESTE CATÁLOGO NO DECIDE
 * ---------------------------------------------------------------------------
 * Ni permisos ni rutas. El permiso de cada entrada es el que ya la protegía y
 * se sigue comprobando en el partial contra `GestorModulos`; la URL de cada
 * sección no cambia. Agrupar es mover de SITIO EN EL MENÚ, no de dirección.
 */
final class AdminSettingsCatalog
{
    /**
     * Los grupos, en el orden en que se muestran.
     *
     * Cinco, y el criterio es POR QUIÉN LOS TOCA, no por qué tabla escriben:
     * quien configura la empresa no es quien conecta una API. `desarrollo` es
     * el último a propósito -es el que menos gente abre- y reúne las tres
     * piezas que estaban dispersas.
     */
    public const GROUPS = [
        'empresa' => ['label' => 'Tu empresa', 'icon' => 'building-2', 'order' => 10, 'summary' => 'Identidad, cobros y cara pública'],
        'operacion' => ['label' => 'Operación', 'icon' => 'workflow', 'order' => 20, 'summary' => 'Cómo trabaja el equipo cada día'],
        'apariencia' => ['label' => 'Apariencia', 'icon' => 'palette', 'order' => 30, 'summary' => 'Cómo se ve el CRM'],
        'equipo' => ['label' => 'Equipo y seguridad', 'icon' => 'users', 'order' => 40, 'summary' => 'Quién entra y qué puede hacer'],
        'desarrollo' => ['label' => 'Desarrollo', 'icon' => 'code', 'order' => 50, 'summary' => 'Integraciones, agentes y módulos'],
    ];

    /**
     * Las secciones.
     *
     * `keywords` es lo que hace útil el buscador: ahí van las palabras que el
     * usuario escribiría -incluida la jerga que la etiqueta evita-, de modo
     * que «webhook», «mcp» o «smtp» lleven a su sección aunque no aparezcan
     * en el nombre. Una sección se encuentra por su nombre, por su grupo, por
     * su resumen o por cualquiera de estas palabras.
     *
     * @return list<array<string,mixed>>
     */
    public static function entries(): array
    {
        return [
            ['view' => 'configuracion_general', 'label' => 'General', 'permission' => 'configuracion_general.ver',
                'group' => 'empresa', 'icon' => 'building',
                'summary' => 'Datos de la empresa, identidad fiscal y preferencias del CRM.',
                'keywords' => ['empresa', 'cif', 'nif', 'razon social', 'logo', 'marca', 'direccion', 'telefono', 'moneda', 'zona horaria', 'idioma']],
            // El contenido de Correo lo sirve la vista general: `load_view` apunta
            // ahi a proposito, y la seccion conserva su propio nombre en la URL.
            ['view' => 'configuracion_correo', 'label' => 'Correo', 'permission' => 'configuracion_general.ver', 'load_view' => 'configuracion_general',
                'group' => 'empresa', 'icon' => 'mail',
                'summary' => 'Servidor de salida, remitentes y plantillas de correo.',
                'keywords' => ['email', 'smtp', 'imap', 'remitente', 'plantilla', 'bandeja', 'firma']],
            ['view' => 'configuracion_facturacion', 'label' => 'Facturación', 'permission' => 'configuracion_pagos.ver',
                'group' => 'empresa', 'icon' => 'receipt',
                'summary' => 'Series, numeración, impuestos y datos de la factura.',
                'keywords' => ['factura', 'serie', 'numeracion', 'iva', 'impuesto', 'presupuesto', 'verifactu']],
            ['view' => 'configuracion_pagos', 'label' => 'Pagos', 'permission' => 'configuracion_pagos.ver',
                'group' => 'empresa', 'icon' => 'credit-card',
                'summary' => 'Pasarelas de cobro y formas de pago disponibles.',
                'keywords' => ['cobro', 'pasarela', 'stripe', 'tarjeta', 'transferencia', 'recibo']],
            ['view' => 'configuracion_portal_clientes', 'label' => 'Portal de clientes', 'permission' => 'configuracion_portal_clientes.ver',
                'group' => 'empresa', 'icon' => 'globe',
                'summary' => 'Qué ve un cliente cuando entra en su portal.',
                'keywords' => ['portal', 'cliente', 'acceso externo', 'publico', 'autoservicio']],

            ['view' => 'configuracion_campos', 'label' => 'Campos', 'permission' => 'configuracion_campos.ver',
                'group' => 'operacion', 'icon' => 'sliders-horizontal',
                'summary' => 'Campos propios de clientes, prospectos y formularios.',
                'keywords' => ['campo personalizado', 'ficha', 'formulario', 'seccion', 'dato propio']],
            ['view' => 'configuracion_triggers', 'label' => 'Automatizaciones', 'permission' => 'configuracion_triggers.ver',
                'group' => 'operacion', 'icon' => 'zap',
                'summary' => 'Reglas que reaccionan solas a lo que pasa en el CRM.',
                'keywords' => ['disparador', 'trigger', 'regla', 'flujo', 'automatico', 'notificacion', 'tarea automatica']],
            ['view' => 'configuracion_papelera', 'label' => 'Papelera', 'permission' => 'configuracion_papelera.ver',
                'group' => 'operacion', 'icon' => 'trash-2',
                'summary' => 'Qué se guarda al borrar y durante cuánto tiempo.',
                'keywords' => ['borrado', 'eliminado', 'restaurar', 'retencion', 'purgar']],
            ['view' => 'solicitudes_datos', 'label' => 'Solicitudes de datos', 'permission' => 'solicitudes_datos.ver',
                'group' => 'operacion', 'icon' => 'scale',
                'summary' => 'Peticiones de acceso o borrado de datos personales (RGPD).',
                'keywords' => ['rgpd', 'gdpr', 'privacidad', 'derecho', 'acceso', 'olvido', 'legal']],

            ['view' => 'configuracion_temas', 'label' => 'Temas', 'permission' => 'configuracion_temas.ver',
                'group' => 'apariencia', 'icon' => 'palette',
                'summary' => 'Colores, tipografía y modo oscuro del espacio de trabajo.',
                'keywords' => ['color', 'tema', 'oscuro', 'claro', 'marca', 'tipografia', 'estilo']],
            ['view' => 'configuracion_sidebar', 'label' => 'Barra lateral', 'permission' => 'configuracion_sidebar.ver',
                'group' => 'apariencia', 'icon' => 'panel-left',
                'summary' => 'Qué aparece en el menú lateral y en qué orden.',
                'keywords' => ['menu', 'navegacion', 'atajo', 'orden', 'shell']],

            ['view' => 'configuracion_usuarios', 'label' => 'Usuarios', 'permission' => 'configuracion_usuarios.ver',
                'group' => 'equipo', 'icon' => 'users',
                'summary' => 'Altas, bajas y datos de las personas del equipo.',
                'keywords' => ['persona', 'empleado', 'alta', 'invitar', 'cuenta']],
            ['view' => 'configuracion_grupos', 'label' => 'Grupos y permisos', 'permission' => 'configuracion_grupos.ver',
                'group' => 'equipo', 'icon' => 'user-cog',
                'summary' => 'Qué puede ver y hacer cada grupo de personas.',
                'keywords' => ['permiso', 'rol', 'grupo', 'acceso', 'privilegio']],
            ['view' => 'configuracion_seguridad', 'label' => 'Seguridad', 'permission' => 'configuracion_seguridad.ver',
                'group' => 'equipo', 'icon' => 'shield-check',
                'summary' => 'Contraseñas, sesiones y segundo factor.',
                'keywords' => ['contrasena', 'sesion', '2fa', 'mfa', 'bloqueo', 'intentos']],
            ['view' => 'configuracion_auditoria', 'label' => 'Auditoría', 'permission' => 'configuracion_auditoria.ver',
                'group' => 'equipo', 'icon' => 'history',
                'summary' => 'Registro de quién hizo qué y cuándo.',
                'keywords' => ['registro', 'log', 'traza', 'actividad', 'historial', 'incidencia']],

            ['view' => 'configuracion_api', 'label' => 'API y conexiones', 'permission' => 'configuracion_api.ver',
                'group' => 'desarrollo', 'icon' => 'webhook',
                'summary' => 'Claves de API, webhooks de entrada y salida, y la conexión de agentes MCP.',
                'keywords' => ['api', 'api key', 'clave', 'webhook', 'endpoint', 'integracion', 'mcp', 'token', 'bearer', 'cuota', 'salud']],
            ['view' => 'configuracion_agentes', 'label' => 'Agentes de IA', 'permission' => 'configuracion_agentes.ver',
                'group' => 'desarrollo', 'icon' => 'bot',
                'summary' => 'Perfiles de agente, su memoria y qué pueden confirmar solos.',
                'keywords' => ['ia', 'ai', 'agente', 'mcp', 'modelo', 'prompt', 'memoria', 'asistente']],
            ['view' => 'configuracion_modulos', 'label' => 'Módulos', 'permission' => 'configuracion_modulos.ver',
                'group' => 'desarrollo', 'icon' => 'puzzle',
                'summary' => 'Instalar, activar y actualizar los módulos del CRM.',
                'keywords' => ['modulo', 'extension', 'paquete', 'zip', 'instalar', 'activar', 'laboratorio']],
        ];
    }

    /**
     * Las palabras por las que una entrada se encuentra, ya normalizadas.
     *
     * Se publica aquí -y no en la vista- para que buscador y pruebas midan lo
     * mismo. Sin acentos y en minúsculas: quien escribe «auditoria» encuentra
     * «Auditoría».
     */
    public static function searchTerms(array $entry): string
    {
        $grupo = self::GROUPS[(string) ($entry['group'] ?? '')]['label'] ?? '';
        $piezas = array_merge(
            [(string) ($entry['label'] ?? ''), (string) ($entry['summary'] ?? ''), (string) $grupo],
            array_map('strval', (array) ($entry['keywords'] ?? []))
        );
        $texto = strtolower(implode(' ', array_filter($piezas)));
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim((string) preg_replace('/\s+/', ' ', $texto));
    }

    /**
     * Agrupa las entradas visibles conservando el orden declarado.
     *
     * @param list<array<string,mixed>> $visibles
     * @return list<array<string,mixed>>
     */
    public static function groupVisible(array $visibles): array
    {
        $porGrupo = [];
        foreach ($visibles as $entry) {
            $clave = (string) ($entry['group'] ?? '');
            if (!isset(self::GROUPS[$clave])) {
                // Una entrada sin grupo declarado no se pierde: cae en el
                // último bloque en vez de desaparecer del menú.
                $clave = 'desarrollo';
            }
            $porGrupo[$clave][] = $entry;
        }
        $grupos = [];
        foreach (self::GROUPS as $clave => $meta) {
            if (empty($porGrupo[$clave])) {
                continue;
            }
            $grupos[] = ['key' => $clave] + $meta + ['entries' => $porGrupo[$clave]];
        }
        usort($grupos, static fn(array $a, array $b): int => ((int) $a['order']) <=> ((int) $b['order']));
        return $grupos;
    }
}
