<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/semana_helpers.php
// Disponibilidad del profesor por semana (2.2.0): lectura de mod_swim_teacher_week_overrides
// tolerante a que la migración 000008 aún no esté aplicada, resumen de cambios, chip ámbar y el
// modal «Disponibilidad esta semana» (marcado + estilos + JS) que comparten Horario curso,
// Horario de uso diario y Parámetros. Prefijo swim_wk_.

declare(strict_types=1);

if (defined('SWIM_WK_HELPERS_LOADED')) {
    return;
}
define('SWIM_WK_HELPERS_LOADED', 1);

if (!function_exists('swim_wk_post')) {
    /** Valor escalar del POST recortado ('' si no viene). */
    function swim_wk_post(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return is_scalar($v) ? trim((string) $v) : '';
    }
}

if (!function_exists('swim_wk_ready')) {
    /** ¿Existe la tabla de cambios por semana? (migración 000008). */
    function swim_wk_ready(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT COUNT(*) FROM mod_swim_teacher_week_overrides WHERE 1 = 0');
            return true;
        } catch (Throwable) {
            return false;
        }
    }
}

if (!function_exists('swim_wk_day_offsets')) {
    /** @return array<string,int> letra del día ⇒ días desde el lunes */
    function swim_wk_day_offsets(): array
    {
        return ['L' => 0, 'M' => 1, 'X' => 2, 'J' => 3, 'V' => 4, 'S' => 5];
    }
}

if (!function_exists('swim_wk_day_date')) {
    /** Fecha (Y-m-d) de un día de la semana que empieza el lunes $weekStart. */
    function swim_wk_day_date(string $weekStart, string $day): string
    {
        $off = swim_wk_day_offsets()[$day] ?? 0;
        return date('Y-m-d', (int) strtotime($weekStart . ' +' . $off . ' day'));
    }
}

if (!function_exists('swim_wk_fmt')) {
    /** 28/09 (o 28/09/2026 con $year). */
    function swim_wk_fmt(string $date, bool $year = false): string
    {
        $ts = strtotime($date);
        return $ts ? date($year ? 'd/m/Y' : 'd/m', $ts) : $date;
    }
}

if (!function_exists('swim_wk_label')) {
    /** «28/09 – 04/10» (lunes a domingo). */
    function swim_wk_label(string $weekStart, bool $year = false): string
    {
        return swim_wk_fmt($weekStart) . ' – ' . swim_wk_fmt(date('Y-m-d', (int) strtotime($weekStart . ' +6 day')), $year);
    }
}

if (!function_exists('swim_wk_period_overrides')) {
    /**
     * Todos los cambios por semana de un periodo: [user_id][week_start][day] => {a,s,e,n}.
     * Devuelve [] si la tabla no existe todavía.
     * @return array<int, array<string, array<string, array{a:bool,s:?string,e:?string,n:string}>>>
     */
    function swim_wk_period_overrides(PDO $pdo, int $periodId, ?int $userId = null): array
    {
        $out = [];
        if ($periodId <= 0) {
            return $out;
        }
        try {
            $sql = 'SELECT user_id, week_start, day, is_active, start_time, end_time, notes FROM mod_swim_teacher_week_overrides WHERE period_id = :p';
            $params = [':p' => $periodId];
            if ($userId !== null) {
                $sql .= ' AND user_id = :u';
                $params[':u'] = $userId;
            }
            $st = $pdo->prepare($sql . ' ORDER BY week_start, user_id, day');
            $st->execute($params);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(int) $r['user_id']][substr((string) $r['week_start'], 0, 10)][(string) $r['day']] = [
                    'a' => (int) $r['is_active'] === 1,
                    's' => swim_valid_time((string) ($r['start_time'] ?? '')),
                    'e' => swim_valid_time((string) ($r['end_time'] ?? '')),
                    'n' => (string) ($r['notes'] ?? ''),
                ];
            }
        } catch (Throwable) {
            // Tabla aún sin crear (migración 000008 pendiente): sin cambios por semana.
        }
        return $out;
    }
}

if (!function_exists('swim_wk_summary')) {
    /**
     * Resumen legible de los cambios de una semana: «Lun 17:00–20:00 · Vie libra».
     * @param array<string, array{a:bool,s:?string,e:?string,n:string}> $days
     */
    function swim_wk_summary(array $days): string
    {
        $short = ['L' => 'Lun', 'M' => 'Mar', 'X' => 'Mié', 'J' => 'Jue', 'V' => 'Vie', 'S' => 'Sáb'];
        $parts = [];
        foreach (array_keys(swim_wk_day_offsets()) as $d) {
            if (!isset($days[$d])) {
                continue;
            }
            $o = $days[$d];
            $parts[] = $short[$d] . ' ' . ($o['a'] ? ($o['s'] . '–' . $o['e']) : 'libra');
        }
        return implode(' · ', $parts);
    }
}

if (!function_exists('swim_wk_chip')) {
    /** Chip ámbar de la cabecera del profesor: «Esta semana: 17:00–20:00» o «Libra esta semana». */
    function swim_wk_chip(bool $off, ?string $start, ?string $end, string $notes = ''): string
    {
        $text = $off ? 'Libra esta semana' : 'Esta semana: ' . (string) $start . '–' . (string) $end;
        $title = 'Cambio de disponibilidad solo para esta semana' . ($notes !== '' ? ' · ' . $notes : '');
        return '<span class="swim-wk-chip' . ($off ? ' is-off' : '') . '" title="' . s($title) . '">' . swim_icon('calendar', 'swim-ico swim-ico--sm') . s($text) . '</span>';
    }
}

if (!function_exists('swim_wk_teachers_payload')) {
    /**
     * Profesores del periodo para el modal: {uid: {name, color, days{L:{a,s,e}}}}.
     * @param list<array<string,mixed>> $teachers salida de swim_period_teachers
     */
    function swim_wk_teachers_payload(array $teachers): array
    {
        $out = [];
        foreach ($teachers as $t) {
            $days = [];
            foreach ((array) $t['days'] as $d => $cfg) {
                $days[$d] = ['a' => (bool) $cfg['is_active'], 's' => (string) $cfg['start_time'], 'e' => (string) $cfg['end_time']];
            }
            $out[(string) $t['user_id']] = ['name' => (string) $t['name'], 'color' => (string) $t['color'], 'days' => $days];
        }
        return $out;
    }
}

if (!function_exists('swim_wk_block')) {
    /**
     * Modal «Disponibilidad esta semana» + estilos + JS. Se abre con cualquier elemento
     * [data-wk-open data-wk-user="id" (data-wk-week="Y-m-d")] y quita una semana con
     * [data-wk-remove data-wk-user data-wk-week].
     * @param array{view:string,viewId:string,action:string,period:array,teachers:list<array>,week:string,canEdit:bool,ready?:bool,overrides?:array} $cfg
     */
    function swim_wk_block(PDO $pdo, array $cfg): string
    {
        $period = $cfg['period'];
        $ready = $cfg['ready'] ?? swim_wk_ready($pdo);
        $data = [
            'view' => $cfg['view'],
            'viewId' => $cfg['viewId'],
            'action' => $cfg['action'],
            'canEdit' => (bool) $cfg['canEdit'],
            'ready' => $ready,
            'week' => swim_week_start($cfg['week']),
            'period' => ['id' => (int) $period['id'], 'name' => (string) $period['name'], 'starts' => (string) $period['starts_on'], 'ends' => (string) $period['ends_on'], 'weekdays' => $period['weekdays_list']],
            'teachers' => swim_wk_teachers_payload($cfg['teachers']),
            'ov' => (object) ($cfg['overrides'] ?? swim_wk_period_overrides($pdo, (int) $period['id'])),
            'days' => swim_days(),
        ];
        $field = s(swim_field_classes('text', 'sm'));
        ob_start();
        ?>
  <div class="swim-modal hidden" data-swim-modal="wk-modal" role="dialog" aria-modal="true" aria-labelledby="swim-wk-t">
    <div class="swim-modal__box swim-wk-box">
      <div class="swim-wk-head">
        <div class="swim-between swim-row">
          <div class="swim-wk-head__who">
            <span class="swim-wk-head__ini" data-wk-ini></span>
            <div><h3 class="swim-wk-head__t" id="swim-wk-t">Disponibilidad esta semana</h3><p class="swim-wk-head__s" data-wk-name></p></div>
          </div>
          <button type="button" class="swim-wk-head__x" data-swim-close aria-label="Cerrar">✕</button>
        </div>
        <div class="swim-wk-nav">
          <button type="button" class="swim-wk-nav__b" data-wk-nav="-1" aria-label="Semana anterior">‹</button>
          <div class="swim-wk-nav__l"><b data-wk-range></b><span data-wk-state></span></div>
          <button type="button" class="swim-wk-nav__b" data-wk-nav="1" aria-label="Semana siguiente">›</button>
        </div>
      </div>
      <div class="swim-wk-body">
        <?php if (!$ready): ?>
          <p class="swim-wk-warn">La disponibilidad por semana estará disponible cuando se aplique la actualización 2.2.0 del módulo.</p>
        <?php endif; ?>
        <p class="swim-wk-intro">Solo afecta a la semana elegida: el horario base del periodo no cambia. Las franjas fuera de estas horas se ven rayadas y no ofrecen huecos.</p>
        <div class="swim-wk-rows" data-wk-rows></div>
        <template data-wk-tpl-field><input type="time" step="300" class="<?php echo $field; ?> swim-wk-time"></template>
        <template data-wk-tpl-note><input type="text" maxlength="255" class="<?php echo $field; ?> swim-wk-note" placeholder="Nota (opcional)"></template>
      </div>
      <div class="swim-wk-foot">
        <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm" data-wk-copy <?php echo $cfg['canEdit'] && $ready ? '' : 'disabled'; ?>><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm'); ?>Copiar semana anterior</button>
        <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm swim-wk-reset" data-wk-reset <?php echo $cfg['canEdit'] && $ready ? '' : 'disabled'; ?>>Volver al horario base</button>
        <span class="swim-grow"></span>
        <button type="button" class="swim-btn swim-btn--amber swim-wk-save" data-wk-save <?php echo $cfg['canEdit'] && $ready ? '' : 'disabled'; ?>><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?>Guardar</button>
      </div>
    </div>
  </div>
<style>
[data-module-root="escuela_natacion"] .swim-wk-box{max-width:600px;border-radius:32px;overflow:hidden;padding:0}
[data-module-root="escuela_natacion"] .swim-wk-head{background:linear-gradient(135deg,var(--sw-y-600),var(--sw-y-400));padding:20px 24px 14px;color:var(--sw-on)}
[data-module-root="escuela_natacion"] .swim-wk-head__who{display:flex;align-items:center;gap:10px;min-width:0}
[data-module-root="escuela_natacion"] .swim-wk-head__ini{width:36px;height:36px;border-radius:12px;background:color-mix(in srgb,var(--sw-card) 25%,transparent);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:900;flex:none}
[data-module-root="escuela_natacion"] .swim-wk-head__t{margin:0;font-size:18px;font-weight:900;color:var(--sw-on)}
[data-module-root="escuela_natacion"] .swim-wk-head__s{margin:2px 0 0;font-size:12px;color:color-mix(in srgb,var(--sw-on) 80%,transparent)}
[data-module-root="escuela_natacion"] .swim-wk-head__x{border:0;background:transparent;color:color-mix(in srgb,var(--sw-on) 70%,transparent);font-size:20px;font-weight:700;cursor:pointer;padding:4px}
[data-module-root="escuela_natacion"] .swim-wk-head__x:hover{color:var(--sw-on)}
[data-module-root="escuela_natacion"] .swim-wk-nav{display:flex;align-items:center;gap:10px;margin-top:14px;background:color-mix(in srgb,var(--sw-card) 18%,transparent);border-radius:14px;padding:6px}
[data-module-root="escuela_natacion"] .swim-wk-nav__b{width:32px;height:32px;border-radius:10px;border:0;background:color-mix(in srgb,var(--sw-card) 25%,transparent);color:var(--sw-on);font-size:20px;font-weight:900;line-height:1;cursor:pointer;flex:none}
[data-module-root="escuela_natacion"] .swim-wk-nav__b:hover:not([disabled]){background:color-mix(in srgb,var(--sw-card) 40%,transparent)}
[data-module-root="escuela_natacion"] .swim-wk-nav__b[disabled]{opacity:.35;cursor:not-allowed}
[data-module-root="escuela_natacion"] .swim-wk-nav__l{flex:1;text-align:center;display:flex;flex-direction:column;line-height:1.2}
[data-module-root="escuela_natacion"] .swim-wk-nav__l b{font-size:14px;font-weight:900}
[data-module-root="escuela_natacion"] .swim-wk-nav__l span{font-size:10px;font-weight:700;opacity:.85;text-transform:uppercase;letter-spacing:.06em}
[data-module-root="escuela_natacion"] .swim-wk-body{padding:18px 24px 8px;max-height:min(60vh,520px);overflow:auto}
[data-module-root="escuela_natacion"] .swim-wk-intro{margin:0 0 12px;font-size:12px;color:var(--s500)}
[data-module-root="escuela_natacion"] .swim-wk-warn{margin:0 0 12px;font-size:12px;font-weight:700;color:var(--sw-r-800);background:var(--sw-y-50);border:1px solid var(--sw-y-200);border-radius:12px;padding:8px 12px}
[data-module-root="escuela_natacion"] .swim-wk-rows{display:flex;flex-direction:column;gap:8px}
[data-module-root="escuela_natacion"] .swim-wk-row{display:grid;grid-template-columns:118px 92px minmax(0,1fr);gap:8px 10px;align-items:center;border:1px solid var(--s200);border-radius:16px;padding:10px 12px;background:var(--sw-card)}
[data-module-root="escuela_natacion"] .swim-wk-row.is-changed{border-color:var(--sw-y-200);background:var(--sw-y-50)}
[data-module-root="escuela_natacion"] .swim-wk-row.is-off{background:var(--sw-y-50);border-color:var(--sw-y-200)}
[data-module-root="escuela_natacion"] .swim-wk-row.is-locked{background:var(--s50);opacity:.7}
[data-module-root="escuela_natacion"] .swim-wk-row__day b{display:block;font-size:13px;font-weight:900;color:var(--s900)}
[data-module-root="escuela_natacion"] .swim-wk-row__day>span{display:block;font-size:10px;color:var(--s500);font-weight:600}
[data-module-root="escuela_natacion"] .swim-wk-row__base{font-size:10px;color:var(--s500);font-weight:700;margin-top:2px}
[data-module-root="escuela_natacion"] .swim-wk-sw{display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-size:11px;font-weight:800;color:var(--s700);user-select:none}
[data-module-root="escuela_natacion"] .swim-wk-sw input{position:absolute;opacity:0;pointer-events:none}
[data-module-root="escuela_natacion"] .swim-wk-sw i{width:32px;height:18px;border-radius:999px;background:var(--s300);position:relative;flex:none;transition:background .15s}
[data-module-root="escuela_natacion"] .swim-wk-sw i::after{content:"";position:absolute;top:2px;left:2px;width:14px;height:14px;border-radius:999px;background:var(--sw-card);box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 30%,transparent);transition:transform .15s}
[data-module-root="escuela_natacion"] .swim-wk-sw input:checked+i{background:var(--sw-g-600)}
[data-module-root="escuela_natacion"] .swim-wk-sw input:checked+i::after{transform:translateX(14px)}
[data-module-root="escuela_natacion"] .swim-wk-sw input:focus-visible+i{outline:2px solid var(--b500);outline-offset:2px}
[data-module-root="escuela_natacion"] .swim-wk-sw input:disabled+i{opacity:.5}
[data-module-root="escuela_natacion"] .swim-wk-row__times{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
[data-module-root="escuela_natacion"] .swim-wk-row__times .swim-wk-time{width:118px!important;height:32px;font-size:13px;padding:0 8px}
[data-module-root="escuela_natacion"] .swim-wk-row__times .swim-wk-note{flex:1 1 120px;min-width:0;height:32px;font-size:12px}
[data-module-root="escuela_natacion"] .swim-wk-row__times .swim-wk-off{font-size:12px;font-weight:800;color:var(--sw-y-600)}
[data-module-root="escuela_natacion"] .swim-wk-row__times .swim-wk-lock{font-size:11px;color:var(--s500);font-weight:600}
[data-module-root="escuela_natacion"] .swim-wk-tag{display:inline-block;margin-left:4px;font-size:9px;font-weight:900;text-transform:uppercase;letter-spacing:.05em;background:var(--sw-y-100);color:var(--sw-y-700);border-radius:6px;padding:1px 5px;vertical-align:middle}
[data-module-root="escuela_natacion"] .swim-wk-foot{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:14px 24px 20px;border-top:1px solid var(--s100)}
[data-module-root="escuela_natacion"] .swim-wk-reset{color:var(--sw-y-600)}
[data-module-root="escuela_natacion"] .swim-wk-save{min-width:120px;justify-content:center}
[data-module-root="escuela_natacion"] .swim-wk-chip{display:inline-flex;align-items:center;gap:4px;max-width:100%;background:var(--sw-y-50);color:var(--sw-y-700);border:1px solid var(--sw-y-200);border-radius:999px;padding:2px 8px;font-size:10px;font-weight:800;line-height:1.4;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-module-root="escuela_natacion"] .swim-wk-chip.is-off{background:var(--sw-y-100);color:var(--sw-r-800);border-color:var(--sw-y-300)}
[data-module-root="escuela_natacion"][data-swim-view] .swim-wk-out{background:repeating-linear-gradient(135deg,var(--sw-n-50) 0 7px,var(--sw-n-200) 7px 9px)!important;border-style:dashed!important;border-color:var(--sw-n-300)!important;opacity:.6;box-shadow:none!important}
[data-module-root="escuela_natacion"] .swim-wk-list{display:flex;flex-direction:column;gap:6px}
[data-module-root="escuela_natacion"] .swim-wk-item{display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:var(--sw-y-50);border:1px solid var(--sw-y-100);border-radius:12px;padding:6px 10px;font-size:12px}
[data-module-root="escuela_natacion"] .swim-wk-item__w{font-weight:900;color:var(--sw-y-700);white-space:nowrap}
[data-module-root="escuela_natacion"] .swim-wk-item__d{flex:1 1 160px;min-width:0;color:var(--s700);font-weight:600}
@media (max-width:640px){
  [data-module-root="escuela_natacion"] .swim-wk-box{border-radius:24px}
  [data-module-root="escuela_natacion"] .swim-wk-row{grid-template-columns:1fr auto}
  [data-module-root="escuela_natacion"] .swim-wk-row__times{grid-column:1/-1}
  [data-module-root="escuela_natacion"] .swim-wk-head,[data-module-root="escuela_natacion"] .swim-wk-body,[data-module-root="escuela_natacion"] .swim-wk-foot{padding-left:16px;padding-right:16px}
}
</style>
<script data-fragment-script="swim-wk-<?php echo s($cfg['view']); ?>">
(function () {
  var root = document.querySelector('[data-swim-view="<?php echo s($cfg['view']); ?>"]'); if (!root) return;
  var W = <?php echo swim_js($data); ?>;
  var UI = window.SwimUI, esc = UI.esc;
  var modal = root.querySelector('[data-swim-modal="wk-modal"]'); if (!modal) return;
  var rowsBox = modal.querySelector('[data-wk-rows]');
  var tplField = modal.querySelector('[data-wk-tpl-field]'), tplNote = modal.querySelector('[data-wk-tpl-note]');
  var cur = { uid: null, week: W.week };
  var LETTERS = ['L', 'M', 'X', 'J', 'V', 'S'];
  function toDate(iso) { var p = String(iso).split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
  function iso(d) { return d.toISOString().slice(0, 10); }
  function addDays(s, n) { var d = toDate(s); d.setUTCDate(d.getUTCDate() + n); return iso(d); }
  function monday(s) { var d = toDate(s); var w = (d.getUTCDay() + 6) % 7; d.setUTCDate(d.getUTCDate() - w); return iso(d); }
  function fmt(s, y) { var p = String(s).split('-'); return p[2] + '/' + p[1] + (y ? '/' + p[0] : ''); }
  function ovFor(uid, week) { var u = W.ov[uid] || {}; return u[week] || {}; }
  function inPeriod(date) { return date >= W.period.starts && date <= W.period.ends; }
  function weekTouchesPeriod(week) { return addDays(week, 6) >= W.period.starts && week <= W.period.ends; }
  function fieldEl(tpl) { return tpl.content.firstElementChild.cloneNode(true); }

  function render() {
    var t = W.teachers[cur.uid]; if (!t) return;
    var ov = ovFor(cur.uid, cur.week), nOv = Object.keys(ov).length;
    modal.querySelector('[data-wk-name]').textContent = t.name + ' · ' + W.period.name;
    var ini = modal.querySelector('[data-wk-ini]'); var parts = t.name.trim().split(/\s+/); ini.textContent = (parts.length > 1 ? parts[0].charAt(0) + parts[1].charAt(0) : t.name.trim().slice(0, 2)).toUpperCase();
    modal.querySelector('[data-wk-range]').textContent = 'Semana del ' + fmt(cur.week) + ' al ' + fmt(addDays(cur.week, 6), true);
    modal.querySelector('[data-wk-state]').textContent = nOv ? (nOv === 1 ? '1 día con cambios' : nOv + ' días con cambios') : 'Horario base';
    modal.querySelector('[data-wk-nav="-1"]').disabled = !weekTouchesPeriod(addDays(cur.week, -7));
    modal.querySelector('[data-wk-nav="1"]').disabled = !weekTouchesPeriod(addDays(cur.week, 7));
    modal.querySelector('[data-wk-reset]').disabled = !W.canEdit || !W.ready || !nOv;
    rowsBox.innerHTML = '';
    LETTERS.forEach(function (d, i) {
      if (W.period.weekdays.indexOf(d) < 0) return;
      var date = addDays(cur.week, i), base = t.days[d] || { a: false, s: '16:00', e: '21:00' }, o = ov[d] || null;
      var lock = !inPeriod(date) ? 'Fuera del periodo' : (!base.a ? 'No trabaja este día en el periodo' : '');
      var on = o ? o.a : base.a, s = (o && o.s) || base.s, e = (o && o.e) || base.e;
      var row = document.createElement('div');
      row.className = 'swim-wk-row' + (lock ? ' is-locked' : '') + (o ? ' is-changed' : '') + (!lock && !on ? ' is-off' : '');
      row.setAttribute('data-wk-day', d);
      row.innerHTML = '<div class="swim-wk-row__day"><b>' + esc(W.days[d]) + (o ? '<span class="swim-wk-tag">Cambio</span>' : '') + '</b><span>' + esc(fmt(date, true)) + '</span><div class="swim-wk-row__base">Base: ' + (base.a ? esc(base.s + '–' + base.e) : 'no trabaja') + '</div></div>'
        + '<label class="swim-wk-sw"><input type="checkbox" data-wk-on' + (on && !lock ? ' checked' : '') + (lock || !W.canEdit ? ' disabled' : '') + '><i></i><span>Trabaja</span></label>'
        + '<div class="swim-wk-row__times" data-wk-times></div>';
      var box = row.querySelector('[data-wk-times]');
      if (lock) { box.innerHTML = '<span class="swim-wk-lock">' + esc(lock) + '</span>'; }
      else {
        var fs = fieldEl(tplField), fe = fieldEl(tplField), fn = fieldEl(tplNote);
        fs.value = s; fe.value = e; fn.value = (o && o.n) || '';
        fs.setAttribute('data-wk-s', ''); fe.setAttribute('data-wk-e', ''); fn.setAttribute('data-wk-n', '');
        fs.setAttribute('aria-label', W.days[d] + ': desde'); fe.setAttribute('aria-label', W.days[d] + ': hasta'); fn.setAttribute('aria-label', W.days[d] + ': nota');
        var dash = document.createElement('span'); dash.textContent = '–'; dash.className = 'swim-muted';
        var offTxt = document.createElement('span'); offTxt.className = 'swim-wk-off'; offTxt.textContent = 'Libra esta semana';
        box.appendChild(fs); box.appendChild(dash); box.appendChild(fe); box.appendChild(offTxt); box.appendChild(fn);
        if (!W.canEdit) { fs.disabled = fe.disabled = fn.disabled = true; }
        paintRow(row);
      }
      rowsBox.appendChild(row);
    });
    if (!rowsBox.children.length) rowsBox.innerHTML = '<div class="swim-empty">Esta semana no tiene días lectivos del periodo.</div>';
  }
  function paintRow(row) {
    var cb = row.querySelector('[data-wk-on]'); if (!cb) return;
    var on = cb.checked;
    row.classList.toggle('is-off', !on && !row.classList.contains('is-locked'));
    ['[data-wk-s]', '[data-wk-e]'].forEach(function (q) { var f = row.querySelector(q); if (f) f.classList.toggle('hidden', !on); });
    var dash = row.querySelector('[data-wk-times] .swim-muted'); if (dash) dash.classList.toggle('hidden', !on);
    var off = row.querySelector('.swim-wk-off'); if (off) off.classList.toggle('hidden', on);
  }
  function open(uid, week) {
    if (!W.teachers[uid]) return;
    cur.uid = String(uid); cur.week = monday(week || W.week);
    render(); UI.openModal('wk-modal');
  }
  function collect() {
    var days = {}, err = null;
    rowsBox.querySelectorAll('[data-wk-day]').forEach(function (row) {
      var cb = row.querySelector('[data-wk-on]'); if (!cb || cb.disabled) return;
      var d = row.getAttribute('data-wk-day'), s = row.querySelector('[data-wk-s]').value, e = row.querySelector('[data-wk-e]').value;
      if (cb.checked && !err) {
        if (!s || !e) err = W.days[d] + ': indica la hora de inicio y la de fin.';
        else if (e <= s) err = W.days[d] + ': la hora de fin debe ser posterior a la de inicio.';
      }
      days[d] = { is_active: cb.checked ? 1 : 0, start_time: s, end_time: e, notes: row.querySelector('[data-wk-n]').value };
    });
    return { days: days, err: err };
  }
  function busy(on) { modal.querySelectorAll('.swim-wk-foot button').forEach(function (b) { if (on) { b.setAttribute('data-was', b.disabled ? '1' : '0'); b.disabled = true; } else { b.disabled = b.getAttribute('data-was') === '1'; } }); }
  function send(op, extra) {
    var data = { op: op, period_id: W.period.id, user_id: cur.uid, week_start: cur.week };
    Object.keys(extra || {}).forEach(function (k) { data[k] = extra[k]; });
    busy(true);
    return UI.post(W.viewId, W.action, data).then(function (r) { busy(false); if (r && r.ok) UI.closeModal('wk-modal'); UI.handle(r); return r; });
  }

  root.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-wk-open]');
    if (b && root.contains(b)) { ev.preventDefault(); open(b.getAttribute('data-wk-user'), b.getAttribute('data-wk-week')); return; }
    var rm = ev.target.closest('[data-wk-remove]');
    if (rm && root.contains(rm)) {
      ev.preventDefault();
      var uid = rm.getAttribute('data-wk-user'), wk = rm.getAttribute('data-wk-week'), t = W.teachers[uid] || { name: 'el profesor' };
      UI.confirm('¿Quitar los cambios de ' + t.name + ' de la semana del ' + fmt(wk) + ' al ' + fmt(addDays(wk, 6), true) + '? Vuelve a su horario base.', { tone: 'danger', accept: 'Quitar cambios' }).then(function (ok) {
        if (!ok) return; UI.post(W.viewId, W.action, { op: 'delete', period_id: W.period.id, user_id: uid, week_start: wk }).then(function (r) { UI.handle(r); });
      });
      return;
    }
    if (!modal.contains(ev.target)) return;
    var nav = ev.target.closest('[data-wk-nav]');
    if (nav && !nav.disabled) { cur.week = addDays(cur.week, +nav.getAttribute('data-wk-nav') * 7); render(); return; }
    if (ev.target.closest('[data-wk-save]')) {
      var c = collect(); if (c.err) { UI.toast(c.err, 'error'); return; }
      send('save', { days: JSON.stringify(c.days) }); return;
    }
    if (ev.target.closest('[data-wk-copy]')) { send('copy_prev'); return; }
    if (ev.target.closest('[data-wk-reset]')) {
      UI.confirm('¿Volver al horario base en la semana del ' + fmt(cur.week) + '? Se quitan los cambios de esa semana.', { tone: 'danger', accept: 'Volver al horario base' }).then(function (ok) { if (ok) send('delete'); });
    }
  });
  modal.addEventListener('change', function (ev) { var cb = ev.target.closest('[data-wk-on]'); if (cb) paintRow(cb.closest('[data-wk-day]')); });
})();
</script>
<?php
        return (string) ob_get_clean();
    }
}
