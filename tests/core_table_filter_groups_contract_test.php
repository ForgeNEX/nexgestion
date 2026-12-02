<?php

declare(strict_types=1);

/**
 * PRUEBA DE RECORRIDO DEL VOCABULARIO DE FILTROS DE TABLA.
 *
 * ---------------------------------------------------------------------------
 * POR QUE NO ES UNA PRUEBA DE CADENA
 * ---------------------------------------------------------------------------
 * En esta serie han pasado cuatro pruebas por el motivo equivocado, una de
 * ellas anclada a una cadena literal de clases que dejo de existir. Aqui no se
 * afirma sobre NINGUNA clase: se RENDERIZA el bloque de filtros de cada vista
 * ANTES de migrar -guardado literal en `tests/fixtures/core_table_filter_groups/`,
 * extraido de git- y se RENDERIZA la declaracion de grupos de la vista de HOY
 * con EXACTAMENTE el mismo entorno de variables. Despues se comparan los dos
 * conjuntos de URLs y parametros.
 *
 * Un filtro es funcion, no decoracion: si el conjunto de URLs cambia, el
 * filtro dejo de filtrar aunque la pantalla siga pintandose. Esa es la unica
 * afirmacion que impide dano funcional, y por eso es la primera.
 *
 * ---------------------------------------------------------------------------
 * QUE SE COMPARA, EXACTAMENTE
 * ---------------------------------------------------------------------------
 * 1. El conjunto de URLs de navegacion (`hx-get` y `href`) de todos los
 *    controles del bloque. Conjunto, no orden: la migracion puede reordenar
 *    atributos, pero no puede perder ni inventar un destino.
 * 2. El conjunto de nombres de parametro que viajan en esas URLs.
 * 3. Los destinos HTMX (`hx-target`, `hx-swap`, `hx-include`, `hx-push-url`).
 * 4. Los `name`/`id` de los controles de campo.
 * 5. Los contadores que muestran algunos controles.
 *
 * Y ademas, sobre el resultado nuevo:
 * 6. En cada grupo EXCLUYENTE queda EXACTAMENTE UNO seleccionado.
 *
 * ---------------------------------------------------------------------------
 * COMO SE OBTIENE EL "DESPUES"
 * ---------------------------------------------------------------------------
 * La declaracion vive en la vista real, acotada entre dos marcas
 * (`core-table-filter-groups:<slug>:inicio` / `:fin`). La prueba corta ese
 * trozo del fichero de la vista y lo evalua: no hay copia del contrato dentro
 * de la prueba, asi que la prueba no puede quedarse verde contra una
 * declaracion que la vista ya no tiene. Si la marca desaparece, falla.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * EXTRACTORES
 * ---------------------------------------------------------------------- */

/**
 * Todos los controles de un HTML renderizado, con sus atributos funcionales.
 *
 * @return array<int, array<string, string>>
 */
$controlsOf = static function (string $html): array {
    $controls = [];
    if (preg_match_all('#<(a|button|select|input)\b([^>]*)>#si', $html, $matches, PREG_SET_ORDER) === 0) {
        return $controls;
    }
    foreach ($matches as $match) {
        $attributes = [];
        if (preg_match_all('#([-:@a-zA-Z_][-:.@a-zA-Z0-9_\[\]]*)\s*=\s*"([^"]*)"#s', $match[2], $attrs, PREG_SET_ORDER) > 0) {
            foreach ($attrs as $attr) {
                $name = strtolower($attr[1]);
                if ($name === 'class') {
                    continue;
                }
                $attributes[$name] = html_entity_decode($attr[2], ENT_QUOTES, 'UTF-8');
            }
        }
        $attributes['__tag'] = strtolower($match[1]);
        $controls[] = $attributes;
    }

    return $controls;
};

/** Conjunto ordenado de URLs de navegacion. */
$urlsOf = static function (array $controls): array {
    $urls = [];
    foreach ($controls as $control) {
        foreach (['hx-get', 'href', 'hx-post'] as $attribute) {
            if (isset($control[$attribute]) && $control[$attribute] !== '') {
                $urls[] = $control[$attribute];
            }
        }
    }
    $urls = array_values(array_unique($urls));
    sort($urls);

    return $urls;
};

/** Conjunto de nombres de parametro que aparecen en cualquier URL. */
$parametersOf = static function (array $urls): array {
    $names = [];
    foreach ($urls as $url) {
        $query = (string) parse_url($url, PHP_URL_QUERY);
        if ($query === '') {
            $query = (string) substr((string) strstr($url, '?'), 1);
        }
        if ($query === '') {
            continue;
        }
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $names[] = urldecode((string) strstr($pair . '=', '=', true));
        }
    }
    $names = array_values(array_unique(array_filter($names, static fn(string $n): bool => $n !== '')));
    sort($names);

    return $names;
};

/** Conjunto de destinos HTMX y de identificadores de campo. */
$wiringOf = static function (array $controls): array {
    $wiring = [];
    foreach ($controls as $control) {
        foreach (['hx-target', 'hx-swap', 'hx-include', 'hx-push-url', 'hx-trigger', 'name', 'id', 'type'] as $attribute) {
            if (isset($control[$attribute]) && $control[$attribute] !== '') {
                $wiring[] = $attribute . '=' . $control[$attribute];
            }
        }
    }
    $wiring = array_values(array_unique($wiring));
    sort($wiring);

    return $wiring;
};

/**
 * Conjunto de lo que esta SELECCIONADO, sea cual sea la forma: la opcion
 * marcada de un desplegable o el control con el atributo de estado en verdad.
 */
$selectedOf = static function (string $html) use (&$controlsOf): array {
    $selected = [];
    if (preg_match_all('#<option\b([^>]*)>#si', $html, $options, PREG_SET_ORDER) > 0) {
        foreach ($options as $option) {
            if (preg_match('#\bselected\b#i', $option[1]) !== 1) {
                continue;
            }
            preg_match('#value="([^"]*)"#i', $option[1], $value);
            $selected[] = 'option:' . ($value[1] ?? '');
        }
    }
    foreach ($controlsOf($html) as $control) {
        $on = (isset($control['aria-pressed']) && $control['aria-pressed'] === 'true')
            || (isset($control['aria-selected']) && $control['aria-selected'] === 'true')
            || (isset($control['data-selected']) && $control['data-selected'] === 'true')
            || (isset($control['aria-current']) && $control['aria-current'] !== 'false');
        if (!$on) {
            continue;
        }
        $selected[] = 'control:' . ($control['hx-get'] ?? $control['href'] ?? $control['name'] ?? '?');
    }
    sort($selected);

    return $selected;
};

/** Contadores visibles: los numeros entre parentesis del texto renderizado. */
$countersOf = static function (string $html): array {
    $text = trim((string) preg_replace('/\s+/', ' ', strip_tags($html)));
    preg_match_all('/\((\d+)\)/', $text, $matches);
    $counters = $matches[1] ?? [];
    sort($counters);

    return $counters;
};

/**
 * Corta la declaracion de grupos de una vista entre sus dos marcas.
 */
$sliceOf = static function (string $file, string $slug) use ($baseDir): string {
    $source = (string) file_get_contents($baseDir . '/' . $file);
    $open = '/* core-table-filter-groups:' . $slug . ':inicio */';
    $close = '/* core-table-filter-groups:' . $slug . ':fin */';
    $from = strpos($source, $open);
    $to = strpos($source, $close);
    if ($from === false || $to === false || $to <= $from) {
        return '';
    }

    return substr($source, $from + strlen($open), $to - $from - strlen($open));
};

/**
 * Renderiza el vocabulario a partir de una declaracion ya evaluada.
 */
$renderGroups = static function (array $tableFilterGroups) use ($baseDir): string {
    ob_start();
    include $baseDir . '/views/partials/core_table_filter_groups.php';

    return (string) ob_get_clean();
};

/**
 * Renderiza un fichero de "antes" con el entorno dado.
 */
$renderBefore = static function (string $fixture, array $environment) use ($baseDir): string {
    extract($environment, EXTR_SKIP);
    ob_start();
    include $baseDir . '/tests/fixtures/core_table_filter_groups/' . $fixture;

    return (string) ob_get_clean();
};

/* -------------------------------------------------------------------------
 * ESCENARIOS: entorno sintetico por vista.
 * ---------------------------------------------------------------------- */

$escenarios = [];

/* --- PROSPECTOS ------------------------------------------------------- */
$prospectFilterUrl = static function (array $overrides, bool $clearAll = false): string {
    $params = [
        'view' => 'prospectos',
        'modo' => 'lista',
        'search' => 'ana',
        'f_type' => 'empresa',
        'f_status' => 'nuevo',
        'f_label' => '7',
        'f_links' => 'with',
        'f_created_from' => '',
        'page' => '1',
    ];
    if ($clearAll) {
        foreach (array_keys($params) as $key) {
            if (str_starts_with((string) $key, 'f_')) {
                unset($params[$key]);
            }
        }
        $overrides = [];
    }
    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = (string) $value;
    }
    $params['page'] = '1';

    return 'router.php?' . http_build_query($params);
};
$prospectShellUrl = static function (string $routerUrl): string {
    return 'admin.php?' . substr($routerUrl, strlen('router.php?'));
};
$escenarios['prospectos'] = [
    'vista' => 'views/prospectos.php',
    'fixture' => 'prospectos.before.php',
    'entorno' => [
        'prospectFilterUrl' => $prospectFilterUrl,
        'prospectShellUrl' => $prospectShellUrl,
        'filter_type' => 'empresa',
        'filter_status' => 'nuevo',
        'filter_links' => 'with',
        'filter_label_id' => 7,
        'available_labels' => [
            ['id' => 7, 'name' => 'Prioritario'],
            ['id' => 9, 'name' => 'Frío'],
            ['id' => 0, 'name' => 'Corrupta'],
        ],
    ],
    // El bloque de antes incluye "Limpiar filtros", que hoy vive en la salida
    // de escape: se anade al lado nuevo para comparar el mismo recorrido.
    'escape' => static function (array $environment): string {
        $prospectFilterUrl = $environment['prospectFilterUrl'];
        $prospectShellUrl = $environment['prospectShellUrl'];

        return '<a href="' . s($prospectShellUrl($prospectFilterUrl([], true))) . '" hx-get="' . s($prospectFilterUrl([], true)) . '" hx-target="#main-content" hx-swap="innerHTML">Limpiar filtros</a>';
    },
    'excluyentes' => ['f_type', 'f_status', 'f_links', 'f_label'],
];

/* --- CLIENTES (lista) -------------------------------------------------- */
$escenarios['clientes_lista'] = [
    'vista' => 'views/partials/clientes/lista.php',
    'fixture' => 'clientes_lista.before.php',
    'entorno' => [
        'query_search' => 'ana%20lopez',
        'query_per_page' => '25',
        'query_client_type' => 'empresa',
        'query_tag_id' => '4',
        'query_insight' => 'due_24h',
        'client_type_filter' => 'empresa',
        'insight_filter' => 'due_24h',
        'tag_filter_id' => 4,
        'type_counts' => ['all' => 120, 'empresa' => 47, 'persona' => 73],
        'filter_tag_options' => [
            ['id' => 4, 'name' => 'VIP', 'usage_total' => 12],
            ['id' => 8, 'name' => 'Moroso', 'usage_total' => 3],
            ['id' => 0, 'name' => 'Corrupta', 'usage_total' => 0],
        ],
        'insight_filter_options' => [
            ['id' => 'all', 'label' => 'Todos', 'tone' => 'neutral'],
            ['id' => 'overdue_task', 'label' => 'Tarea vencida', 'tone' => 'danger'],
            ['id' => 'due_24h', 'label' => 'Vence <24h', 'tone' => 'warning'],
            ['id' => 'no_contact_14d', 'label' => 'Sin contacto 14d', 'tone' => 'warning'],
            ['id' => 'health_low', 'label' => 'Salud baja', 'tone' => 'danger'],
        ],
    ],
    'excluyentes' => ['client_type', 'insight', 'tag_id'],
    'seleccionado_delta' => [
        'esperado' => 1,
        'motivo' => 'los chips de insight NO emitian ningun atributo de estado: su seleccion vivia solo en `active_class`. Ahora la marca la primitiva por atributo, asi que aparece un control marcado que antes no existia',
    ],
];

/* --- NOTAS ------------------------------------------------------------- */
$escenarios['notas'] = [
    'vista' => 'views/notas.php',
    'fixture' => 'notas.before.php',
    'entorno' => [
        'notesCategoryFilterQuery' => [
            'view' => 'notas',
            'modo' => 'lista',
            'search' => 'acta',
            'tag' => 'urgente',
            'origin' => 'tareas',
            'source_scope' => 'propias',
            'client_id' => 12,
            'prospect_id' => 0,
            'assignee_id' => 3,
            'per_page' => 25,
            'page' => 1,
            'cursor' => '',
            'cursor_dir' => 'next',
        ],
        'categoryFilter' => 'Comercial',
        'categoryMenuItems' => [
            ['raw' => 'General', 'label' => 'General'],
            ['raw' => 'Comercial', 'label' => 'Comercial'],
            ['raw' => 'Soporte', 'label' => 'Soporte'],
        ],
    ],
    'excluyentes' => ['category'],
];

/* --- TAREAS (panel de modos que no son lista) --------------------------- */
$escenarios['tareas'] = [
    'vista' => 'views/tareas.php',
    'fixture' => 'tareas.before.php',
    'entorno' => [
        'statusFilter' => 'en_progreso',
        'statusMeta' => [
            'por_hacer' => ['label' => 'Por Hacer'],
            'en_progreso' => ['label' => 'En Progreso'],
            'review' => ['label' => 'Review'],
            'realizada' => ['label' => 'Realizada'],
        ],
        'labelFilter' => 5,
        'allLabels' => [
            ['id' => 5, 'name' => 'Urgente'],
            ['id' => 6, 'name' => 'Cliente'],
        ],
        'assigneeFilter' => 2,
        'allUsers' => [
            ['id' => 2, 'name' => 'Ana'],
            ['id' => 3, 'name' => 'Luis'],
        ],
        'categoryFilter' => 9,
        'taskCategories' => [
            ['id' => 9, 'name' => 'Comercial', 'is_active' => 1],
            ['id' => 10, 'name' => 'Interna', 'is_active' => 1],
            ['id' => 11, 'name' => 'Archivada', 'is_active' => 0],
        ],
    ],
    'excluyentes' => ['status', 'label_id', 'assignee_id', 'category_id'],
];

/* --- INTRANET (panel de tablero, filtro de cliente) --------------------- */
$escenarios['intranet'] = [
    'vista' => 'views/intranet.php',
    'fixture' => 'intranet.before.php',
    'entorno' => [],
    'excluyentes' => [],
];

/* --- CAMPANAS ---------------------------------------------------------- */
$escenarios['campaigns'] = [
    'vista' => 'views/partials/campaigns_email_dashboard.php',
    'fixture' => 'campaigns.before.php',
    'entorno' => [
        'statusFilter' => 'scheduled',
        'statusLabelMap' => [
            'draft' => 'Borrador',
            'scheduled' => 'Programada',
            'processing' => 'Enviando',
            'paused' => 'Pausada',
            'cancelled' => 'Cancelada',
            'sent' => 'Enviada',
            'failed' => 'Con fallos',
        ],
    ],
    'excluyentes' => ['campaign-grid-filter-status'],
];

/* -------------------------------------------------------------------------
 * RECORRIDO
 * ---------------------------------------------------------------------- */

foreach ($escenarios as $slug => $escenario) {
    $slice = $sliceOf((string) $escenario['vista'], $slug);
    $assert(
        $slice !== '',
        $slug . ': la vista declara sus grupos entre las marcas `core-table-filter-groups:' . $slug . '`.'
    );
    if ($slice === '') {
        continue;
    }

    $environment = (array) $escenario['entorno'];
    $declare = static function (array $environment, string $code): array {
        extract($environment, EXTR_SKIP);
        $tableFilterGroups = [];
        eval($code);

        return is_array($tableFilterGroups) ? $tableFilterGroups : [];
    };
    $groups = $declare($environment, $slice);

    $assert($groups !== [], $slug . ': la declaracion produce grupos (' . count($groups) . ').');

    $after = $renderGroups($groups);
    if (isset($escenario['escape'])) {
        $after .= ($escenario['escape'])($environment);
    }
    $before = $renderBefore((string) $escenario['fixture'], $environment);

    $beforeControls = $controlsOf($before);
    $afterControls = $controlsOf($after);

    $beforeUrls = $urlsOf($beforeControls);
    $afterUrls = $urlsOf($afterControls);

    // Dos de los siete filtran EN CLIENTE y no llevan URL: lo que se compara
    // ahi es el identificador y los atributos del campo, no un destino.
    $assert(
        $beforeUrls !== [] || $beforeControls !== [],
        $slug . ': el bloque de ANTES rinde controles (' . count($beforeControls) . ' control(es), ' . count($beforeUrls) . ' con URL).'
    );
    $assert(
        $beforeUrls === $afterUrls,
        $slug . ': MISMO CONJUNTO DE URLs antes y despues (' . count($beforeUrls) . ' vs ' . count($afterUrls) . ')'
            . ($beforeUrls === $afterUrls ? '' : "\n        sobran: " . implode(' | ', array_diff($afterUrls, $beforeUrls))
                . "\n        faltan: " . implode(' | ', array_diff($beforeUrls, $afterUrls)))
    );

    $beforeParameters = $parametersOf($beforeUrls);
    $afterParameters = $parametersOf($afterUrls);
    $assert(
        $beforeParameters === $afterParameters,
        $slug . ': MISMOS PARAMETROS en la URL (' . implode(', ', $afterParameters) . ')'
    );

    $assert(
        $wiringOf($beforeControls) === $wiringOf($afterControls),
        $slug . ': mismos destinos HTMX e identificadores de campo'
            . ($wiringOf($beforeControls) === $wiringOf($afterControls) ? '' : "\n        sobran: " . implode(' | ', array_diff($wiringOf($afterControls), $wiringOf($beforeControls)))
                . "\n        faltan: " . implode(' | ', array_diff($wiringOf($beforeControls), $wiringOf($afterControls))))
    );

    // El conjunto marcado se compara CON MULTIPLICIDAD: en Clientes los tres
    // grupos comparten la misma URL cuando los tres filtros estan puestos, asi
    // que una comparacion de conjuntos unicos no veria que uno dejo de
    // marcarse. Una diferencia solo se acepta si el escenario la DECLARA.
    $selectedBefore = $selectedOf($before);
    $selectedAfter = $selectedOf($after);
    $delta = count($selectedAfter) - count($selectedBefore);
    $expectedDelta = (int) ($escenario['seleccionado_delta']['esperado'] ?? 0);
    $assert(
        $delta === $expectedDelta && array_diff($selectedBefore, $selectedAfter) === [],
        $slug . ': MISMO CONJUNTO SELECCIONADO antes y despues (' . count($selectedBefore) . ' -> ' . count($selectedAfter)
            . ', delta declarado ' . $expectedDelta
            . (isset($escenario['seleccionado_delta']['motivo']) ? '; ' . $escenario['seleccionado_delta']['motivo'] : '') . ')'
            . ($delta === $expectedDelta ? '' : "\n        perdidos: " . implode(' | ', array_diff($selectedBefore, $selectedAfter)))
    );

    $assert(
        $countersOf($before) === $countersOf($after),
        $slug . ': los contadores visibles se conservan (' . implode(',', $countersOf($after)) . ')'
    );

    // Exactamente uno activo por grupo excluyente.
    foreach ((array) ($escenario['excluyentes'] ?? []) as $parameter) {
        if (preg_match('#<div data-core-table-filter-group="' . preg_quote($parameter, '#') . '"[^>]*>(.*?)(?=<div data-core-table-filter-group=|$)#s', $after, $block) !== 1) {
            $assert(false, $slug . '/' . $parameter . ': el grupo se encuentra en el render.');
            continue;
        }
        $selected = preg_match_all('#(?:aria-current="(?!false)[^"]+"|aria-pressed="true"|aria-selected="true"|data-selected="true"|<option[^>]*\sselected)#', $block[1]);
        $assert(
            $selected === 1,
            $slug . '/' . $parameter . ': EXACTAMENTE UNO activo tras conmutar (obtenido: ' . $selected . ').'
        );
    }
}

/* -------------------------------------------------------------------------
 * CENSO DE LAS SIETE VISTAS DEL CORE, y cuanto queda usando la salida de escape.
 *
 * Una guarda que solo compara lo migrado se satisface no migrando nada mas: se
 * fija aqui cuantas de las siete DECLARAN sus grupos y cual sigue entregando un
 * bloque de HTML entero, para que retroceder se vea.
 * ---------------------------------------------------------------------------- */

$consumidores = [
    'views/prospectos.php',
    'views/partials/clientes/lista.php',
    'views/notas.php',
    'views/tareas.php',
    'views/intranet.php',
    'views/partials/campaigns_email_dashboard.php',
    'views/partials/core_list_complete.php',
];

$declaran = [];
$escapeCompleta = [];
foreach ($consumidores as $consumidor) {
    $source = (string) file_get_contents($baseDir . '/' . $consumidor);
    $incluye = str_contains($source, 'core_table_filters_popover') || str_contains($source, 'core_table_filters_panel');
    $assert($incluye, $consumidor . ': sigue componiendo el contenedor compartido de filtros.');
    if (str_contains($source, '$tableFilterGroups = [')) {
        $declaran[] = $consumidor;
        continue;
    }
    $escapeCompleta[] = $consumidor;
}

$assert(
    count($declaran) === 6,
    'SEIS de las siete vistas declaran sus grupos (obtenido: ' . count($declaran) . ' -- ' . implode(', ', $declaran) . ').'
);
$assert(
    $escapeCompleta === ['views/partials/core_list_complete.php'],
    'La UNICA que sigue entregando el popover entero por la salida de escape es el compositor CoreList, y esta declarado en su propio codigo (obtenido: '
        . (implode(', ', $escapeCompleta) ?: 'ninguna') . ').'
);
$assert(
    str_contains((string) file_get_contents($baseDir . '/views/partials/core_list_complete.php'), 'SALIDA DE ESCAPE DECLARADA'),
    'El compositor CoreList declara POR ESCRITO por que usa la salida de escape.'
);

// Las dos salidas de escape siguen aceptandose: retirarlas de golpe dejaria sin
// sitio al buscador, las fechas, la paginacion y los botones de aplicar.
foreach (['core_table_filters_popover' => 'tableFiltersPopoverContentHtml', 'core_table_filters_panel' => 'tableFiltersContentHtml'] as $partial => $variable) {
    $source = (string) file_get_contents($baseDir . '/views/partials/' . $partial . '.php');
    $assert(
        str_contains($source, '$' . $variable) && str_contains($source, 'SALIDA DE ESCAPE'),
        $partial . ': la salida de escape sigue aceptada y declarada como tal.'
    );
    $assert(
        str_contains($source, "include __DIR__ . '/core_table_filter_groups.php'"),
        $partial . ': pinta el vocabulario declarativo.'
    );
}

echo $failures === 0
    ? "core_table_filter_groups_contract_test: OK\n"
    : "Failures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
