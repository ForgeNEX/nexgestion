<?php
// views/ajustes.php — vista rrss_ajustes: formatos óptimos por red (editables),
// preferencias del módulo y asignaciones usuario ↔ marca (control de acceso).

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/includes/formats.php';

/** @var PDO $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
$grMarca = gr_shell_open($pdo, ['active' => 'rrss_ajustes']);
if ($grMarca === false) { return; }
$grP = $grMarca['color_primario'] ?? '#4f46e5';
$grTab = (string) ($_GET['tab'] ?? 'formatos');
if (!in_array($grTab, ['formatos', 'preferencias', 'accesos'], true)) { $grTab = 'formatos'; }

$grTabs = ['formatos' => ['crop', 'Formatos por red'], 'preferencias' => ['settings-2', 'Preferencias'],
           'accesos' => ['users', 'Accesos por marca']];
?>
<div class="flex flex-wrap items-center gap-2 mb-4">
    <?php foreach ($grTabs as $k => [$ico, $lbl]): $act = $k === $grTab; ?>
        <a href="router.php?view=rrss_ajustes&tab=<?= s($k) ?>"
           class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm border"
           style="<?= $act ? 'background:' . s($grP) . ';color:#fff;border-color:' . s($grP) : 'background:#fff;color:#334155;border-color:#e2e8f0' ?>" hx-get="router.php?view=rrss_ajustes&tab=<?= s($k) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
            <i data-lucide="<?= s($ico) ?>" style="width:15px;height:15px"></i><?= s($lbl) ?></a>
    <?php endforeach; ?>
    <div class="ml-auto"><?= gr_guide_button('ajustes') ?></div>
</div>

<?php if ($grTab === 'formatos'):
    $defaults = gr_format_defaults();
    $editadas = [];
    foreach ($pdo->query('SELECT plataforma, specs_json, updated_at FROM gr_formatos')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (!empty($r['specs_json'])) { $editadas[$r['plataforma']] = $r; }
    }
    ?>
    <div class="rounded-2xl border bg-white p-4 mb-4">
        <h3 class="font-semibold text-sm mb-1" style="color:#1e293b">Formatos óptimos por red</h3>
        <p class="text-xs" style="color:#64748b">
            Estos límites se aplican al validar y adaptar cada publicación en el composer (longitud del texto,
            número de hashtags y requisitos de medios). Los valores de fábrica siguen las buenas prácticas de cada
            plataforma; cámbialos si tu equipo trabaja con otros criterios.
        </p>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:14px">
        <?php foreach (gr_platforms() as $clave => $pl):
            $specs = gr_format_specs($pdo, (string) $clave);
            $custom = isset($editadas[$clave]); ?>
            <form class="gr-ajax-form rounded-2xl border bg-white p-4" method="post"
                  action="router.php?view=rrss_ajustes&action=formato_save" hx-boost="false">
                <input type="hidden" name="plataforma" value="<?= s((string) $clave) ?>">
                <div class="flex items-center gap-2 mb-3">
                    <span style="width:28px;height:28px;border-radius:8px;background:<?= s($pl['color']) ?>;display:inline-flex;align-items:center;justify-content:center;flex:none">
                        <i data-lucide="<?= s($pl['icono']) ?>" style="width:15px;height:15px;color:#fff"></i></span>
                    <div style="flex:1">
                        <div class="font-semibold text-sm" style="color:#1e293b"><?= s($pl['nombre']) ?></div>
                        <div class="text-xs" style="color:<?= $custom ? '#d97706' : '#94a3b8' ?>">
                            <?= $custom ? 'Personalizado' : 'Valores de fábrica' ?></div>
                    </div>
                    <?php if ($custom): ?>
                        <button type="button" class="text-xs" style="color:#dc2626"
                                data-gr-action="router.php?view=rrss_ajustes&action=formato_reset"
                                data-gr-params='{"plataforma":"<?= s((string) $clave) ?>"}'
                                data-gr-confirm="¿Restaurar los valores de fábrica de <?= s($pl['nombre']) ?>?">Restaurar</button>
                    <?php endif; ?>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Máx. caracteres
                        <input type="number" name="max_texto" min="0" max="200000" value="<?= (int) ($specs['max_texto'] ?? 0) ?>"
                               class="rounded-lg border px-2 py-1.5 text-sm w-full" style="color:#1e293b"></label>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Hashtags recomendados
                        <input type="number" name="hashtags_optimos" min="0" max="30" value="<?= (int) ($specs['hashtags_optimos'] ?? 0) ?>"
                               class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full" style="color:#1e293b"></label>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Máx. hashtags
                        <input type="number" name="max_hashtags" min="0" max="60" value="<?= (int) ($specs['max_hashtags'] ?? 0) ?>"
                               class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full" style="color:#1e293b"></label>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Elementos de carrusel
                        <input type="number" name="carrusel_max" min="0" max="20" value="<?= (int) ($specs['carrusel_max'] ?? 0) ?>"
                               class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full" style="color:#1e293b"></label>
                </div>
                <div class="flex flex-wrap gap-3 mb-2">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-1.5" style="color:#334155">
                        <input type="checkbox" name="requiere_media" value="1" <?= !empty($specs['requiere_media']) ? 'checked' : '' ?> style="accent-color:<?= s($grP) ?>">
                        Exige imagen o vídeo</label>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-1.5" style="color:#334155">
                        <input type="checkbox" name="requiere_video" value="1" <?= !empty($specs['requiere_video']) ? 'checked' : '' ?> style="accent-color:<?= s($grP) ?>">
                        Exige vídeo</label>
                </div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Recomendaciones mostradas en el composer
                    <textarea name="recomendaciones" rows="2" class="rounded-lg border px-2 py-1.5 text-sm w-full" style="color:#1e293b"><?= s((string) ($specs['recomendaciones'] ?? '')) ?></textarea></label>
                <button type="submit" class="rounded-lg px-3 py-1.5 text-xs text-white" style="background:<?= s($grP) ?>">Guardar <?= s($pl['nombre']) ?></button>
            </form>
        <?php endforeach; ?>
    </div>

<?php elseif ($grTab === 'preferencias'):
    $aprob = gr_setting_get($pdo, 'aprobacion_obligatoria', '0');
    $idioma = gr_setting_get($pdo, 'idioma_defecto', 'es');
    $frecDef = gr_setting_get($pdo, 'radar_frecuencia_defecto', 'semanal');
    $horaDef = gr_setting_get($pdo, 'hora_publicacion_defecto', '10:00');
    $statusTk = gr_setting_get($pdo, 'status_token', '');
    ?>
    <form class="gr-ajax-form rounded-2xl border bg-white p-5" method="post"
          action="router.php?view=rrss_ajustes&action=ajustes_save" style="max-width:760px" hx-boost="false">
        <h3 class="font-semibold mb-4" style="color:#1e293b">Preferencias del módulo</h3>

        <label class="flex items-start gap-2 mb-4">
            <input type="checkbox" name="aprobacion_obligatoria" value="1" <?= $aprob === '1' ? 'checked' : '' ?>
                   style="accent-color:<?= s($grP) ?>;margin-top:3px">
            <span>
                <span class="text-sm font-medium" style="color:#1e293b">Exigir aprobación del cliente antes de publicar</span>
                <span class="block text-xs" style="color:#64748b">Las publicaciones pasarán por «pendiente de aprobación» y se enviará al cliente un enlace para aprobar o rechazar.</span>
            </span>
        </label>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:16px">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#334155">Idioma por defecto de las marcas
                <select name="idioma_defecto" class="rounded-lg border px-3 py-2 text-sm w-full mt-1">
                    <?php foreach (['es' => 'Español', 'en' => 'Inglés', 'pt' => 'Portugués', 'fr' => 'Francés', 'ca' => 'Catalán'] as $k => $v): ?>
                        <option value="<?= s($k) ?>"<?= $idioma === $k ? ' selected' : '' ?>><?= s($v) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#334155">Frecuencia por defecto del radar
                <select name="radar_frecuencia_defecto" class="rounded-lg border px-3 py-2 text-sm w-full mt-1">
                    <?php foreach (['diaria' => 'Diaria', 'semanal' => 'Semanal', 'manual' => 'Solo manual'] as $k => $v): ?>
                        <option value="<?= s($k) ?>"<?= $frecDef === $k ? ' selected' : '' ?>><?= s($v) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#334155">Hora sugerida al programar
                <input type="time" name="hora_publicacion_defecto" value="<?= s((string) $horaDef) ?>"
                       class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full mt-1"></label>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#334155">Token del endpoint de estado
                <input name="status_token" value="<?= s((string) $statusTk) ?>" placeholder="(vacío = público)"
                       class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full mt-1"></label>
        </div>

        <button type="submit" class="rounded-lg px-4 py-2 text-sm text-white" style="background:<?= s($grP) ?>">Guardar preferencias</button>
    </form>

    <div class="rounded-2xl border bg-white p-5 mt-4" style="max-width:760px">
        <h3 class="font-semibold text-sm mb-2" style="color:#1e293b">Conexión con SocialAPI.AI</h3>
        <p class="text-sm" style="color:#64748b">
            La conexión y las credenciales de SocialAPI.AI las gestiona NEXGESTION de forma centralizada:
            este módulo <strong>no almacena ni solicita claves de API</strong>. Aquí solo se opera sobre las
            cuentas ya autorizadas por cada cliente, y cada marca trabaja con permisos restringidos a sus
            propias cuentas (claves con ámbito por marca).
        </p>
        <p class="text-sm mt-2" style="color:#64748b">
            Estado del conector: <strong style="color:<?= function_exists('socialapi_request') ? '#16a34a' : '#d97706' ?>">
            <?= function_exists('socialapi_request') ? 'Conectado a la API' : 'Modo simulación (entorno de preview)' ?></strong>
        </p>
    </div>

<?php else: /* accesos */
    $marcas = $pdo->query('SELECT m.*, c.name AS cliente_nombre FROM gr_marcas m
                           LEFT JOIN clients c ON c.id = m.client_id ORDER BY c.name, m.nombre')->fetchAll(PDO::FETCH_ASSOC);
    $usuarios = [];
    try { $usuarios = $pdo->query('SELECT id, name FROM users ORDER BY name')->fetchAll(PDO::FETCH_ASSOC); }
    catch (Throwable $e) { $usuarios = []; }
    $asig = $pdo->query('SELECT a.*, m.nombre AS marca_nombre FROM gr_asignaciones a
                         JOIN gr_marcas m ON m.id = a.marca_id ORDER BY a.user_id')->fetchAll(PDO::FETCH_ASSOC);
    $porUsuario = [];
    foreach ($asig as $a) { $porUsuario[(int) $a['user_id']][] = $a; }
    ?>
    <div class="rounded-2xl border bg-white p-5">
        <h3 class="font-semibold text-sm mb-1" style="color:#1e293b">Accesos por marca</h3>
        <p class="text-xs mb-4" style="color:#64748b">
            Un empleado solo ve las marcas que tenga asignadas. <strong>Si no tiene ninguna asignación, ve todas</strong>
            (perfil de agencia). Esta es la base del aislamiento entre clientes.
        </p>

        <form class="gr-ajax-form" method="post" action="router.php?view=rrss_ajustes&action=asignacion_save"
              style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;background:#f8fafc;border-radius:12px;padding:12px;margin-bottom:16px" hx-boost="false">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Usuario
                <?php if ($usuarios): ?>
                    <select name="user_id" class="rounded-lg border px-3 py-2 text-sm w-full mt-1" style="min-width:180px">
                        <?php foreach ($usuarios as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= s((string) $u['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="number" name="user_id" min="1" required placeholder="ID de usuario"
                           class="rounded-lg border px-3 py-2 text-sm w-full mt-1">
                <?php endif; ?>
            </label>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Marca
                <select name="marca_id" class="rounded-lg border px-3 py-2 text-sm w-full mt-1" style="min-width:220px">
                    <?php foreach ($marcas as $m): ?>
                        <option value="<?= (int) $m['id'] ?>"><?= s((string) ($m['cliente_nombre'] ?? '')) ?> · <?= s($m['nombre']) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <button type="submit" class="rounded-lg px-4 py-2 text-sm text-white" style="background:<?= s($grP) ?>">Asignar</button>
        </form>

        <?php if (!$porUsuario): ?>
            <p class="text-sm" style="color:#64748b">No hay asignaciones: todos los usuarios ven todas las marcas.</p>
        <?php else: foreach ($porUsuario as $uid => $lista):
            $nombreU = 'Usuario #' . $uid;
            foreach ($usuarios as $u) { if ((int) $u['id'] === $uid) { $nombreU = (string) $u['name']; } } ?>
            <div class="rounded-xl border p-3 mb-2" style="border-color:#e2e8f0">
                <div class="text-sm font-medium mb-2" style="color:#1e293b"><?= s($nombreU) ?></div>
                <div style="display:flex;flex-wrap:wrap;gap:6px">
                    <?php foreach ($lista as $a): ?>
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs" style="background:#f1f5f9;color:#334155">
                            <?= s((string) $a['marca_nombre']) ?>
                            <button type="button" style="color:#94a3b8"
                                    data-gr-action="router.php?view=rrss_ajustes&action=asignacion_delete"
                                    data-gr-params='{"id":<?= (int) $a['id'] ?>}'
                                    data-gr-confirm="¿Quitar el acceso de <?= s($nombreU) ?> a <?= s((string) $a['marca_nombre']) ?>?">×</button>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>
<?php endif; ?>
<script data-fragment-script="gr-guide-steps-ajustes">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.ajustes = [
  { sel: null, title: 'Ajustes', text: 'Configuración global del módulo: formatos por red, preferencias generales y control de accesos por marca.' },
  { sel: 'a[href*="tab=formatos"]', title: 'Pestaña Formatos por red', text: 'Límites que usa el composer al validar cada publicación (longitud de texto, hashtags recomendados/máximos, elementos de carrusel, si exige imagen o vídeo). «Restaurar» vuelve a los valores de fábrica de esa plataforma.' },
  { sel: 'a[href*="tab=preferencias"]', title: 'Pestaña Preferencias', text: 'Exigir aprobación del cliente antes de publicar, idioma por defecto de las marcas nuevas, frecuencia por defecto del radar y hora sugerida al programar contenido. Debajo, el estado de la conexión con SocialAPI.AI (sin claves de API almacenadas aquí).' },
  { sel: 'a[href*="tab=accesos"]', title: 'Pestaña Accesos por marca', text: 'Restringe qué marcas ve cada usuario del equipo. Importante: si un usuario no tiene ninguna asignación, ve TODAS las marcas (perfil de agencia) — asigna al menos una para limitar su acceso.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php
gr_shell_close();
