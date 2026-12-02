<?php
/**
 * Técnicos (tec_tecnicos): listado/tarjetas con fichador de hoy y producción del mes,
 * alta/edición/baja y, con ?id=N, la ficha del técnico con pestañas (resumen, credenciales
 * de portales, órdenes, material de la furgoneta, vehículo, jornadas del fichador y actividad).
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_tecnicos.php';

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$puedeGestionar = tec_puede('tec_tecnicos.gestionar');
$puedeCred = tec_puede('tec_tecnicos.credenciales');
$fichaId = (int) ($_GET['id'] ?? 0);
$zonas = tec_zonas($pdo, false);
$usuarios = tec_usuarios($pdo);
$trabajadores = tec_trabajadores($pdo);
$vehiculos = tec_tec_vehiculos($pdo);
$lineas = tec_lineas();
$estadosTec = tec_estados_tecnico();
$gremiosCat = tec_gremios();
$hoy = tec_today();

/* ───────── Piezas comunes ───────── */

/** Icono con tamaño explícito para la cabecera del core (fuera del scope CSS del módulo). */
$ico = static fn(string $n): string => str_replace('<svg ', '<svg width="16" height="16" ', tec_icon($n));

$avatar = static function (array $t, int $px = 44): string {
    $c = tec_tec_color((string) $t['color'], '#64748b');
    return '<span class="tec-avatar" style="--tec-av:' . s($c) . ';width:' . $px . 'px;height:' . $px . 'px;font-size:' . (int) round($px * 0.36) . 'px" aria-hidden="true">' . s(tec_tec_iniciales($t)) . '</span>';
};

$fichBadge = static function (?array $e): string {
    if ($e === null) {
        return tec_badge('Sin usuario CRM', 'neutral');
    }
    $txt = $e['label'];
    if ($e['estado'] === 'trabajando' && $e['entrada']) {
        $txt .= ' · ' . substr((string) $e['entrada'], 11, 5);
    }
    return tec_badge($txt, $e['estado'] === 'sin_fichar' ? 'warning' : $e['tone']);
};

/** Datos para rellenar el modal de edición. */
$datosEdicion = static function (array $t): string {
    return tec_json([
        'id' => (int) $t['id'], 'codigo' => (string) $t['codigo'], 'nombre' => (string) $t['nombre'], 'apellidos' => (string) $t['apellidos'],
        'dni' => (string) $t['dni'], 'telefono' => (string) $t['telefono'], 'email' => (string) $t['email'],
        'user_id' => (string) ($t['user_id'] ?? ''), 'trabajador_id' => (string) ($t['trabajador_id'] ?? ''), 'zona_id' => (string) ($t['zona_id'] ?? ''),
        'vehiculo_id' => (string) ($t['vehiculo_id'] ?? ''), 'centro' => (string) $t['centro'], 'linea' => (string) $t['linea'],
        'gremios' => array_values(array_filter(explode(',', (string) $t['gremios']))), 'tipo_contrato' => (string) $t['tipo_contrato'],
        'modalidad_pago' => (string) $t['modalidad_pago'],
        'coste_mensual' => number_format((int) $t['coste_mensual_cents'] / 100, 2, ',', ''),
        'coste_hora' => number_format((int) $t['coste_hora_cents'] / 100, 2, ',', ''),
        'objetivo_puntos_dia' => $t['objetivo_puntos_dia'] !== null ? tec_fmt_num((float) $t['objetivo_puntos_dia']) : '',
        'color' => tec_tec_color((string) $t['color'], '#2563eb'), 'fecha_alta' => (string) $t['fecha_alta'], 'fecha_baja' => (string) $t['fecha_baja'],
        'estado' => (string) $t['estado'], 'notas' => (string) $t['notas'],
    ]);
};

$modalTecnico = static function () use ($zonas, $usuarios, $trabajadores, $vehiculos, $lineas, $estadosTec, $gremiosCat): void {
    $L = s(tec_label('sm'));
    $F = s(tec_field('text', 'md'));
    $S = s(tec_field('select', 'md'));
    ?>
<div class="tec-modal" id="m-tecnico" hidden>
  <div class="tec-modal__dialog tec-modal__dialog--wide" role="dialog" aria-modal="true" aria-labelledby="m-tecnico-title">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_tecnicos', 'tecnico_guardar')) ?>" data-tec-form-tecnico>
      <input type="hidden" name="id" value="">
      <div class="tec-modal__head"><h2 id="m-tecnico-title" class="text-base font-bold" data-tec-modal-title>Nuevo técnico</h2>
        <button type="button" data-tec-close class="<?= s(tec_btn('ghost', 'sm', true)) ?>" aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body space-y-5">
        <fieldset><legend class="tec-legend">Datos personales</legend>
          <div class="tec-form-grid">
            <div><label class="<?= $L ?>" for="tf-nombre">Nombre *</label><input id="tf-nombre" name="nombre" required maxlength="120" class="<?= $F ?>"></div>
            <div><label class="<?= $L ?>" for="tf-apellidos">Apellidos</label><input id="tf-apellidos" name="apellidos" maxlength="160" class="<?= $F ?>"></div>
            <div><label class="<?= $L ?>" for="tf-codigo">Código</label><input id="tf-codigo" name="codigo" maxlength="40" placeholder="Automático (T16…)" class="<?= $F ?>"></div>
            <div><label class="<?= $L ?>" for="tf-dni">DNI / NIE</label><input id="tf-dni" name="dni" maxlength="20" class="<?= $F ?>"></div>
            <div><label class="<?= $L ?>" for="tf-telefono">Teléfono</label><input id="tf-telefono" name="telefono" type="tel" maxlength="40" class="<?= $F ?>"></div>
            <div><label class="<?= $L ?>" for="tf-email">Email</label><input id="tf-email" name="email" type="email" maxlength="160" class="<?= $F ?>"></div>
          </div>
        </fieldset>
        <fieldset><legend class="tec-legend">Enlaces: app, fichador y RRHH</legend>
          <div class="tec-form-grid">
            <div><label class="<?= $L ?>" for="tf-user">Usuario del CRM</label>
              <select id="tf-user" name="user_id" class="<?= $S ?>"><option value="">— Sin usuario —</option>
                <?php foreach ($usuarios as $uid => $un): ?><option value="<?= (int) $uid ?>"><?= s($un) ?></option><?php endforeach; ?>
              </select>
              <p class="<?= s(tec_help('sm')) ?>">Con él entra en «Mi jornada» y ficha en el fichador del CRM.</p></div>
            <div><label class="<?= $L ?>" for="tf-trab">Trabajador de RRHH</label>
              <select id="tf-trab" name="trabajador_id" class="<?= $S ?>" data-tec-trab><option value="">— Sin ficha de trabajador —</option>
                <?php foreach ($trabajadores as $wid => $wn): ?><option value="<?= (int) $wid ?>"><?= s($wn) ?></option><?php endforeach; ?>
              </select>
              <label class="mt-1.5 flex items-center gap-2 text-xs" data-tec-crear-trab><input type="checkbox" name="crear_trabajador" value="1" class="<?= s(tec_field('choice')) ?>"> Crear ficha de trabajador con estos datos</label></div>
            <div><label class="<?= $L ?>" for="tf-veh">Furgoneta habitual</label>
              <select id="tf-veh" name="vehiculo_id" class="<?= $S ?>"><option value="">— Sin furgoneta —</option>
                <?php foreach ($vehiculos as $vid => $v): ?><option value="<?= (int) $vid ?>"><?= s($v['matricula'] . ($v['nombre'] ? ' · ' . $v['nombre'] : '')) ?></option><?php endforeach; ?>
              </select></div>
          </div>
        </fieldset>
        <fieldset><legend class="tec-legend">Trabajo</legend>
          <div class="tec-form-grid">
            <div><label class="<?= $L ?>" for="tf-linea">Línea</label>
              <select id="tf-linea" name="linea" class="<?= $S ?>"><?php foreach ($lineas as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= $L ?>" for="tf-zona">Zona</label>
              <select id="tf-zona" name="zona_id" class="<?= $S ?>"><option value="">— Sin zona —</option>
                <?php foreach ($zonas as $zid => $z): ?><option value="<?= (int) $zid ?>"><?= s($z['nombre']) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= $L ?>" for="tf-centro">Centro</label><input id="tf-centro" name="centro" maxlength="120" class="<?= $F ?>" placeholder="Tarragona"></div>
            <div><label class="<?= $L ?>" for="tf-estado">Estado</label>
              <select id="tf-estado" name="estado" class="<?= $S ?>"><?php foreach ($estadosTec as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= $L ?>" for="tf-obj">Objetivo puntos/día</label><input id="tf-obj" name="objetivo_puntos_dia" inputmode="decimal" class="<?= $F ?>" placeholder="6"></div>
            <div><label class="<?= $L ?>" for="tf-color">Color en mapa y cuadrante</label><input id="tf-color" name="color" type="color" value="#2563eb" class="<?= s(tec_field('text', 'md')) ?> tec-color-input"></div>
          </div>
          <div class="mt-3"><span class="<?= $L ?>">Gremios</span>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5">
              <?php foreach ($gremiosCat as $k => $v): ?>
                <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="gremios[]" value="<?= s($k) ?>" class="<?= s(tec_field('choice')) ?>"> <?= s($v) ?></label>
              <?php endforeach; ?>
            </div></div>
        </fieldset>
        <fieldset><legend class="tec-legend">Contrato y coste</legend>
          <div class="tec-form-grid">
            <div><label class="<?= $L ?>" for="tf-contrato">Tipo de contrato</label>
              <select id="tf-contrato" name="tipo_contrato" class="<?= $S ?>"><?php foreach (tec_tipos_contrato() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= $L ?>" for="tf-modal">Modalidad de pago</label>
              <select id="tf-modal" name="modalidad_pago" class="<?= $S ?>"><?php foreach (tec_modalidades_pago() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= $L ?>" for="tf-cm">Coste mensual (€)</label><input id="tf-cm" name="coste_mensual" inputmode="decimal" class="<?= $F ?>" placeholder="2.450,00">
              <p class="<?= s(tec_help('sm')) ?>">Salario + SS empresa. En destajo/mixto se suma el pago por producción.</p></div>
            <div><label class="<?= $L ?>" for="tf-ch">Coste por hora (€)</label><input id="tf-ch" name="coste_hora" inputmode="decimal" class="<?= $F ?>" placeholder="15,00"></div>
            <div><label class="<?= $L ?>" for="tf-alta">Fecha de alta</label><input id="tf-alta" name="fecha_alta" type="date" class="<?= $F ?>"></div>
            <div><label class="<?= $L ?>" for="tf-baja">Fecha de baja</label><input id="tf-baja" name="fecha_baja" type="date" class="<?= $F ?>"></div>
          </div>
        </fieldset>
        <div><label class="<?= $L ?>" for="tf-notas">Notas</label><textarea id="tf-notas" name="notas" rows="3" class="<?= s(tec_field('textarea')) ?>"></textarea></div>
      </div>
      <div class="tec-modal__foot"><button type="button" data-tec-close class="<?= s(tec_btn('secondary')) ?>">Cancelar</button>
        <button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= tec_icon('check') ?> Guardar</button></div>
    </form>
  </div>
</div>
<div class="tec-modal" id="m-baja" hidden>
  <div class="tec-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="m-baja-title" style="max-width:480px">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_tecnicos', 'tecnico_baja')) ?>" data-tec-confirm="¿Dar de baja al técnico? Se libera su furgoneta y se quitan sus turnos posteriores a la fecha.">
      <input type="hidden" name="id" value="">
      <div class="tec-modal__head"><h2 id="m-baja-title" class="text-base font-bold">Dar de baja a <span data-tec-baja-nombre></span></h2>
        <button type="button" data-tec-close class="<?= s(tec_btn('ghost', 'sm', true)) ?>" aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body space-y-3">
        <div><label class="<?= $L ?>" for="tb-fecha">Fecha de baja</label><input id="tb-fecha" name="fecha_baja" type="date" value="<?= s(tec_today()) ?>" class="<?= $F ?>"></div>
        <div><label class="<?= $L ?>" for="tb-motivo">Motivo (queda en sus notas)</label><input id="tb-motivo" name="motivo" maxlength="500" class="<?= $F ?>"></div>
        <p class="<?= s(tec_help('sm')) ?>">La producción, órdenes y jornadas pasadas se conservan. El material que quede en la furgoneta se gestiona desde Almacén.</p>
      </div>
      <div class="tec-modal__foot"><button type="button" data-tec-close class="<?= s(tec_btn('secondary')) ?>">Cancelar</button>
        <button type="submit" class="<?= s(tec_btn('danger')) ?>">Dar de baja</button></div>
    </form>
  </div>
</div>
    <?php
};

$css = static function (): void {
    ?>
<style>
[data-module-root="huerta_erp"] .tec-avatar{display:inline-flex;align-items:center;justify-content:center;border-radius:999px;background:var(--tec-av);color:#fff;font-weight:800;flex:none;letter-spacing:.02em;box-shadow:inset 0 0 0 2px rgba(255,255,255,.35)}
[data-module-root="huerta_erp"] .tec-tgrid{display:grid;gap:14px;grid-template-columns:repeat(auto-fill,minmax(300px,1fr))}
[data-module-root="huerta_erp"] .tec-tcard{background:var(--color-surface,#fff);border:1px solid rgba(100,116,139,.18);border-radius:14px;padding:14px;display:flex;flex-direction:column;gap:10px;border-top:4px solid var(--tec-av,#64748b)}
[data-module-root="huerta_erp"] .tec-tcard--baja{opacity:.65}
[data-module-root="huerta_erp"] .tec-tcard__head{display:flex;gap:12px;align-items:center}
[data-module-root="huerta_erp"] .tec-tcard__name{font-weight:800;font-size:15px;line-height:1.2}
[data-module-root="huerta_erp"] .tec-tcard__meta{display:grid;grid-template-columns:auto 1fr;gap:4px 10px;font-size:12.5px}
[data-module-root="huerta_erp"] .tec-tcard__meta dt{opacity:.6}
[data-module-root="huerta_erp"] .tec-tcard__meta dd{margin:0;font-weight:600;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-tcard__nums{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;background:rgba(100,116,139,.06);border-radius:10px;padding:8px}
[data-module-root="huerta_erp"] .tec-tcard__nums b{display:block;font-size:15px;font-variant-numeric:tabular-nums}
[data-module-root="huerta_erp"] .tec-tcard__nums span{font-size:10.5px;text-transform:uppercase;letter-spacing:.04em;opacity:.6}
[data-module-root="huerta_erp"] .tec-tcard__foot{display:flex;gap:6px;flex-wrap:wrap;margin-top:auto}
[data-module-root="huerta_erp"] .tec-legend{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;opacity:.6;margin-bottom:8px}
[data-module-root="huerta_erp"] .tec-color-input{padding:2px 4px;cursor:pointer}
[data-module-root="huerta_erp"] .tec-ficha-head{display:flex;gap:16px;align-items:center;flex-wrap:wrap}
[data-module-root="huerta_erp"] .tec-ficha-head__txt{flex:1;min-width:220px}
[data-module-root="huerta_erp"] .tec-dl{display:grid;grid-template-columns:minmax(120px,auto) 1fr;gap:6px 14px;font-size:13px;margin:0}
[data-module-root="huerta_erp"] .tec-dl dt{opacity:.6}
[data-module-root="huerta_erp"] .tec-dl dd{margin:0;font-weight:600}
[data-module-root="huerta_erp"] .tec-pass{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.06em}
[data-module-root="huerta_erp"] .tec-ordenes-lista{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(280px,1fr))}
[data-module-root="huerta_erp"] .tec-2col{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}
[data-module-root="huerta_erp"] tr.tec-row--warn td{background:rgba(220,38,38,.05)}
</style>
    <?php
};

/* ═════════════════════════ FICHA DEL TÉCNICO (?id=N) ═════════════════════════ */

if ($fichaId > 0) {
    $t = tec_tecnico($pdo, $fichaId);
    if (!$t) {
        tec_shell_open('tec_tecnicos', 'Técnico no encontrado', 'El técnico solicitado no existe o fue eliminado.', '<a ' . tec_nav_attrs(tec_url('tec_tecnicos')) . ' class="' . s(tec_btn('secondary')) . '">Volver al listado</a>', $module_action_result ?? null);
        echo '<div class="tec-card tec-empty">No hay ningún técnico con id ' . (int) $fichaId . '.</div>';
        tec_shell_close();
        return;
    }
    $tab = preg_replace('/[^a-z]/', '', (string) ($_GET['tab'] ?? 'resumen')) ?: 'resumen';
    $periodo = tec_periodo((string) ($_GET['periodo'] ?? ''));
    [$pd1, $pd2] = tec_periodo_rango($periodo);
    $nombre = tec_tecnico_nombre($t);
    $kpi = tec_tec_kpis($pdo, [$fichaId => $t], $pd1, $pd2)[$fichaId];
    $diaria = tec_tec_produccion_diaria($pdo, $fichaId, $pd1, $pd2);
    $veh = tec_tec_vehiculo($pdo, $t);
    $alm = tec_tec_almacen($pdo, $t);
    $uid = (int) ($t['user_id'] ?? 0);
    $fichHoy = $uid > 0 ? (tec_fichador_estado_hoy($pdo, [$uid])[$uid] ?? null) : null;
    $zona = $zonas[(int) $t['zona_id']] ?? null;

    $acc = '<a ' . tec_nav_attrs(tec_url('tec_tecnicos')) . ' class="' . s(tec_btn('secondary')) . '">← Técnicos</a>';
    $acc .= '<a ' . tec_nav_attrs(tec_url('tec_mi_jornada', ['tecnico_id' => $fichaId])) . ' class="' . s(tec_btn('secondary')) . '">' . $ico('user') . ' Ver su «Mi jornada»</a>';
    if ($puedeGestionar) {
        $acc .= '<button type="button" class="' . s(tec_btn('primary')) . '" data-tec-edit-tecnico="' . s($datosEdicion($t)) . '">' . $ico('edit') . ' Editar</button>';
    }
    tec_shell_open('tec_tecnicos', $nombre, 'Ficha del técnico: producción, credenciales de portales, órdenes, material, vehículo y jornadas.', $acc, $module_action_result ?? null);
    $css();

    $diasTrab = 0;
    foreach ($diaria as $d => $v) {
        if ($v['puntos'] > 0) {
            $diasTrab++;
        }
    }
    $objetivo = $t['objetivo_puntos_dia'] !== null ? (float) $t['objetivo_puntos_dia'] : (float) tec_ajuste($pdo, 'puntos_objetivo_dia', '0');
    $mediaDia = $diasTrab > 0 ? $kpi['puntos'] / $diasTrab : 0;
    ?>
<section class="tec-card tec-ficha-head">
  <?= $avatar($t, 64) ?>
  <div class="tec-ficha-head__txt">
    <div class="flex flex-wrap items-center gap-2"><strong class="text-lg"><?= s($nombre) ?></strong>
      <span class="tec-muted"><?= s((string) $t['codigo']) ?></span>
      <?= tec_badge($estadosTec[$t['estado']]['label'] ?? (string) $t['estado'], $estadosTec[$t['estado']]['tone'] ?? 'neutral') ?>
      <?= tec_badge($lineas[$t['linea']] ?? (string) $t['linea'], 'info') ?>
      <?= $uid > 0 ? $fichBadge($fichHoy) : $fichBadge(null) ?></div>
    <div class="tec-muted mt-1 flex flex-wrap gap-x-4 gap-y-1">
      <?php if ($zona): ?><span class="inline-flex items-center gap-1"><span class="tec-dot" style="background:<?= s(tec_tec_color((string) $zona['color'])) ?>"></span><?= s($zona['nombre']) ?></span><?php endif; ?>
      <?php if ($veh): ?><span class="inline-flex items-center gap-1"><?= tec_icon('truck') ?> <?= s($veh['matricula']) ?></span><?php endif; ?>
      <?php if ($t['telefono']): ?><a class="inline-flex items-center gap-1" href="tel:<?= s(preg_replace('/[^0-9+]/', '', (string) $t['telefono'])) ?>" hx-boost="false"><?= tec_icon('phone') ?> <?= s($t['telefono']) ?></a><?php endif; ?>
      <?php if ($t['email']): ?><a href="mailto:<?= s($t['email']) ?>" hx-boost="false"><?= s($t['email']) ?></a><?php endif; ?>
      <span>Usuario CRM: <strong><?= s($usuarios[$uid] ?? '—') ?></strong></span>
      <span>RRHH: <strong><?= s($trabajadores[(int) $t['trabajador_id']] ?? '—') ?></strong></span>
    </div>
  </div>
  <?php if ($puedeGestionar): ?>
    <div class="flex gap-2">
      <?php if ((string) $t['estado'] === 'baja'): ?>
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_tecnicos', 'tecnico_baja')) ?>" data-tec-confirm="¿Reactivar a <?= s($nombre) ?>?" data-tec-confirm-tone="primary">
          <input type="hidden" name="id" value="<?= (int) $fichaId ?>"><input type="hidden" name="reactivar" value="1">
          <button type="submit" class="<?= s(tec_btn('secondary')) ?>">Reactivar</button></form>
      <?php else: ?>
        <button type="button" class="<?= s(tec_btn('danger')) ?>" data-tec-baja="<?= (int) $fichaId ?>" data-tec-baja-nombre="<?= s($nombre) ?>">Dar de baja</button>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<?php
    $tabs = ['resumen' => 'Resumen', 'credenciales' => 'Credenciales de portales', 'ordenes' => 'Órdenes', 'material' => 'Material', 'vehiculo' => 'Vehículo', 'jornadas' => 'Jornadas', 'actividad' => 'Actividad'];
    if (!$puedeCred) {
        unset($tabs['credenciales']);
    }
    if (!isset($tabs[$tab])) {
        $tab = 'resumen';
    }
    $segCls = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg';
    ?>
<div data-tec-tabs>
  <div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1 mb-4" role="tablist" aria-label="Secciones de la ficha">
    <?php foreach ($tabs as $k => $lbl):
        $sel = function_exists('ui_selected_attribute') ? (string) ui_selected_attribute($k === $tab, 'selected') : ($k === $tab ? 'aria-selected="true"' : ''); ?>
      <button type="button" role="tab" data-tec-tab="<?= s($k) ?>" <?= $sel ?> class="<?= s($segCls) ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold"><?= s($lbl) ?></button>
    <?php endforeach; ?>
  </div>

  <!-- ─── Resumen ─── -->
  <div data-tec-panel="resumen" role="tabpanel" <?= $tab === 'resumen' ? '' : 'hidden' ?> class="space-y-4">
    <form class="tec-toolbar" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
      <input type="hidden" name="view" value="tec_tecnicos"><input type="hidden" name="id" value="<?= (int) $fichaId ?>"><input type="hidden" name="tab" value="resumen">
      <div><label class="<?= s(tec_label('sm')) ?>" for="fr-periodo">Mes</label><input id="fr-periodo" type="month" name="periodo" value="<?= s($periodo) ?>" class="<?= s(tec_field('text', 'sm', 'auto')) ?>"></div>
      <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>">Ver</button>
    </form>
    <div class="tec-kpis">
      <div class="tec-kpi"><div class="tec-kpi__label">Órdenes</div><div class="tec-kpi__value"><?= (int) $kpi['ordenes'] ?></div><div class="tec-kpi__sub"><?= (int) $kpi['cerradas'] ?> cerradas<?= $kpi['ordenes'] > 0 ? ' (' . (int) round($kpi['cerradas'] * 100 / $kpi['ordenes']) . ' %)' : '' ?></div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Puntos</div><div class="tec-kpi__value"><?= s(tec_fmt_num($kpi['puntos'], 1)) ?></div><div class="tec-kpi__sub"><?= s(tec_fmt_num($mediaDia, 1)) ?>/día<?= $objetivo > 0 ? ' · objetivo ' . s(tec_fmt_num($objetivo, 1)) : '' ?></div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Importe producido</div><div class="tec-kpi__value"><?= s(tec_money($kpi['importe'])) ?></div><div class="tec-kpi__sub"><?= (int) $kpi['lineas'] ?> líneas de producción</div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Coste</div><div class="tec-kpi__value"><?= s(tec_money($kpi['coste'])) ?></div><div class="tec-kpi__sub"><?= s(tec_modalidades_pago()[$t['modalidad_pago']] ?? '') ?></div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Margen</div><div class="tec-kpi__value" style="color:<?= $kpi['margen'] >= 0 ? '#15803d' : '#b91c1c' ?>"><?= s(tec_money($kpi['margen'])) ?></div><div class="tec-kpi__sub"><?= $kpi['importe'] > 0 ? s(tec_fmt_num($kpi['margen'] * 100 / $kpi['importe'], 1)) . ' % s/ importe' : 'Sin importe' ?></div></div>
    </div>
    <div class="tec-2col">
      <div class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('calendar') ?> Puntos por día · <?= s($periodo) ?></h3>
        <?php
        $cats = array_map(static fn($d) => substr($d, 8, 2), array_keys($diaria));
        $serie = array_map(static fn($v) => $v['puntos'], array_values($diaria));
        $cfg = ['chart' => ['type' => 'bar'], 'xaxis' => ['categories' => $cats], 'series' => [['name' => 'Puntos', 'data' => $serie]]];
        if ($objetivo > 0) {
            $cfg['series'][] = ['name' => 'Objetivo', 'type' => 'line', 'data' => array_map(static fn($d) => (int) (new DateTimeImmutable($d, tec_tz()))->format('N') <= 5 ? $objetivo : null, array_keys($diaria))];
        }
        ?>
        <?php if (array_sum($serie) > 0): ?>
          <div data-crm-chart="echarts" data-chart-height="240" style="height:240px" data-chart-config="<?= s(tec_json($cfg)) ?>"></div>
        <?php else: ?>
          <div class="tec-empty">Sin producción registrada en <?= s($periodo) ?>.</div>
        <?php endif; ?>
      </div>
      <div class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('user') ?> Datos del técnico</h3>
        <dl class="tec-dl">
          <dt>DNI</dt><dd><?= s($t['dni'] ?: '—') ?></dd>
          <dt>Centro</dt><dd><?= s($t['centro'] ?: '—') ?></dd>
          <dt>Gremios</dt><dd><?= s(implode(', ', array_map(static fn($g) => $gremiosCat[$g] ?? $g, array_filter(explode(',', (string) $t['gremios'])))) ?: '—') ?></dd>
          <dt>Contrato</dt><dd><?= s(tec_tipos_contrato()[$t['tipo_contrato']] ?? (string) $t['tipo_contrato']) ?> · <?= s(tec_modalidades_pago()[$t['modalidad_pago']] ?? '') ?></dd>
          <dt>Coste mensual</dt><dd><?= s(tec_money((int) $t['coste_mensual_cents'])) ?></dd>
          <dt>Coste por hora</dt><dd><?= s(tec_money((int) $t['coste_hora_cents'])) ?></dd>
          <dt>Alta / baja</dt><dd><?= s(tec_fecha_humana((string) $t['fecha_alta']) ?: '—') ?> / <?= s(tec_fecha_humana((string) $t['fecha_baja']) ?: '—') ?></dd>
          <dt>Última posición</dt><dd><?= $t['last_pos_at'] ? s(tec_fecha_humana((string) $t['last_pos_at'])) . ' <span class="tec-muted">(' . s((string) $t['last_pos_fuente']) . ')</span>' : '—' ?></dd>
          <?php if (trim((string) $t['notas']) !== ''): ?><dt>Notas</dt><dd style="white-space:pre-line;font-weight:400"><?= s($t['notas']) ?></dd><?php endif; ?>
        </dl>
      </div>
    </div>
  </div>

  <!-- ─── Credenciales ─── -->
  <?php if ($puedeCred):
      $ops = tec_operadoras($pdo, false);
      $creds = tec_tec_credenciales($pdo, $fichaId); ?>
  <div data-tec-panel="credenciales" role="tabpanel" <?= $tab === 'credenciales' ? '' : 'hidden' ?> class="space-y-3">
    <div class="tec-card">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h3 class="tec-card__title" style="margin:0"><?= tec_icon('key') ?> Acceso a los portales de las operadoras</h3>
        <button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-tec-cred-nueva><?= tec_icon('plus') ?> Añadir credencial</button>
      </div>
      <p class="tec-muted mb-3">Las contraseñas se guardan cifradas. Cada vez que alguien las ve o las copia queda registrado en Actividad.</p>
      <div class="tec-table-wrap"><table class="tec-table">
        <thead><tr><th>Operadora</th><th>Usuario</th><th>Contraseña</th><th>ID en la operadora</th><th>Actualizada</th><th class="num">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($ops as $oid => $op):
            $c = $creds[$oid] ?? null; ?>
          <tr>
            <td><span class="inline-flex items-center gap-2"><span class="tec-dot" style="background:<?= s(tec_tec_color((string) $op['color'])) ?>"></span><strong><?= s($op['nombre']) ?></strong></span>
              <?php if (!(int) $op['activo']): ?> <?= tec_badge('Inactiva', 'neutral') ?><?php endif; ?></td>
            <?php if ($c): ?>
              <td><span class="inline-flex items-center gap-1"><span class="tec-pass"><?= s($c['usuario']) ?></span>
                <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-tec-copy-text="<?= s($c['usuario']) ?>" title="Copiar usuario" aria-label="Copiar usuario">Copiar</button></span></td>
              <td><span class="inline-flex items-center gap-1"><span class="tec-pass" data-tec-pass="<?= (int) $c['id'] ?>">••••••••</span>
                <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-tec-cred-ver="<?= (int) $c['id'] ?>"><?= tec_icon('eye') ?> Ver</button>
                <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-tec-cred-copiar="<?= (int) $c['id'] ?>">Copiar</button></span></td>
              <td><?= s($c['id_externo'] ?: '—') ?></td>
              <td class="tec-muted"><?= s(tec_fecha_humana((string) $c['updated_at'])) ?></td>
              <td class="num"><div class="inline-flex gap-1">
                <?php if (trim((string) $op['portal_url']) !== ''): ?>
                  <a href="<?= s($op['portal_url']) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false" class="<?= s(tec_btn('secondary', 'sm')) ?>">Abrir portal ↗</a>
                <?php endif; ?>
                <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Editar" aria-label="Editar credencial" data-tec-cred-edit="<?= s(tec_json(['id' => (int) $c['id'], 'operadora_id' => (int) $oid, 'usuario' => (string) $c['usuario'], 'id_externo' => (string) $c['id_externo'], 'notas' => (string) $c['notas']])) ?>"><?= tec_icon('edit') ?></button>
                <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_tecnicos', 'credencial_eliminar', ['id' => $fichaId, 'tab' => 'credenciales'])) ?>" data-tec-confirm="¿Eliminar la credencial de <?= s($op['nombre']) ?>?">
                  <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Eliminar" aria-label="Eliminar credencial"><?= tec_icon('trash') ?></button></form>
              </div></td>
            <?php else: ?>
              <td colspan="4" class="tec-muted">Sin credencial guardada.</td>
              <td class="num"><div class="inline-flex gap-1">
                <?php if (trim((string) $op['portal_url']) !== ''): ?><a href="<?= s($op['portal_url']) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false" class="<?= s(tec_btn('secondary', 'sm')) ?>">Abrir portal ↗</a><?php endif; ?>
                <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-cred-edit="<?= s(tec_json(['id' => 0, 'operadora_id' => (int) $oid, 'usuario' => '', 'id_externo' => '', 'notas' => ''])) ?>"><?= tec_icon('plus') ?> Añadir</button></div></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if ($ops === []): ?><tr><td colspan="6" class="tec-empty">No hay operadoras configuradas (Ajustes).</td></tr><?php endif; ?>
        </tbody></table></div>
      <p class="tec-muted mt-2">Para que aparezca «Abrir portal» indica la URL del portal en Ajustes → Operadoras.</p>
    </div>
    <div class="tec-modal" id="m-cred" hidden>
      <div class="tec-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="m-cred-title" style="max-width:520px">
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_tecnicos', 'credencial_guardar', ['id' => $fichaId, 'tab' => 'credenciales'])) ?>" autocomplete="off" data-tec-form-cred>
          <input type="hidden" name="id" value=""><input type="hidden" name="tecnico_id" value="<?= (int) $fichaId ?>">
          <div class="tec-modal__head"><h2 id="m-cred-title" class="text-base font-bold">Credencial de portal · <?= s($nombre) ?></h2>
            <button type="button" data-tec-close class="<?= s(tec_btn('ghost', 'sm', true)) ?>" aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
          <div class="tec-modal__body space-y-3">
            <div><label class="<?= s(tec_label('sm')) ?>" for="cr-op">Operadora</label>
              <select id="cr-op" name="operadora_id" required class="<?= s(tec_field('select')) ?>"><option value="">— Elige —</option>
                <?php foreach ($ops as $oid => $op): ?><option value="<?= (int) $oid ?>"><?= s($op['nombre']) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="cr-us">Usuario del portal</label><input id="cr-us" name="usuario" required maxlength="160" autocomplete="off" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="cr-pw">Contraseña</label><input id="cr-pw" name="password" type="password" maxlength="500" autocomplete="new-password" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>">
              <p class="<?= s(tec_help('sm')) ?>" data-tec-cred-help>Déjala vacía para conservar la actual.</p></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="cr-ext">ID del técnico en la operadora</label><input id="cr-ext" name="id_externo" maxlength="80" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="cr-no">Notas</label><input id="cr-no" name="notas" maxlength="1000" class="<?= s(tec_field()) ?>"></div>
          </div>
          <div class="tec-modal__foot"><button type="button" data-tec-close class="<?= s(tec_btn('secondary')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= tec_icon('check') ?> Guardar</button></div>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ─── Órdenes ─── -->
  <?php
    $lunes = tec_tec_lunes($hoy);
    $domingo = (new DateTimeImmutable($lunes, tec_tz()))->modify('+6 days')->format('Y-m-d');
    $ordSemana = tec_tec_ordenes($pdo, $fichaId, $lunes, $domingo);
    $ordHoy = array_values(array_filter($ordSemana, static fn($o) => substr((string) $o['fecha'], 0, 10) === $hoy));
    $estOrd = tec_estados_orden();
    ?>
  <div data-tec-panel="ordenes" role="tabpanel" <?= $tab === 'ordenes' ? '' : 'hidden' ?> class="space-y-4">
    <div class="tec-card">
      <h3 class="tec-card__title"><?= tec_icon('clock') ?> Hoy · <?= s(tec_dia_semana($hoy) . ' ' . tec_fecha_humana($hoy)) ?> <span class="tec-muted">(<?= count($ordHoy) ?>)</span></h3>
      <?php if ($ordHoy === []): ?>
        <div class="tec-empty">Sin órdenes asignadas hoy.</div>
      <?php else: ?>
        <div class="tec-ordenes-lista">
          <?php foreach ($ordHoy as $o):
              $col = tec_tec_color((string) $o['com_color'], (string) tec_tec_color((string) ($estOrd[$o['estado']]['color'] ?? ''), '#f59e0b'));
              $fr = tec_time((string) $o['franja_inicio']); $ff = tec_time((string) $o['franja_fin']); ?>
            <article class="tec-orden" style="--tec-orden-color:<?= s($col) ?>">
              <div class="tec-orden__linea"><?= s(($fr !== '' ? $fr . ($ff !== '' ? ' (' . $fr . ' - ' . $ff . ')' : '') . ' › ' : '') . $o['codigo_externo'] . ($o['marca'] || $o['com_nombre'] ? ' › ' . mb_strtoupper((string) ($o['marca'] ?: $o['com_nombre'])) : '')) ?></div>
              <div class="tec-orden__cliente"><?= s($o['cliente_nombre'] ?: '—') ?></div>
              <div class="tec-orden__meta"><?= s(trim((string) $o['direccion'] . ' ' . (string) $o['codigo_postal'] . ' ' . (string) $o['poblacion'])) ?><br>
                <?= s((string) $o['tipo_trabajo']) ?> · <?= s((string) $o['operadora_nombre']) ?></div>
              <div class="mt-2"><?= tec_badge($estOrd[$o['estado']]['label'] ?? (string) $o['estado'], $estOrd[$o['estado']]['tone'] ?? 'neutral') ?></div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="tec-card">
      <h3 class="tec-card__title"><?= tec_icon('calendar') ?> Semana <?= s(tec_fecha_humana($lunes)) ?> – <?= s(tec_fecha_humana($domingo)) ?> <span class="tec-muted">(<?= count($ordSemana) ?>)</span></h3>
      <?php if ($ordSemana === []): ?>
        <div class="tec-empty">Sin órdenes esta semana.</div>
      <?php else: ?>
      <div class="tec-table-wrap"><table class="tec-table">
        <thead><tr><th>Fecha</th><th>Franja</th><th>ID orden</th><th>Marca</th><th>Tipo</th><th>Cliente / dirección</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($ordSemana as $o): ?>
          <tr>
            <td><?= s(tec_dia_semana((string) $o['fecha']) . ' ' . tec_fecha_humana((string) $o['fecha'])) ?></td>
            <td><?= s(tec_time((string) $o['franja_inicio']) . ($o['franja_fin'] ? '–' . tec_time((string) $o['franja_fin']) : '')) ?></td>
            <td class="tec-pass"><?= s($o['codigo_externo']) ?></td>
            <td><?php if ($o['com_nombre'] || $o['marca']): ?><span class="tec-brand" style="background:<?= s(tec_tec_color((string) $o['com_color'], '#e2e8f0')) ?>;color:<?= s(tec_tec_color((string) $o['com_color_texto'], '#0f172a')) ?>"><?= s($o['marca'] ?: $o['com_nombre']) ?></span><?php endif; ?></td>
            <td><?= s((string) $o['tipo_trabajo']) ?></td>
            <td><?= s((string) $o['cliente_nombre']) ?><div class="tec-muted"><?= s(trim((string) $o['direccion'] . ' ' . (string) $o['poblacion'])) ?></div></td>
            <td><?= tec_badge($estOrd[$o['estado']]['label'] ?? (string) $o['estado'], $estOrd[$o['estado']]['tone'] ?? 'neutral') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ─── Material ─── -->
  <?php $mat = tec_tec_material($pdo, $t, $alm); $eqEst = tec_equipo_estados(); ?>
  <div data-tec-panel="material" role="tabpanel" <?= $tab === 'material' ? '' : 'hidden' ?> class="space-y-4">
    <div class="tec-card">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h3 class="tec-card__title" style="margin:0"><?= tec_icon('box') ?> Equipos en su furgoneta <?= $alm ? '<span class="tec-muted">· ' . s($alm['nombre']) . '</span>' : '' ?> <span class="tec-muted">(<?= count($mat['equipos']) ?>)</span></h3>
        <a <?= tec_nav_attrs(tec_url('tec_almacen')) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Ir a Almacén</a>
      </div>
      <?php if (!$alm): ?><p class="tec-muted mb-2">El técnico no tiene furgoneta-almacén asignada.</p><?php endif; ?>
      <?php if ($mat['equipos'] === []): ?>
        <div class="tec-empty">Sin equipos serializados en su poder.</div>
      <?php else: ?>
      <div class="tec-table-wrap"><table class="tec-table">
        <thead><tr><th>Nº de serie</th><th>Equipo</th><th>MAC</th><th>Propiedad</th><th>Estado</th><th>Desde</th></tr></thead>
        <tbody>
        <?php foreach ($mat['equipos'] as $e): ?>
          <tr><td class="tec-pass"><?= s($e['numero_serie']) ?></td><td><?= s(trim((string) $e['art_codigo'] . ' · ' . (string) $e['art_nombre'], ' ·')) ?></td>
            <td class="tec-pass"><?= s($e['mac'] ?: '') ?></td><td><?= s((string) $e['propiedad'] === 'operadora' ? 'Operadora' : 'Empresa') ?></td>
            <td><?= tec_badge($eqEst[$e['estado']]['label'] ?? (string) $e['estado'], $eqEst[$e['estado']]['tone'] ?? 'neutral') ?></td>
            <td class="tec-muted"><?= s(tec_fecha_humana((string) $e['updated_at'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
    <div class="tec-2col">
      <div class="tec-card">
        <h3 class="tec-card__title">Material fungible en la furgoneta</h3>
        <?php if ($mat['stock'] === []): ?><div class="tec-empty">Sin stock registrado.</div><?php else: ?>
        <div class="tec-table-wrap"><table class="tec-table">
          <thead><tr><th>Artículo</th><th>Categoría</th><th class="num">Cantidad</th></tr></thead><tbody>
          <?php foreach ($mat['stock'] as $sRow): ?>
            <tr><td><?= s($sRow['codigo'] . ' · ' . $sRow['nombre']) ?></td><td><?= s(tec_articulo_categorias()[$sRow['categoria']] ?? (string) $sRow['categoria']) ?></td>
              <td class="num"><?= s(tec_fmt_num((float) $sRow['cantidad']) . ' ' . $sRow['unidad']) ?></td></tr>
          <?php endforeach; ?>
          </tbody></table></div>
        <?php endif; ?>
      </div>
      <div class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('wrench') ?> Herramientas y EPI entregados</h3>
        <?php if ($mat['asignaciones'] === []): ?><div class="tec-empty">Sin herramientas ni EPI entregados.</div><?php else: ?>
        <div class="tec-table-wrap"><table class="tec-table">
          <thead><tr><th>Artículo</th><th>Entrega</th><th>Caduca</th></tr></thead><tbody>
          <?php foreach ($mat['asignaciones'] as $a):
              $cad = (string) $a['fecha_caducidad'];
              $tone = $cad !== '' && $cad < $hoy ? 'danger' : ($cad !== '' && $cad <= (new DateTimeImmutable($hoy, tec_tz()))->modify('+30 days')->format('Y-m-d') ? 'warning' : 'neutral'); ?>
            <tr><td><?= s((string) $a['art_nombre']) ?><?= $a['talla'] ? ' <span class="tec-muted">T. ' . s($a['talla']) . '</span>' : '' ?></td>
              <td><?= s(tec_fecha_humana((string) $a['fecha_entrega'])) ?></td>
              <td><?= $cad !== '' ? tec_badge(tec_fecha_humana($cad), $tone) : '—' ?></td></tr>
          <?php endforeach; ?>
          </tbody></table></div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ─── Vehículo ─── -->
  <div data-tec-panel="vehiculo" role="tabpanel" <?= $tab === 'vehiculo' ? '' : 'hidden' ?> class="space-y-4">
    <?php if (!$veh): ?>
      <div class="tec-card tec-empty">Sin furgoneta asignada.<?php if ($puedeGestionar): ?> Asígnala con «Editar».<?php endif; ?></div>
    <?php else:
        $venc = static function (?string $f) use ($hoy): string {
            $f = (string) $f;
            if ($f === '') {
                return '—';
            }
            $lim = (new DateTimeImmutable($hoy, tec_tz()))->modify('+30 days')->format('Y-m-d');
            return tec_badge(tec_fecha_humana($f), $f < $hoy ? 'danger' : ($f <= $lim ? 'warning' : 'success'));
        };
        $st = $pdo->prepare('SELECT * FROM tec_vehiculo_jornadas WHERE vehiculo_id = :v AND tecnico_id = :t ORDER BY fecha DESC LIMIT 10');
        $st->execute([':v' => (int) $veh['id'], ':t' => $fichaId]);
        $vjor = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $pdo->prepare('SELECT * FROM tec_vehiculo_asignaciones WHERE tecnico_id = :t ORDER BY start_at DESC LIMIT 5');
        $st->execute([':t' => $fichaId]);
        $vasig = $st->fetchAll(PDO::FETCH_ASSOC); ?>
      <div class="tec-2col">
        <div class="tec-card">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h3 class="tec-card__title" style="margin:0"><?= tec_icon('truck') ?> <?= s($veh['matricula']) ?> <span class="tec-muted"><?= s(trim((string) $veh['nombre'] . ' · ' . $veh['marca'] . ' ' . $veh['modelo'], ' ·')) ?></span></h3>
            <a <?= tec_nav_attrs(tec_url('tec_vehiculos')) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Ir a Vehículos</a>
          </div>
          <dl class="tec-dl">
            <dt>Combustible</dt><dd><?= s(tec_combustibles()[$veh['combustible']] ?? (string) $veh['combustible']) ?></dd>
            <dt>Kilómetros</dt><dd><?= s(number_format((int) $veh['km_actual'], 0, ',', '.')) ?> km</dd>
            <dt>ITV</dt><dd><?= $venc($veh['itv_fecha']) ?></dd>
            <dt>Seguro</dt><dd><?= $venc($veh['seguro_fecha']) ?></dd>
            <dt>Revisión</dt><dd><?= $venc($veh['revision_fecha']) ?><?= $veh['revision_km'] ? ' <span class="tec-muted">o ' . s(number_format((int) $veh['revision_km'], 0, ',', '.')) . ' km</span>' : '' ?></dd>
            <dt>Renting</dt><dd><?= (int) $veh['renting_mensual_cents'] > 0 ? s(tec_money((int) $veh['renting_mensual_cents'])) . '/mes' : '—' ?></dd>
          </dl>
        </div>
        <div class="tec-card">
          <h3 class="tec-card__title">Asignaciones de furgoneta</h3>
          <?php if ($vasig === []): ?><div class="tec-empty">Sin asignaciones registradas.</div><?php else: ?>
          <div class="tec-table-wrap"><table class="tec-table"><thead><tr><th>Vehículo</th><th>Desde</th><th>Hasta</th><th>Estado</th></tr></thead><tbody>
            <?php foreach ($vasig as $a): ?>
              <tr><td><?= s($vehiculos[(int) $a['vehiculo_id']]['matricula'] ?? ('#' . $a['vehiculo_id'])) ?></td><td><?= s(tec_fecha_humana(substr((string) $a['start_at'], 0, 10))) ?></td>
                <td><?= s(tec_fecha_humana(substr((string) $a['end_at'], 0, 10))) ?></td><td><?= tec_badge(ucfirst((string) $a['estado']), (string) $a['estado'] === 'activa' ? 'success' : 'neutral') ?></td></tr>
            <?php endforeach; ?></tbody></table></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="tec-card">
        <h3 class="tec-card__title">Partes diarios de kilómetros</h3>
        <?php if ($vjor === []): ?><div class="tec-empty">Sin partes de kilómetros.</div><?php else: ?>
        <div class="tec-table-wrap"><table class="tec-table"><thead><tr><th>Fecha</th><th class="num">Km inicio</th><th class="num">Km fin</th><th class="num">Recorrido</th><th>Incidencias</th></tr></thead><tbody>
          <?php foreach ($vjor as $j): ?>
            <tr><td><?= s(tec_fecha_humana((string) $j['fecha'])) ?></td><td class="num"><?= s($j['km_inicio'] !== null ? number_format((int) $j['km_inicio'], 0, ',', '.') : '—') ?></td>
              <td class="num"><?= s($j['km_fin'] !== null ? number_format((int) $j['km_fin'], 0, ',', '.') : '—') ?></td>
              <td class="num"><?= $j['km_inicio'] !== null && $j['km_fin'] !== null ? s(number_format((int) $j['km_fin'] - (int) $j['km_inicio'], 0, ',', '.')) . ' km' : '—' ?></td>
              <td><?= s((string) $j['incidencias']) ?></td></tr>
          <?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ─── Jornadas (fichador del core) ─── -->
  <?php
    $jDesde = (new DateTimeImmutable($hoy, tec_tz()))->modify('-29 days')->format('Y-m-d');
    $cj = tec_cuadrante($pdo, [$fichaId => $t], $jDesde, $hoy);
    $rj = $cj['resumen'][$fichaId];
    $turnoTipos = tec_turno_tipos();
    ?>
  <div data-tec-panel="jornadas" role="tabpanel" <?= $tab === 'jornadas' ? '' : 'hidden' ?> class="space-y-4">
    <?php if ($uid <= 0): ?>
      <div class="tec-card" role="alert"><strong>Sin usuario del CRM vinculado.</strong> Las jornadas se leen del fichador del CRM por usuario: vincula uno con «Editar».</div>
    <?php endif; ?>
    <div class="tec-kpis">
      <div class="tec-kpi"><div class="tec-kpi__label">Hoy</div><div class="tec-kpi__value" style="font-size:16px"><?= $fichBadge($uid > 0 ? $fichHoy : null) ?></div>
        <div class="tec-kpi__sub"><?= $fichHoy && $fichHoy['entrada'] ? 'Entrada ' . s(substr((string) $fichHoy['entrada'], 11, 5)) : '&nbsp;' ?><?= $fichHoy && $fichHoy['ultimo'] ? ' · último ' . s(substr((string) $fichHoy['ultimo'], 11, 5)) : '' ?></div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Trabajado 30 días</div><div class="tec-kpi__value"><?= s(tec_tec_horas_txt($rj['real_min'])) ?></div><div class="tec-kpi__sub"><?= (int) $rj['dias_fichados'] ?> días fichados</div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Planificado</div><div class="tec-kpi__value"><?= s(tec_tec_horas_txt($rj['plan_min'])) ?></div><div class="tec-kpi__sub"><?= (int) $rj['dias_plan'] ?> turnos</div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Horas extra</div><div class="tec-kpi__value"><?= s(tec_tec_horas_txt($rj['extra_min'])) ?></div><div class="tec-kpi__sub">Retrasos: <?= (int) $rj['tarde_min'] ?> min</div></div>
      <div class="tec-kpi"><div class="tec-kpi__label">Incidencias</div><div class="tec-kpi__value" style="color:<?= $rj['discrepancias'] ? '#b91c1c' : 'inherit' ?>"><?= (int) $rj['discrepancias'] ?></div><div class="tec-kpi__sub">Turno sin fichar / ausencias</div></div>
    </div>
    <div class="tec-card">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h3 class="tec-card__title" style="margin:0"><?= tec_icon('clock') ?> Últimos 30 días</h3>
        <div class="flex gap-2">
          <a <?= tec_nav_attrs(tec_url('tec_horarios', ['modo' => 'mes'])) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Cuadrante</a>
          <a <?= tec_nav_attrs(tec_fichador_url($pdo)) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Abrir el fichador</a>
        </div>
      </div>
      <div class="tec-table-wrap"><table class="tec-table">
        <thead><tr><th>Fecha</th><th>Turno planificado</th><th class="num">Planificado</th><th class="num">Fichado</th><th class="num">Extra</th><th class="num">Retraso</th><th>Observaciones</th></tr></thead>
        <tbody>
        <?php foreach (array_reverse($cj['dias']) as $d):
            $c = $cj['celdas'][$fichaId][$d];
            $tu = $c['turno']; ?>
          <tr class="<?= $c['disc'] && $c['disc']['tone'] === 'danger' ? 'tec-row--warn' : '' ?>">
            <td><?= s(tec_dia_semana($d) . ' ' . tec_fecha_humana($d)) ?><?= $d === $hoy ? ' ' . tec_badge('Hoy', 'info') : '' ?></td>
            <td><?= $tu ? tec_badge($turnoTipos[$tu['tipo']]['label'] ?? (string) $tu['tipo'], $turnoTipos[$tu['tipo']]['tone'] ?? 'neutral') . ($tu['hora_inicio'] ? ' <span class="tec-muted">' . s(tec_time((string) $tu['hora_inicio']) . '–' . tec_time((string) $tu['hora_fin'])) . '</span>' : '') : '<span class="tec-muted">—</span>' ?></td>
            <td class="num"><?= $c['plan'] > 0 ? s(tec_tec_horas_txt($c['plan'])) : '—' ?></td>
            <td class="num"><?= $c['real'] !== null ? s(tec_tec_horas_txt((int) $c['real'])) : '—' ?></td>
            <td class="num"><?= $c['extra'] > 0 ? s(tec_tec_horas_txt($c['extra'])) : '—' ?></td>
            <td class="num"><?= $c['tarde'] > 0 ? (int) $c['tarde'] . ' min' : '—' ?></td>
            <td><?= $c['ausencia'] ? tec_badge(tec_tec_ausencia_label($c['ausencia']['tipo']), 'special') . ' ' : '' ?><?= $c['disc'] ? tec_badge($c['disc']['label'], $c['disc']['tone']) : '' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
  </div>

  <!-- ─── Actividad ─── -->
  <?php $logs = tec_tec_log($pdo, $fichaId); ?>
  <div data-tec-panel="actividad" role="tabpanel" <?= $tab === 'actividad' ? '' : 'hidden' ?>>
    <div class="tec-card">
      <h3 class="tec-card__title">Actividad registrada</h3>
      <?php if ($logs === []): ?><div class="tec-empty">Sin actividad registrada todavía.</div><?php else: ?>
      <div class="tec-table-wrap"><table class="tec-table"><thead><tr><th>Fecha</th><th>Usuario</th><th>Qué</th><th>Detalle</th></tr></thead><tbody>
        <?php foreach ($logs as $l): ?>
          <tr><td style="white-space:nowrap"><?= s(tec_fecha_humana((string) $l['ts'])) ?></td><td><?= s((string) ($l['usuario_nombre'] ?? '') ?: ($l['usuario_id'] ? '#' . $l['usuario_id'] : 'Sistema')) ?></td>
            <td><?= s(ucfirst((string) $l['entidad']) . ' · ' . str_replace('_', ' ', (string) $l['accion'])) ?></td><td><?= s((string) $l['detalle']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
    if ($puedeGestionar) {
        $modalTecnico();
    }
} else {

/* ═════════════════════════ LISTADO ═════════════════════════ */

    $f = tec_tec_filtros($_GET);
    $modoVista = (string) ($_GET['vista'] ?? 'tarjetas') === 'tabla' ? 'tabla' : 'tarjetas';
    $L = tec_tec_listado($pdo, $f);
    $tecs = $L['tecnicos'];
    $tot = ['puntos' => 0.0, 'importe' => 0, 'coste' => 0, 'margen' => 0, 'trabajando' => 0, 'sin_fichar' => 0, 'coste_mensual' => 0];
    foreach ($tecs as $id => $t) {
        $k = $L['kpis'][$id];
        $tot['puntos'] += $k['puntos'];
        $tot['importe'] += $k['importe'];
        $tot['coste'] += $k['coste'];
        $tot['margen'] += $k['margen'];
        $e = $L['fichador'][$id];
        if ($e && $e['estado'] === 'trabajando') {
            $tot['trabajando']++;
        }
        if ((string) $t['estado'] === 'activo' && ($e === null || $e['estado'] === 'sin_fichar')) {
            $tot['sin_fichar']++;
        }
        if ((string) $t['estado'] !== 'baja') {
            $tot['coste_mensual'] += (int) $t['coste_mensual_cents'];
        }
    }
    $qExport = array_filter(['q' => $f['q'], 'linea' => $f['linea'], 'zona_id' => $f['zona_id'] ?: '', 'estado' => $f['estado'], 'fichaje' => $f['fichaje'], 'periodo' => $f['periodo']]);
    $acc = '';
    if ($puedeGestionar) {
        $acc .= '<button type="button" class="' . s(tec_btn('primary')) . '" data-tec-nuevo-tecnico>' . $ico('plus') . ' Nuevo técnico</button>';
    }
    $acc .= '<a href="' . s(tec_action_url('tec_tecnicos', 'tecnicos_export', $qExport)) . '" target="_blank" rel="noopener" hx-boost="false" class="' . s(tec_btn('secondary')) . '">' . $ico('download') . ' Exportar Excel</a>';
    tec_shell_open('tec_tecnicos', 'Técnicos', 'Plantilla de campo: zona, furgoneta, fichaje de hoy, producción y coste del mes. Pulsa un técnico para ver su ficha y sus accesos a los portales.', $acc, $module_action_result ?? null);
    $css();
    $mesTxt = $f['periodo'] === substr($hoy, 0, 7) ? 'este mes' : $f['periodo'];
    ?>
<div class="tec-kpis">
  <div class="tec-kpi"><div class="tec-kpi__label">Técnicos</div><div class="tec-kpi__value"><?= count($tecs) ?></div><div class="tec-kpi__sub">según filtros</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Trabajando ahora</div><div class="tec-kpi__value" style="color:#15803d"><?= (int) $tot['trabajando'] ?></div><div class="tec-kpi__sub">fichador del CRM</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Activos sin fichar hoy</div><div class="tec-kpi__value" style="color:<?= $tot['sin_fichar'] ? '#b45309' : 'inherit' ?>"><?= (int) $tot['sin_fichar'] ?></div><div class="tec-kpi__sub">incluye sin usuario</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Puntos <?= s($mesTxt) ?></div><div class="tec-kpi__value"><?= s(tec_fmt_num($tot['puntos'], 1)) ?></div><div class="tec-kpi__sub"><?= s(tec_money($tot['importe'])) ?> producidos</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Coste <?= s($mesTxt) ?></div><div class="tec-kpi__value"><?= s(tec_money($tot['coste'])) ?></div><div class="tec-kpi__sub">plantilla: <?= s(tec_money($tot['coste_mensual'])) ?>/mes</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Margen <?= s($mesTxt) ?></div><div class="tec-kpi__value" style="color:<?= $tot['margen'] >= 0 ? '#15803d' : '#b91c1c' ?>"><?= s(tec_money($tot['margen'])) ?></div><div class="tec-kpi__sub">importe − coste</div></div>
</div>

<form class="tec-card tec-toolbar" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="submit, change">
  <input type="hidden" name="view" value="tec_tecnicos"><input type="hidden" name="vista" value="<?= s($modoVista) ?>">
  <div style="flex:1;min-width:200px"><label class="<?= s(tec_label('sm')) ?>" for="fl-q">Buscar</label><input id="fl-q" type="search" name="q" value="<?= s($f['q']) ?>" placeholder="Nombre, código, DNI, teléfono…" class="<?= s(tec_field('text', 'sm')) ?>" hx-get="router.php" hx-include="closest form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="keyup changed delay:450ms, search"></div>
  <div><label class="<?= s(tec_label('sm')) ?>" for="fl-linea">Línea</label><select id="fl-linea" name="linea" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><option value="">Todas</option>
    <option value="fibra" <?= $f['linea'] === 'fibra' ? 'selected' : '' ?>>Fibra</option><option value="reformas" <?= $f['linea'] === 'reformas' ? 'selected' : '' ?>>Reformas / averías</option></select></div>
  <div><label class="<?= s(tec_label('sm')) ?>" for="fl-zona">Zona</label><select id="fl-zona" name="zona_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><option value="">Todas</option>
    <?php foreach ($zonas as $zid => $z): ?><option value="<?= (int) $zid ?>" <?= $f['zona_id'] === (int) $zid ? 'selected' : '' ?>><?= s($z['nombre']) ?></option><?php endforeach; ?></select></div>
  <div><label class="<?= s(tec_label('sm')) ?>" for="fl-estado">Estado</label><select id="fl-estado" name="estado" class="<?= s(tec_field('select', 'sm', 'auto')) ?>">
    <?php foreach (['activos' => 'En plantilla', 'activo' => 'Activos', 'vacaciones' => 'De vacaciones', 'baja' => 'De baja', 'todos' => 'Todos'] as $k => $v): ?><option value="<?= s($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= s($v) ?></option><?php endforeach; ?></select></div>
  <div><label class="<?= s(tec_label('sm')) ?>" for="fl-fich">Fichaje hoy</label><select id="fl-fich" name="fichaje" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><option value="">Cualquiera</option>
    <?php foreach (['trabajando' => 'Trabajando', 'pausa' => 'En pausa', 'fuera' => 'Jornada cerrada', 'sin_fichar' => 'Sin fichar', 'sin_usuario' => 'Sin usuario CRM'] as $k => $v): ?><option value="<?= s($k) ?>" <?= $f['fichaje'] === $k ? 'selected' : '' ?>><?= s($v) ?></option><?php endforeach; ?></select></div>
  <div><label class="<?= s(tec_label('sm')) ?>" for="fl-per">Mes</label><input id="fl-per" type="month" name="periodo" value="<?= s($f['periodo']) ?>" class="<?= s(tec_field('text', 'sm', 'auto')) ?>"></div>
  <div class="ui-selectable-track inline-flex items-center gap-1 rounded-md p-1" role="group" aria-label="Modo de vista">
    <?php foreach (['tarjetas' => 'Tarjetas', 'tabla' => 'Tabla'] as $k => $v):
        $u = tec_url('tec_tecnicos', array_merge($qExport, ['vista' => $k]));
        $sel = function_exists('ui_selected_attribute') ? (string) ui_selected_attribute($modoVista === $k, 'pressed') : ''; ?>
      <a <?= tec_nav_attrs($u) ?> <?= $sel ?> class="<?= s(function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg') ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold"><?= s($v) ?></a>
    <?php endforeach; ?>
  </div>
</form>

<?php if ($tecs === []): ?>
  <div class="tec-card tec-empty">No hay técnicos que cumplan los filtros.<?php if ($puedeGestionar && tec_tecnicos($pdo, false) === []): ?> Da de alta el primero con «Nuevo técnico».<?php endif; ?></div>
<?php elseif ($modoVista === 'tarjetas'): ?>
  <div class="tec-tgrid">
  <?php foreach ($tecs as $id => $t):
      $k = $L['kpis'][$id];
      $e = $L['fichador'][$id];
      $ficha = tec_url('tec_tecnicos', ['id' => $id]); ?>
    <article class="tec-tcard<?= (string) $t['estado'] === 'baja' ? ' tec-tcard--baja' : '' ?>" style="--tec-av:<?= s(tec_tec_color((string) $t['color'])) ?>">
      <div class="tec-tcard__head">
        <?= $avatar($t) ?>
        <div style="min-width:0;flex:1">
          <a <?= tec_nav_attrs($ficha) ?> class="tec-tcard__name hover:underline"><?= s(tec_tecnico_nombre($t)) ?></a>
          <div class="tec-muted"><?= s((string) $t['codigo']) ?> · <?= s($lineas[$t['linea']] ?? (string) $t['linea']) ?></div>
        </div>
        <?= tec_badge($estadosTec[$t['estado']]['label'] ?? (string) $t['estado'], $estadosTec[$t['estado']]['tone'] ?? 'neutral') ?>
      </div>
      <dl class="tec-tcard__meta">
        <dt>Zona</dt><dd><?php if ($t['zona_nombre'] !== ''): ?><span class="inline-flex items-center gap-1"><span class="tec-dot" style="background:<?= s(tec_tec_color($t['zona_color'])) ?>"></span><?= s($t['zona_nombre']) ?></span><?php else: ?>—<?php endif; ?></dd>
        <dt>Furgoneta</dt><dd><?= s($t['vehiculo_matricula'] !== '' ? $t['vehiculo_matricula'] . ($t['vehiculo_nombre'] !== '' ? ' · ' . $t['vehiculo_nombre'] : '') : '—') ?></dd>
        <dt>Fichaje hoy</dt><dd><?= $fichBadge($e) ?></dd>
        <dt>Coste mensual</dt><dd><?= s(tec_money((int) $t['coste_mensual_cents'])) ?> <span class="tec-muted"><?= s(tec_modalidades_pago()[$t['modalidad_pago']] ?? '') ?></span></dd>
      </dl>
      <div class="tec-tcard__nums">
        <div><b><?= (int) $k['cerradas'] ?>/<?= (int) $k['ordenes'] ?></b><span>Órdenes</span></div>
        <div><b><?= s(tec_fmt_num($k['puntos'], 1)) ?></b><span>Puntos</span></div>
        <div title="Margen: <?= s(tec_money($k['margen'])) ?>"><b><?= s(tec_money($k['importe'])) ?></b><span>Producido</span></div>
      </div>
      <div class="tec-tcard__foot">
        <a <?= tec_nav_attrs($ficha) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Ficha</a>
        <?php if ($puedeCred): ?><a <?= tec_nav_attrs(tec_url('tec_tecnicos', ['id' => $id, 'tab' => 'credenciales'])) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>"><?= tec_icon('key') ?> Portales</a><?php endif; ?>
        <?php if ($puedeGestionar): ?><button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-tec-edit-tecnico="<?= s($datosEdicion($t)) ?>"><?= tec_icon('edit') ?> Editar</button><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="tec-table-wrap"><table class="tec-table">
    <thead><tr><th>Técnico</th><th>Línea</th><th>Zona</th><th>Furgoneta</th><th>Estado</th><th>Fichaje hoy</th><th class="num">Órdenes</th><th class="num">Puntos</th><th class="num">Producido</th><th class="num">Coste</th><th class="num">Margen</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($tecs as $id => $t):
        $k = $L['kpis'][$id]; ?>
      <tr>
        <td><a <?= tec_nav_attrs(tec_url('tec_tecnicos', ['id' => $id])) ?> class="inline-flex items-center gap-2 font-semibold hover:underline"><?= $avatar($t, 28) ?> <?= s(tec_tecnico_nombre($t)) ?></a> <span class="tec-muted"><?= s((string) $t['codigo']) ?></span></td>
        <td><?= s($lineas[$t['linea']] ?? (string) $t['linea']) ?></td>
        <td><?= s($t['zona_nombre'] ?: '—') ?></td>
        <td><?= s($t['vehiculo_matricula'] ?: '—') ?></td>
        <td><?= tec_badge($estadosTec[$t['estado']]['label'] ?? (string) $t['estado'], $estadosTec[$t['estado']]['tone'] ?? 'neutral') ?></td>
        <td><?= $fichBadge($L['fichador'][$id]) ?></td>
        <td class="num"><?= (int) $k['cerradas'] ?>/<?= (int) $k['ordenes'] ?></td>
        <td class="num"><?= s(tec_fmt_num($k['puntos'], 1)) ?></td>
        <td class="num"><?= s(tec_money($k['importe'])) ?></td>
        <td class="num"><?= s(tec_money($k['coste'])) ?></td>
        <td class="num" style="color:<?= $k['margen'] >= 0 ? '#15803d' : '#b91c1c' ?>"><?= s(tec_money($k['margen'])) ?></td>
        <td class="num"><?php if ($puedeGestionar): ?><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Editar" aria-label="Editar" data-tec-edit-tecnico="<?= s($datosEdicion($t)) ?>"><?= tec_icon('edit') ?></button><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
<?php endif; ?>
<?php
    if ($puedeGestionar) {
        $modalTecnico();
    }
}
?>
<script data-fragment-script="huerta-tec-tecnicos">
(function () {
    var V = 'tt-1';
    if (window.__hueTecTecnicos === V) { return; }
    window.__hueTecTecnicos = V;
    function root() { return document.querySelector('[data-module-root="huerta_erp"][data-tec-view="tec_tecnicos"]'); }
    function actionUrl(accion) { return 'router.php?view=tec_tecnicos&action=' + accion; }
    function setVal(form, name, v) {
        var els = form.querySelectorAll('[name="' + name + '"]');
        Array.prototype.forEach.call(els, function (el) {
            if (el.type === 'checkbox') { el.checked = Array.isArray(v) ? v.indexOf(el.value) >= 0 : !!v; }
            else { el.value = v == null ? '' : v; }
        });
    }
    function copiar(txt) {
        if (navigator.clipboard && window.isSecureContext) { return navigator.clipboard.writeText(txt); }
        return new Promise(function (ok, ko) {
            var ta = document.createElement('textarea'); ta.value = txt; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy') ? ok() : ko(); } catch (e) { ko(e); } finally { ta.remove(); }
        });
    }
    function abrirTecnico(datos) {
        var m = document.getElementById('m-tecnico'); if (!m) { return; }
        var f = m.querySelector('form'); f.reset();
        var d = datos || { id: '', linea: 'fibra', estado: 'activo', tipo_contrato: 'plantilla', modalidad_pago: 'fijo', color: '#2563eb', gremios: ['telecomunicaciones'] };
        ['id','codigo','nombre','apellidos','dni','telefono','email','user_id','trabajador_id','zona_id','vehiculo_id','centro','linea','tipo_contrato','modalidad_pago','coste_mensual','coste_hora','objetivo_puntos_dia','color','fecha_alta','fecha_baja','estado','notas'].forEach(function (k) {
            if (k in d) { setVal(f, k, d[k]); }
        });
        setVal(f, 'gremios[]', d.gremios || []);
        var t = m.querySelector('[data-tec-modal-title]'); if (t) { t.textContent = d.id ? 'Editar técnico' : 'Nuevo técnico'; }
        syncTrab(f);
        window.tecModal.open('m-tecnico');
    }
    function syncTrab(f) {
        var sel = f.querySelector('[data-tec-trab]'); var box = f.querySelector('[data-tec-crear-trab]');
        if (sel && box) { box.hidden = sel.value !== ''; if (sel.value !== '') { box.querySelector('input').checked = false; } }
    }
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('[data-tec-trab]')) { syncTrab(e.target.form); }
    });
    // La búsqueda en vivo re-renderiza la vista: devolver el foco al buscador.
    document.addEventListener('htmx:beforeRequest', function (e) { window.__tecQFocus = !!(e.target && e.target.id === 'fl-q'); });
    document.addEventListener('htmx:afterSettle', function () {
        if (!window.__tecQFocus) { return; }
        window.__tecQFocus = false;
        var q = document.getElementById('fl-q'); if (q) { q.focus(); var n = q.value.length; try { q.setSelectionRange(n, n); } catch (x) {} }
    });
    document.addEventListener('click', function (e) {
        var r = root(); if (!r || !e.target.closest) { return; } // botones de la cabecera del core quedan fuera de la raíz
        var b;
        if ((b = e.target.closest('[data-tec-nuevo-tecnico]'))) { e.preventDefault(); abrirTecnico(null); return; }
        if ((b = e.target.closest('[data-tec-edit-tecnico]'))) { e.preventDefault(); try { abrirTecnico(JSON.parse(b.getAttribute('data-tec-edit-tecnico'))); } catch (x) {} return; }
        if ((b = e.target.closest('[data-tec-baja]'))) {
            e.preventDefault();
            var mb = document.getElementById('m-baja'); if (!mb) { return; }
            mb.querySelector('[name=id]').value = b.getAttribute('data-tec-baja');
            mb.querySelector('[data-tec-baja-nombre]').textContent = b.getAttribute('data-tec-baja-nombre') || '';
            window.tecModal.open('m-baja'); return;
        }
        if ((b = e.target.closest('[data-tec-tab]'))) {
            e.preventDefault();
            var cont = b.closest('[data-tec-tabs]'); var k = b.getAttribute('data-tec-tab');
            Array.prototype.forEach.call(cont.querySelectorAll('[data-tec-tab]'), function (x) { if (x === b) { x.setAttribute('aria-selected', 'true'); } else { x.removeAttribute('aria-selected'); } });
            Array.prototype.forEach.call(cont.querySelectorAll('[data-tec-panel]'), function (p) { p.hidden = p.getAttribute('data-tec-panel') !== k; });
            var u = r.getAttribute('data-tec-url') || '';
            u = /[?&]tab=/.test(u) ? u.replace(/([?&]tab=)[a-z]*/, '$1' + k) : u + '&tab=' + k;
            r.setAttribute('data-tec-url', u);
            try { history.replaceState(history.state, '', window.location.pathname + '?' + u.split('?')[1]); } catch (x) {}
            if (k === 'resumen') { window.dispatchEvent(new Event('resize')); }
            return;
        }
        if ((b = e.target.closest('[data-tec-cred-nueva]'))) { e.preventDefault(); abrirCred({ id: 0, operadora_id: '', usuario: '', id_externo: '', notas: '' }); return; }
        if ((b = e.target.closest('[data-tec-cred-edit]'))) { e.preventDefault(); try { abrirCred(JSON.parse(b.getAttribute('data-tec-cred-edit'))); } catch (x) {} return; }
        if ((b = e.target.closest('[data-tec-copy-text]'))) {
            e.preventDefault();
            copiar(b.getAttribute('data-tec-copy-text')).then(function () { window.tecToast('Usuario copiado.'); }, function () { window.tecToast('No se pudo copiar.', 'error'); });
            return;
        }
        if ((b = e.target.closest('[data-tec-cred-ver]'))) {
            e.preventDefault();
            var id = b.getAttribute('data-tec-cred-ver');
            var span = r.querySelector('[data-tec-pass="' + id + '"]');
            if (b.dataset.visible === '1') { span.textContent = '••••••••'; b.dataset.visible = ''; b.lastChild.textContent = ' Ver'; return; }
            b.disabled = true;
            window.tecPost(actionUrl('credencial_ver'), { id: id, uso: 'ver' }).then(function (res) {
                b.disabled = false;
                if (res && res.ok) { span.textContent = res.password || '(vacía)'; b.dataset.visible = '1'; b.lastChild.textContent = ' Ocultar';
                    setTimeout(function () { if (b.dataset.visible === '1') { span.textContent = '••••••••'; b.dataset.visible = ''; b.lastChild.textContent = ' Ver'; } }, 30000);
                } else { window.tecToast((res && res.error) || 'No se pudo mostrar.', 'error'); }
            }).catch(function () { b.disabled = false; window.tecToast('Error de red.', 'error'); });
            return;
        }
        if ((b = e.target.closest('[data-tec-cred-copiar]'))) {
            e.preventDefault();
            b.disabled = true;
            window.tecPost(actionUrl('credencial_ver'), { id: b.getAttribute('data-tec-cred-copiar'), uso: 'copiar' }).then(function (res) {
                b.disabled = false;
                if (res && res.ok) { copiar(res.password || '').then(function () { window.tecToast('Contraseña copiada al portapapeles.'); }, function () { window.tecToast('No se pudo copiar: pulsa «Ver».', 'error'); }); }
                else { window.tecToast((res && res.error) || 'No se pudo copiar.', 'error'); }
            }).catch(function () { b.disabled = false; window.tecToast('Error de red.', 'error'); });
        }
    });
    function abrirCred(d) {
        var m = document.getElementById('m-cred'); if (!m) { return; }
        var f = m.querySelector('form'); f.reset();
        setVal(f, 'id', d.id || ''); setVal(f, 'operadora_id', d.operadora_id || ''); setVal(f, 'usuario', d.usuario || '');
        setVal(f, 'id_externo', d.id_externo || ''); setVal(f, 'notas', d.notas || ''); setVal(f, 'password', '');
        var pw = f.querySelector('[name=password]'); pw.required = !d.id;
        var h = f.querySelector('[data-tec-cred-help]'); if (h) { h.textContent = d.id ? 'Déjala vacía para conservar la actual.' : 'Obligatoria en una credencial nueva.'; }
        window.tecModal.open('m-cred');
    }
})();
</script>
<?php
tec_shell_close();
