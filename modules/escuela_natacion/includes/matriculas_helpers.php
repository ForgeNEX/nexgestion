<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/matriculas_helpers.php
// «Matrículas» (natacion_curso, fusión de la antigua DB y de Inscripciones): ficha de inscripción compartida
// (datos, marcado, CSS y JS) entre «Matricular Alumno» del personal y la página pública de la familia,
// cribado automático tras el alta e invitaciones por correo con enlace personal de un solo uso.
// Funciones con prefijo swim_mt_; no emiten salida salvo las que devuelven HTML/CSS/JS como cadena.

declare(strict_types=1);

require_once __DIR__ . '/inscripciones_helpers.php';

if (!function_exists('swim_mt_form_data')) {
    /**
     * Datos de la ficha: catálogo, configuración, periodos abiertos y el periodo seleccionado.
     * $onlyPeriodId limita a un periodo (invitación); $public excluye los periodos en borrador.
     */
    function swim_mt_form_data(PDO $pdo, ?int $onlyPeriodId = null, bool $public = false): array
    {
        $catalog = swim_categories($pdo);
        $settings = swim_ins_settings($pdo, $catalog);
        $periods = swim_ins_open_periods($pdo);
        if ($public) {
            $periods = array_values(array_filter($periods, static fn($p) => (string) $p['status'] !== 'borrador'));
        }
        if ($onlyPeriodId !== null) {
            $periods = array_values(array_filter($periods, static fn($p) => (int) $p['id'] === $onlyPeriodId));
        }
        $selected = $onlyPeriodId === null ? swim_selected_period($pdo) : null;
        $selectedId = 0;
        foreach ($periods as $p) {
            if ($selected && (int) $p['id'] === (int) $selected['id']) {
                $selectedId = (int) $p['id'];
            }
        }
        if ($selectedId === 0 && $periods !== []) {
            $selectedId = (int) $periods[0]['id'];
        }
        $payload = [];
        $selPeriod = null;
        foreach ($periods as $p) {
            $pcats = swim_categories($pdo, (int) $p['id']);
            $pp = [
                'id' => (int) $p['id'],
                'name' => (string) $p['name'],
                'kind' => (string) $p['kind'],
                'status' => (string) $p['status'],
                'weekdays' => $p['weekdays_list'],
                'franjas' => array_values(array_map(static fn($c) => ['hora' => (string) (swim_valid_time((string) ($c['hora'] ?? '')) ?? ''), 'fin' => (string) (swim_valid_time((string) ($c['fin'] ?? '')) ?? '')], array_filter($p['center_slots'], static fn($c) => !empty($c['activa'])))),
                'cats' => array_values(array_keys(array_filter($pcats, static fn($c) => $c['enabled']))),
            ];
            $payload[] = $pp;
            if ($pp['id'] === $selectedId) {
                $selPeriod = $pp;
            }
        }
        return [
            'catalog' => $catalog,
            'settings' => $settings,
            'periods' => $periods,
            'periodPayload' => $payload,
            'selectedId' => $selectedId,
            'selPeriod' => $selPeriod,
        ];
    }

    /** Datos para el JS de la ficha (SwimInsForm). */
    function swim_mt_form_js_data(array $d, bool $canCreate): array
    {
        return [
            'canCreate' => $canCreate,
            'settings' => [
                'obligatorio' => $d['settings']['obligatorio'],
                'salud' => $d['settings']['salud'],
                'specialties' => $d['settings']['specialties'],
                'consents' => array_map(static fn($c) => ['label' => $c['label'], 'active' => $c['active'], 'custom' => $c['custom']], $d['settings']['consents']),
            ],
            'categories' => array_values(array_map(static fn($c) => ['code' => $c['code'], 'label' => $c['label'], 'min' => $c['min_age_months'], 'max' => $c['max_age_months'], 'dot' => $c['color_dot'], 'text' => $c['color_text']], $d['catalog'])),
            'periods' => $d['periodPayload'],
        ];
    }

    /**
     * Marcado de la ficha de inscripción (campos dinámicos según la configuración).
     * $o: can_create (bool), lock_period (bool: el periodo va fijo, p. ej. en una invitación),
     *     email (prefijado), first_name (prefijado), public (bool), submit_label (string).
     */
    function swim_mt_form_html(array $d, array $o = []): string
    {
        $canCreate = !empty($o['can_create']);
        $public = !empty($o['public']);
        $lock = !empty($o['lock_period']);
        $dis = $canCreate ? '' : ' disabled';
        $settings = $d['settings'];
        $consents = $settings['consents'];
        $specs = $settings['specialties'];
        $selPeriod = $d['selPeriod'];
        $field = swim_field_classes('text');
        $select = swim_field_classes('select');
        $area = swim_field_classes('textarea');
        $lbl = swim_label_classes() . ' swim-in-lbl';
        $req = static fn(string $k): string => '<span class="swim-in-req" data-swim-in-req="' . $k . '"' . (!empty($settings[$k]) ? '' : ' hidden') . '>*</span>';
        ob_start();
        ?>
        <form hx-boost="false" class="swim-in-form" data-swim-in-form novalidate autocomplete="off">
          <?php if (!$canCreate): ?>
            <p class="swim-in-note"><?php echo swim_icon('eye', 'swim-ico swim-ico--sm'); ?> Vista previa: necesitas el permiso «crear» de Matrículas para registrar altas.</p>
          <?php endif; ?>
          <?php if ($public): ?>
            <div class="swim-in-hp" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
          <?php endif; ?>
          <div class="swim-in-fields">
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Nombre <span class="swim-in-req">*</span></span>
              <input type="text" name="first_name" class="<?php echo s($field); ?> swim-in-input" maxlength="120" placeholder="Nombre del alumno/a" value="<?php echo s((string) ($o['first_name'] ?? '')); ?>" required<?php echo $dis; ?>>
            </label>
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Apellidos</span>
              <input type="text" name="last_name" class="<?php echo s($field); ?> swim-in-input" maxlength="160" placeholder="Apellidos"<?php echo $dis; ?>>
            </label>
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Fecha de nacimiento</span>
              <input type="date" name="birth_date" class="<?php echo s($field); ?> swim-in-input" max="<?php echo s(swim_today()); ?>" data-swim-in-birth<?php echo $dis; ?>>
            </label>
            <div class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">…o edad</span>
              <div class="swim-in-age">
                <input type="number" name="age" class="<?php echo s($field); ?> swim-in-input" min="0" max="110" step="1" placeholder="Edad" aria-label="Edad" data-swim-in-age<?php echo $dis; ?>>
                <select name="age_unit" class="<?php echo s($select); ?> swim-in-input" aria-label="Unidad de edad" data-swim-in-ageunit<?php echo $dis; ?>>
                  <option value="anos">años</option>
                  <option value="meses">meses</option>
                </select>
              </div>
            </div>
            <?php if ($lock && $selPeriod): ?>
              <div class="swim-in-f">
                <span class="<?php echo s($lbl); ?>">Periodo</span>
                <input type="hidden" name="period_id" value="<?php echo (int) $selPeriod['id']; ?>" data-swim-in-period>
                <p class="swim-in-fixed"><?php echo s($selPeriod['name']); ?></p>
              </div>
            <?php else: ?>
              <label class="swim-in-f">
                <span class="<?php echo s($lbl); ?>">Periodo destino <span class="swim-in-req">*</span></span>
                <select name="period_id" class="<?php echo s($select); ?> swim-in-input" data-swim-in-period<?php echo $dis; ?>>
                  <?php foreach ($d['periods'] as $p): ?>
                    <option value="<?php echo (int) $p['id']; ?>"<?php echo (int) $p['id'] === (int) $d['selectedId'] ? ' selected' : ''; ?>><?php echo s($p['name']); ?><?php echo $p['kind'] === 'intensivo' ? '' : ' (curso)'; ?><?php echo $p['status'] === 'borrador' ? ' · borrador' : ''; ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            <?php endif; ?>
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Categoría <span class="swim-in-req">*</span></span>
              <select name="category" class="<?php echo s($select); ?> swim-in-input" data-swim-in-cat<?php echo $dis; ?>>
                <option value="">Elige una categoría…</option>
                <?php foreach ($d['catalog'] as $code => $cat): $offer = in_array($code, $specs, true) && $selPeriod && in_array($code, $selPeriod['cats'], true); ?>
                  <option value="<?php echo s($code); ?>"<?php echo $offer ? '' : ' disabled hidden'; ?>><?php echo s($cat['label']); ?></option>
                <?php endforeach; ?>
              </select>
              <span class="swim-in-hint" data-swim-in-cathint></span>
            </label>
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Nivel</span>
              <select name="level" class="<?php echo s($select); ?> swim-in-input"<?php echo $dis; ?>>
                <?php foreach (swim_ins_levels() as $code => $label): ?>
                  <option value="<?php echo s($code); ?>"<?php echo $code === 'iniciacion' ? ' selected' : ''; ?>><?php echo s($label); ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Hora preferida</span>
              <select name="franja" class="<?php echo s($select); ?> swim-in-input" data-swim-in-franja<?php echo $dis; ?>>
                <option value="">Sin preferencia</option>
                <?php foreach ($selPeriod['franjas'] ?? [] as $f): ?>
                  <option value="<?php echo s($f['hora'] . '-' . $f['fin']); ?>"><?php echo s($f['hora'] . ' – ' . $f['fin']); ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <div class="swim-in-f swim-in-f--full">
              <span class="<?php echo s($lbl); ?>">Días preferidos <span class="swim-in-req">*</span></span>
              <div class="swim-in-days" role="group" aria-label="Días preferidos">
                <?php foreach (swim_days() as $letter => $name): $on = $selPeriod && in_array($letter, $selPeriod['weekdays'], true); ?>
                  <label class="swim-in-day" title="<?php echo s($name); ?>">
                    <input type="checkbox" class="swim-in-sr" name="days[]" value="<?php echo s($letter); ?>" data-swim-in-day<?php echo (!$on || !$canCreate) ? ' disabled' : ''; ?>>
                    <span><?php echo s($letter); ?></span>
                  </label>
                <?php endforeach; ?>
                <span class="swim-in-hint" data-swim-in-dayhint></span>
              </div>
            </div>
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Tutor / responsable <?php echo $req('obligatorio'); ?></span>
              <input type="text" name="tutor" class="<?php echo s($field); ?> swim-in-input" maxlength="160" placeholder="Nombre del padre, madre o tutor" data-swim-in-reqfield="obligatorio"<?php echo $dis; ?>>
            </label>
            <label class="swim-in-f">
              <span class="<?php echo s($lbl); ?>">Teléfono <?php echo $req('obligatorio'); ?></span>
              <input type="tel" name="phone" class="<?php echo s($field); ?> swim-in-input" maxlength="60" placeholder="+34 ..." inputmode="tel" data-swim-in-reqfield="obligatorio"<?php echo $dis; ?>>
            </label>
            <label class="swim-in-f swim-in-f--full">
              <span class="<?php echo s($lbl); ?>">Email <?php echo $req('obligatorio'); ?></span>
              <input type="email" name="email" class="<?php echo s($field); ?> swim-in-input" maxlength="190" placeholder="familia@correo.com" value="<?php echo s((string) ($o['email'] ?? '')); ?>" data-swim-in-reqfield="obligatorio"<?php echo $dis; ?>>
            </label>
            <label class="swim-in-f swim-in-f--full">
              <span class="<?php echo s($lbl); ?>">Necesidades especiales o salud <?php echo $req('salud'); ?></span>
              <textarea name="special_need" rows="2" class="<?php echo s($area); ?> swim-in-input" maxlength="500" placeholder="Alergias, lesiones, diagnóstico, restricciones… o «Ninguna»" data-swim-in-reqfield="salud"<?php echo $dis; ?>></textarea>
              <span class="swim-in-hint"><?php echo $public ? 'Solo lo verá el personal autorizado de la escuela.' : 'Dato sensible: solo lo ve quien tiene el permiso de datos sensibles.'; ?></span>
            </label>
          </div>

          <div class="swim-in-fconsents" data-swim-in-fconsents>
            <?php foreach ($consents as $code => $c): ?>
              <label class="swim-in-fc<?php echo $c['active'] ? '' : ' hidden'; ?>" data-swim-in-fc="<?php echo s($code); ?>">
                <input type="checkbox" class="swim-in-check" name="consents[]" value="<?php echo s($code); ?>"<?php echo (!$c['active'] || !$canCreate) ? ' disabled' : ''; ?>>
                <span><strong><?php echo s($c['label']); ?>.</strong> <?php echo s($c['text']); ?> <span class="swim-in-req">*</span></span>
              </label>
            <?php endforeach; ?>
            <p class="swim-in-hint<?php echo array_filter($consents, static fn($c) => $c['active']) ? ' hidden' : ''; ?>" data-swim-in-noconsents><?php echo $public ? '' : 'No hay consentimientos activos en la ficha.'; ?></p>
          </div>

          <div class="swim-in-actions">
            <?php if (!$public): ?><button type="reset" class="swim-btn swim-btn--ghost"<?php echo $dis; ?>>Limpiar</button><?php endif; ?>
            <button type="submit" class="swim-btn swim-in-btn-blue" data-swim-in-submit<?php echo $dis; ?>><?php echo swim_icon('user-plus', 'swim-ico swim-ico--sm'); ?> <?php echo s((string) ($o['submit_label'] ?? 'Registrar inscripción')); ?></button>
          </div>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    /** CSS de la ficha y de la configuración, acotado a $scope (colores solo con variables del tema). */
    function swim_mt_css(string $scope): string
    {
        $css = <<<'CSS'
%SC% .swim-in-page{padding:8px}
%SC% .swim-in-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:24px;align-items:start}
@media (min-width:1180px){%SC% .swim-in-grid{grid-template-columns:minmax(0,4fr) minmax(0,8fr)}}
%SC% .swim-in-main>*+*{margin-top:24px}
%SC% .swim-in-card{background:var(--sw-card);border:1px solid var(--s200);border-radius:16px;padding:20px;box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 5%,transparent)}
%SC% .swim-in-card--lg{border-radius:24px;padding:24px}
%SC% .swim-in-h1{font-size:24px;line-height:32px;font-weight:900;letter-spacing:-.025em;color:var(--s900);margin:0}
%SC% .swim-in-lead{margin:8px 0 0;font-size:14px;line-height:20px;color:var(--s600)}
%SC% .swim-in-h2{font-size:14px;line-height:20px;font-weight:900;color:var(--s900);margin:0}
%SC% .swim-in-sub{margin:4px 0 0;font-size:12px;line-height:16px;color:var(--s500)}
%SC% .swim-in-toggles{margin-top:20px;display:grid;gap:12px}
%SC% .swim-in-toggle{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;border:1px solid var(--s200);border-radius:12px;background:var(--sw-card);padding:12px 16px;cursor:pointer}
%SC% .swim-in-toggle__txt{min-width:0}
%SC% .swim-in-toggle__t{display:block;font-size:14px;line-height:20px;font-weight:800;color:var(--s800)}
%SC% .swim-in-toggle__d{display:block;margin-top:4px;font-size:12px;line-height:16px;color:var(--s500)}
%SC% .swim-in-sr{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
%SC% .swim-in-switch{position:relative;display:inline-flex;align-items:center;flex:none}
%SC% .swim-in-switch__track{display:block;width:44px;height:24px;border-radius:999px;background:var(--s200);transition:background .15s}
%SC% .swim-in-switch__knob{position:absolute;left:2px;top:2px;width:20px;height:20px;border-radius:999px;background:var(--sw-card);box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 20%,transparent);transition:transform .15s}
%SC% .swim-in-sr:checked~.swim-in-switch__track{background:var(--sw-g-500)}
%SC% .swim-in-sr:checked~.swim-in-switch__knob{transform:translateX(20px)}
%SC% .swim-in-sr:focus-visible~.swim-in-switch__track{box-shadow:0 0 0 3px var(--sw-a-200)}
%SC% .swim-in-sr:disabled~.swim-in-switch__track{opacity:.6}
%SC% .swim-in-savebar{margin-top:16px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
%SC% .swim-in-savestate{font-size:11px;color:var(--s500);display:inline-flex;align-items:center;gap:5px}
%SC% .swim-in-savestate.is-busy{color:var(--b600)}%SC% .swim-in-savestate.is-err{color:var(--r600)}
%SC% .swim-in-btn-blue{background:var(--sw-a-700)}
%SC% .swim-in-specs{margin-top:16px;display:grid;grid-template-columns:minmax(0,1fr);gap:12px}
@media (min-width:640px){%SC% .swim-in-specs{grid-template-columns:repeat(2,minmax(0,1fr))}}
%SC% .swim-in-consents{margin-top:16px;display:grid;gap:12px}
%SC% .swim-in-opt{display:flex;align-items:center;gap:12px;border:1px solid var(--s200);border-radius:12px;background:var(--s50);padding:12px 16px;cursor:pointer;min-height:46px}
%SC% .swim-in-opt--row{justify-content:space-between;gap:16px}
%SC% .swim-in-opt__t{font-size:14px;line-height:20px;font-weight:600;color:var(--s700)}
%SC% .swim-in-code{font-family:"Geist Mono",ui-monospace,monospace;font-size:10px;font-weight:600;color:var(--s500);background:var(--s100);border-radius:6px;padding:1px 6px;margin-left:4px}
%SC% .swim-in-check{width:16px;height:16px;accent-color:var(--sw-a-700);flex:none;margin:0;cursor:pointer}
%SC% .swim-in-addc{margin-top:12px;display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr) auto;gap:8px;align-items:center}
%SC% .swim-in-form{margin-top:16px}
%SC% .swim-in-fields{display:grid;grid-template-columns:minmax(0,1fr);gap:16px}
@media (min-width:768px){%SC% .swim-in-fields{grid-template-columns:repeat(2,minmax(0,1fr))}%SC% .swim-in-f--full{grid-column:1/-1}}
%SC% .swim-in-f{display:block;min-width:0}
%SC% .swim-in-lbl{display:block;font-size:12px;line-height:16px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--s500);margin:0 0 8px}
%SC% .swim-in-req{color:var(--sw-r-600);font-weight:800}
%SC% .swim-in-input{width:100%;height:46px;padding:0 16px;border-radius:12px;font-size:14px;border-color:var(--s200);background-color:var(--sw-card);font-family:inherit}
%SC% textarea.swim-in-input{height:auto;min-height:70px;padding:12px 16px}
%SC% .swim-in-input:focus{outline:none;box-shadow:0 0 0 2px var(--sw-a-200)}
%SC% .swim-in-input.is-invalid{border-color:var(--sw-r-500)!important;box-shadow:0 0 0 3px var(--sw-r-100)}
%SC% .swim-in-age{display:grid;grid-template-columns:minmax(0,1fr) 110px;gap:8px}
%SC% .swim-in-hint{display:block;margin-top:6px;font-size:11px;color:var(--s500)}
%SC% .swim-in-hint:empty{display:none}
%SC% .swim-in-days{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
%SC% .swim-in-day{position:relative;cursor:pointer}
%SC% .swim-in-day span{display:inline-grid;place-items:center;width:44px;height:44px;border-radius:12px;border:1px solid var(--s200);background:var(--sw-card);font-size:14px;font-weight:800;color:var(--s600);transition:background .12s,color .12s}
%SC% .swim-in-day input:checked+span{background:var(--sw-a-700);border-color:var(--sw-a-700);color:var(--sw-on)}
%SC% .swim-in-day input:focus-visible+span{box-shadow:0 0 0 3px var(--sw-a-200)}
%SC% .swim-in-day input:disabled+span{opacity:.35;cursor:not-allowed;text-decoration:line-through}
%SC% .swim-in-days.is-invalid .swim-in-day span{border-color:var(--sw-r-500)}
%SC% .swim-in-days .swim-in-hint{margin:0 0 0 4px}
%SC% .swim-in-fconsents{margin-top:20px;display:grid;gap:8px}
%SC% .swim-in-fc{display:flex;align-items:flex-start;gap:10px;border:1px solid var(--s200);border-radius:12px;background:var(--s50);padding:10px 14px;font-size:13px;line-height:18px;color:var(--s700);cursor:pointer}
%SC% .swim-in-fc .swim-in-check{margin-top:1px}
%SC% .swim-in-fc.is-invalid{border-color:var(--sw-r-500);background:var(--sw-r-50)}
%SC% .swim-in-fc strong{color:var(--s900)}
%SC% .swim-in-actions{margin-top:20px;display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
%SC% .swim-in-note{margin:0 0 14px;font-size:12px;color:var(--a700);background:var(--a50,var(--sw-y-50));border:1px solid var(--a100,var(--sw-y-50));border-radius:10px;padding:8px 12px;display:flex;gap:6px;align-items:center}
%SC% .swim-in-ok{margin-top:16px;display:flex;gap:12px;align-items:flex-start;border:1px solid var(--sw-g-200);background:var(--sw-g-50);border-radius:14px;padding:14px 16px}
%SC% .swim-in-ok__icon{width:36px;height:36px;border-radius:999px;background:var(--sw-g-600);color:var(--sw-on);display:grid;place-items:center;flex:none}
%SC% .swim-in-ok__msg{margin:0;font-size:14px;font-weight:700;color:var(--sw-g-800)}
%SC% .swim-in-tablewrap{margin-top:16px;overflow-x:auto;border:1px solid var(--s100);border-radius:12px}
%SC% .swim-in-table td{font-size:13px}
%SC% .swim-in-nowrap,%SC% .swim-in-table .swim-mono,%SC% .swim-in-table .swim-badge{white-space:nowrap}
%SC% .swim-in-table td:nth-child(3){min-width:150px}
%SC% .swim-in-need{max-width:260px;overflow:hidden;text-overflow:ellipsis}
%SC% tr.swim-in-new td{background:var(--sw-g-50)}
@media (max-width:720px){
  %SC% .swim-in-page{padding:0}
  %SC% .swim-in-card--lg{padding:20px;border-radius:20px}
  %SC% .swim-in-addc{grid-template-columns:minmax(0,1fr)}
  %SC% .swim-in-day span{width:40px;height:40px}
  %SC% .swim-in-table thead{display:none}
  %SC% .swim-in-table,%SC% .swim-in-table tbody,%SC% .swim-in-table tr,%SC% .swim-in-table td{display:block;width:100%}
  %SC% .swim-in-table tr{border-bottom:1px solid var(--s100);padding:10px 12px}
  %SC% .swim-in-table td{border:0;padding:3px 0}
  %SC% .swim-in-tablewrap{overflow:visible}
}
%SC% .swim-in-hp{position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden}
%SC% .swim-in-fixed{margin:0;height:46px;display:flex;align-items:center;padding:0 16px;border:1px solid var(--s200);border-radius:12px;background:var(--s50);font-size:14px;font-weight:700;color:var(--s800)}
CSS;
        return str_replace('%SC%', $scope, $css);
    }

    /**
     * JS de la ficha: window.SwimInsForm(form, DATA, opts) → {apply, applyPeriod, reset}.
     * DATA = swim_mt_form_js_data(); DATA.settings puede cambiarse desde fuera (configuración) y luego apply().
     * opts.onSubmit(formData, done) envía; done(res) marca el campo con error si la respuesta trae «field».
     */
    function swim_mt_form_js(): string
    {
        return <<<'JS'
window.SwimInsForm = function (form, DATA, opts) {
  opts = opts || {};
  if (!form) return null;
  var S = DATA.settings, UI = window.SwimUI;
  var toast = function (m, t) { if (UI) UI.toast(m, t); else window.alert(m); };
  var esc = UI ? UI.esc : function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var catByCode = {}; DATA.categories.forEach(function (c) { catByCode[c.code] = c; });
  var periodById = {}; DATA.periods.forEach(function (p) { periodById[String(p.id)] = p; });
  var $ = function (sel) { return form.querySelector(sel); };
  var $$ = function (sel) { return Array.prototype.slice.call(form.querySelectorAll(sel)); };
  var catSel = $('[data-swim-in-cat]'), catManual = false;

  function currentPeriod() { var p = $('[data-swim-in-period]'); return p ? periodById[String(p.value)] : null; }
  function offered() { var p = currentPeriod(); return S.specialties.filter(function (c) { return catByCode[c] && (!p || p.cats.indexOf(c) >= 0); }); }
  function apply() {
    $$('[data-swim-in-req]').forEach(function (el) { el.hidden = !S[el.getAttribute('data-swim-in-req')]; });
    $$('[data-swim-in-reqfield]').forEach(function (el) { el.required = !!S[el.getAttribute('data-swim-in-reqfield')]; });
    var any = false;
    $$('[data-swim-in-fc]').forEach(function (el) {
      var c = S.consents[el.getAttribute('data-swim-in-fc')], on = !!(c && c.active); any = any || on;
      el.classList.toggle('hidden', !on);
      var i = el.querySelector('input'); if (i) { i.disabled = !on || !DATA.canCreate; if (!on) i.checked = false; }
    });
    var none = $('[data-swim-in-noconsents]'); if (none) none.classList.toggle('hidden', any);
    if (catSel) {
      var list = offered();
      Array.prototype.forEach.call(catSel.options, function (o) { if (!o.value) return; var ok = list.indexOf(o.value) >= 0; o.disabled = !ok; o.hidden = !ok; });
      if (catSel.value && list.indexOf(catSel.value) < 0) { catSel.value = ''; catManual = false; }
      suggest();
    }
  }
  function applyPeriod() {
    var p = currentPeriod(); if (!p) return;
    $$('[data-swim-in-day]').forEach(function (i) { var ok = p.weekdays.indexOf(i.value) >= 0; i.disabled = !ok || !DATA.canCreate; if (!ok) i.checked = false; });
    var hint = $('[data-swim-in-dayhint]');
    if (hint) hint.textContent = p.weekdays.length < 6 ? 'Días lectivos en ' + p.name + ': ' + p.weekdays.join(' ') : '';
    var fr = $('[data-swim-in-franja]');
    if (fr) {
      var cur = fr.value;
      fr.innerHTML = '<option value="">Sin preferencia</option>' + p.franjas.map(function (f) { var v = f.hora + '-' + f.fin; return '<option value="' + esc(v) + '"' + (v === cur ? ' selected' : '') + '>' + esc(f.hora + ' – ' + f.fin) + '</option>'; }).join('');
    }
    apply();
  }
  function ageMonths() {
    var b = $('[data-swim-in-birth]'), a = $('[data-swim-in-age]'), u = $('[data-swim-in-ageunit]');
    if (b && b.value) {
      var d = new Date(b.value + 'T00:00:00'), n = new Date(); if (isNaN(d)) return null;
      var m = (n.getFullYear() - d.getFullYear()) * 12 + (n.getMonth() - d.getMonth()); if (n.getDate() < d.getDate()) m--;
      return m >= 0 ? m : null;
    }
    if (a && a.value !== '') { var v = parseFloat(String(a.value).replace(',', '.')); if (isNaN(v) || v < 0) return null; return u && u.value === 'meses' ? Math.round(v) : Math.round(v * 12); }
    return null;
  }
  function suggest() {
    var hint = $('[data-swim-in-cathint]'); if (!catSel || !hint) return;
    var m = ageMonths(), list = offered(), found = null;
    if (m !== null) {
      DATA.categories.forEach(function (c) {
        if (found || list.indexOf(c.code) < 0 || (c.min === null && c.max === null)) return;
        var min = c.min === null ? 0 : c.min, max = c.max === null ? Infinity : c.max;
        if (m >= min && m <= max) found = c;
      });
    }
    if (!found) { hint.textContent = m !== null ? 'Ninguna categoría ofertada por edad: elígela a mano.' : ''; return; }
    if (!catManual || !catSel.value) { catSel.value = found.code; catManual = false; }
    hint.textContent = 'Sugerida por edad: ' + found.label + (catSel.value !== found.code ? ' (has elegido otra)' : '');
  }
  function markInvalid(field) {
    if (!field) return;
    if (field === 'days') { var d = $('.swim-in-days'); if (d) { d.classList.add('is-invalid'); var f0 = d.querySelector('input:not(:disabled)'); if (f0) f0.focus(); } return; }
    if (field.indexOf('consent_') === 0) { var fc = $('[data-swim-in-fc="' + field.slice(8) + '"]'); if (fc) { fc.classList.add('is-invalid'); var i = fc.querySelector('input'); if (i) i.focus(); } return; }
    var el = $('[name="' + field + '"]'); if (el) { el.classList.add('is-invalid'); try { el.focus(); } catch (e) {} }
  }
  function clientCheck() {
    var v = function (n) { var el = $('[name="' + n + '"]'); return el ? String(el.value || '').trim() : ''; };
    if (!v('first_name')) return ['first_name', 'El nombre del alumno/a es obligatorio.'];
    if (!v('category')) return ['category', 'Elige la categoría del alumno/a.'];
    if (!$$('[data-swim-in-day]').some(function (i) { return i.checked; })) return ['days', 'Marca al menos un día preferido.'];
    if (S.obligatorio) {
      if (!v('tutor')) return ['tutor', 'El tutor o responsable es obligatorio.'];
      if (!v('phone')) return ['phone', 'El teléfono es obligatorio.'];
      if (!v('email')) return ['email', 'El email es obligatorio.'];
    }
    if (S.salud && !v('special_need')) return ['special_need', 'Indica las necesidades especiales o de salud (escribe «Ninguna» si no hay).'];
    var miss = Object.keys(S.consents).filter(function (k) { if (!S.consents[k].active) return false; var i = $('[data-swim-in-fc="' + k + '"] input'); return !(i && i.checked); });
    if (miss.length) return ['consent_' + miss[0], 'Falta aceptar el consentimiento de ' + S.consents[miss[0]].label + '.'];
    return null;
  }
  form.addEventListener('change', function (e) {
    var t = e.target;
    if (t.matches('[data-swim-in-period]')) { applyPeriod(); return; }
    if (t.matches('[data-swim-in-cat]')) { catManual = t.value !== ''; suggest(); }
    if (t.matches('[data-swim-in-birth],[data-swim-in-age],[data-swim-in-ageunit]')) suggest();
    if (t.classList && t.classList.contains('is-invalid')) t.classList.remove('is-invalid');
    var fc = t.closest && t.closest('.swim-in-fc'); if (fc) fc.classList.remove('is-invalid');
    if (t.matches('[data-swim-in-day]')) { var d = $('.swim-in-days'); if (d) d.classList.remove('is-invalid'); }
  });
  form.addEventListener('input', function (e) {
    var t = e.target;
    if (t.matches('[data-swim-in-birth],[data-swim-in-age]')) suggest();
    if (t.classList && t.classList.contains('is-invalid')) t.classList.remove('is-invalid');
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!DATA.canCreate) { toast('No tienes permiso para registrar inscripciones.', 'error'); return; }
    $$('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    var bad = clientCheck(); if (bad) { markInvalid(bad[0]); toast(bad[1], 'error'); return; }
    var btn = $('[data-swim-in-submit]'); if (btn) btn.disabled = true;
    if (opts.onSubmit) opts.onSubmit(new FormData(form), function (r) {
      if (btn) btn.disabled = false;
      if (r && !r.ok && r.field) markInvalid(r.field);
    });
  });
  function reset() {
    var p = $('[data-swim-in-period]'), keep = p ? p.value : '';
    form.reset(); if (p) p.value = keep; catManual = false;
    $$('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    applyPeriod();
  }
  form.addEventListener('reset', function () { setTimeout(function () { catManual = false; $$('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); }); applyPeriod(); }, 0); });
  applyPeriod();
  return { apply: apply, applyPeriod: applyPeriod, reset: reset };
};
JS;
    }

    /**
     * Cribado automático (pre-horario) para un alumno recién inscrito. Devuelve la frase para el mensaje final.
     * Mismo criterio que tenía «Matricular Alumno»: lo coloca si hay hueco compatible y si no queda pendiente.
     */
    function swim_mt_autoassign_note(PDO $pdo, int $periodId, int $studentId, array $days): string
    {
        try {
            $period = swim_period($pdo, $periodId);
            if (!$period) {
                return '';
            }
            $beforeSt = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s');
            $beforeSt->execute([':p' => $periodId, ':s' => $studentId]);
            $before = (int) $beforeSt->fetchColumn();
            $auto = swim_cribado_autoassign($pdo, $period, null, null, [$studentId]);
            $mine = $pdo->prepare('SELECT day, franja FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s ORDER BY day');
            $mine->execute([':p' => $periodId, ':s' => $studentId]);
            $assigned = $mine->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $dayOrder = array_flip(array_keys(swim_days()));
            usort($assigned, static fn($x, $y) => ($dayOrder[$x['day']] ?? 9) <=> ($dayOrder[$y['day']] ?? 9));
            $stSt = $pdo->prepare('SELECT status FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
            $stSt->execute([':p' => $periodId, ':s' => $studentId]);
            $status = (string) ($stSt->fetchColumn() ?: 'pendiente');
            $missing = array_values(array_diff($days, array_column($assigned, 'day')));
            $note = $assigned !== []
                ? ' Cribado: ' . implode(', ', array_map(static fn($a) => $a['day'] . ' ' . $a['franja'], $assigned)) . ($missing !== [] ? ' (sin hueco compatible el ' . implode(', ', $missing) . ': queda en lista de espera)' : '') . '.'
                : ' Sin hueco compatible por ahora: queda en lista de espera' . ($status === 'excedente' ? ' (excedente)' : '') . '.';
            $others = max(0, (int) ($auto['assigned'] ?? 0) - max(0, count($assigned) - $before));
            if ($others > 0) {
                $note .= ' El cribado automático también ha asignado ' . $others . ' días a otros alumnos pendientes: revísalo en el Cribado.';
            }
            return $note;
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_mt_autoassign_note: ' . $e->getMessage());
            return ' No se pudo ejecutar el cribado automático: queda pendiente de cribado.';
        }
    }

    /* ── Invitaciones por correo ─────────────────────────────────────────────────────────── */

    /** Crea la tabla de invitaciones si falta (también la crea la migración 20260925_000010). */
    function swim_mt_invites_ready(PDO $pdo): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        try {
            $pdo->query('SELECT 1 FROM mod_swim_invitations WHERE 1 = 0');
            return $ok = true;
        } catch (Throwable) {
        }
        try {
            if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $pdo->exec('CREATE TABLE IF NOT EXISTS mod_swim_invitations (id INT UNSIGNED NOT NULL AUTO_INCREMENT, email VARCHAR(190) NOT NULL, invitee_name VARCHAR(160) NULL, period_id INT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT \'enviada\', expires_at DATETIME NOT NULL, sent_by_user_id INT NULL, student_id INT UNSIGNED NULL, used_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id), UNIQUE KEY uq_swim_invitations_token (token_hash), INDEX idx_swim_invitations_created (created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            } else {
                $pdo->exec('CREATE TABLE IF NOT EXISTS mod_swim_invitations (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL, invitee_name TEXT NULL, period_id INTEGER NOT NULL, token_hash TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT \'enviada\', expires_at TEXT NOT NULL, sent_by_user_id INTEGER NULL, student_id INTEGER NULL, used_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_swim_invitations_created ON mod_swim_invitations (created_at)');
            }
            return $ok = true;
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_mt_invites_ready: ' . $e->getMessage());
            return $ok = false;
        }
    }

    /** Nombre de la escuela desde la Configuración del CRM (settings.business_*), con alternativa. */
    function swim_mt_school_name(PDO $pdo): string
    {
        foreach ([['key', 'value'], ['setting_key', 'setting_value']] as [$k, $v]) {
            foreach (['business_name', 'business_legal_name'] as $name) {
                try {
                    $st = $pdo->prepare("SELECT $v FROM settings WHERE $k = :k");
                    $st->execute([':k' => $name]);
                    $val = trim((string) ($st->fetchColumn() ?: ''));
                    if ($val !== '') {
                        return $val;
                    }
                } catch (Throwable) {
                    continue 2;
                }
            }
        }
        return defined('APP_NAME') ? (string) APP_NAME : 'Escuela de natación';
    }

    /** URL absoluta de la página pública de inscripción para un token. */
    function swim_mt_public_url(string $token): string
    {
        $alias = 'natacion/inscripcion';
        $url = function_exists('app_public_url') ? (string) app_public_url($alias, ['token' => $token]) : '';
        if ($url === '') {
            $url = 'router.php?public_alias=' . rawurlencode($alias) . '&token=' . rawurlencode($token);
        }
        if (preg_match('#^https?://#i', $url) !== 1) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
            $dir = $dir === '.' ? '' : $dir;
            $url = ($https ? 'https' : 'http') . '://' . $host . ($url[0] === '/' ? '' : $dir . '/') . $url;
        }
        return $url;
    }

    /** Carga el correo transaccional del core. */
    function swim_mt_mail_ready(): bool
    {
        if (function_exists('smtp_mailer_transactional_send') && function_exists('system_mail_render')) {
            return true;
        }
        foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2)] as $root) {
            foreach (['/src/Mail/smtp_mailer.php', '/src/Mail/system_mail_template.php'] as $f) {
                if (is_file($root . $f)) {
                    require_once $root . $f;
                }
            }
        }
        return function_exists('smtp_mailer_transactional_send') && function_exists('system_mail_render');
    }

    /**
     * Crea una invitación y envía el correo. Devuelve ['ok'=>bool, 'message'|'error', 'url'].
     * El token solo viaja en el correo; en la base de datos se guarda su SHA-256.
     */
    function swim_mt_invite_send(PDO $pdo, string $email, string $name, int $periodId, int $days): array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 160, 'UTF-8');
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => 'Escribe un email válido.', 'field' => 'email'];
        }
        $period = swim_period($pdo, $periodId);
        if (!$period || in_array((string) $period['status'], ['cerrado', 'borrador'], true)) {
            return ['ok' => false, 'error' => 'Elige un periodo abierto (no en borrador) para la invitación.', 'field' => 'period_id'];
        }
        $days = max(1, min(60, $days));
        if (!swim_mt_invites_ready($pdo)) {
            return ['ok' => false, 'error' => 'No se pudo preparar la tabla de invitaciones.'];
        }
        if (!swim_mt_mail_ready()) {
            return ['ok' => false, 'error' => 'El correo del CRM no está disponible: revisa la configuración SMTP.'];
        }
        $token = bin2hex(random_bytes(24));
        $expires = (new DateTimeImmutable(swim_now()))->modify('+' . $days . ' days')->format('Y-m-d H:i:s');
        $now = swim_now();
        $url = swim_mt_public_url($token);
        $school = swim_mt_school_name($pdo);
        $periodName = (string) $period['name'];
        $expiresTxt = date('d/m/Y', (int) strtotime($expires));
        $hello = $name !== '' ? 'Hola, ' . $name . ':' : 'Hola:';
        $subject = 'Inscripción en ' . $school . ' · ' . $periodName;
        $text = $hello . "\n\n" . $school . ' te invita a completar la ficha de inscripción para ' . $periodName . ".\n\nEnlace personal: " . $url
            . "\nVálido hasta: " . $expiresTxt . " (solo se puede usar una vez).\n\nSi no esperabas este correo, ignóralo.";
        try {
            $pdo->prepare('INSERT INTO mod_swim_invitations (email, invitee_name, period_id, token_hash, status, expires_at, sent_by_user_id, created_at, updated_at) VALUES (:e, :n, :p, :h, :st, :x, :u, :now1, :now2)')
                ->execute([':e' => $email, ':n' => $name !== '' ? $name : null, ':p' => $periodId, ':h' => hash('sha256', $token), ':st' => 'enviada', ':x' => $expires, ':u' => swim_user_id() ?: null, ':now1' => $now, ':now2' => $now]);
            $inviteId = (int) $pdo->lastInsertId();
            $html = system_mail_render($pdo, [
                'eyebrow' => $school,
                'title' => 'Completa la inscripción',
                'lead' => ($name !== '' ? $name . ', t' : 'T') . 'e invitamos a rellenar la ficha de inscripción para ' . $periodName . '.',
                'summary_rows' => [
                    ['label' => 'Escuela', 'value' => $school],
                    ['label' => 'Periodo', 'value' => $periodName],
                    ['label' => 'Válido hasta', 'value' => $expiresTxt . ' (un solo uso)'],
                ],
                'cta_label' => 'Rellenar la ficha',
                'cta_url' => $url,
                'footer_text' => 'Si no esperabas este correo, puedes ignorarlo.',
            ]);
            $mail = smtp_mailer_transactional_send($pdo, $email, $subject, $text, $html, $name !== '' ? $name : null);
            if (!($mail['ok'] ?? false)) {
                $pdo->prepare("UPDATE mod_swim_invitations SET status = 'fallida', updated_at = :now WHERE id = :id")->execute([':now' => swim_now(), ':id' => $inviteId]);
                return ['ok' => false, 'error' => 'No se pudo enviar el correo: ' . (string) ($mail['error'] ?? 'error del servidor de correo') . '.'];
            }
            swim_log($pdo, 'invitacion', 'Invitación de inscripción enviada a ' . $email . ' (' . $periodName . ')', ['invitation_id' => $inviteId], $periodId);
            return ['ok' => true, 'message' => 'Invitación enviada a ' . $email . '. El enlace vale hasta el ' . $expiresTxt . '.', 'invitation_id' => $inviteId];
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_mt_invite_send: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo crear la invitación.'];
        }
    }

    /** Tokens del tema que se copian a la página pública (fuera del CRM no llega el tema). */
    function swim_mt_theme_keys(): array
    {
        return ['color-primary', 'color-secondary', 'color-tertiary', 'color-neutral', 'color-surface', 'color-on_primary',
            'ds-semantic-status-success', 'ds-semantic-status-warning', 'ds-semantic-status-danger', 'ds-semantic-status-info'];
    }

    /** Guarda los colores del tema vigente que manda el navegador del personal (solo valores de color válidos). */
    function swim_mt_theme_save(PDO $pdo, string $json): void
    {
        $in = json_decode($json, true);
        if (!is_array($in)) {
            return;
        }
        $out = [];
        foreach (swim_mt_theme_keys() as $k) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($v !== '' && strlen($v) <= 80 && preg_match('/^(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla|oklch|oklab|lab|lch|color)\([0-9a-z.,%\s\/+-]+\))$/i', $v) === 1) {
                $out[$k] = $v;
            }
        }
        if ($out !== []) {
            swim_ins_setting_set($pdo, 'public_theme', $out);
        }
    }

    /** Declaración :root con el tema guardado, para la página pública. */
    function swim_mt_theme_css(PDO $pdo): string
    {
        $t = swim_ins_setting_get($pdo, 'public_theme', []);
        $decl = [];
        foreach (swim_mt_theme_keys() as $k) {
            if (is_array($t) && isset($t[$k]) && preg_match('/^[#0-9a-z.,%\s\/()+-]{3,80}$/i', (string) $t[$k]) === 1) {
                $decl[] = '--' . $k . ':' . $t[$k];
            }
        }
        return $decl ? ':root{' . implode(';', $decl) . '}' : '';
    }

    /** Invitación vigente para un token (o null y el motivo en $why). */
    function swim_mt_invite_by_token(PDO $pdo, string $token, ?string &$why = null): ?array
    {
        $why = 'Este enlace de inscripción no es válido.';
        if (preg_match('/^[a-f0-9]{48}$/', $token) !== 1 || !swim_mt_invites_ready($pdo)) {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM mod_swim_invitations WHERE token_hash = :h');
        $st->execute([':h' => hash('sha256', $token)]);
        $inv = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$inv) {
            return null;
        }
        if ((string) $inv['status'] === 'usada') {
            $why = 'Esta invitación ya se utilizó: la inscripción está registrada. Si necesitas cambiar algo, contacta con la escuela.';
            return null;
        }
        if ((string) $inv['status'] !== 'enviada') {
            $why = 'Esta invitación ya no está activa. Pide una nueva a la escuela.';
            return null;
        }
        if ((string) $inv['expires_at'] < swim_now()) {
            $why = 'Esta invitación ha caducado. Pide una nueva a la escuela.';
            return null;
        }
        return $inv;
    }

    /** Marca una invitación como usada por un alumno (solo si seguía enviada). */
    function swim_mt_invite_use(PDO $pdo, int $inviteId, int $studentId): bool
    {
        $st = $pdo->prepare("UPDATE mod_swim_invitations SET status = 'usada', student_id = :s, used_at = :now1, updated_at = :now2 WHERE id = :id AND status = 'enviada'");
        $st->execute([':s' => $studentId, ':now1' => swim_now(), ':now2' => swim_now(), ':id' => $inviteId]);
        return $st->rowCount() > 0;
    }

    /** Últimas invitaciones con su estado efectivo (caducada se calcula). */
    function swim_mt_invites_recent(PDO $pdo, int $limit = 15): array
    {
        if (!swim_mt_invites_ready($pdo)) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $rows = $pdo->query('SELECT i.id, i.email, i.invitee_name, i.status, i.expires_at, i.created_at, i.used_at, i.student_id, p.name AS period_name FROM mod_swim_invitations i LEFT JOIN mod_swim_periods p ON p.id = i.period_id ORDER BY i.created_at DESC, i.id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $now = swim_now();
        foreach ($rows as &$r) {
            $r['state'] = ((string) $r['status'] === 'enviada' && (string) $r['expires_at'] < $now) ? 'caducada' : (string) $r['status'];
        }
        unset($r);
        return $rows;
    }
}
