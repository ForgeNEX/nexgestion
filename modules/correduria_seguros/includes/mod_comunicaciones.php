<?php
/**
 * MOD-10 · COMUNICACIONES — lógica compartida: filtros del registro,
 * variables de plantilla y combobox buscable de clientes (reutilizado
 * también por Calendario/Tareas).
 */
require_once __DIR__ . '/helpers.php';

/**
 * Filtros del registro de comunicaciones desde GET/POST.
 * Claves: q, ch (canal), ag (agente), cli (cliente), dir (dirección),
 * st (estado), from, to. Devuelve [$where, $params, $chips].
 */
function cs_comm_filters(array $src): array {
    $where = ['1=1']; $params = []; $chips = [];
    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(cm.subject LIKE ? OR cm.body LIKE ? OR cm.outcome LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $ch = trim((string)($src['ch'] ?? ''));
    if (isset(cs_channels()[$ch])) {
        $where[] = 'cm.channel = ?'; $params[] = $ch;
        $chips[] = ['k' => 'ch', 'label' => 'Canal: ' . cs_channels()[$ch]['label']];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'cm.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 'cm.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }
    $dir = trim((string)($src['dir'] ?? ''));
    if (in_array($dir, ['saliente', 'entrante'], true)) {
        $where[] = 'cm.direction = ?'; $params[] = $dir;
        $chips[] = ['k' => 'dir', 'label' => 'Dirección: ' . ucfirst($dir)];
    }
    $st = trim((string)($src['st'] ?? ''));
    if (isset(cs_comm_statuses()[$st])) {
        $where[] = 'cm.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_comm_statuses()[$st]['label']];
    }
    $from = trim((string)($src['from'] ?? ''));
    if ($from !== '') { $where[] = 'date(COALESCE(cm.completed_at, cm.scheduled_at, cm.created_at)) >= ?'; $params[] = $from; $chips[] = ['k' => 'from', 'label' => 'Desde ' . cs_date_es($from)]; }
    $to = trim((string)($src['to'] ?? ''));
    if ($to !== '') { $where[] = 'date(COALESCE(cm.completed_at, cm.scheduled_at, cm.created_at)) <= ?'; $params[] = $to; $chips[] = ['k' => 'to', 'label' => 'Hasta ' . cs_date_es($to)]; }
    if (cs_role() === 'agente') { $where[] = 'cm.agent_id = ?'; $params[] = cs_agent_id(); }
    return [implode(' AND ', $where), $params, $chips];
}

/** Variables disponibles en plantillas (picker del editor). */
function cs_tpl_variables(): array {
    return ['client_name', 'policy_number', 'expiry_date', 'agent_name', 'brand_name', 'claim_number', 'invoice_number', 'total'];
}

/** Datos de ejemplo para previsualizar plantillas. */
function cs_tpl_sample_vars(): array {
    return [
        'client_name'   => 'María García Núñez',
        'policy_number' => 'AUT-' . date('Y') . '-00821',
        'expiry_date'   => date('d/m/Y', strtotime('+30 days')),
        'agent_name'    => 'Laura Gómez Prieto',
        'brand_name'    => (string)cs_setting_get('brand_name', 'Correduría'),
        'claim_number'  => 'SIN-' . date('Y') . '-0001',
        'invoice_number'=> 'FAC-' . date('Y') . '-0001',
        'total'         => '321,25 €',
    ];
}

/**
 * Combobox buscable de clientes (usa la acción cli_search).
 * Emite input visible + hidden con el id + dropdown; el JS global (una vez)
 * va delegado en document para sobrevivir a los swaps de HTMX.
 */
function cs_client_combobox(string $hiddenName = 'client_id', ?int $preId = null, string $placeholder = 'Buscar cliente…'): string {
    $pre = $preId ? cs_fetch('cs_clients', $preId, true) : null;
    $preName = $pre ? cs_client_name($pre) : '';
    $h = '<div class="cs-combo relative" data-combo="cliente">'
       . '<input type="hidden" name="' . s($hiddenName) . '" value="' . ($preId ?: '') . '" data-combo-id>'
       . '<div class="relative">'
       . '<i data-lucide="search" class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>'
       . '<input type="text" value="' . s($preName) . '" placeholder="' . s($placeholder) . '" autocomplete="off" data-combo-input
              class="' . s(ui_field_classes('text', 'sm')) . ' pl-8 pr-3">'
       . '</div>'
       . '<div data-combo-list class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-xl z-[60] max-h-52 overflow-y-auto"></div>'
       . '</div>';
    $h .= <<<'HTML'
<script data-fragment-script="cs-combo-js">
(function () {
  if (window.__csComboInit) return;
  window.__csComboInit = true;
  var timer = null;
  document.addEventListener('input', function (e) {
    var input = e.target.closest ? e.target : null;
    if (!input || !input.matches('[data-combo-input]')) return;
    var box = input.closest('.cs-combo');
    var list = box.querySelector('[data-combo-list]');
    var hidden = box.querySelector('[data-combo-id]');
    hidden.value = '';
    clearTimeout(timer);
    var q = input.value.trim();
    if (q.length < 1) { list.classList.add('hidden'); return; }
    timer = setTimeout(function () {
      fetch('router.php?view=correduria_clientes&action=cli_search&q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var items = (j && j.results) || [];
          if (!items.length) { list.innerHTML = '<p class="px-3 py-2 text-[12px] text-slate-400">Sin resultados</p>'; }
          else {
            list.innerHTML = items.map(function (c) {
              return '<button type="button" data-combo-opt data-id="' + c.id + '" data-name="' + c.name.replace(/"/g, '&quot;') +
                '" class="w-full text-left px-3 py-1.5 text-[12.5px] hover:bg-indigo-50"><span class="font-medium">' + c.name +
                '</span> <span class="text-[11px] text-slate-400">' + (c.nif || '') + '</span></button>';
            }).join('');
          }
          list.classList.remove('hidden');
        });
    }, 250);
  });
  document.addEventListener('click', function (e) {
    var opt = e.target.closest && e.target.closest('[data-combo-opt]');
    if (opt) {
      var box = opt.closest('.cs-combo');
      box.querySelector('[data-combo-id]').value = opt.getAttribute('data-id');
      box.querySelector('[data-combo-input]').value = opt.getAttribute('data-name');
      box.querySelector('[data-combo-list]').classList.add('hidden');
      return;
    }
    document.querySelectorAll('.cs-combo [data-combo-list]').forEach(function (l) {
      if (!l.closest('.cs-combo').contains(e.target)) l.classList.add('hidden');
    });
  });
})();
</script>
HTML;
    return $h;
}
