<?php
/**
 * proyectos/includes/ai.php — Motor IA del módulo Proyectos.
 *
 * Generación de planes de proyecto (LLM DeepSeek vía \App\AI\AIEngine con
 * fallback heurístico SIEMPRE disponible y de primera clase), iteración en
 * lenguaje natural, resumen de estado, acta de revisión, chat de proyecto
 * y sugerencias de replanificación.
 *
 * Formato del plan (draft) = pj_plantillas.estructura + claves extra:
 * {
 *   titulo_sugerido, tipo, objetivo, fecha_inicio, estimacion_semanas,
 *   plazo_usuario_semanas|null, devs, avisos:[], motor:'heuristico'|'llm',
 *   iniciativas:[{nombre,color,listas:[{nombre,tareas:[{titulo,horas,
 *     offset_dias,duracion_dias,depende_de:[idx],subtareas:[str]}]}]}],
 *   hitos:[{nombre,tipo:'entrega'|'hito',offset_dias}]
 * }
 * depende_de = índices de tarea DENTRO de la misma iniciativa (aplanando sus listas).
 */

require_once __DIR__ . '/plan.php';

/* ============================================================
 * Utilidades internas
 * ============================================================ */

/** Normaliza texto es-ES para matching: minúsculas sin acentos (sin mbstring extendida). */
function _pj_ai_norm(string $s): string
{
    $s = strtolower($s);
    $s = str_replace(
        ['á', 'é', 'í', 'ó', 'ú', 'ü', 'à', 'è', 'ì', 'ò', 'ù', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ü', 'ñ', 'Ñ'],
        ['a', 'e', 'i', 'o', 'u', 'u', 'a', 'e', 'i', 'o', 'u', 'a', 'e', 'i', 'o', 'u', 'u', 'n', 'n'],
        $s
    );
    return $s;
}

/** Ajuste de setting con fallback si helpers aún no está cargado (tests). */
function _pj_ai_setting(string $clave, $def)
{
    if (function_exists('pj_setting_get')) {
        $v = pj_setting_get($clave, $def);
        return ($v === null || $v === '') ? $def : $v;
    }
    return $def;
}

/** Extrae el primer valor existente de una lista de claves de un array (lecturas defensivas). */
function _pj_ai_pick($arr, array $claves, $def = null)
{
    if (!is_array($arr)) return $def;
    foreach ($claves as $k) {
        if (array_key_exists($k, $arr) && $arr[$k] !== null && $arr[$k] !== '') return $arr[$k];
    }
    return $def;
}

/** Suma N días laborables (lunes-viernes) a una fecha ISO. */
function _pj_ai_sumar_laborables(string $fechaIso, int $dias): string
{
    $ts = strtotime($fechaIso) ?: time();
    // Si cae en fin de semana, saltar al lunes.
    while ((int)date('N', $ts) > 5) $ts = strtotime('+1 day', $ts);
    while ($dias > 0) {
        $ts = strtotime('+1 day', $ts);
        if ((int)date('N', $ts) <= 5) $dias--;
    }
    return date('Y-m-d', $ts);
}

/** Convierte un número escrito («dos», «3») a int, o null. */
function _pj_ai_num(?string $palabra): ?int
{
    if ($palabra === null || $palabra === '') return null;
    $palabra = _pj_ai_norm(trim($palabra));
    if (ctype_digit($palabra)) return (int)$palabra;
    $map = ['un' => 1, 'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4,
            'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10];
    return $map[$palabra] ?? null;
}

/** Similitud difusa por solape de palabras (para «quita la parte de X»). */
function _pj_ai_match_difuso(string $consulta, string $candidato): float
{
    $qw = array_filter(preg_split('/[^a-z0-9]+/', _pj_ai_norm($consulta)), fn($w) => mb_strlen($w) > 2);
    $cw = array_filter(preg_split('/[^a-z0-9]+/', _pj_ai_norm($candidato)), fn($w) => mb_strlen($w) > 2);
    if (!$qw || !$cw) return 0.0;
    $hits = 0;
    foreach ($qw as $w) {
        foreach ($cw as $c) {
            if ($w === $c || strpos($c, $w) === 0 || strpos($w, $c) === 0) { $hits++; break; }
        }
    }
    return $hits / count($qw);
}

/* ============================================================
 * 1-2. Disponibilidad y puente LLM
 * ============================================================ */

function _pj_ai_engine_path(): ?string
{
    foreach ([__DIR__ . '/../../src/AI/AIEngine.php', __DIR__ . '/../../../src/AI/AIEngine.php'] as $p) {
        if (is_file($p)) return $p;
    }
    return null;
}

/** ¿Hay motor LLM utilizable (clase + API key)? */
function pj_ai_available(): bool
{
    if (!class_exists('\\App\\AI\\AIEngine') && _pj_ai_engine_path() === null) return false;

    $key = (string)(getenv('DEEPSEEK_API_KEY') ?: ($_ENV['DEEPSEEK_API_KEY'] ?? ''));
    if ($key !== '') return true;

    try {
        $pdo = $GLOBALS['pdo'] ?? null;
        if ($pdo instanceof \PDO) {
            $st = $pdo->prepare("SELECT setting_value FROM core_settings WHERE setting_key = 'deepseek_api_key' LIMIT 1");
            $st->execute();
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            if ($row && !empty($row['setting_value'])) return true;
        }
    } catch (\Throwable $e) {
        // sin core_settings: no pasa nada
    }
    return false;
}

/**
 * Llama al LLM real. Devuelve ['ok'=>bool,'content'=>string,'error'=>?string].
 * Nunca lanza: cualquier fallo → ok:false (el llamador hace fallback heurístico).
 */
function pj_ai_llm(array $messages, array $opts = []): array
{
    try {
        if (!class_exists('\\App\\AI\\AIEngine')) {
            $path = _pj_ai_engine_path();
            if ($path === null) return ['ok' => false, 'content' => '', 'error' => 'Motor IA no instalado.'];
            require_once $path;
        }
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof \PDO) return ['ok' => false, 'content' => '', 'error' => 'Sin conexión a BD para el motor IA.'];

        $engine = new \App\AI\AIEngine($pdo);
        $res = $engine->chatTask($messages, (string)($opts['task'] ?? 'proyectos'), [
            'temperature' => (float)($opts['temperature'] ?? _pj_ai_setting('ia_temperatura', 0.4)),
            'max_tokens'  => (int)($opts['max_tokens'] ?? 4000),
            'timeout'     => (int)($opts['timeout'] ?? 45),
        ]);
        return [
            'ok'      => (bool)($res['ok'] ?? false),
            'content' => (string)($res['content'] ?? ''),
            'error'   => $res['error'] ?? null,
        ];
    } catch (\Throwable $e) {
        return ['ok' => false, 'content' => '', 'error' => 'Error del motor IA: ' . $e->getMessage()];
    }
}

/** Decodifica JSON tolerante: recorta fences ```json y texto alrededor. */
function _pj_ai_json_decode(string $texto): ?array
{
    $texto = trim($texto);
    if ($texto === '') return null;
    if (preg_match('/```(?:json)?\s*(.+?)```/is', $texto, $m)) $texto = trim($m[1]);
    $data = json_decode($texto, true);
    if (is_array($data)) return $data;
    // Último intento: recortar desde la primera { hasta la última }
    $a = strpos($texto, '{');
    $b = strrpos($texto, '}');
    if ($a !== false && $b !== false && $b > $a) {
        $data = json_decode(substr($texto, $a, $b - $a + 1), true);
        if (is_array($data)) return $data;
    }
    return null;
}

/* ============================================================
 * Plantillas base internas del motor heurístico
 * ============================================================ */

function _pj_ai_colores(): array
{
    return ['indigo', 'emerald', 'amber', 'rose', 'sky', 'violet', 'slate'];
}

/**
 * Plantillas base por tipo. Tareas: [titulo, horas, depende_de(idx en la
 * iniciativa), subtareas]. Hitos con 'pos' (fracción 0..1 del plan) que el
 * planificador convierte en offset_dias.
 */
function _pj_ai_plantillas_base(): array
{
    $t = fn(string $titulo, float $horas, array $dep = [], array $sub = []) =>
        ['titulo' => $titulo, 'horas' => $horas, 'depende_de' => $dep, 'subtareas' => $sub];

    return [
        'web' => [
            'iniciativas' => [
                ['nombre' => 'Descubrimiento y diseño', 'color' => 'indigo', 'listas' => [
                    ['nombre' => 'Diseño', 'tareas' => [
                        $t('Briefing y objetivos con el cliente', 4),
                        $t('Arquitectura de contenidos y mapa web', 6, [0]),
                        $t('Diseño UI de páginas clave', 16, [1], ['Moodboard y referencias', 'Diseño de página principal', 'Diseño de páginas interiores']),
                        $t('Validación del diseño con el cliente', 4, [2]),
                    ]],
                ]],
                ['nombre' => 'Desarrollo', 'color' => 'sky', 'listas' => [
                    ['nombre' => 'Implementación', 'tareas' => [
                        $t('Maquetación de plantillas', 20, [], ['Página principal', 'Páginas interiores', 'Componentes reutilizables']),
                        $t('Integración con CMS y contenidos editables', 12, [0]),
                        $t('Adaptación responsive y accesibilidad', 8, [0]),
                        $t('Integraciones básicas (analítica, mapas, RRSS)', 6, [1]),
                    ]],
                ]],
                ['nombre' => 'Contenido y SEO', 'color' => 'emerald', 'listas' => [
                    ['nombre' => 'Contenido', 'tareas' => [
                        $t('Carga y revisión de contenidos', 10),
                        $t('SEO on-page (metas, sitemap, velocidad)', 6, [0]),
                        $t('Revisión de textos y llamadas a la acción', 4, [0]),
                    ]],
                ]],
                ['nombre' => 'Pruebas y lanzamiento', 'color' => 'amber', 'listas' => [
                    ['nombre' => 'QA y salida', 'tareas' => [
                        $t('QA funcional completo', 8, [], ['Revisión funcional', 'Revisión de contenidos', 'Test en dispositivos y navegadores']),
                        $t('Corrección de incidencias detectadas', 6, [0]),
                        $t('Despliegue en producción y DNS', 4, [1]),
                        $t('Formación al cliente y entrega de accesos', 3, [2]),
                    ]],
                ]],
            ],
            'hitos' => [
                ['nombre' => 'Kickoff del proyecto', 'tipo' => 'hito', 'pos' => 0.0],
                ['nombre' => 'Entrega de diseño aprobada', 'tipo' => 'entrega', 'pos' => 0.3],
                ['nombre' => 'Puesta en producción', 'tipo' => 'entrega', 'pos' => 1.0],
            ],
        ],

        'ecommerce' => [
            'iniciativas' => [
                ['nombre' => 'Descubrimiento y catálogo', 'color' => 'indigo', 'listas' => [
                    ['nombre' => 'Definición', 'tareas' => [
                        $t('Briefing: catálogo, logística y fiscalidad', 5),
                        $t('Estructura de categorías y fichas de producto', 8, [0]),
                        $t('Diseño UI de tienda y ficha de producto', 16, [1], ['Home y categorías', 'Ficha de producto', 'Checkout']),
                    ]],
                ]],
                ['nombre' => 'Implementación de la tienda', 'color' => 'sky', 'listas' => [
                    ['nombre' => 'Desarrollo', 'tareas' => [
                        $t('Instalación y configuración de la plataforma', 8),
                        $t('Maquetación del tema de la tienda', 18, [0], ['Listados y filtros', 'Ficha de producto', 'Carrito y checkout']),
                        $t('Alta de productos y variantes de ejemplo', 8, [1]),
                        $t('Configuración de impuestos y textos legales', 4, [0]),
                    ]],
                ]],
                ['nombre' => 'Pagos y logística', 'color' => 'violet', 'listas' => [
                    ['nombre' => 'Operativa', 'tareas' => [
                        $t('Integración pasarela de pago (Stripe/Redsys)', 10),
                        $t('Configuración de envíos y transportistas', 6),
                        $t('Emails transaccionales de pedido', 4, [0]),
                    ]],
                ]],
                ['nombre' => 'Pruebas y lanzamiento', 'color' => 'amber', 'listas' => [
                    ['nombre' => 'QA y salida', 'tareas' => [
                        $t('QA del flujo completo de compra', 8, [], ['Compra invitado', 'Compra registrado', 'Devoluciones']),
                        $t('Pruebas de cobro reales', 4, [0]),
                        $t('Despliegue en producción', 4, [1]),
                        $t('Formación al cliente en gestión de pedidos', 4, [2]),
                    ]],
                ]],
            ],
            'hitos' => [
                ['nombre' => 'Kickoff del proyecto', 'tipo' => 'hito', 'pos' => 0.0],
                ['nombre' => 'Tienda navegable con catálogo', 'tipo' => 'entrega', 'pos' => 0.5],
                ['nombre' => 'Primera venta de prueba real', 'tipo' => 'hito', 'pos' => 0.85],
                ['nombre' => 'Puesta en producción', 'tipo' => 'entrega', 'pos' => 1.0],
            ],
        ],

        'crm' => [
            'iniciativas' => [
                ['nombre' => 'Análisis de procesos', 'color' => 'indigo', 'listas' => [
                    ['nombre' => 'Análisis', 'tareas' => [
                        $t('Entrevistas con equipos y mapa de procesos', 8),
                        $t('Definición de pipeline y campos personalizados', 6, [0]),
                        $t('Documento funcional validado', 4, [1]),
                    ]],
                ]],
                ['nombre' => 'Configuración del CRM', 'color' => 'sky', 'listas' => [
                    ['nombre' => 'Implementación', 'tareas' => [
                        $t('Configuración de entidades, etapas y permisos', 12, [], ['Contactos y empresas', 'Oportunidades y etapas', 'Roles y permisos']),
                        $t('Automatizaciones y recordatorios', 8, [0]),
                        $t('Cuadros de mando e informes', 6, [0]),
                    ]],
                ]],
                ['nombre' => 'Migración de datos', 'color' => 'violet', 'listas' => [
                    ['nombre' => 'Datos', 'tareas' => [
                        $t('Limpieza y normalización de datos actuales', 8),
                        $t('Importación y verificación de registros', 6, [0]),
                    ]],
                ]],
                ['nombre' => 'Formación y despliegue', 'color' => 'amber', 'listas' => [
                    ['nombre' => 'Adopción', 'tareas' => [
                        $t('Formación por equipos', 6, [], ['Sesión comercial', 'Sesión administración', 'Material de apoyo']),
                        $t('Piloto con usuarios clave y ajustes', 8, [0]),
                        $t('Puesta en marcha y soporte inicial', 4, [1]),
                    ]],
                ]],
            ],
            'hitos' => [
                ['nombre' => 'Kickoff del proyecto', 'tipo' => 'hito', 'pos' => 0.0],
                ['nombre' => 'CRM configurado con datos migrados', 'tipo' => 'entrega', 'pos' => 0.65],
                ['nombre' => 'Arranque en producción', 'tipo' => 'entrega', 'pos' => 1.0],
            ],
        ],

        'automatizacion' => [
            'iniciativas' => [
                ['nombre' => 'Mapeo de procesos', 'color' => 'indigo', 'listas' => [
                    ['nombre' => 'Análisis', 'tareas' => [
                        $t('Inventario de tareas manuales y herramientas', 6),
                        $t('Diseño de flujos de automatización', 8, [0], ['Disparadores', 'Acciones y ramas', 'Gestión de errores']),
                        $t('Validación de flujos con el cliente', 3, [1]),
                    ]],
                ]],
                ['nombre' => 'Implementación de automatizaciones', 'color' => 'sky', 'listas' => [
                    ['nombre' => 'Desarrollo', 'tareas' => [
                        $t('Conexión de aplicaciones y credenciales', 4),
                        $t('Construcción de los flujos principales', 14, [0], ['Flujo 1', 'Flujo 2', 'Notificaciones']),
                        $t('Registro de actividad y alertas de fallo', 4, [1]),
                    ]],
                ]],
                ['nombre' => 'Pruebas y ajuste', 'color' => 'amber', 'listas' => [
                    ['nombre' => 'QA', 'tareas' => [
                        $t('Pruebas con datos reales en paralelo', 8),
                        $t('Ajustes y casos límite', 6, [0]),
                        $t('Documentación y traspaso', 4, [1]),
                    ]],
                ]],
            ],
            'hitos' => [
                ['nombre' => 'Kickoff del proyecto', 'tipo' => 'hito', 'pos' => 0.0],
                ['nombre' => 'Flujos principales operativos', 'tipo' => 'entrega', 'pos' => 0.7],
                ['nombre' => 'Entrega y documentación final', 'tipo' => 'entrega', 'pos' => 1.0],
            ],
        ],

        'app' => [
            'iniciativas' => [
                ['nombre' => 'Descubrimiento y UX', 'color' => 'indigo', 'listas' => [
                    ['nombre' => 'Producto', 'tareas' => [
                        $t('Definición de alcance MVP y user stories', 8),
                        $t('Wireframes y flujo de navegación', 10, [0]),
                        $t('Diseño UI de pantallas', 18, [1], ['Onboarding', 'Pantallas principales', 'Estados vacíos y errores']),
                    ]],
                ]],
                ['nombre' => 'Backend y API', 'color' => 'violet', 'listas' => [
                    ['nombre' => 'Backend', 'tareas' => [
                        $t('Modelo de datos y API', 16),
                        $t('Autenticación y perfiles', 8, [0]),
                        $t('Notificaciones push', 6, [0]),
                    ]],
                ]],
                ['nombre' => 'Desarrollo de la app', 'color' => 'sky', 'listas' => [
                    ['nombre' => 'Frontend', 'tareas' => [
                        $t('Estructura base y navegación', 10),
                        $t('Pantallas principales conectadas a API', 24, [0], ['Listados', 'Detalle', 'Formularios']),
                        $t('Modo offline básico y caché', 8, [1]),
                    ]],
                ]],
                ['nombre' => 'Pruebas y publicación', 'color' => 'amber', 'listas' => [
                    ['nombre' => 'Salida', 'tareas' => [
                        $t('QA en dispositivos reales', 10, [], ['iOS', 'Android', 'Tablets']),
                        $t('Corrección de incidencias', 8, [0]),
                        $t('Publicación en App Store y Google Play', 6, [1]),
                        $t('Formación al cliente', 3, [2]),
                    ]],
                ]],
            ],
            'hitos' => [
                ['nombre' => 'Kickoff del proyecto', 'tipo' => 'hito', 'pos' => 0.0],
                ['nombre' => 'Prototipo navegable aprobado', 'tipo' => 'entrega', 'pos' => 0.25],
                ['nombre' => 'Beta interna funcional', 'tipo' => 'hito', 'pos' => 0.75],
                ['nombre' => 'Publicación en tiendas', 'tipo' => 'entrega', 'pos' => 1.0],
            ],
        ],

        'marketing' => [
            'iniciativas' => [
                ['nombre' => 'Estrategia', 'color' => 'indigo', 'listas' => [
                    ['nombre' => 'Plan', 'tareas' => [
                        $t('Auditoría inicial y análisis de competencia', 6),
                        $t('Definición de objetivos, audiencias y canales', 5, [0]),
                        $t('Calendario editorial y plan de campañas', 4, [1]),
                    ]],
                ]],
                ['nombre' => 'Producción de contenidos', 'color' => 'emerald', 'listas' => [
                    ['nombre' => 'Contenido', 'tareas' => [
                        $t('Redacción de piezas y creatividades', 12, [], ['Textos de anuncios', 'Piezas gráficas', 'Landing de campaña']),
                        $t('Optimización SEO de contenidos clave', 8),
                        $t('Configuración de medición y conversiones', 4),
                    ]],
                ]],
                ['nombre' => 'Campañas y optimización', 'color' => 'amber', 'listas' => [
                    ['nombre' => 'Ejecución', 'tareas' => [
                        $t('Lanzamiento de campañas', 6),
                        $t('Seguimiento y optimización semanal', 10, [0]),
                        $t('Informe de resultados y siguientes pasos', 4, [1]),
                    ]],
                ]],
            ],
            'hitos' => [
                ['nombre' => 'Kickoff del proyecto', 'tipo' => 'hito', 'pos' => 0.0],
                ['nombre' => 'Campañas activas', 'tipo' => 'hito', 'pos' => 0.5],
                ['nombre' => 'Informe final de resultados', 'tipo' => 'entrega', 'pos' => 1.0],
            ],
        ],

        'general' => [
            'iniciativas' => [
                ['nombre' => 'Planificación', 'color' => 'indigo', 'listas' => [
                    ['nombre' => 'Arranque', 'tareas' => [
                        $t('Reunión de arranque y objetivos', 3),
                        $t('Definición de alcance y entregables', 6, [0]),
                        $t('Plan de trabajo detallado', 4, [1]),
                    ]],
                ]],
                ['nombre' => 'Ejecución', 'color' => 'sky', 'listas' => [
                    ['nombre' => 'Trabajo', 'tareas' => [
                        $t('Desarrollo del bloque principal', 20, [], ['Parte 1', 'Parte 2', 'Integración']),
                        $t('Revisión intermedia con el cliente', 3, [0]),
                        $t('Ajustes tras la revisión', 8, [1]),
                    ]],
                ]],
                ['nombre' => 'Revisión y cierre', 'color' => 'amber', 'listas' => [
                    ['nombre' => 'Cierre', 'tareas' => [
                        $t('Pruebas y control de calidad', 6),
                        $t('Entrega final y documentación', 4, [0]),
                        $t('Reunión de cierre', 2, [1]),
                    ]],
                ]],
            ],
            'hitos' => [
                ['nombre' => 'Kickoff del proyecto', 'tipo' => 'hito', 'pos' => 0.0],
                ['nombre' => 'Revisión intermedia', 'tipo' => 'hito', 'pos' => 0.5],
                ['nombre' => 'Entrega final', 'tipo' => 'entrega', 'pos' => 1.0],
            ],
        ],
    ];
}

/**
 * Tareas extra por feature detectada: feature => lista de
 * [fase_keyword, titulo, horas, subtareas].
 */
function _pj_ai_features_tareas(): array
{
    return [
        'pasarela'      => [
            ['desarrollo|implementacion|pagos', 'Integración pasarela de pago (Stripe/Redsys)', 10, []],
            ['prueba|lanzamiento|qa|salida', 'Pruebas de cobro reales', 4, []],
        ],
        'formulario'    => [['desarrollo|implementacion', 'Formulario de contacto con validación y antispam', 4, []]],
        'reservas'      => [['desarrollo|implementacion', 'Sistema de reservas/citas online', 12, ['Calendario y disponibilidad', 'Confirmación por email', 'Panel de gestión']]],
        'multiidioma'   => [['desarrollo|implementacion', 'Configuración multiidioma y traducción de plantillas', 12, []]],
        'seo'           => [['contenido|seo|estrategia', 'Auditoría y optimización SEO adicional', 6, []]],
        'blog'          => [['desarrollo|implementacion', 'Blog con categorías y plantilla de artículo', 8, []]],
        'area_privada'  => [['desarrollo|implementacion', 'Área privada de clientes con login', 14, ['Registro y acceso', 'Panel del cliente', 'Recuperación de contraseña']]],
        'chat'          => [['desarrollo|implementacion', 'Integración de chat / WhatsApp', 4, []]],
        'newsletter'    => [['desarrollo|implementacion', 'Alta de newsletter e integración con email marketing', 4, []]],
        'migracion'     => [['desarrollo|implementacion|datos', 'Migración de contenidos y datos desde la versión anterior', 10, []]],
        'diseno'        => [['diseno|descubrimiento|estrategia', 'Diseño de identidad visual / branding', 8, []]],
    ];
}

/** Etiquetas legibles de features (para el objetivo redactado). */
function _pj_ai_features_labels(): array
{
    return [
        'formulario' => 'formulario de contacto', 'pasarela' => 'pasarela de pago',
        'reservas' => 'reservas/citas online', 'multiidioma' => 'multiidioma',
        'seo' => 'SEO', 'blog' => 'blog', 'area_privada' => 'área privada de clientes',
        'chat' => 'chat integrado', 'newsletter' => 'newsletter',
        'migracion' => 'migración de contenidos', 'diseno' => 'diseño/branding',
    ];
}

/* ============================================================
 * Parser de texto libre (es-ES)
 * ============================================================ */

/**
 * Extrae plazo (semanas), devs, tipo y features del texto del usuario.
 * Devuelve ['plazo_semanas'=>?float,'devs'=>?int,'tipo'=>string,'features'=>[],'contexto'=>?string].
 */
function _pj_ai_parse_texto(string $texto): array
{
    $n = _pj_ai_norm($texto);
    $out = ['plazo_semanas' => null, 'devs' => null, 'tipo' => 'general', 'features' => [], 'contexto' => null];

    // --- Plazo ---
    if (preg_match('/(\d+(?:[.,]\d+)?|un|una|dos|tres|cuatro|cinco|seis|siete|ocho)\s*semanas?/', $n, $m)) {
        $v = _pj_ai_num($m[1]);
        $out['plazo_semanas'] = $v !== null ? (float)$v : (float)str_replace(',', '.', $m[1]);
    } elseif (preg_match('/(\d+|un|una|dos|tres|cuatro|cinco|seis)\s*mes(?:es)?/', $n, $m)) {
        $v = _pj_ai_num($m[1]) ?? (int)$m[1];
        $out['plazo_semanas'] = round($v * 4.33, 1);
    } elseif (preg_match('/(\d+)\s*dias?/', $n, $m)) {
        $out['plazo_semanas'] = max(0.5, round(((int)$m[1]) / 7, 1));
    } elseif (preg_match('/para el (\d{1,2}) de (enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre)/', $n, $m)) {
        $meses = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6,
                  'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10,
                  'noviembre' => 11, 'diciembre' => 12];
        $dia = (int)$m[1];
        $mes = $meses[$m[2]];
        $anyo = (int)date('Y');
        $objetivo = sprintf('%04d-%02d-%02d', $anyo, $mes, min($dia, 28 + 3));
        if (strtotime($objetivo) !== false && strtotime($objetivo) <= time()) {
            $objetivo = sprintf('%04d-%02d-%02d', $anyo + 1, $mes, $dia);
        }
        $dias = (int)floor((strtotime($objetivo) - time()) / 86400);
        if ($dias > 0) $out['plazo_semanas'] = max(0.5, round($dias / 7, 1));
    }

    // --- Equipo ---
    if (preg_match('/(\d+|un|una|dos|tres|cuatro|cinco|seis|siete|ocho)\s*(desarrolladores?|devs?|programadores?|personas?|perfiles?|tecnicos?)/', $n, $m)) {
        $out['devs'] = _pj_ai_num($m[1]) ?? max(1, (int)$m[1]);
    } elseif (preg_match('/\bsomos\s+(\d+|dos|tres|cuatro|cinco|seis)\b/', $n, $m)) {
        $out['devs'] = _pj_ai_num($m[1]) ?? max(1, (int)$m[1]);
    }

    // --- Tipo por keywords (orden importa) ---
    $hayWeb = (bool)preg_match('/\b(web|landing|scroll|pagina|sitio|portal)\b/', $n) || strpos($n, 'scroll-down') !== false;
    if (preg_match('/\b(tienda|ecommerce|e-commerce|woocommerce|prestashop|shopify)\b/', $n)) {
        $out['tipo'] = 'ecommerce';
    } elseif ($hayWeb) {
        $out['tipo'] = 'web';
    } elseif (strpos($n, 'pasarela de pago') !== false) {
        $out['tipo'] = 'ecommerce'; // pasarela de pago sin mención de web → tienda
    } elseif (preg_match('/\bcrm\b/', $n) || strpos($n, 'gestion de clientes') !== false) {
        $out['tipo'] = 'crm';
    } elseif (preg_match('/\b(automatizacion|automatizar|zapier|make|n8n|integracion)\b/', $n)) {
        $out['tipo'] = 'automatizacion';
    } elseif (preg_match('/\b(app|aplicacion movil|movil|android|ios)\b/', $n)) {
        $out['tipo'] = 'app';
    } elseif (preg_match('/\b(seo|campana|campanas|marketing|publicidad|ads)\b/', $n)) {
        $out['tipo'] = 'marketing';
    }

    // --- Features ---
    $mapa = [
        'formulario'   => '/\bformularios?\b/',
        'pasarela'     => '/pasarela de pago|pasarela|stripe|redsys|cobros? online/',
        'reservas'     => '/\breservas?\b|\bcitas?\b/',
        'multiidioma'  => '/multiidioma|multi-idioma|varios idiomas|bilingue/',
        'seo'          => '/\bseo\b|posicionamiento/',
        'blog'         => '/\bblog\b|noticias/',
        'area_privada' => '/area privada|zona privada|login|intranet|acceso de clientes/',
        'chat'         => '/\bchat\b|whatsapp/',
        'newsletter'   => '/newsletter|boletin/',
        'migracion'    => '/migracion|migrar/',
        'diseno'       => '/\bbranding\b|identidad (visual|corporativa)|logotipo|\blogo\b/',
    ];
    foreach ($mapa as $f => $re) {
        if (preg_match($re, $n)) $out['features'][] = $f;
    }
    // La pasarela como feature no aplica si el plan ya es ecommerce (ya la trae de serie)
    if ($out['tipo'] === 'ecommerce') {
        $out['features'] = array_values(array_diff($out['features'], ['pasarela']));
    }

    // --- Contexto («para una clínica») ---
    if (preg_match('/\bpara (?:una?|el|la|los|las)\s+([a-zñáéíóúü0-9][a-zñáéíóúü0-9 \-]{2,40}?)(?:[,.;]|\s+(?:la|lo|que|con|y)\s|$)/u', strtolower($texto), $m)) {
        $ctx = trim($m[1]);
        // descartar capturas que son en realidad el plazo («para el 15 de septiembre»)
        if (!preg_match('/^\d/', $ctx) && strpos($ctx, 'semana') === false) $out['contexto'] = $ctx;
    }

    return $out;
}

/* ============================================================
 * Planificador: horas → duraciones → offsets laborables
 * ============================================================ */

/** Aplana las tareas de una iniciativa (referencias) en orden de listas. */
function _pj_ai_tareas_flat(array &$iniciativa): array
{
    $refs = [];
    foreach ($iniciativa['listas'] as $li => $lista) {
        foreach ($lista['tareas'] as $ti => $tarea) {
            $refs[] = [$li, $ti];
        }
    }
    return $refs;
}

/**
 * Calcula duraciones, offsets laborables, estimación y avisos sobre el draft.
 * Modifica $draft in-place. $plazoSemanas: plazo pedido por el usuario o null.
 */
function _pj_ai_planificar(array &$draft, ?float $plazoSemanas): void
{
    $hpd  = (float)_pj_ai_setting('horas_dia_efectivas', 6);
    if ($hpd <= 0) $hpd = 6;
    $devs = max(1, (int)($draft['devs'] ?? 1));

    // 1) Duraciones por tarea + horas totales
    $totalHoras = 0.0;
    foreach ($draft['iniciativas'] as &$ini) {
        foreach ($ini['listas'] as &$lista) {
            foreach ($lista['tareas'] as &$tarea) {
                $h = max(0.5, (float)($tarea['horas'] ?? 2));
                $tarea['horas'] = $h;
                $tarea['duracion_dias'] = max(1, (int)ceil($h / $hpd));
                $totalHoras += $h;
            }
        }
    }
    unset($ini, $lista, $tarea);

    // 2) Estimación honesta: horas / (devs × horas_día × 5) redondeada a 0,5 arriba
    $estim = $totalHoras / ($devs * $hpd * 5);
    $estim = ceil($estim * 2) / 2;
    $draft['estimacion_semanas'] = max(0.5, $estim);

    // 3) Offsets: secuencial por dependencias dentro de cada iniciativa;
    //    iniciativas en paralelo parcial (solape 30%) si hay más de un dev.
    $iniStart = 0;
    $prevStart = 0;
    $prevEnd = 0;
    $spanMax = 0;
    foreach ($draft['iniciativas'] as $k => &$ini) {
        if ($k > 0) {
            $prevDur = max(1, $prevEnd - $prevStart);
            $iniStart = ($devs > 1)
                ? $prevStart + (int)ceil($prevDur * 0.7)   // solape del 30%
                : $prevEnd;
        }
        $refs = _pj_ai_tareas_flat($ini);
        $ends = [];   // fin por índice aplanado
        $cursor = $iniStart;
        foreach ($refs as $idx => [$li, $ti]) {
            $t = &$ini['listas'][$li]['tareas'][$ti];
            $dur = max(1, (int)($t['duracion_dias'] ?? 1));
            $inicio = $cursor;
            $deps = array_values(array_filter(
                array_map('intval', (array)($t['depende_de'] ?? [])),
                fn($d) => $d >= 0 && $d < $idx
            ));
            $t['depende_de'] = $deps;
            foreach ($deps as $d) {
                if (isset($ends[$d])) $inicio = max($inicio, $ends[$d]);
            }
            $t['offset_dias'] = $inicio;
            $ends[$idx] = $inicio + $dur;
            $cursor = max($cursor, $ends[$idx]); // secuencial dentro de la iniciativa
            unset($t);
        }
        $iniEnd = $ends ? max($ends) : $iniStart;
        $prevStart = $iniStart;
        $prevEnd   = $iniEnd;
        $spanMax   = max($spanMax, $iniEnd);
    }
    unset($ini);

    // 4) Plazo del usuario: comprimir si es menor que el plan natural
    $draft['avisos'] = array_values(array_filter(
        (array)($draft['avisos'] ?? []),
        fn($a) => strpos(_pj_ai_norm((string)$a), 'no parece realista') === false
    ));
    $draft['plazo_usuario_semanas'] = $plazoSemanas !== null ? (float)$plazoSemanas : null;

    $spanFinal = $spanMax;
    if ($plazoSemanas !== null && $plazoSemanas > 0) {
        $plazoDias = (int)round($plazoSemanas * 5); // días laborables
        if ($plazoSemanas < $draft['estimacion_semanas']) {
            $sem = rtrim(rtrim(number_format($plazoSemanas, 1, ',', '.'), '0'), ',');
            $est = rtrim(rtrim(number_format($draft['estimacion_semanas'], 1, ',', '.'), '0'), ',');
            $draft['avisos'][] = "El plazo de {$sem} semanas no parece realista para este alcance con {$devs} " .
                ($devs === 1 ? 'desarrollador' : 'desarrolladores') .
                ": la estimación honesta es {$est} semanas. Se ha comprimido el plan, pero considera recortar alcance o añadir recursos.";
        }
        if ($spanMax > 0 && $plazoDias !== $spanMax) {
            $f = $plazoDias / $spanMax;
            foreach ($draft['iniciativas'] as &$ini) {
                foreach ($ini['listas'] as &$lista) {
                    foreach ($lista['tareas'] as &$t) {
                        $t['offset_dias']   = max(0, (int)floor($t['offset_dias'] * $f));
                        $t['duracion_dias'] = max(1, (int)round($t['duracion_dias'] * $f));
                    }
                }
            }
            unset($ini, $lista, $t);
            $spanFinal = $plazoDias;
        }
    }

    // 5) Hitos: por fracción de plan (plantilla) o reescalados al span final
    foreach ($draft['hitos'] as &$h) {
        if (isset($h['pos'])) {
            $h['offset_dias'] = (int)round(max(0.0, min(1.0, (float)$h['pos'])) * $spanFinal);
            unset($h['pos']);
        } else {
            $off = max(0, (int)($h['offset_dias'] ?? 0));
            $h['offset_dias'] = ($spanMax > 0 && $spanFinal !== $spanMax)
                ? (int)round($off * $spanFinal / $spanMax)
                : min($off, $spanFinal);
        }
    }
    unset($h);
}

/* ============================================================
 * 4. Validación + normalización del draft
 * ============================================================ */

/**
 * Valida y NORMALIZA in-place la estructura del plan.
 * Devuelve false solo si es irrecuperable (sin iniciativas o sin tareas).
 */
function pj_ai_validar_estructura(array &$draft): bool
{
    $colores = _pj_ai_colores();
    $estados = ['por_hacer', 'en_curso', 'en_revision', 'hecho'];

    $str = function ($v, int $max, string $def = ''): string {
        $v = is_scalar($v) ? trim((string)$v) : $def;
        return mb_strlen($v) > $max ? mb_substr($v, 0, $max) : $v;
    };

    $draft['titulo_sugerido'] = $str($draft['titulo_sugerido'] ?? 'Nuevo proyecto', 150, 'Nuevo proyecto');
    $tiposValidos = ['web', 'crm', 'automatizacion', 'ecommerce', 'app', 'marketing', 'general'];
    $draft['tipo'] = in_array($draft['tipo'] ?? '', $tiposValidos, true) ? $draft['tipo'] : 'general';
    $draft['objetivo'] = $str($draft['objetivo'] ?? '', 1000);
    $draft['devs'] = max(1, min(50, (int)($draft['devs'] ?? 1)));
    $draft['estimacion_semanas'] = max(0.5, round((float)($draft['estimacion_semanas'] ?? 1) * 2) / 2);
    $draft['plazo_usuario_semanas'] = isset($draft['plazo_usuario_semanas']) && $draft['plazo_usuario_semanas'] !== null
        ? max(0.5, (float)$draft['plazo_usuario_semanas']) : null;
    $draft['motor'] = in_array($draft['motor'] ?? '', ['llm', 'heuristico'], true) ? $draft['motor'] : 'heuristico';
    $draft['avisos'] = array_values(array_filter(array_map(
        fn($a) => $str($a, 500), (array)($draft['avisos'] ?? [])
    ), fn($a) => $a !== ''));
    $fi = (string)($draft['fecha_inicio'] ?? '');
    $draft['fecha_inicio'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fi) ? $fi : date('Y-m-d');

    if (!is_array($draft['iniciativas'] ?? null)) return false;

    $totalTareas = 0;
    $inis = [];
    foreach ((array)$draft['iniciativas'] as $ini) {
        if (!is_array($ini)) continue;
        $nombre = $str($ini['nombre'] ?? '', 150);
        if ($nombre === '') continue;
        $color = in_array($ini['color'] ?? '', $colores, true) ? $ini['color'] : 'indigo';

        $listas = [];
        $flatCount = 0;
        foreach ((array)($ini['listas'] ?? []) as $lista) {
            if (!is_array($lista)) continue;
            $lnombre = $str($lista['nombre'] ?? 'Tareas', 150, 'Tareas');
            if ($lnombre === '') $lnombre = 'Tareas';
            $tareas = [];
            foreach ((array)($lista['tareas'] ?? []) as $t) {
                if (!is_array($t)) {
                    if (is_string($t) && trim($t) !== '') $t = ['titulo' => $t];
                    else continue;
                }
                $titulo = $str($t['titulo'] ?? '', 200);
                if ($titulo === '') continue;
                $tarea = [
                    'titulo'        => $titulo,
                    'horas'         => max(0.5, round((float)($t['horas'] ?? 2), 1)),
                    'offset_dias'   => max(0, (int)($t['offset_dias'] ?? 0)),
                    'duracion_dias' => max(1, (int)($t['duracion_dias'] ?? 1)),
                    'depende_de'    => array_values(array_unique(array_filter(
                        array_map('intval', (array)($t['depende_de'] ?? [])),
                        fn($d) => $d >= 0
                    ))),
                    'subtareas'     => array_values(array_filter(array_map(
                        function ($s) use ($str) {
                            if (is_array($s)) $s = $s['titulo'] ?? '';
                            return $str($s, 200);
                        },
                        (array)($t['subtareas'] ?? [])
                    ), fn($s) => $s !== '')),
                ];
                if (isset($t['estado']) && in_array($t['estado'], $estados, true)) {
                    $tarea['estado'] = $t['estado'];
                }
                $tareas[] = $tarea;
                $flatCount++;
            }
            if ($tareas) $listas[] = ['nombre' => $lnombre, 'tareas' => $tareas];
        }
        if (!$listas) continue;

        // depende_de: índices válidos dentro de la iniciativa (aplanado) y solo hacia atrás
        $idx = 0;
        foreach ($listas as &$lista) {
            foreach ($lista['tareas'] as &$t) {
                $t['depende_de'] = array_values(array_filter(
                    $t['depende_de'],
                    fn($d) => $d < $idx && $d < $flatCount
                ));
                $idx++;
            }
        }
        unset($lista, $t);

        $inis[] = ['nombre' => $nombre, 'color' => $color, 'listas' => $listas];
        $totalTareas += $flatCount;
    }
    $draft['iniciativas'] = $inis;

    $hitos = [];
    foreach ((array)($draft['hitos'] ?? []) as $h) {
        if (!is_array($h)) continue;
        $nombre = $str($h['nombre'] ?? '', 150);
        if ($nombre === '') continue;
        $hitos[] = [
            'nombre'      => $nombre,
            'tipo'        => in_array($h['tipo'] ?? '', ['entrega', 'hito'], true) ? $h['tipo'] : 'hito',
            'offset_dias' => max(0, (int)($h['offset_dias'] ?? 0)),
        ];
    }
    $draft['hitos'] = $hitos;

    return $totalTareas > 0 && count($inis) > 0;
}

/* ============================================================
 * 3. ⭐ Generación de plan (LLM → fallback heurístico)
 * ============================================================ */

/** Schema compacto + ejemplo para el prompt del LLM. */
function _pj_ai_schema_prompt(): string
{
    return <<<TXT
Responde EXCLUSIVAMENTE con un JSON válido (sin comentarios ni texto fuera del JSON) con este schema exacto:
{
  "titulo_sugerido": "string",
  "tipo": "web|crm|automatizacion|ecommerce|app|marketing|general",
  "objetivo": "string (1-2 frases, español)",
  "devs": entero>=1,
  "plazo_usuario_semanas": numero o null,
  "avisos": ["string"],
  "iniciativas": [
    {"nombre":"string","color":"indigo|emerald|amber|rose|sky|violet|slate",
     "listas":[{"nombre":"string","tareas":[
       {"titulo":"string","horas":numero,"depende_de":[indices de tarea previos dentro de la MISMA iniciativa],"subtareas":["string"]}
     ]}]}
  ],
  "hitos": [{"nombre":"string","tipo":"entrega|hito","pos":numero 0..1 (posición relativa en el plan)}]
}
Ejemplo mínimo:
{"titulo_sugerido":"Web para clínica","tipo":"web","objetivo":"Crear una web corporativa.","devs":2,"plazo_usuario_semanas":6,"avisos":[],"iniciativas":[{"nombre":"Diseño","color":"indigo","listas":[{"nombre":"Diseño","tareas":[{"titulo":"Briefing","horas":4,"depende_de":[],"subtareas":[]},{"titulo":"Diseño UI","horas":16,"depende_de":[0],"subtareas":["Home","Interiores"]}]}]}],"hitos":[{"nombre":"Kickoff","tipo":"hito","pos":0},{"nombre":"Puesta en producción","tipo":"entrega","pos":1}]}
Reglas: 3-5 iniciativas realistas con tareas y horas honestas; incluye subtareas en 3-4 tareas grandes; 2-4 hitos; todo en español.
TXT;
}

/**
 * ⭐ Genera un plan de proyecto desde texto libre. SIEMPRE devuelve un plan válido.
 * $params opcional: plazo_semanas, devs, tipo, fecha_inicio.
 */
function pj_ai_generar_plan(string $texto, array $params = []): array
{
    $texto = trim($texto);
    $parse = _pj_ai_parse_texto($texto);

    $plazo = isset($params['plazo_semanas']) && $params['plazo_semanas'] !== '' && $params['plazo_semanas'] !== null
        ? (float)$params['plazo_semanas'] : $parse['plazo_semanas'];
    $devs = isset($params['devs']) && (int)$params['devs'] > 0 ? (int)$params['devs'] : ($parse['devs'] ?? 1);
    $tipo = !empty($params['tipo']) ? (string)$params['tipo'] : $parse['tipo'];
    $fechaInicio = !empty($params['fecha_inicio']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['fecha_inicio'])
        ? $params['fecha_inicio'] : date('Y-m-d');

    // ---------- 1) Intento LLM ----------
    if ($texto !== '' && pj_ai_available()) {
        $sys = "Eres un director de proyectos senior de una agencia de desarrollo en España. "
             . "A partir de la descripción del usuario, genera un plan de proyecto completo y realista.\n\n"
             . _pj_ai_schema_prompt();
        $res = pj_ai_llm(
            [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => "Descripción del proyecto:\n" . $texto .
                    ($devs > 1 ? "\nEquipo: {$devs} desarrolladores." : '') .
                    ($plazo !== null ? "\nPlazo deseado: {$plazo} semanas." : '')],
            ],
            ['temperature' => (float)_pj_ai_setting('ia_temperatura', 0.4), 'max_tokens' => 4000, 'task' => 'proyectos_plan']
        );
        if ($res['ok']) {
            $data = _pj_ai_json_decode($res['content']);
            if (is_array($data)) {
                $data['devs'] = max(1, (int)($data['devs'] ?? $devs));
                $data['fecha_inicio'] = $fechaInicio;
                $data['motor'] = 'llm';
                if (pj_ai_validar_estructura($data)) {
                    $plazoLlm = $data['plazo_usuario_semanas'] ?? $plazo;
                    _pj_ai_planificar($data, $plazoLlm !== null ? (float)$plazoLlm : null);
                    pj_ai_validar_estructura($data);
                    $data['motor'] = 'llm';
                    return ['ok' => true, 'draft' => $data];
                }
            }
        }
        // cualquier fallo → fallback heurístico silencioso
    }

    // ---------- 2) Motor heurístico ----------
    $plantillas = _pj_ai_plantillas_base();
    $base = $plantillas[$tipo] ?? $plantillas['general'];

    $tipoLabels = [
        'web' => 'Web', 'ecommerce' => 'Tienda online', 'crm' => 'Implantación CRM',
        'automatizacion' => 'Automatización de procesos', 'app' => 'App móvil',
        'marketing' => 'Campaña de marketing', 'general' => 'Proyecto',
    ];
    $titulo = $tipoLabels[$tipo] ?? 'Proyecto';
    if (!empty($parse['contexto'])) $titulo .= ' para ' . $parse['contexto'];

    $labels = _pj_ai_features_labels();
    $featTxt = array_values(array_intersect_key($labels, array_flip($parse['features'])));
    $objetivo = $tipoLabels[$tipo] ?? 'Proyecto';
    $objetivo = ($tipo === 'general' && $texto !== '')
        ? 'Proyecto: ' . (mb_strlen($texto) > 220 ? mb_substr($texto, 0, 220) . '…' : $texto)
        : 'Desarrollar ' . strtolower($tipoLabels[$tipo] ?? 'el proyecto') .
          (!empty($parse['contexto']) ? ' para ' . $parse['contexto'] : '') .
          ($featTxt ? ', incluyendo ' . implode(', ', $featTxt) : '') . '.';

    $draft = [
        'titulo_sugerido'       => $titulo,
        'tipo'                  => $tipo,
        'objetivo'              => $objetivo,
        'fecha_inicio'          => $fechaInicio,
        'estimacion_semanas'    => 1,
        'plazo_usuario_semanas' => $plazo,
        'devs'                  => max(1, (int)$devs),
        'avisos'                => [],
        'motor'                 => 'heuristico',
        'iniciativas'           => $base['iniciativas'],
        'hitos'                 => $base['hitos'],
    ];

    // Features → tareas concretas en la fase adecuada
    $featTareas = _pj_ai_features_tareas();
    foreach ($parse['features'] as $feature) {
        foreach ($featTareas[$feature] ?? [] as [$faseRe, $tit, $horas, $sub]) {
            // evitar duplicados (p. ej. la plantilla web ya trae SEO)
            $ya = false;
            foreach ($draft['iniciativas'] as $ini) {
                foreach ($ini['listas'] as $lista) {
                    foreach ($lista['tareas'] as $t) {
                        if (_pj_ai_match_difuso($tit, $t['titulo']) >= 0.8) { $ya = true; break 3; }
                    }
                }
            }
            if ($ya) continue;

            $destino = null;
            foreach ($draft['iniciativas'] as $k => $ini) {
                if (preg_match('/' . $faseRe . '/', _pj_ai_norm($ini['nombre']))) { $destino = $k; break; }
            }
            if ($destino === null) $destino = min(1, count($draft['iniciativas']) - 1);
            $nTareas = count($draft['iniciativas'][$destino]['listas'][0]['tareas'] ?? []);
            $draft['iniciativas'][$destino]['listas'][0]['tareas'][] = [
                'titulo' => $tit, 'horas' => $horas,
                'depende_de' => $nTareas > 0 ? [0] : [],
                'subtareas' => $sub,
            ];
        }
    }

    _pj_ai_planificar($draft, $plazo);
    pj_ai_validar_estructura($draft);
    $draft['motor'] = 'heuristico';

    return ['ok' => true, 'draft' => $draft];
}

/* ============================================================
 * 5. Iteración del plan en lenguaje natural
 * ============================================================ */

/** Tareas genéricas/específicas para «añade una fase de X». */
function _pj_ai_fase_tareas(string $tema): array
{
    $n = _pj_ai_norm($tema);
    $catalogo = [
        'pruebas' => [
            ['Plan de pruebas y casos de test', 4], ['Ejecución de pruebas funcionales', 8],
            ['Corrección de incidencias', 6], ['Pruebas de regresión final', 4],
        ],
        'seo' => [
            ['Auditoría SEO inicial', 4], ['Optimización on-page (metas, headings, sitemap)', 6],
            ['Optimización de velocidad de carga', 6], ['Informe de posicionamiento', 3],
        ],
        'formacion' => [
            ['Preparación de material de formación', 4], ['Sesión de formación con el equipo', 4],
            ['Resolución de dudas y seguimiento', 3],
        ],
        'mantenimiento' => [
            ['Definición del plan de mantenimiento', 3], ['Configuración de copias de seguridad', 3],
            ['Monitorización y alertas', 4], ['Actualizaciones y parches', 4],
        ],
        'diseno' => [
            ['Investigación y referencias visuales', 4], ['Propuestas de diseño', 10],
            ['Revisión con el cliente', 3], ['Ajustes finales del diseño', 5],
        ],
        'contenido' => [
            ['Inventario y plan de contenidos', 4], ['Redacción de contenidos', 10],
            ['Revisión editorial y carga', 6],
        ],
        'seguridad' => [
            ['Auditoría de seguridad', 6], ['Endurecimiento de configuración (hardening)', 6],
            ['Gestión de accesos y permisos', 4], ['Informe y plan de acción', 3],
        ],
    ];
    foreach ($catalogo as $clave => $tareas) {
        if (strpos($n, $clave) !== false || _pj_ai_match_difuso($clave, $n) >= 0.5) {
            return $tareas;
        }
    }
    $temaTxt = trim($tema) !== '' ? trim($tema) : 'la nueva fase';
    return [
        ['Definir alcance de ' . $temaTxt, 4],
        ['Ejecutar trabajos de ' . $temaTxt, 8],
        ['Revisión y ajustes de ' . $temaTxt, 4],
    ];
}

/**
 * Aplica una instrucción en lenguaje natural sobre el draft.
 * Devuelve ['ok'=>bool,'draft'=>array,'mensaje'=>string].
 */
function pj_ai_iterar_plan(array $draft, string $instruccion): array
{
    $instruccion = trim($instruccion);
    pj_ai_validar_estructura($draft);
    $motorPrevio = $draft['motor'] ?? 'heuristico';
    $n = _pj_ai_norm($instruccion);

    // ---------- Intento LLM ----------
    if ($instruccion !== '' && pj_ai_available()) {
        $sys = "Eres un director de proyectos. Recibes un plan en JSON y una instrucción del usuario. "
             . "Aplica la instrucción y devuelve el plan COMPLETO modificado.\n\n" . _pj_ai_schema_prompt();
        $res = pj_ai_llm(
            [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => "Plan actual:\n" . json_encode($draft, JSON_UNESCAPED_UNICODE)
                    . "\n\nInstrucción: " . $instruccion],
            ],
            ['temperature' => (float)_pj_ai_setting('ia_temperatura', 0.4), 'max_tokens' => 4000, 'task' => 'proyectos_iterar']
        );
        if ($res['ok']) {
            $data = _pj_ai_json_decode($res['content']);
            if (is_array($data)) {
                $data['fecha_inicio'] = $draft['fecha_inicio'];
                $data['devs'] = max(1, (int)($data['devs'] ?? $draft['devs']));
                if (pj_ai_validar_estructura($data)) {
                    $plazoNuevo = isset($data['plazo_usuario_semanas']) && $data['plazo_usuario_semanas'] !== null
                        ? (float)$data['plazo_usuario_semanas']
                        : ($draft['plazo_usuario_semanas'] ?? null);
                    _pj_ai_planificar($data, $plazoNuevo);
                    pj_ai_validar_estructura($data);
                    $data['motor'] = 'llm';
                    return ['ok' => true, 'draft' => $data, 'mensaje' => 'He aplicado la instrucción con el motor IA.'];
                }
            }
        }
        // si el LLM falla → heurístico silencioso
    }

    // ---------- Heurístico ----------
    $mensaje = '';
    $plazo = $draft['plazo_usuario_semanas'] ?? null;
    $replanificar = true;

    // «acórtalo a N semanas» / «alárgalo a N»
    if (preg_match('/(acorta(?:lo|la)?|alarga(?:lo|la)?|ajusta(?:lo|la)?|comprime(?:lo|la)?)\s*(?:el plan\s*)?a\s*(\d+(?:[.,]\d+)?|dos|tres|cuatro|cinco|seis|siete|ocho)\s*(semanas?)?/', $n, $m)) {
        $v = _pj_ai_num($m[2]);
        $plazo = $v !== null ? (float)$v : (float)str_replace(',', '.', $m[2]);
        $mensaje = 'He ajustado el plan a ' . rtrim(rtrim(number_format($plazo, 1, ',', '.'), '0'), ',') . ' semanas y recalculado las fechas.';
    }
    // «añade N desarrolladores» / «somos N»
    elseif (preg_match('/anade\s+(\d+|un|una|dos|tres|cuatro)\s*(desarrolladores?|devs?|personas?|programadores?)/', $n, $m)) {
        $extra = _pj_ai_num($m[1]) ?? 1;
        $draft['devs'] = max(1, (int)$draft['devs'] + $extra);
        $mensaje = 'He añadido ' . $extra . ($extra === 1 ? ' desarrollador' : ' desarrolladores') . ' al equipo (ahora ' . $draft['devs'] . ') y recalculado la estimación.';
    } elseif (preg_match('/\bsomos\s+(\d+|dos|tres|cuatro|cinco|seis)\b/', $n, $m)) {
        $draft['devs'] = max(1, _pj_ai_num($m[1]) ?? (int)$m[1]);
        $mensaje = 'Equipo actualizado a ' . $draft['devs'] . ' personas; estimación recalculada.';
    }
    // «renombra X a Y»
    elseif (preg_match('/renombra\s+(?:la fase\s+)?(?:de\s+)?["«]?(.+?)["»]?\s+a\s+["«]?(.+?)["»]?$/u', $instruccion, $m)) {
        $de = trim($m[1]); $a = trim($m[2]);
        $hecho = false;
        foreach ($draft['iniciativas'] as &$ini) {
            if (_pj_ai_match_difuso($de, $ini['nombre']) >= 0.5) {
                $mensaje = 'He renombrado la fase «' . $ini['nombre'] . '» a «' . $a . '».';
                $ini['nombre'] = $a;
                $hecho = true;
                break;
            }
        }
        unset($ini);
        if (!$hecho) {
            foreach ($draft['iniciativas'] as &$ini) {
                foreach ($ini['listas'] as &$lista) {
                    foreach ($lista['tareas'] as &$t) {
                        if (_pj_ai_match_difuso($de, $t['titulo']) >= 0.6) {
                            $mensaje = 'He renombrado la tarea «' . $t['titulo'] . '» a «' . $a . '».';
                            $t['titulo'] = $a;
                            $hecho = true;
                            break 3;
                        }
                    }
                }
            }
            unset($ini, $lista, $t);
        }
        if (!$hecho) {
            return ['ok' => false, 'draft' => $draft, 'mensaje' => 'No he encontrado «' . $de . '» en el plan para renombrarlo.'];
        }
        $replanificar = false;
    }
    // «quita / elimina la fase|la parte de|lo de X»
    elseif (preg_match('/(?:quita|elimina|borra)\s+(?:la fase\s+(?:de\s+)?|la parte de\s+|lo de\s+|las? tareas? de\s+|el\s+|la\s+)?(.+)$/u', $instruccion, $m)
            && preg_match('/^(quita|elimina|borra)/', $n)) {
        $objetivo = trim($m[1]);
        $mejorIdx = null; $mejorScore = 0.0;
        foreach ($draft['iniciativas'] as $k => $ini) {
            $score = _pj_ai_match_difuso($objetivo, $ini['nombre']);
            if ($score > $mejorScore) { $mejorScore = $score; $mejorIdx = $k; }
        }
        if ($mejorIdx !== null && $mejorScore >= 0.5 && count($draft['iniciativas']) > 1) {
            $nombre = $draft['iniciativas'][$mejorIdx]['nombre'];
            array_splice($draft['iniciativas'], $mejorIdx, 1);
            $mensaje = 'He eliminado la fase «' . $nombre . '» y recalculado el plan.';
        } else {
            // match difuso por tareas
            $eliminadas = [];
            foreach ($draft['iniciativas'] as &$ini) {
                foreach ($ini['listas'] as &$lista) {
                    $flatBase = 0; // recalcular depende_de tras el filtrado lo hace el validador
                    $lista['tareas'] = array_values(array_filter($lista['tareas'], function ($t) use ($objetivo, &$eliminadas) {
                        if (_pj_ai_match_difuso($objetivo, $t['titulo']) >= 0.55) {
                            $eliminadas[] = $t['titulo'];
                            return false;
                        }
                        return true;
                    }));
                    unset($flatBase);
                }
                $ini['listas'] = array_values(array_filter($ini['listas'], fn($l) => !empty($l['tareas'])));
            }
            unset($ini, $lista);
            $draft['iniciativas'] = array_values(array_filter($draft['iniciativas'], fn($i) => !empty($i['listas'])));
            if (!$eliminadas) {
                return ['ok' => false, 'draft' => $draft, 'mensaje' => 'No he encontrado nada en el plan que encaje con «' . $objetivo . '».'];
            }
            // Las dependencias por índice dejan de ser fiables tras quitar tareas: se resetean y se re-secuencia.
            foreach ($draft['iniciativas'] as &$ini) {
                foreach ($ini['listas'] as &$lista) {
                    foreach ($lista['tareas'] as &$t) $t['depende_de'] = [];
                }
            }
            unset($ini, $lista, $t);
            $mensaje = 'He eliminado ' . count($eliminadas) . ' tarea(s): ' . implode(', ', array_map(fn($x) => '«' . $x . '»', array_slice($eliminadas, 0, 4)))
                     . (count($eliminadas) > 4 ? '…' : '') . '. Fechas recalculadas.';
        }
    }
    // «añade (una)? fase de X»
    elseif (preg_match('/anade\s+(?:una\s+)?(?:fase|etapa|iniciativa)\s+(?:de\s+|para\s+)?(.+)$/u', $n, $m)) {
        // recuperar el tema con la capitalización original
        $tema = trim($m[1]);
        if (preg_match('/(?:fase|etapa|iniciativa)\s+(?:de\s+|para\s+)?(.+)$/iu', $instruccion, $mo)) $tema = trim($mo[1]);
        $tareas = [];
        foreach (_pj_ai_fase_tareas($tema) as $i => [$titulo, $horas]) {
            $tareas[] = ['titulo' => $titulo, 'horas' => $horas, 'depende_de' => $i > 0 ? [$i - 1] : [], 'subtareas' => []];
        }
        $usados = array_column($draft['iniciativas'], 'color');
        $color = 'slate';
        foreach (_pj_ai_colores() as $c) {
            if (!in_array($c, $usados, true)) { $color = $c; break; }
        }
        $nombreFase = 'Fase de ' . $tema;
        if (preg_match('/^(pruebas|seo|formacion|mantenimiento|diseno|contenido|seguridad)/', _pj_ai_norm($tema))) {
            $mapaNombre = ['pruebas' => 'Pruebas y QA', 'seo' => 'SEO y posicionamiento', 'formacion' => 'Formación',
                           'mantenimiento' => 'Mantenimiento', 'diseno' => 'Diseño', 'contenido' => 'Contenido', 'seguridad' => 'Seguridad'];
            foreach ($mapaNombre as $clave => $nom) {
                if (strpos(_pj_ai_norm($tema), $clave) === 0) { $nombreFase = $nom; break; }
            }
        }
        $draft['iniciativas'][] = ['nombre' => $nombreFase, 'color' => $color,
            'listas' => [['nombre' => 'Tareas', 'tareas' => $tareas]]];
        $mensaje = 'He añadido la fase «' . $nombreFase . '» con ' . count($tareas) . ' tareas y recalculado el plan.';
    }
    // «más detalle en X» → subtareas
    elseif (preg_match('/mas detalle (?:en|de|para)\s+(.+)$/u', $n, $m)) {
        $objetivo = trim($m[1]);
        $tocadas = 0;
        foreach ($draft['iniciativas'] as &$ini) {
            $esLaFase = _pj_ai_match_difuso($objetivo, $ini['nombre']) >= 0.5;
            foreach ($ini['listas'] as &$lista) {
                foreach ($lista['tareas'] as &$t) {
                    $esLaTarea = _pj_ai_match_difuso($objetivo, $t['titulo']) >= 0.6;
                    if (($esLaFase || $esLaTarea) && empty($t['subtareas']) && (float)$t['horas'] >= 6) {
                        $t['subtareas'] = [
                            'Preparación: ' . $t['titulo'],
                            'Ejecución: ' . $t['titulo'],
                            'Revisión y cierre: ' . $t['titulo'],
                        ];
                        $tocadas++;
                    }
                }
            }
        }
        unset($ini, $lista, $t);
        if ($tocadas === 0) {
            return ['ok' => false, 'draft' => $draft, 'mensaje' => 'No he encontrado tareas de «' . $objetivo . '» que se puedan detallar más (busco tareas de 6h o más sin subtareas).'];
        }
        $mensaje = 'He desglosado ' . $tocadas . ' tarea(s) de «' . $objetivo . '» en subtareas.';
        $replanificar = false;
    } else {
        return [
            'ok' => false,
            'draft' => $draft,
            'mensaje' => 'No he entendido la instrucción. Puedo: «añade una fase de X», «quita la parte de X», '
                . '«acórtalo a N semanas», «alárgalo a N semanas», «añade N desarrolladores», «somos N», '
                . '«renombra X a Y» y «más detalle en X».',
        ];
    }

    if ($replanificar) _pj_ai_planificar($draft, $plazo);
    pj_ai_validar_estructura($draft);
    $draft['motor'] = $motorPrevio;

    return ['ok' => true, 'draft' => $draft, 'mensaje' => $mensaje];
}

/* ============================================================
 * Datos reales del proyecto (soporte de 6-9)
 * ============================================================ */

/** Snapshot compacto del proyecto para textos y chat. Fechas calculadas en PHP. */
function _pj_ai_datos_proyecto(\PDO $pdo, int $pid): ?array
{
    try {
        $st = $pdo->prepare("SELECT * FROM pj_proyectos WHERE id = ?");
        $st->execute([$pid]);
        $proy = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$proy) return null;

        $hoy = date('Y-m-d');
        $hace7 = date('Y-m-d', strtotime('-7 days'));
        $en30 = date('Y-m-d', strtotime('+30 days'));

        $q = function (string $sql, array $p) use ($pdo) {
            $st = $pdo->prepare($sql);
            $st->execute($p);
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        };

        $tareas = $q("SELECT id, titulo, estado, prioridad, fecha_limite, asignado_user_id, parent_id, completada_at, horas_estimadas
                      FROM pj_tareas WHERE proyecto_id = ?", [$pid]);
        $principales = array_values(array_filter($tareas, fn($t) => empty($t['parent_id'])));
        $vencidas = array_values(array_filter($principales, fn($t) =>
            $t['estado'] !== 'hecho' && !empty($t['fecha_limite']) && $t['fecha_limite'] < $hoy));
        $completadasSemana = array_values(array_filter($tareas, fn($t) =>
            $t['estado'] === 'hecho' && !empty($t['completada_at']) && substr((string)$t['completada_at'], 0, 10) >= $hace7));

        $hitos = $q("SELECT id, nombre, tipo, fecha_objetivo, estado FROM pj_hitos WHERE proyecto_id = ? ORDER BY fecha_objetivo", [$pid]);
        $hitosProximos = array_values(array_filter($hitos, fn($h) =>
            !in_array($h['estado'], ['entregado', 'aprobado'], true)
            && !empty($h['fecha_objetivo']) && $h['fecha_objetivo'] >= $hoy && $h['fecha_objetivo'] <= $en30));
        // hito en riesgo: pendiente con tareas no hechas cuya fecha límite supera la del hito
        $hitosRiesgo = [];
        foreach ($hitosProximos as $h) {
            foreach ($principales as $t) {
                if ($t['estado'] !== 'hecho' && !empty($t['fecha_limite']) && $t['fecha_limite'] > $h['fecha_objetivo']) {
                    $hitosRiesgo[] = $h;
                    break;
                }
            }
        }

        $riesgosAltos = $q("SELECT id, descripcion, nivel, estado FROM pj_riesgos WHERE proyecto_id = ? AND nivel >= 6 AND estado <> 'cerrado'", [$pid]);

        return [
            'proyecto'           => $proy,
            'tareas'             => $tareas,
            'principales'        => $principales,
            'vencidas'           => $vencidas,
            'completadas_semana' => $completadasSemana,
            'hitos'              => $hitos,
            'hitos_proximos'     => $hitosProximos,
            'hitos_riesgo'       => $hitosRiesgo,
            'riesgos_altos'      => $riesgosAltos,
            'hoy'                => $hoy,
        ];
    } catch (\Throwable $e) {
        return null;
    }
}

/** Formatea fecha ISO → es-ES usando pj_date_es si existe. */
function _pj_ai_fecha_es(?string $iso): string
{
    if (!$iso) return '—';
    if (function_exists('pj_date_es')) return pj_date_es($iso);
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y', $ts) : (string)$iso;
}

/* ============================================================
 * 6. Resumen de estado en lenguaje natural
 * ============================================================ */

/** Devuelve ['ok'=>bool,'texto'=>string] con párrafos es-ES desde datos reales. */
function pj_ai_resumen_estado(\PDO $pdo, int $pid): array
{
    $d = _pj_ai_datos_proyecto($pdo, $pid);
    if ($d === null) return ['ok' => false, 'texto' => 'No se ha encontrado el proyecto o no hay datos suficientes.'];

    $p = $d['proyecto'];
    $parr = [];

    // Avance global
    $avance = null;
    if (function_exists('pj_avance_proyecto')) {
        try { $avance = pj_avance_proyecto($pdo, $pid); } catch (\Throwable $e) {}
    }
    $nTot = count($d['principales']);
    $nHechas = count(array_filter($d['principales'], fn($t) => $t['estado'] === 'hecho'));
    $intro = 'El proyecto «' . $p['nombre'] . '» está en fase de ' . str_replace('_', ' ', (string)$p['fase']) . '.';
    if ($avance !== null) {
        $intro .= ' El avance global es del ' . round((float)$avance) . ' %';
        $intro .= $nTot > 0 ? " ({$nHechas} de {$nTot} tareas completadas)." : '.';
    } elseif ($nTot > 0) {
        $intro .= " Se han completado {$nHechas} de {$nTot} tareas.";
    }
    $parr[] = $intro;

    // Actividad semanal + vencidas
    $nSem = count($d['completadas_semana']);
    $nVen = count($d['vencidas']);
    $frase = $nSem > 0
        ? 'Esta semana se ' . ($nSem === 1 ? 'completó 1 tarea' : "completaron {$nSem} tareas") . '.'
        : 'Esta semana no se ha completado ninguna tarea.';
    if ($nVen > 0) {
        $lista = implode(', ', array_map(fn($t) => '«' . $t['titulo'] . '»', array_slice($d['vencidas'], 0, 3)));
        $frase .= ' Hay ' . $nVen . ($nVen === 1 ? ' tarea vencida' : ' tareas vencidas') . ' sin completar'
                . ($lista ? " ({$lista}" . ($nVen > 3 ? '…' : '') . ')' : '') . '.';
    } else {
        $frase .= ' No hay tareas vencidas.';
    }
    $parr[] = $frase;

    // Hitos
    if ($d['hitos_proximos']) {
        $h = $d['hitos_proximos'][0];
        $frase = 'El próximo hito es «' . $h['nombre'] . '» el ' . _pj_ai_fecha_es($h['fecha_objetivo']) . '.';
        if ($d['hitos_riesgo']) {
            $frase .= ' Atención: ' . count($d['hitos_riesgo']) . ' hito(s) en riesgo por tareas que terminan después de su fecha.';
        }
        $parr[] = $frase;
    }

    // Riesgos altos
    if ($d['riesgos_altos']) {
        $r = $d['riesgos_altos'];
        $parr[] = 'Hay ' . count($r) . ' riesgo(s) de nivel alto abiertos: '
                . implode('; ', array_map(fn($x) => mb_substr((string)$x['descripcion'], 0, 80), array_slice($r, 0, 2)))
                . (count($r) > 2 ? '…' : '') . '.';
    }

    // Horas vs presupuesto
    if (function_exists('pj_horas_resumen')) {
        try {
            $hr = pj_horas_resumen($pdo, $pid);
            $tot = (float)_pj_ai_pick($hr, ['total', 'horas', 'horas_totales'], 0);
            $pres = (float)_pj_ai_pick($hr, ['presupuesto', 'presupuestadas', 'presupuesto_horas'], (float)($p['presupuesto_horas'] ?? 0));
            if ($tot > 0 || $pres > 0) {
                $fmtH = fn($h) => function_exists('pj_horas_fmt') ? pj_horas_fmt($h) : number_format($h, 1, ',', '.') . ' h';
                $frase = 'Se han registrado ' . $fmtH($tot) . ' de trabajo';
                if ($pres > 0) {
                    $pct = round($tot / $pres * 100);
                    $frase .= ' sobre ' . $fmtH($pres) . ' presupuestadas (' . $pct . ' %)';
                    if ($tot > $pres) $frase .= '; el presupuesto de horas está superado';
                }
                $parr[] = $frase . '.';
            }
        } catch (\Throwable $e) {}
    }

    // Predicción de fin
    if (function_exists('pj_prediccion_fin')) {
        try {
            $pred = pj_prediccion_fin($pdo, $pid);
            $fecha = is_array($pred) ? _pj_ai_pick($pred, ['fecha', 'fecha_estimada', 'fin'], null) : $pred;
            if ($fecha && preg_match('/\d{4}-\d{2}-\d{2}/', (string)$fecha)) {
                $frase = 'Al ritmo actual, la finalización estimada es el ' . _pj_ai_fecha_es((string)$fecha);
                if (!empty($p['fecha_fin'])) {
                    $frase .= ((string)$fecha > (string)$p['fecha_fin'])
                        ? ', más tarde que el objetivo (' . _pj_ai_fecha_es($p['fecha_fin']) . ')'
                        : ', dentro del objetivo (' . _pj_ai_fecha_es($p['fecha_fin']) . ')';
                }
                $parr[] = $frase . '.';
            }
        } catch (\Throwable $e) {}
    }

    if (count($parr) <= 1 && $nTot === 0) {
        $parr[] = 'Todavía no hay tareas registradas, así que no se puede valorar el ritmo de trabajo.';
    }

    $texto = implode("\n\n", $parr);

    // Pulido opcional con LLM (fallback: texto plantilla)
    if (pj_ai_available()) {
        $res = pj_ai_llm(
            [
                ['role' => 'system', 'content' => 'Reescribe este resumen de estado de proyecto en español, tono profesional y claro, en 2-4 párrafos. No inventes datos: usa solo los del texto.'],
                ['role' => 'user', 'content' => $texto],
            ],
            ['max_tokens' => 800, 'task' => 'proyectos_resumen']
        );
        if ($res['ok'] && trim($res['content']) !== '') {
            return ['ok' => true, 'texto' => trim($res['content'])];
        }
    }

    return ['ok' => true, 'texto' => $texto];
}

/* ============================================================
 * 7. Borrador de acta de revisión
 * ============================================================ */

/** Devuelve ['ok'=>bool,'texto'=>string] con un borrador de acta es-ES. */
function pj_ai_acta_revision(\PDO $pdo, int $pid): array
{
    $d = _pj_ai_datos_proyecto($pdo, $pid);
    if ($d === null) return ['ok' => false, 'texto' => 'No se ha encontrado el proyecto.'];
    $p = $d['proyecto'];

    // Última revisión realizada
    $desde = null;
    try {
        $st = $pdo->prepare("SELECT fecha FROM pj_revisiones WHERE proyecto_id = ? AND estado = 'realizada' ORDER BY fecha DESC LIMIT 1");
        $st->execute([$pid]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if ($row && !empty($row['fecha'])) $desde = substr((string)$row['fecha'], 0, 10);
    } catch (\Throwable $e) {}

    $lineas = [];
    $lineas[] = 'ACTA DE REVISIÓN — ' . $p['nombre'] . ' (' . _pj_ai_fecha_es($d['hoy']) . ')';
    $lineas[] = '';

    // Estado general
    $saludTxt = ['verde' => 'en verde (sin desviaciones relevantes)', 'ambar' => 'en ámbar (con puntos de atención)', 'rojo' => 'en rojo (requiere intervención)'];
    $avance = null;
    if (function_exists('pj_avance_proyecto')) {
        try { $avance = pj_avance_proyecto($pdo, $pid); } catch (\Throwable $e) {}
    }
    $lineas[] = '1. Estado general';
    $lineas[] = 'El proyecto está ' . ($saludTxt[$p['salud']] ?? 'en seguimiento') . ', en fase de ' . str_replace('_', ' ', (string)$p['fase'])
        . ($avance !== null ? ', con un avance del ' . round((float)$avance) . ' %.' : '.');
    $lineas[] = '';

    // Avances desde la última revisión
    $lineas[] = '2. Avances desde la última revisión' . ($desde ? ' (' . _pj_ai_fecha_es($desde) . ')' : '');
    $completadas = array_values(array_filter($d['tareas'], function ($t) use ($desde) {
        if ($t['estado'] !== 'hecho' || empty($t['completada_at'])) return false;
        return $desde === null || substr((string)$t['completada_at'], 0, 10) >= $desde;
    }));
    if ($completadas) {
        foreach (array_slice($completadas, 0, 8) as $t) {
            $lineas[] = '  - Completada: ' . $t['titulo'];
        }
        if (count($completadas) > 8) $lineas[] = '  - … y ' . (count($completadas) - 8) . ' tareas más.';
    } else {
        $lineas[] = '  - No se han completado tareas en este período.';
    }
    $lineas[] = '';

    // Bloqueos
    $lineas[] = '3. Bloqueos detectados';
    $bloqueos = [];
    if (function_exists('pj_bloqueos')) {
        try { $bloqueos = (array)pj_bloqueos($pdo, $pid); } catch (\Throwable $e) {}
    }
    if ($bloqueos) {
        foreach (array_slice($bloqueos, 0, 6) as $b) {
            $titulo = is_array($b) ? _pj_ai_pick($b, ['titulo', 'tarea', 'nombre'], 'Tarea') : (string)$b;
            $frena = is_array($b) ? (int)_pj_ai_pick($b, ['bloquea', 'dependientes', 'frena'], 0) : 0;
            $lineas[] = '  - «' . $titulo . '»' . ($frena > 0 ? ' frena ' . $frena . ' tarea(s) dependiente(s).' : ' está frenando otras tareas.');
        }
    } else {
        $lineas[] = '  - Sin bloqueos detectados.';
    }
    $lineas[] = '';

    // Decisiones propuestas
    $lineas[] = '4. Decisiones propuestas';
    $decisiones = [];
    if (count($d['vencidas']) > 0) {
        $decisiones[] = 'Replanificar las ' . count($d['vencidas']) . ' tareas vencidas o reasignar recursos para recuperarlas.';
    }
    foreach ($d['riesgos_altos'] as $r) {
        $decisiones[] = 'Acordar plan de mitigación del riesgo: ' . mb_substr((string)$r['descripcion'], 0, 90) . '.';
    }
    if ($d['hitos_riesgo']) {
        $decisiones[] = 'Revisar el alcance o la fecha del hito «' . $d['hitos_riesgo'][0]['nombre'] . '», actualmente en riesgo.';
    }
    if ($bloqueos) {
        $decisiones[] = 'Priorizar el desbloqueo de las tareas que frenan al resto del plan.';
    }
    if (!$decisiones) $decisiones[] = 'Continuar según el plan vigente; sin decisiones urgentes.';
    foreach ($decisiones as $dec) $lineas[] = '  - ' . $dec;
    $lineas[] = '';

    // Próximos hitos
    $lineas[] = '5. Próximos hitos';
    if ($d['hitos_proximos']) {
        foreach (array_slice($d['hitos_proximos'], 0, 5) as $h) {
            $lineas[] = '  - ' . $h['nombre'] . ' — ' . _pj_ai_fecha_es($h['fecha_objetivo'])
                . ($h['tipo'] === 'entrega' ? ' (entrega)' : '');
        }
    } else {
        $lineas[] = '  - No hay hitos en los próximos 30 días.';
    }

    $texto = implode("\n", $lineas);

    if (pj_ai_available()) {
        $res = pj_ai_llm(
            [
                ['role' => 'system', 'content' => 'Mejora la redacción de este borrador de acta de revisión de proyecto en español, manteniendo su estructura numerada y sin inventar datos.'],
                ['role' => 'user', 'content' => $texto],
            ],
            ['max_tokens' => 1200, 'task' => 'proyectos_acta']
        );
        if ($res['ok'] && trim($res['content']) !== '') return ['ok' => true, 'texto' => trim($res['content'])];
    }

    return ['ok' => true, 'texto' => $texto];
}

/* ============================================================
 * 8. Chat del proyecto por intents
 * ============================================================ */

/** Devuelve ['ok'=>bool,'respuesta'=>string]. */
function pj_ai_chat(\PDO $pdo, int $pid, string $pregunta): array
{
    $d = _pj_ai_datos_proyecto($pdo, $pid);
    if ($d === null) return ['ok' => false, 'respuesta' => 'No he podido cargar los datos del proyecto.'];
    $n = _pj_ai_norm($pregunta);

    // «qué (me) falta para (el hito) X»
    if (preg_match('/que\s+(?:me\s+|nos\s+)?falta\s+para\s+(?:el\s+hito\s+|la\s+entrega\s+(?:de\s+)?|el\s+|la\s+)?(.+?)\??$/u', $n, $m)) {
        $consulta = trim($m[1]);
        $mejor = null; $score = 0.0;
        foreach ($d['hitos'] as $h) {
            $s = _pj_ai_match_difuso($consulta, $h['nombre']);
            if ($s > $score) { $score = $s; $mejor = $h; }
        }
        if ($mejor && $score >= 0.4) {
            $fecha = $mejor['fecha_objetivo'] ?? null;
            $pend = array_values(array_filter($d['principales'], fn($t) =>
                $t['estado'] !== 'hecho' && (empty($t['fecha_limite']) || $fecha === null || $t['fecha_limite'] <= $fecha)));
            if (!$pend) {
                return ['ok' => true, 'respuesta' => 'Para el hito «' . $mejor['nombre'] . '» (' . _pj_ai_fecha_es($fecha) . ') no queda ninguna tarea pendiente con fecha anterior. ¡Buen ritmo!'];
            }
            $lineas = ['Para el hito «' . $mejor['nombre'] . '» (' . _pj_ai_fecha_es($fecha) . ') faltan ' . count($pend) . ' tareas:'];
            foreach (array_slice($pend, 0, 10) as $t) {
                $lineas[] = '- ' . $t['titulo'] . ($t['fecha_limite'] ? ' (límite ' . _pj_ai_fecha_es($t['fecha_limite']) . ')' : '');
            }
            if (count($pend) > 10) $lineas[] = '… y ' . (count($pend) - 10) . ' más.';
            return ['ok' => true, 'respuesta' => implode("\n", $lineas)];
        }
        return ['ok' => true, 'respuesta' => 'No encuentro ningún hito que se parezca a «' . $consulta . '». Hitos del proyecto: '
            . (empty($d['hitos']) ? 'ninguno.' : implode(', ', array_map(fn($h) => '«' . $h['nombre'] . '»', $d['hitos'])) . '.')];
    }

    // «tareas vencidas»
    if (preg_match('/vencidas?|retrasadas?|atrasadas?|fuera de plazo/', $n)) {
        if (!$d['vencidas']) return ['ok' => true, 'respuesta' => 'No hay tareas vencidas. Todo dentro de plazo.'];
        $lineas = ['Hay ' . count($d['vencidas']) . ' tarea(s) vencida(s):'];
        foreach (array_slice($d['vencidas'], 0, 10) as $t) {
            $lineas[] = '- ' . $t['titulo'] . ' (vencía el ' . _pj_ai_fecha_es($t['fecha_limite']) . ')';
        }
        return ['ok' => true, 'respuesta' => implode("\n", $lineas)];
    }

    // «quién está sobrecargado / libre»
    if (preg_match('/quien esta (sobrecargad|libre|mas cargad|con margen)|sobrecargad[oa]s?|carga del equipo|quien tiene margen/', $n)) {
        $carga = [];
        if (function_exists('pj_carga_equipo')) {
            try { $carga = (array)pj_carga_equipo($pdo, ['proyecto_id' => $pid]); } catch (\Throwable $e) {}
        }
        if (!$carga) return ['ok' => true, 'respuesta' => 'No tengo datos de carga del equipo todavía (¿hay tareas asignadas?).'];
        usort($carga, fn($a, $b) => (float)_pj_ai_pick($b, ['pct', 'carga_pct', 'porcentaje'], 0) <=> (float)_pj_ai_pick($a, ['pct', 'carga_pct', 'porcentaje'], 0));
        $lineas = ['Reparto de carga del equipo:'];
        foreach (array_slice($carga, 0, 8) as $c) {
            $nom = _pj_ai_pick($c, ['nombre', 'name', 'user_name'], 'Usuario ' . _pj_ai_pick($c, ['user_id', 'id'], '?'));
            $pct = round((float)_pj_ai_pick($c, ['pct', 'carga_pct', 'porcentaje'], 0));
            $pend = (int)_pj_ai_pick($c, ['pendientes', 'pend'], 0);
            $lineas[] = '- ' . $nom . ': ' . $pct . ' % de la carga, ' . $pend . ' tareas pendientes.';
        }
        $top = $carga[0];
        $bottom = $carga[count($carga) - 1];
        $pctTop = (float)_pj_ai_pick($top, ['pct', 'carga_pct', 'porcentaje'], 0);
        $pctBot = (float)_pj_ai_pick($bottom, ['pct', 'carga_pct', 'porcentaje'], 0);
        if (count($carga) > 1 && $pctTop >= $pctBot + 25) {
            $lineas[] = 'El más cargado es ' . _pj_ai_pick($top, ['nombre', 'name', 'user_name'], '—')
                . ' y quien más margen tiene es ' . _pj_ai_pick($bottom, ['nombre', 'name', 'user_name'], '—') . '.';
        }
        return ['ok' => true, 'respuesta' => implode("\n", $lineas)];
    }

    // «cuándo acaba / termina / se entrega»
    if (preg_match('/cuando (acaba|termina|se entrega|acabamos|terminamos|estara|finaliza)/', $n)) {
        $partes = [];
        if (function_exists('pj_prediccion_fin')) {
            try {
                $pred = pj_prediccion_fin($pdo, $pid);
                $fecha = is_array($pred) ? _pj_ai_pick($pred, ['fecha', 'fecha_estimada', 'fin'], null) : $pred;
                if ($fecha && preg_match('/\d{4}-\d{2}-\d{2}/', (string)$fecha)) {
                    $partes[] = 'Al ritmo actual, la predicción de fin es el ' . _pj_ai_fecha_es((string)$fecha) . '.';
                }
            } catch (\Throwable $e) {}
        }
        $p = $d['proyecto'];
        if (!empty($p['fecha_fin'])) $partes[] = 'La fecha objetivo del proyecto es el ' . _pj_ai_fecha_es($p['fecha_fin']) . '.';
        if (!$partes) $partes[] = 'No hay suficiente histórico de avance para estimar la fecha de fin, y el proyecto no tiene fecha objetivo definida.';
        return ['ok' => true, 'respuesta' => implode(' ', $partes)];
    }

    // «riesgos»
    if (preg_match('/\briesgos?\b/', $n)) {
        try {
            $st = $pdo->prepare("SELECT descripcion, nivel, estado FROM pj_riesgos WHERE proyecto_id = ? AND estado <> 'cerrado' ORDER BY nivel DESC");
            $st->execute([$pid]);
            $riesgos = $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) { $riesgos = []; }
        if (!$riesgos) return ['ok' => true, 'respuesta' => 'No hay riesgos abiertos registrados en este proyecto.'];
        $lineas = ['Riesgos abiertos (' . count($riesgos) . '):'];
        foreach (array_slice($riesgos, 0, 8) as $r) {
            $nivel = (int)$r['nivel'];
            $sev = $nivel >= 6 ? 'ALTO' : ($nivel >= 3 ? 'medio' : 'bajo');
            $lineas[] = '- [' . $sev . '] ' . mb_substr((string)$r['descripcion'], 0, 100);
        }
        return ['ok' => true, 'respuesta' => implode("\n", $lineas)];
    }

    // «bloqueos / atascado»
    if (preg_match('/bloqueos?|bloqueada?s?|atascad|frenad/', $n)) {
        $bloqueos = [];
        if (function_exists('pj_bloqueos')) {
            try { $bloqueos = (array)pj_bloqueos($pdo, $pid); } catch (\Throwable $e) {}
        }
        if (!$bloqueos) return ['ok' => true, 'respuesta' => 'No detecto tareas que estén frenando a otras ahora mismo.'];
        $lineas = ['Tareas que están frenando a otras:'];
        foreach (array_slice($bloqueos, 0, 8) as $b) {
            $titulo = is_array($b) ? _pj_ai_pick($b, ['titulo', 'tarea', 'nombre'], 'Tarea') : (string)$b;
            $frena = is_array($b) ? (int)_pj_ai_pick($b, ['bloquea', 'dependientes', 'frena'], 0) : 0;
            $lineas[] = '- «' . $titulo . '»' . ($frena > 0 ? ' → frena ' . $frena . ' tarea(s)' : '');
        }
        return ['ok' => true, 'respuesta' => implode("\n", $lineas)];
    }

    // «horas»
    if (preg_match('/\bhoras?\b|dedicacion|presupuesto de horas/', $n)) {
        $hr = [];
        if (function_exists('pj_horas_resumen')) {
            try { $hr = (array)pj_horas_resumen($pdo, $pid); } catch (\Throwable $e) {}
        }
        $tot = (float)_pj_ai_pick($hr, ['total', 'horas', 'horas_totales'], 0);
        $pres = (float)_pj_ai_pick($hr, ['presupuesto', 'presupuestadas', 'presupuesto_horas'], (float)($d['proyecto']['presupuesto_horas'] ?? 0));
        $fmtH = fn($h) => function_exists('pj_horas_fmt') ? pj_horas_fmt($h) : number_format($h, 1, ',', '.') . ' h';
        if ($tot <= 0 && $pres <= 0) return ['ok' => true, 'respuesta' => 'Todavía no hay horas registradas ni presupuesto de horas definido.'];
        $r = 'Horas registradas: ' . $fmtH($tot) . '.';
        if ($pres > 0) {
            $r .= ' Presupuesto: ' . $fmtH($pres) . ' (' . round($tot / $pres * 100) . ' % consumido'
                . ($tot > $pres ? ', SUPERADO' : '') . ').';
        }
        return ['ok' => true, 'respuesta' => $r];
    }

    // «resumen / estado»
    if (preg_match('/\bresumen\b|\bestado\b|como va|como vamos/', $n)) {
        $res = pj_ai_resumen_estado($pdo, $pid);
        return ['ok' => (bool)$res['ok'], 'respuesta' => $res['texto']];
    }

    // Intent desconocido → LLM con contexto compacto, si hay
    if (pj_ai_available()) {
        $p = $d['proyecto'];
        $ctx = 'Proyecto: ' . $p['nombre'] . ' | Fase: ' . $p['fase'] . ' | Salud: ' . $p['salud']
            . ' | Tareas: ' . count($d['principales']) . ' (vencidas: ' . count($d['vencidas']) . ')'
            . ' | Hitos próximos: ' . implode(', ', array_map(fn($h) => $h['nombre'] . ' ' . $h['fecha_objetivo'], array_slice($d['hitos_proximos'], 0, 3)))
            . ' | Riesgos altos: ' . count($d['riesgos_altos'])
            . ' | Hoy: ' . $d['hoy'];
        $res = pj_ai_llm(
            [
                ['role' => 'system', 'content' => 'Eres el asistente del proyecto. Responde en español, breve y honesto, SOLO con los datos del contexto; si no puedes saberlo, dilo.'],
                ['role' => 'user', 'content' => "Contexto: {$ctx}\n\nPregunta: {$pregunta}"],
            ],
            ['max_tokens' => 600, 'task' => 'proyectos_chat']
        );
        if ($res['ok'] && trim($res['content']) !== '') {
            return ['ok' => true, 'respuesta' => trim($res['content'])];
        }
    }

    return ['ok' => true, 'respuesta' => 'No he entendido la pregunta. Puedo responder a: '
        . '«¿qué falta para el hito X?», «tareas vencidas», «¿quién está sobrecargado?», '
        . '«¿cuándo acaba?», «riesgos», «horas», «bloqueos» y «resumen del estado».'];
}

/* ============================================================
 * 9. Sugerencias de replanificación (dry-run, sin persistir)
 * ============================================================ */

/**
 * Detecta tareas vencidas que arrastran dependientes y propone nuevas fechas
 * (cascada simulada EN MEMORIA, no persiste) y reasignaciones de carga.
 * Devuelve ['ok','sugerencias'=>[{tipo,texto,tarea_id,datos}],'resumen'].
 */
function pj_ai_sugerir_replan(\PDO $pdo, int $pid): array
{
    $hoy = date('Y-m-d');
    try {
        $st = $pdo->prepare("SELECT id, titulo, estado, fecha_inicio, fecha_limite, asignado_user_id, horas_estimadas
                             FROM pj_tareas WHERE proyecto_id = ? AND parent_id IS NULL");
        $st->execute([$pid]);
        $tareas = $st->fetchAll(\PDO::FETCH_ASSOC);
        $st = $pdo->prepare("SELECT tarea_id, depende_de_id FROM pj_dependencias WHERE proyecto_id = ?");
        $st->execute([$pid]);
        $deps = $st->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
        return ['ok' => false, 'sugerencias' => [], 'resumen' => 'No se han podido leer las tareas del proyecto.'];
    }

    $porId = [];
    foreach ($tareas as $t) $porId[(int)$t['id']] = $t;

    // grafo: predecesora → dependientes
    $dependientes = [];
    foreach ($deps as $d) {
        $dependientes[(int)$d['depende_de_id']][] = (int)$d['tarea_id'];
    }

    $hpd = (float)_pj_ai_setting('horas_dia_efectivas', 6);
    if ($hpd <= 0) $hpd = 6;

    $sugerencias = [];
    $nuevasFechas = []; // id => ['inicio'=>iso,'fin'=>iso] simuladas

    // 1) Tareas vencidas: proponer nueva fecha desde HOY con su duración restante
    $vencidas = array_values(array_filter($tareas, fn($t) =>
        $t['estado'] !== 'hecho' && !empty($t['fecha_limite']) && $t['fecha_limite'] < $hoy));

    foreach ($vencidas as $t) {
        $id = (int)$t['id'];
        $durDias = max(1, (int)ceil(max(0.5, (float)($t['horas_estimadas'] ?? $hpd)) / $hpd));
        $nuevoFin = _pj_ai_sumar_laborables($hoy, $durDias);
        $nuevasFechas[$id] = ['inicio' => $hoy, 'fin' => $nuevoFin];
        $sugerencias[] = [
            'tipo'     => 'fecha',
            'tarea_id' => $id,
            'texto'    => 'La tarea «' . $t['titulo'] . '» venció el ' . _pj_ai_fecha_es($t['fecha_limite'])
                        . '. Propuesta: replanificarla del ' . _pj_ai_fecha_es($hoy) . ' al ' . _pj_ai_fecha_es($nuevoFin) . '.',
            'datos'    => ['fecha_inicio' => $hoy, 'fecha_limite' => $nuevoFin],
        ];
    }

    // 2) Cascada simulada en memoria (BFS por dependientes)
    $cola = array_keys($nuevasFechas);
    $visitadas = [];
    while ($cola) {
        $id = array_shift($cola);
        if (isset($visitadas[$id])) continue;
        $visitadas[$id] = true;
        $finPred = $nuevasFechas[$id]['fin'] ?? ($porId[$id]['fecha_limite'] ?? null);
        if ($finPred === null) continue;
        foreach ($dependientes[$id] ?? [] as $depId) {
            $t = $porId[$depId] ?? null;
            if (!$t || $t['estado'] === 'hecho') continue;
            $inicioActual = $nuevasFechas[$depId]['inicio'] ?? ($t['fecha_inicio'] ?: $t['fecha_limite']);
            if ($inicioActual !== null && $inicioActual >= $finPred) continue; // no le afecta
            // desplazar: empieza el laborable siguiente al fin de la predecesora
            $nuevoIni = _pj_ai_sumar_laborables($finPred, 1);
            $durDias = 1;
            if (!empty($t['fecha_inicio']) && !empty($t['fecha_limite']) && $t['fecha_limite'] >= $t['fecha_inicio']) {
                $durDias = max(1, (int)round((strtotime($t['fecha_limite']) - strtotime($t['fecha_inicio'])) / 86400));
            } elseif (!empty($t['horas_estimadas'])) {
                $durDias = max(1, (int)ceil((float)$t['horas_estimadas'] / $hpd));
            }
            $nuevoFin = _pj_ai_sumar_laborables($nuevoIni, $durDias);
            $nuevasFechas[$depId] = ['inicio' => $nuevoIni, 'fin' => $nuevoFin];
            $sugerencias[] = [
                'tipo'     => 'fecha',
                'tarea_id' => $depId,
                'texto'    => '«' . $t['titulo'] . '» depende de una tarea retrasada. Propuesta: moverla al '
                            . _pj_ai_fecha_es($nuevoIni) . ' — ' . _pj_ai_fecha_es($nuevoFin) . '.',
                'datos'    => ['fecha_inicio' => $nuevoIni, 'fecha_limite' => $nuevoFin],
            ];
            $cola[] = $depId;
        }
    }

    // 3) Reasignaciones: sobrecargado → con margen
    $carga = [];
    if (function_exists('pj_carga_equipo')) {
        try { $carga = (array)pj_carga_equipo($pdo, ['proyecto_id' => $pid]); } catch (\Throwable $e) {}
    }
    if (count($carga) > 1) {
        usort($carga, fn($a, $b) => (float)_pj_ai_pick($b, ['pct', 'carga_pct', 'porcentaje'], 0) <=> (float)_pj_ai_pick($a, ['pct', 'carga_pct', 'porcentaje'], 0));
        $top = $carga[0];
        $bottom = $carga[count($carga) - 1];
        $pctTop = (float)_pj_ai_pick($top, ['pct', 'carga_pct', 'porcentaje'], 0);
        $pctBot = (float)_pj_ai_pick($bottom, ['pct', 'carga_pct', 'porcentaje'], 0);
        $idTop = (int)_pj_ai_pick($top, ['user_id', 'id'], 0);
        $idBot = (int)_pj_ai_pick($bottom, ['user_id', 'id'], 0);
        if ($pctTop >= $pctBot + 30 && $idTop > 0 && $idBot > 0 && $idTop !== $idBot) {
            // una tarea pendiente del sobrecargado, la de fecha más lejana (menos urgente de su pila)
            $candidatas = array_values(array_filter($tareas, fn($t) =>
                (int)$t['asignado_user_id'] === $idTop && $t['estado'] !== 'hecho'));
            usort($candidatas, fn($a, $b) => strcmp((string)($b['fecha_limite'] ?? ''), (string)($a['fecha_limite'] ?? '')));
            if ($candidatas) {
                $t = $candidatas[0];
                $nomTop = _pj_ai_pick($top, ['nombre', 'name', 'user_name'], 'usuario ' . $idTop);
                $nomBot = _pj_ai_pick($bottom, ['nombre', 'name', 'user_name'], 'usuario ' . $idBot);
                $sugerencias[] = [
                    'tipo'     => 'reasignar',
                    'tarea_id' => (int)$t['id'],
                    'texto'    => $nomTop . ' concentra el ' . round($pctTop) . ' % de la carga y ' . $nomBot
                                . ' tiene margen (' . round($pctBot) . ' %). Propuesta: reasignar «' . $t['titulo'] . '» a ' . $nomBot . '.',
                    'datos'    => ['de_user_id' => $idTop, 'a_user_id' => $idBot],
                ];
            }
        }
    }

    $nFechas = count(array_filter($sugerencias, fn($s) => $s['tipo'] === 'fecha'));
    $nReasig = count(array_filter($sugerencias, fn($s) => $s['tipo'] === 'reasignar'));
    if (!$sugerencias) {
        $resumen = 'El plan está sano: no hay tareas vencidas que arrastren a otras ni desequilibrios de carga relevantes.';
    } else {
        $partes = [];
        if ($nFechas > 0) $partes[] = $nFechas . ' cambio(s) de fechas (incluida la cascada de dependientes)';
        if ($nReasig > 0) $partes[] = $nReasig . ' reasignación(es) de tareas';
        $resumen = 'Se proponen ' . implode(' y ', $partes) . '. Nada se ha modificado todavía: son sugerencias.';
    }

    return ['ok' => true, 'sugerencias' => $sugerencias, 'resumen' => $resumen];
}
