<?php
/**
 * NEXGESTION · Componente compartido de barra de listas
 * Usado por los módulos Proveedores e Inventario para unificar todas las listas:
 *   [ Búsqueda en tiempo real ] [ Filtros ▾ (badge) ] [ Exportar ▾ ] [ Acción primaria ]
 * con panel de filtros colapsable, chips de filtros activos, filtros guardados,
 * multiselección de etiquetas con "+ Nueva etiqueta" y estados con "+ Nuevo estado".
 *
 * API:
 *   nx_toolbar_apply_saved(PDO $pdo, string $vista): void   — aplica ?filter_id=N sobre $_GET
 *   nx_toolbar(array $cfg): void                            — pinta la barra
 *   nx_sort_qs(string $col): array [sort, dir, indicador]   — ayuda para cabeceras ordenables
 */

if (!function_exists('nx_toolbar_apply_saved')) {

    /** Paleta de colores compartida para etiquetas/estados creados inline */
    function nx_color_palette(): array {
        return [
            'text-secondary bg-neutral'           => 'Gris',
            'text-emerald-700 bg-emerald-500/10'  => 'Verde',
            'text-amber-700 bg-amber-500/10'      => 'Ámbar',
            'text-red-700 bg-red-500/10'          => 'Rojo',
            'text-blue-700 bg-blue-500/10'        => 'Azul',
            'text-violet-700 bg-violet-500/10'    => 'Violeta',
            'text-rose-700 bg-rose-500/10'        => 'Rosa',
            'text-sky-700 bg-sky-500/10'          => 'Cielo',
        ];
    }

    /** Aplica un filtro guardado (?filter_id=N) sobre $_GET sin pisar parámetros explícitos. */
    function nx_toolbar_apply_saved(PDO $pdo, string $vista): void {
        $fid = (int)($_GET['filter_id'] ?? 0);
        if ($fid <= 0) return;
        try {
            $st = $pdo->prepare('SELECT filtros_json FROM prov_saved_filters WHERE id = ? AND (vista = ? OR vista IS NULL)');
            $st->execute([$fid, $vista]);
            $json = $st->fetchColumn();
            if (!$json) return;
            $data = json_decode((string)$json, true);
            if (!is_array($data)) return;
            foreach ($data as $k => $v) {
                if (!isset($_GET[$k])) $_GET[$k] = $v;
            }
        } catch (Throwable $e) {}
    }

    /** Construye un querystring router.php?view=... a partir de params (omite vacíos). */
    function nx_qs(string $view, array $params): string {
        $clean = [];
        foreach ($params as $k => $v) {
            if (is_array($v)) {
                $v = array_values(array_filter($v, fn($x) => $x !== '' && $x !== null));
                if ($v) $clean[$k] = $v;
            } elseif ($v !== '' && $v !== null) {
                $clean[$k] = $v;
            }
        }
        $qs = http_build_query($clean);
        return 'router.php?view=' . $view . ($qs !== '' ? '&' . $qs : '');
    }

    /** Datos de ordenación actual + URL para alternar (cabeceras de tabla ordenables). */
    function nx_sort_qs(string $col): array {
        $sort = trim((string)($_GET['sort'] ?? ''));
        $dir  = strtolower((string)($_GET['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $next = ($sort === $col && $dir === 'asc') ? 'desc' : 'asc';
        $icon = $sort === $col ? ($dir === 'asc' ? ' ↑' : ' ↓') : '';
        return [$next, $icon];
    }

    /** Cabecera de tabla ordenable que conserva los filtros actuales. */
    function nx_th(string $view, string $col, string $label, string $thClass = 'text-left'): string {
        [$next, $icon] = nx_sort_qs($col);
        $params = $_GET;
        unset($params['view']);
        $params['sort'] = $col;
        $params['dir']  = $next;
        $params['page'] = 1;
        $url = nx_qs($view, $params);
        return '<th class="px-4 py-3 ' . $thClass . ' label-mono text-[10px] text-secondary font-normal whitespace-nowrap">'
             . '<a hx-get="' . s($url) . '" hx-target="#main-content" hx-push-url="true" class="cursor-pointer hover:text-primary select-none">'
             . s($label) . $icon . '</a></th>';
    }

    /**
     * Pinta la barra unificada.
     *
     * $cfg = [
     *   'id'      => 'prov-panel',                   // prefijo único en la página
     *   'view'    => 'proveedores_panel',            // vista del router (re-render)
     *   'vista'   => 'panel',                        // ámbito de filtros guardados (columna vista)
     *   'keep'    => ['vista' => 'tabla', ...],      // params fijos a conservar como hidden
     *   'search'  => ['name'=>'search','value'=>$s,'placeholder'=>'Buscar...'],
     *   'fields'  => [ ... ] // ver tipos abajo
     *   'export'  => ['action'=>'export_pedidos','formats'=>['csv','excel','pdf'],'periods'=>true] | null,
     *   'primary' => ['label'=>'+ Nuevo','onclick'=>'...'] | ['label'=>'…','hx-get'=>'router.php?...'] | null,
     *   'extra'   => '<raw html>' | '',
     *   'saved'   => true|false,                     // filtros guardados (defecto true)
     * ]
     *
     * Tipos de field:
     *  ['type'=>'select','name','label','value','options'=>[v=>label] | [['value','label','count','color_class']],
     *   'create'=>['action'=>'settings_estado_save','label'=>'+ Nuevo estado','extra'=>['op'=>'save']] ]
     *  ['type'=>'multiselect','name'=>'etiquetas','label','values'=>[ids],'options'=>[['value','label','color_class']],
     *   'create'=>['action'=>'etiqueta_save','label'=>'+ Nueva etiqueta','extra'=>['op'=>'save']] ]
     *  ['type'=>'date','name','label','value']
     *  ['type'=>'daterange','label','from'=>['name','value'],'to'=>['name','value']]
     *  ['type'=>'numrange','label','from'=>['name','value'],'to'=>['name','value'],'step'=>'0.01']
     *  ['type'=>'number','name','label','value','min','step']
     *  ['type'=>'text','name','label','value']
     */
    function nx_toolbar(array $cfg): void {
        $pdo     = $GLOBALS['pdo'] ?? null;
        $id      = (string)($cfg['id'] ?? 'nx');
        $view    = (string)($cfg['view'] ?? '');
        $vista   = (string)($cfg['vista'] ?? $view);
        $keep    = (array)($cfg['keep'] ?? []);
        $search  = $cfg['search'] ?? null;
        $fields  = (array)($cfg['fields'] ?? []);
        $export  = $cfg['export'] ?? null;
        $primary = $cfg['primary'] ?? null;
        $extra   = (string)($cfg['extra'] ?? '');
        $savedOn = $cfg['saved'] ?? true;
        $baseUrl = 'router.php?view=' . $view;

        // ── Estado activo de filtros ────────────────────────────────────────
        $activeChips = [];   // [['label','remove_params']]
        $currentParams = []; // todos los params filtro activos (para chips/export/guardar)
        foreach ($keep as $k => $v) { if ($v !== '' && $v !== null) $currentParams[$k] = $v; }
        if ($search && (string)$search['value'] !== '') $currentParams[$search['name']] = $search['value'];
        if (isset($_GET['sort'])) { $currentParams['sort'] = $_GET['sort']; $currentParams['dir'] = $_GET['dir'] ?? 'asc'; }

        $optLabel = function(array $f, $val): string {
            foreach ((array)($f['options'] ?? []) as $k => $o) {
                if (is_array($o)) { if ((string)$o['value'] === (string)$val) return (string)$o['label']; }
                elseif ((string)$k === (string)$val) return (string)$o;
            }
            return (string)$val;
        };

        foreach ($fields as $f) {
            $t = $f['type'] ?? 'text';
            if ($t === 'multiselect') {
                $vals = array_values(array_filter((array)($f['values'] ?? []), fn($x) => $x !== '' && $x !== null));
                if ($vals) {
                    $currentParams[$f['name']] = $vals;
                    foreach ($vals as $v) {
                        $rest = array_values(array_filter($vals, fn($x) => (string)$x !== (string)$v));
                        $activeChips[] = ['label' => $f['label'] . ': ' . $optLabel($f, $v), 'set' => [$f['name'] => $rest]];
                    }
                }
            } elseif ($t === 'daterange' || $t === 'numrange') {
                foreach (['from','to'] as $side) {
                    $sv = (string)($f[$side]['value'] ?? '');
                    if ($sv !== '') {
                        $currentParams[$f[$side]['name']] = $sv;
                        $activeChips[] = ['label' => $f['label'] . ($side === 'from' ? ' ≥ ' : ' ≤ ') . $sv, 'set' => [$f[$side]['name'] => '']];
                    }
                }
            } else {
                $v = (string)($f['value'] ?? '');
                if ($v !== '') {
                    $currentParams[$f['name']] = $v;
                    $activeChips[] = ['label' => $f['label'] . ': ' . $optLabel($f, $v), 'set' => [$f['name'] => '']];
                }
            }
        }
        $nActive = count($activeChips);

        // ── Filtros guardados ───────────────────────────────────────────────
        $savedFilters = [];
        if ($savedOn && $pdo instanceof PDO) {
            try {
                $st = $pdo->prepare('SELECT id, nombre FROM prov_saved_filters WHERE (user_id = ? OR es_global = 1) AND vista = ? ORDER BY nombre');
                $st->execute([(int)($_SESSION['user_id'] ?? 0), $vista]);
                $savedFilters = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {}
        }
        $currentFilterId = (int)($_GET['filter_id'] ?? 0);

        // Params filtro serializables (sin keep/sort) para "guardar filtro"
        $saveableParams = $currentParams;
        unset($saveableParams['sort'], $saveableParams['dir']);
        foreach ($keep as $k => $_) unset($saveableParams[$k]);

        $chipRemoveUrl = function(array $set) use ($view, $currentParams): string {
            $p = $currentParams;
            foreach ($set as $k => $v) {
                if (is_array($v) && !$v) unset($p[$k]);
                elseif ($v === '' || $v === null) unset($p[$k]);
                else $p[$k] = $v;
            }
            unset($p['page']);
            return nx_qs($view, $p);
        };
        $palette = nx_color_palette();
?>
<div class="nx-toolbar relative" id="<?php echo s($id); ?>-toolbar" data-nx-toolbar data-view="<?php echo s($view); ?>">
  <form hx-get="<?php echo s($baseUrl); ?>" hx-target="#main-content" hx-push-url="true" data-nx-form>
    <?php foreach ($keep as $k => $v): ?>
    <input type="hidden" name="<?php echo s((string)$k); ?>" value="<?php echo s((string)$v); ?>">
    <?php endforeach; ?>
    <?php if (isset($_GET['sort'])): ?>
    <input type="hidden" name="sort" value="<?php echo s((string)$_GET['sort']); ?>">
    <input type="hidden" name="dir" value="<?php echo s((string)($_GET['dir'] ?? 'asc')); ?>">
    <?php endif; ?>

    <!-- ── Línea única superior ─────────────────────────────────────────── -->
    <div class="flex flex-wrap items-center gap-2">
      <?php if ($search): ?>
      <div class="relative flex-1 min-w-[200px]">
        <i data-lucide="search" class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary/60 pointer-events-none"></i>
        <input type="text" name="<?php echo s($search['name']); ?>" value="<?php echo s((string)$search['value']); ?>"
               placeholder="<?php echo s($search['placeholder'] ?? 'Buscar...'); ?>" autocomplete="off"
               hx-get="<?php echo s($baseUrl); ?>" hx-target="#main-content" hx-push-url="true"
               hx-trigger="input changed delay:350ms, search" hx-include="closest form"
               class="w-full bg-surface pl-8 pr-3 py-2 rounded-md text-sm border border-secondary/20 focus:outline-hidden focus:border-tertiary/50">
      </div>
      <?php endif; ?>

      <button type="button" data-nx-toggle="<?php echo s($id); ?>-fpanel"
              class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md border label-mono text-[10px] cursor-pointer transition-colors <?php echo $nActive > 0 ? 'border-tertiary/40 text-tertiary bg-tertiary/5' : 'border-secondary/20 text-secondary hover:bg-neutral/40'; ?>">
        <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i>
        Filtros<?php if ($nActive > 0): ?> <span class="inline-flex items-center justify-center min-w-[16px] h-4 px-1 rounded-full bg-tertiary text-white text-[9px]"><?php echo $nActive; ?></span><?php endif; ?>
        <i data-lucide="chevron-down" class="w-2.5 h-2.5"></i>
      </button>

      <?php if ($export): ?>
      <button type="button" data-nx-modal-open="<?php echo s($id); ?>-epanel-modal"
              class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:bg-neutral/40 cursor-pointer transition-colors">
        <i data-lucide="download" class="w-3.5 h-3.5"></i>
        Exportar
      </button>
      <?php endif; ?>

      <?php echo $extra; ?>

      <?php if ($primary): ?>
        <?php if (isset($primary['hx-get'])): ?>
        <a hx-get="<?php echo s($primary['hx-get']); ?>" hx-target="#main-content" hx-push-url="true"
           class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] cursor-pointer whitespace-nowrap"><?php echo s($primary['label']); ?></a>
        <?php else: ?>
        <button type="button" onclick="<?php echo s($primary['onclick'] ?? ''); ?>"
                class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] whitespace-nowrap"><?php echo s($primary['label']); ?></button>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- ── Chips de filtros activos ─────────────────────────────────────── -->
    <?php if ($nActive > 0): ?>
    <div class="flex flex-wrap items-center gap-1.5 mt-2">
      <?php foreach ($activeChips as $chip): ?>
      <span class="inline-flex items-center gap-1 pl-2 pr-1 py-0.5 rounded-full bg-tertiary/10 border border-tertiary/20 text-tertiary label-mono text-[9px]">
        <?php echo s($chip['label']); ?>
        <a hx-get="<?php echo s($chipRemoveUrl($chip['set'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="w-3.5 h-3.5 rounded-full hover:bg-tertiary/20 flex items-center justify-center cursor-pointer" title="Quitar filtro">×</a>
      </span>
      <?php endforeach; ?>
      <a hx-get="<?php echo s(nx_qs($view, $keep)); ?>" hx-target="#main-content" hx-push-url="true"
         class="label-mono text-[9px] text-secondary underline cursor-pointer ml-1">Limpiar todo</a>
    </div>
    <?php endif; ?>

    <!-- ── Panel de filtros colapsable ──────────────────────────────────── -->
    <div id="<?php echo s($id); ?>-fpanel" data-nx-panel class="hidden absolute left-0 right-0 top-full mt-2 z-40 bg-surface rounded-lg border border-secondary/20 shadow-xl p-4 space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
        <?php foreach ($fields as $f): $t = $f['type'] ?? 'text'; ?>
        <div class="space-y-1 <?php echo $t === 'multiselect' ? 'md:col-span-2 lg:col-span-1' : ''; ?>">
          <label class="block label-mono text-[9px] text-secondary uppercase"><?php echo s($f['label']); ?></label>
          <?php if ($t === 'select'): ?>
            <div class="flex items-center gap-1.5">
              <select name="<?php echo s($f['name']); ?>" class="flex-1 bg-neutral px-2.5 py-1.5 rounded-md text-xs border border-secondary/20">
                <option value=""><?php echo s($f['all_label'] ?? 'Todos'); ?></option>
                <?php foreach ((array)$f['options'] as $k => $o):
                    $ov = is_array($o) ? (string)$o['value'] : (string)$k;
                    $ol = is_array($o) ? (string)$o['label'] : (string)$o;
                    $oc = is_array($o) && isset($o['count']) ? ' (' . (int)$o['count'] . ')' : '';
                ?>
                <option value="<?php echo s($ov); ?>" <?php if ((string)($f['value'] ?? '') === $ov) echo 'selected'; ?>><?php echo s($ol . $oc); ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (!empty($f['create'])): ?>
              <button type="button" data-nx-create-toggle="<?php echo s($id . '-new-' . $f['name']); ?>"
                      class="px-2 py-1.5 rounded-md border border-dashed border-tertiary/40 text-tertiary label-mono text-[9px] whitespace-nowrap" title="<?php echo s($f['create']['label']); ?>"><i data-lucide="plus" class="w-3 h-3"></i></button>
              <?php endif; ?>
            </div>
          <?php elseif ($t === 'multiselect'): ?>
            <div class="rounded-md border border-secondary/20 bg-neutral/40 p-2 max-h-32 overflow-y-auto space-y-1">
              <?php if (empty($f['options'])): ?>
              <p class="label-mono text-[9px] text-secondary/60 italic">Sin opciones todavía.</p>
              <?php endif; ?>
              <?php foreach ((array)$f['options'] as $o): ?>
              <label class="flex items-center gap-2 cursor-pointer hover:bg-neutral/60 rounded px-1 py-0.5">
                <input type="checkbox" name="<?php echo s($f['name']); ?>[]" value="<?php echo s((string)$o['value']); ?>"
                       <?php if (in_array((string)$o['value'], array_map('strval', (array)($f['values'] ?? [])), true)) echo 'checked'; ?>
                       class="w-3.5 h-3.5 rounded border-secondary/30">
                <span class="inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] <?php echo s((string)($o['color_class'] ?? 'text-secondary bg-neutral')); ?>"><?php echo s((string)$o['label']); ?></span>
              </label>
              <?php endforeach; ?>
            </div>
            <?php if (!empty($f['create'])): ?>
            <button type="button" data-nx-create-toggle="<?php echo s($id . '-new-' . $f['name']); ?>"
                    class="label-mono text-[9px] text-tertiary underline cursor-pointer"><?php echo s($f['create']['label']); ?></button>
            <?php endif; ?>
          <?php elseif ($t === 'daterange'): ?>
            <div class="flex items-center gap-1">
              <input type="text" name="<?php echo s($f['from']['name']); ?>" value="<?php echo s((string)$f['from']['value']); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="flex-1 min-w-0 bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20">
              <span class="text-secondary label-mono text-[9px]">—</span>
              <input type="text" name="<?php echo s($f['to']['name']); ?>" value="<?php echo s((string)$f['to']['value']); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="flex-1 min-w-0 bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20">
            </div>
          <?php elseif ($t === 'numrange'): ?>
            <div class="flex items-center gap-1">
              <input type="number" name="<?php echo s($f['from']['name']); ?>" value="<?php echo s((string)$f['from']['value']); ?>" step="<?php echo s($f['step'] ?? '0.01'); ?>" placeholder="Mín." class="flex-1 min-w-0 bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20">
              <span class="text-secondary label-mono text-[9px]">—</span>
              <input type="number" name="<?php echo s($f['to']['name']); ?>" value="<?php echo s((string)$f['to']['value']); ?>" step="<?php echo s($f['step'] ?? '0.01'); ?>" placeholder="Máx." class="flex-1 min-w-0 bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20">
            </div>
          <?php elseif ($t === 'date'): ?>
            <input type="text" name="<?php echo s($f['name']); ?>" value="<?php echo s((string)($f['value'] ?? '')); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20">
          <?php elseif ($t === 'number'): ?>
            <input type="number" name="<?php echo s($f['name']); ?>" value="<?php echo s((string)($f['value'] ?? '')); ?>" min="<?php echo s($f['min'] ?? ''); ?>" step="<?php echo s($f['step'] ?? '1'); ?>" class="w-full bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20">
          <?php else: ?>
            <input type="text" name="<?php echo s($f['name']); ?>" value="<?php echo s((string)($f['value'] ?? '')); ?>" class="w-full bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20">
          <?php endif; ?>

          <?php if (!empty($f['create'])): ?>
          <!-- Creación inline (etiqueta / estado) -->
          <div id="<?php echo s($id . '-new-' . $f['name']); ?>" class="hidden mt-1 p-2 rounded-md border border-tertiary/30 bg-tertiary/5 space-y-1.5"
               data-nx-create data-action="<?php echo s($f['create']['action']); ?>" data-extra='<?php echo s(json_encode($f['create']['extra'] ?? new stdClass(), JSON_UNESCAPED_UNICODE)); ?>'>
            <input type="text" data-nx-create-nombre placeholder="Nombre..." maxlength="100"
                   class="w-full bg-surface px-2 py-1.5 rounded-md text-xs border border-secondary/20">
            <div class="flex items-center gap-1.5">
              <select data-nx-create-color class="flex-1 bg-surface px-2 py-1.5 rounded-md text-xs border border-secondary/20">
                <?php foreach ($palette as $cls => $cname): ?>
                <option value="<?php echo s($cls); ?>"><?php echo s($cname); ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" data-nx-create-submit class="px-2.5 py-1.5 rounded-md bg-tertiary text-white label-mono text-[9px]">Crear</button>
            </div>
            <p class="label-mono text-[8px] text-secondary/70">Disponible al instante para filtrar y asignar.</p>
          </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Pie del panel: aplicar / limpiar / filtros guardados -->
      <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-secondary/10">
        <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Aplicar filtros</button>
        <a hx-get="<?php echo s(nx_qs($view, $keep)); ?>" hx-target="#main-content" hx-push-url="true"
           class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer">Limpiar todo</a>

        <?php if ($savedOn): ?>
        <div class="ml-auto flex flex-wrap items-center gap-1.5" data-nx-saved data-vista="<?php echo s($vista); ?>"
             data-params='<?php echo s(json_encode($saveableParams ?: new stdClass(), JSON_UNESCAPED_UNICODE)); ?>'>
          <span class="label-mono text-[9px] text-secondary uppercase">Guardados:</span>
          <select data-nx-saved-select class="bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20 max-w-[150px]">
            <option value="">— Aplicar filtro —</option>
            <?php foreach ($savedFilters as $sf): ?>
            <option value="<?php echo (int)$sf['id']; ?>" <?php if ($currentFilterId === (int)$sf['id']) echo 'selected'; ?>><?php echo s((string)$sf['nombre']); ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($currentFilterId > 0): ?>
          <button type="button" data-nx-saved-del="<?php echo $currentFilterId; ?>" title="Eliminar filtro seleccionado"
                  class="px-2 py-1.5 rounded-md border border-red-500/30 text-red-700 label-mono text-[9px]"><i data-lucide="x" class="w-3 h-3"></i></button>
          <?php endif; ?>
          <input type="text" data-nx-saved-nombre placeholder="Nombre del filtro" maxlength="100"
                 class="bg-neutral px-2 py-1.5 rounded-md text-xs border border-secondary/20 w-32">
          <button type="button" data-nx-saved-save class="px-2.5 py-1.5 rounded-md border border-tertiary/40 text-tertiary label-mono text-[9px] inline-flex items-center gap-1"><i data-lucide="save" class="w-3 h-3"></i> Guardar actual</button>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <?php if ($export): ?>
  <!-- ── Popup de exportación ─────────────────────────────────────────────── -->
  <div id="<?php echo s($id); ?>-epanel-modal" class="hidden fixed inset-0 z-[55]" role="dialog" aria-modal="true" data-prov-modal>
    <div class="absolute inset-0 bg-black/40 backdrop-blur-[2px]" data-nx-modal-close></div>
    <div class="absolute inset-0 overflow-y-auto p-4 md:p-8 flex items-center justify-center">
      <section class="relative bg-surface rounded-xl border border-secondary/20 shadow-2xl w-full max-w-lg my-auto p-6 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="font-display font-bold text-primary uppercase text-sm inline-flex items-center gap-2"><i data-lucide="download" class="w-4 h-4"></i> Exportar</h3>
          <button type="button" data-nx-modal-close class="p-1.5 rounded-md border border-secondary/20 text-secondary hover:bg-neutral/40" title="Cerrar">
            <i data-lucide="x" class="w-4 h-4"></i>
          </button>
        </div>
        <form id="<?php echo s($id); ?>-epanel" data-nx-export-form method="post"
              action="router.php?view=<?php echo s($export['view'] ?? $view); ?>&action=<?php echo s($export['action']); ?>"
              class="space-y-4">
          <?php foreach ($currentParams as $k => $v): ?>
            <?php if (is_array($v)): foreach ($v as $vv): ?>
            <input type="hidden" name="<?php echo s((string)$k); ?>[]" value="<?php echo s((string)$vv); ?>">
            <?php endforeach; else: ?>
            <input type="hidden" name="<?php echo s((string)$k); ?>" value="<?php echo s((string)$v); ?>">
            <?php endif; ?>
          <?php endforeach; ?>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div class="space-y-1">
              <label class="block label-mono text-[10px] text-secondary uppercase">Formato</label>
              <select name="formato" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <?php $fmts = (array)($export['formats'] ?? ['csv']); $fmtLbl = ['csv'=>'CSV','excel'=>'Excel (.xls)','pdf'=>'PDF']; ?>
                <?php foreach ($fmts as $fm): ?>
                <option value="<?php echo s($fm); ?>"><?php echo s($fmtLbl[$fm] ?? strtoupper($fm)); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php if (!empty($export['periods'])): ?>
            <div class="space-y-1">
              <label class="block label-mono text-[10px] text-secondary uppercase">Periodo</label>
              <select name="periodo" data-nx-export-periodo class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="activo">Filtros activos actuales</option>
                <option value="mes">Mes concreto</option>
                <option value="anyo">Año completo</option>
                <option value="rango">Rango de fechas</option>
                <option value="todo">Todo el histórico</option>
              </select>
            </div>
            <div class="space-y-1 hidden" data-nx-export-grp="mes">
              <label class="block label-mono text-[10px] text-secondary uppercase">Mes</label>
              <div class="flex gap-1">
                <select name="periodo_mes_m" class="flex-1 bg-neutral px-2 py-2 rounded-md text-sm border border-secondary/20">
                  <?php $mesesEs = [1=>'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre']; ?>
                  <?php foreach ($mesesEs as $mi => $mn): ?>
                  <option value="<?php echo $mi; ?>" <?php if ($mi === (int)date('n')) echo 'selected'; ?>><?php echo $mn; ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="number" name="periodo_mes_y" value="<?php echo date('Y'); ?>" min="2000" max="2100" class="w-20 bg-neutral px-2 py-2 rounded-md text-sm border border-secondary/20">
              </div>
            </div>
            <div class="space-y-1 hidden" data-nx-export-grp="anyo">
              <label class="block label-mono text-[10px] text-secondary uppercase">Año</label>
              <input type="number" name="periodo_anyo" value="<?php echo date('Y'); ?>" min="2000" max="2100" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div class="md:col-span-2 space-y-1 hidden" data-nx-export-grp="rango">
              <label class="block label-mono text-[10px] text-secondary uppercase">Rango</label>
              <div class="flex items-center gap-1">
                <input type="text" name="periodo_desde" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="flex-1 bg-neutral px-2 py-2 rounded-md text-sm border border-secondary/20">
                <span class="text-secondary label-mono text-[9px]">—</span>
                <input type="text" name="periodo_hasta" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="flex-1 bg-neutral px-2 py-2 rounded-md text-sm border border-secondary/20">
              </div>
            </div>
            <?php endif; ?>
          </div>
          <div class="flex items-center justify-end gap-2 pt-1">
            <span data-nx-export-status class="label-mono text-[9px] text-secondary mr-auto"></span>
            <button type="button" data-nx-modal-close class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
            <button type="submit" data-nx-export-submit class="px-4 py-2 rounded-md bg-emerald-600 text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="download" class="w-3 h-3"></i> Descargar</button>
          </div>
        </form>
      </section>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if (empty($GLOBALS['__nx_export_modal'])): $GLOBALS['__nx_export_modal'] = true; ?>
<!-- ── Popup de vista previa de exportación (PDF), compartido por todos los listados ── -->
<div id="nx-export-preview-modal" class="hidden fixed inset-0 z-[60]" role="dialog" aria-modal="true" data-prov-modal>
  <div class="absolute inset-0 bg-black/50 backdrop-blur-[1px]" onclick="document.getElementById('nx-export-preview-modal').classList.add('hidden')"></div>
  <div class="absolute inset-0 overflow-y-auto p-4 md:p-8 flex items-start justify-center">
    <section class="relative bg-surface rounded-xl border border-secondary/20 shadow-2xl w-full max-w-5xl mt-[3vh] flex flex-col" style="height:92vh">
      <div class="flex items-center justify-between px-5 py-3 border-b border-secondary/10 shrink-0">
        <h3 class="font-display font-bold text-primary uppercase text-sm inline-flex items-center gap-2"><i data-lucide="file-text" class="w-4 h-4"></i> Vista previa de exportación</h3>
        <button type="button" onclick="document.getElementById('nx-export-preview-modal').classList.add('hidden')"
                class="p-1.5 rounded-md border border-secondary/20 text-secondary hover:bg-neutral/40" title="Cerrar">
          <i data-lucide="x" class="w-4 h-4"></i>
        </button>
      </div>
      <iframe id="nx-export-preview-frame" class="flex-1 w-full rounded-b-xl" style="border:0"></iframe>
    </section>
  </div>
</div>
<?php endif; ?>

<?php if (empty($GLOBALS['__nx_toolbar_js'])): $GLOBALS['__nx_toolbar_js'] = true; ?>
<script data-fragment-script="nx-toolbar">
(function () {
    if (window.__nxToolbarInit) return;
    window.__nxToolbarInit = true;

    // htmx.config.refreshOnHistoryMiss lo decide el core (admin.php, junto al
    // resto de la configuración de htmx): es global y no le corresponde a un
    // módulo. Aquí vivía esa mitigación, con su comentario partido en dos: la
    // cola quedó suelta más abajo, sin `//`, y rompía el script entero.
if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="inline-flex items-center rounded-lg border border-slate-300 px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"></button>'
        + '<button type="button" data-nx-ok class="inline-flex items-center rounded-lg px-3 py-1.5 text-[12.5px] font-semibold text-white ' + (opts.tone === 'danger' ? 'bg-red-600 hover:bg-red-500' : 'bg-slate-900 hover:bg-slate-700') + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}
    function closeAllPanels(except) {
        document.querySelectorAll('[data-nx-panel]').forEach(function (p) {
            if (p !== except) p.classList.add('hidden');
        });
    }
    function toast(msg, type) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'success' } }));
    }
    function refreshView(tb, extraParams) {
        var form = tb.querySelector('[data-nx-form]');
        if (form && window.htmx) {
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        }
    }

    // Exportación vía fetch: nunca navega ni abre pestañas en blanco. CSV/Excel
    // se descargan como blob; PDF se muestra en el popup de vista previa; los
    // errores salen como toast sobre la página actual (ya estilada).
    document.addEventListener('submit', function (e) {
        var form = e.target.closest('[data-nx-export-form]');
        if (!form) return;
        e.preventDefault();
        var btn    = form.querySelector('[data-nx-export-submit]');
        var status = form.querySelector('[data-nx-export-status]');
        var fd = new FormData(form);
        if (btn) btn.disabled = true;
        if (status) status.textContent = 'Generando…';
        fetch(form.getAttribute('action'), { method: 'POST', body: fd })
            .then(function (r) {
                var ct = (r.headers.get('Content-Type') || '').toLowerCase();
                if (ct.indexOf('application/json') !== -1) {
                    return r.json().then(function (d) {
                        toast((d && d.error) || 'Error al exportar.', 'error');
                    });
                }
                if (ct.indexOf('text/html') !== -1) {
                    // PDF: vista previa imprimible en popup, sin abrir pestaña. Se
                    // escribe el HTML directamente en el documento del iframe (en
                    // vez de src=blob:...) porque la CSP del sitio puede bloquear
                    // blob: en frame-src ("contenido bloqueado").
                    return r.text().then(function (html) {
                        var frame = document.getElementById('nx-export-preview-frame');
                        var doc = frame.contentDocument || frame.contentWindow.document;
                        doc.open(); doc.write(html); doc.close();
                        document.getElementById('nx-export-preview-modal').classList.remove('hidden');
                        closeAllPanels(null);
                    });
                }
                // CSV / Excel: descarga directa sin navegar
                return r.blob().then(function (blob) {
                    var cd = r.headers.get('Content-Disposition') || '';
                    var m  = cd.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i);
                    var filename = m ? decodeURIComponent(m[1]) : 'export';
                    var url2 = URL.createObjectURL(blob);
                    var a = document.createElement('a');
                    a.href = url2; a.download = filename;
                    document.body.appendChild(a); a.click(); a.remove();
                    setTimeout(function () { URL.revokeObjectURL(url2); }, 4000);
                    toast('Exportación descargada.', 'success');
                    closeAllPanels(null);
                });
            })
            .catch(function (err) { toast('Error de red al exportar: ' + (err && err.message ? err.message : err), 'error'); })
            .finally(function () {
                if (btn) btn.disabled = false;
                if (status) status.textContent = '';
            });
    });

    document.addEventListener('click', function (e) {
        // Toggle de paneles (filtros)
        var tBtn = e.target.closest('[data-nx-toggle]');
        if (tBtn) {
            var panel = document.getElementById(tBtn.getAttribute('data-nx-toggle'));
            if (panel) {
                var willOpen = panel.classList.contains('hidden');
                closeAllPanels(null);
                if (willOpen) panel.classList.remove('hidden');
            }
            return;
        }
        // Botón cerrar dentro de un panel
        var closeBtn = e.target.closest('[data-nx-close]');
        if (closeBtn) { closeAllPanels(null); return; }

        // Popup de exportación (modal centrado, no dropdown)
        var mOpen = e.target.closest('[data-nx-modal-open]');
        if (mOpen) {
            closeAllPanels(null);
            var m = document.getElementById(mOpen.getAttribute('data-nx-modal-open'));
            if (m) m.classList.remove('hidden');
            return;
        }
        var mClose = e.target.closest('[data-nx-modal-close]');
        if (mClose) {
            var modalEl = mClose.closest('[data-prov-modal]');
            if (modalEl) modalEl.classList.add('hidden');
            return;
        }

        // Toggle de bloque de creación inline
        var cBtn = e.target.closest('[data-nx-create-toggle]');
        if (cBtn) {
            var blk = document.getElementById(cBtn.getAttribute('data-nx-create-toggle'));
            if (blk) blk.classList.toggle('hidden');
            return;
        }

        // Crear etiqueta/estado inline
        var sBtn = e.target.closest('[data-nx-create-submit]');
        if (sBtn) {
            var box = sBtn.closest('[data-nx-create]');
            var tb  = sBtn.closest('[data-nx-toolbar]');
            if (!box || !tb) return;
            var nombre = (box.querySelector('[data-nx-create-nombre]') || {}).value || '';
            var color  = (box.querySelector('[data-nx-create-color]') || {}).value || '';
            if (!nombre.trim()) { toast('Escribe un nombre.', 'error'); return; }
            var fd = new FormData();
            fd.append('nombre', nombre.trim());
            fd.append('color_class', color);
            try {
                var extra = JSON.parse(box.getAttribute('data-extra') || '{}');
                Object.keys(extra).forEach(function (k) { fd.append(k, extra[k]); });
            } catch (err) {}
            sBtn.disabled = true;
            fetch('router.php?view=' + encodeURIComponent(tb.getAttribute('data-view')) + '&action=' + encodeURIComponent(box.getAttribute('data-action')), { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.ok) { toast(d.message || 'Creado correctamente.'); refreshView(tb); }
                    else toast((d && d.error) || 'Error al crear.', 'error');
                })
                .catch(function () { toast('Error de red al crear.', 'error'); })
                .finally(function () { sBtn.disabled = false; });
            return;
        }

        // Guardar filtro actual
        var gBtn = e.target.closest('[data-nx-saved-save]');
        if (gBtn) {
            var wrap = gBtn.closest('[data-nx-saved]');
            var tb2  = gBtn.closest('[data-nx-toolbar]');
            if (!wrap || !tb2) return;
            var nom = (wrap.querySelector('[data-nx-saved-nombre]') || {}).value || '';
            if (!nom.trim()) { toast('Pon un nombre al filtro.', 'error'); return; }
            // Serializar los filtros ACTUALES del formulario (no los del último render)
            var form2 = tb2.querySelector('[data-nx-form]');
            var fd2 = new FormData(form2);
            var obj = {};
            fd2.forEach(function (v, k) {
                if (v === '' || k === 'page' || k === 'filter_id') return;
                if (k.endsWith('[]')) {
                    var kk = k.slice(0, -2);
                    (obj[kk] = obj[kk] || []).push(v);
                } else obj[k] = v;
            });
            var fd3 = new FormData();
            fd3.append('nombre', nom.trim());
            fd3.append('vista', wrap.getAttribute('data-vista') || '');
            fd3.append('filtros_json', JSON.stringify(obj));
            gBtn.disabled = true;
            fetch('router.php?view=' + encodeURIComponent(tb2.getAttribute('data-view')) + '&action=saved_filter_save', { method: 'POST', body: fd3 })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.ok) { toast(d.message || 'Filtro guardado.'); refreshView(tb2); }
                    else toast((d && d.error) || 'Error al guardar.', 'error');
                })
                .catch(function () { toast('Error de red.', 'error'); })
                .finally(function () { gBtn.disabled = false; });
            return;
        }

        // Eliminar filtro guardado
        var dBtn = e.target.closest('[data-nx-saved-del]');
        if (dBtn) {
            if (!dBtn.dataset.nxConfirmed) {
                nxConfirm('¿Eliminar este filtro guardado?', { tone: 'danger' }).then(function (ok) { if (!ok) return; dBtn.dataset.nxConfirmed = '1'; dBtn.click(); delete dBtn.dataset.nxConfirmed; });
                return;
            }
            var tb3 = dBtn.closest('[data-nx-toolbar]');
            var fd4 = new FormData();
            fd4.append('filter_id', dBtn.getAttribute('data-nx-saved-del'));
            fetch('router.php?view=' + encodeURIComponent(tb3.getAttribute('data-view')) + '&action=saved_filter_delete', { method: 'POST', body: fd4 })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.ok) {
                        toast(d.message || 'Filtro eliminado.');
                        if (window.htmx) htmx.ajax('GET', 'router.php?view=' + tb3.getAttribute('data-view'), { target: '#main-content', swap: 'innerHTML' });
                    } else toast((d && d.error) || 'Error.', 'error');
                });
            return;
        }

        // Clic fuera de la toolbar → cerrar paneles
        if (!e.target.closest('[data-nx-toolbar]')) closeAllPanels(null);
    });

    // Aplicar filtro guardado al cambiar el select
    document.addEventListener('change', function (e) {
        var sel = e.target.closest('[data-nx-saved-select]');
        if (sel) {
            var tb = sel.closest('[data-nx-toolbar]');
            var url = 'router.php?view=' + tb.getAttribute('data-view') + (sel.value ? '&filter_id=' + sel.value : '');
            if (window.htmx) htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML', pushUrl: true });
            return;
        }
        // Mostrar/ocultar grupos del panel export según el periodo
        var per = e.target.closest('[data-nx-export-periodo]');
        if (per) {
            var pf = per.closest('form');
            pf.querySelectorAll('[data-nx-export-grp]').forEach(function (g) {
                g.classList.toggle('hidden', g.getAttribute('data-nx-export-grp') !== per.value);
            });
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllPanels(null);
            document.querySelectorAll('[data-prov-modal]').forEach(function (m) { m.classList.add('hidden'); });
        }
    });
})();
</script>
<?php endif; ?>
<?php
    }
}
