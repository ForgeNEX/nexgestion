<?php
// views/automatizacion.php — vista rrss_automatizacion: webhooks salientes,
// registro de eventos, reglas internas no-code y documentación de integración.

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/includes/formats.php';

/** @var PDO $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
$grMarca = gr_shell_open($pdo, ['active' => 'rrss_automatizacion']);
if ($grMarca === false) { return; }
$grMid = $grMarca ? (int) $grMarca['id'] : 0;
$grP = $grMarca['color_primario'] ?? '#4f46e5';
$grTab = (string) ($_GET['tab'] ?? 'webhooks');
if (!in_array($grTab, ['webhooks', 'eventos', 'reglas', 'integracion'], true)) { $grTab = 'webhooks'; }

// Catálogo de eventos suscribibles
$grEventos = [
    'post.publicado'    => 'Publicación publicada',
    'post.parcial'      => 'Publicación parcial',
    'post.fallido'      => 'Publicación fallida',
    'post.programado'   => 'Publicación programada',
    'inbox.comentario'  => 'Nuevo comentario',
    'inbox.dm'          => 'Nuevo mensaje directo',
    'inbox.resena'      => 'Nueva reseña',
    'inbox.mencion'     => 'Nueva mención',
    'cuenta.conectada'  => 'Cuenta conectada',
    'cuenta.expirada'   => 'Cuenta expirada',
    'invitacion.usada'  => 'Invitación utilizada',
    'radar.tendencia'   => 'Tendencia viral detectada',
];
$grDisparadores = [
    'comentario_negativo' => 'Comentario negativo',
    'resena_negativa'     => 'Reseña negativa',
    'dm_intencion_compra' => 'DM con intención de compra',
    'post_fallido'        => 'Publicación fallida',
    'tendencia_viral'     => 'Tendencia viral',
];
$grAcciones = [
    'crear_ticket'      => 'Crear ticket en el CRM',
    'crear_lead'        => 'Crear lead / prospecto',
    'notificar'         => 'Enviar notificación interna',
    'generar_borrador'  => 'Generar borrador con IA',
    'reintentar'        => 'Reintentar publicación',
];

$grTabs = ['webhooks' => ['webhook', 'Webhooks'], 'eventos' => ['activity', 'Eventos'],
           'reglas' => ['git-branch', 'Reglas internas'], 'integracion' => ['plug', 'Integración externa']];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Automatización';
    $moduleHeroDescription = 'Gestión operativa de Redes · Automatización.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="flex flex-wrap items-center gap-2 mb-4">
    <?php foreach ($grTabs as $k => [$ico, $lbl]): $act = $k === $grTab; ?>
        <a href="router.php?view=rrss_automatizacion&tab=<?= s($k) ?>"
           class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm border"
           style="<?= $act ? 'background:' . s($grP) . ';color:#fff;border-color:' . s($grP) : 'background:#fff;color:#334155;border-color:#e2e8f0' ?>" hx-get="router.php?view=rrss_automatizacion&tab=<?= s($k) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
            <i data-lucide="<?= s($ico) ?>" style="width:15px;height:15px"></i><?= s($lbl) ?></a>
    <?php endforeach; ?>
    <div class="ml-auto"><?= gr_guide_button('automatizacion') ?></div>
</div>

<?php if ($grTab === 'webhooks'):
    $wq = $pdo->prepare('SELECT w.*, m.nombre AS marca_nombre FROM gr_webhooks w
                         LEFT JOIN gr_marcas m ON m.id = w.marca_id
                         WHERE w.marca_id IS NULL OR w.marca_id = ? ORDER BY w.id DESC');
    $wq->execute([$grMid]);
    $webhooks = $wq->fetchAll(PDO::FETCH_ASSOC); ?>

    <div class="rounded-2xl border bg-white p-4 mb-4">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h3 class="font-semibold text-sm" style="color:#1e293b">Webhooks salientes</h3>
                <p class="text-xs" style="color:#64748b">Reenvía los eventos del ecosistema a n8n, Make, Zapier o tu propio endpoint.</p>
            </div>
            <button type="button" class="gr-wh-new inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs text-white" style="background:<?= s($grP) ?>">
                <i data-lucide="plus" style="width:13px;height:13px"></i>Nuevo webhook</button>
        </div>

        <form id="gr-wh-form" class="gr-ajax-form" method="post" style="display:none;background:#f8fafc;border-radius:12px;padding:14px;margin-bottom:14px"
              action="router.php?view=rrss_automatizacion&action=wh_save" hx-boost="false">
            <input type="hidden" name="id" id="gr-wh-id" value="">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:10px">
                <input name="nombre" id="gr-wh-nombre" required placeholder="Nombre (ej. n8n · flujo leads)" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
                <input name="url" id="gr-wh-url" required type="url" placeholder="https://…" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
                <input name="secreto" id="gr-wh-secreto" placeholder="Secreto para la firma (opcional)" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
                <select name="ambito" id="gr-wh-ambito" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>">
                    <option value="agencia">Toda la agencia</option>
                    <?php if ($grMid): ?><option value="marca">Solo <?= s($grMarca['nombre']) ?></option><?php endif; ?>
                </select>
            </div>
            <p class="text-xs mb-2" style="color:#64748b">Eventos a los que se suscribe (ninguno marcado = todos):</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:6px;margin-bottom:10px">
                <?php foreach ($grEventos as $ev => $lbl): ?>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2" style="color:#334155">
                        <input type="checkbox" name="eventos[]" value="<?= s($ev) ?>" class="gr-wh-ev" style="accent-color:<?= s($grP) ?>">
                        <?= s($lbl) ?></label>
                <?php endforeach; ?>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="rounded-lg px-3 py-1.5 text-xs text-white" style="background:<?= s($grP) ?>">Guardar webhook</button>
                <button type="button" class="gr-wh-cancel rounded-lg border px-3 py-1.5 text-xs" style="color:#64748b">Cancelar</button>
            </div>
        </form>

        <?php if (!$webhooks): ?>
            <p class="text-sm" style="color:#64748b">Todavía no hay webhooks configurados.</p>
        <?php endif; ?>
        <?php foreach ($webhooks as $w):
            $evs = gr_json_dec($w['eventos_json']); ?>
            <div class="rounded-xl border p-3 mb-2" style="border-color:#e2e8f0">
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px">
                    <span style="width:9px;height:9px;border-radius:9999px;background:<?= (int) $w['activo'] === 1 ? '#22c55e' : '#cbd5e1' ?>"></span>
                    <div style="flex:1;min-width:200px">
                        <div class="text-sm font-medium" style="color:#1e293b"><?= s($w['nombre']) ?>
                            <span class="text-xs rounded-full px-2 py-0.5 ml-1" style="background:#f1f5f9;color:#475569">
                                <?= $w['marca_id'] ? s((string) $w['marca_nombre']) : 'Agencia' ?></span>
                        </div>
                        <div class="text-xs" style="color:#94a3b8;word-break:break-all"><?= s($w['url']) ?></div>
                    </div>
                    <div class="text-xs" style="color:#64748b">
                        <?php if ($w['last_fired_at']): ?>
                            Último envío: <?= s(gr_fmt_fecha($w['last_fired_at'])) ?>
                            <span style="color:<?= (int) $w['last_status'] >= 200 && (int) $w['last_status'] < 300 ? '#16a34a' : '#dc2626' ?>">
                                (HTTP <?= (int) $w['last_status'] ?>)</span>
                        <?php else: ?>Sin envíos aún<?php endif; ?>
                    </div>
                    <div style="display:flex;gap:6px">
                        <button type="button" class="text-xs rounded-lg border px-2.5 py-1" style="color:#334155"
                                data-gr-action="router.php?view=rrss_automatizacion&action=wh_test"
                                data-gr-params='{"id":<?= (int) $w['id'] ?>}'>Probar</button>
                        <button type="button" class="text-xs rounded-lg border px-2.5 py-1" style="color:#334155"
                                data-gr-action="router.php?view=rrss_automatizacion&action=wh_toggle"
                                data-gr-params='{"id":<?= (int) $w['id'] ?>}'><?= (int) $w['activo'] === 1 ? 'Desactivar' : 'Activar' ?></button>
                        <button type="button" class="gr-wh-edit text-xs rounded-lg border px-2.5 py-1" style="color:<?= s($grP) ?>"
                                data-w='<?= s(gr_json_enc(['id' => (int) $w['id'], 'nombre' => $w['nombre'], 'url' => $w['url'],
                                    'secreto' => $w['secreto'], 'eventos' => $evs, 'ambito' => $w['marca_id'] ? 'marca' : 'agencia'])) ?>'>Editar</button>
                        <button type="button" class="text-xs rounded-lg border px-2.5 py-1" style="color:#dc2626"
                                data-gr-action="router.php?view=rrss_automatizacion&action=wh_delete"
                                data-gr-params='{"id":<?= (int) $w['id'] ?>}'
                                data-gr-confirm="¿Eliminar este webhook y su historial de entregas?">Eliminar</button>
                    </div>
                </div>
                <div style="margin-top:6px;display:flex;flex-wrap:wrap;gap:4px">
                    <?php if (!$evs): ?>
                        <span class="text-xs rounded-full px-2 py-0.5" style="background:#eef2ff;color:#4338ca">Todos los eventos</span>
                    <?php else: foreach ($evs as $ev): ?>
                        <span class="text-xs rounded-full px-2 py-0.5" style="background:#f1f5f9;color:#475569"><?= s($grEventos[$ev] ?? $ev) ?></span>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php
    $ids = array_map(static fn($w) => (int) $w['id'], $webhooks);
    $logs = [];
    if ($ids) {
        $in = implode(',', $ids);
        $logs = $pdo->query("SELECT l.*, w.nombre FROM gr_webhook_log l JOIN gr_webhooks w ON w.id = l.webhook_id
                             WHERE l.webhook_id IN ($in) ORDER BY l.id DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
    } ?>
    <div class="rounded-2xl border bg-white p-4">
        <h3 class="font-semibold text-sm mb-3" style="color:#1e293b">Registro de entregas</h3>
        <?php if (!$logs): ?>
            <p class="text-sm" style="color:#64748b">Sin entregas registradas todavía. Usa «Probar» para lanzar una de prueba.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table class="w-full text-sm" style="border-collapse:collapse">
            <thead><tr style="background:#f8fafc;color:#475569">
                <th style="text-align:left;padding:8px">Webhook</th><th style="text-align:left;padding:8px">Evento</th>
                <th style="text-align:right;padding:8px">HTTP</th><th style="text-align:right;padding:8px">Intentos</th>
                <th style="text-align:left;padding:8px">Fecha</th>
            </tr></thead><tbody>
            <?php foreach ($logs as $l): ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:8px;color:#1e293b"><?= s($l['nombre']) ?></td>
                    <td style="padding:8px;color:#64748b"><?= s($grEventos[$l['evento']] ?? $l['evento']) ?></td>
                    <td style="padding:8px;text-align:right;font-weight:600;color:<?= (int) $l['ok'] === 1 ? '#16a34a' : '#dc2626' ?>"><?= (int) $l['http_status'] ?: '—' ?></td>
                    <td style="padding:8px;text-align:right"><?= (int) $l['intentos'] ?></td>
                    <td style="padding:8px;color:#94a3b8"><?= s(gr_fmt_fecha($l['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </div>

<?php elseif ($grTab === 'eventos'):
    $fTipo = (string) ($_GET['tipo'] ?? '');
    $sql = 'SELECT e.*, m.nombre AS marca_nombre FROM gr_eventos e LEFT JOIN gr_marcas m ON m.id = e.marca_id WHERE 1=1';
    $args = [];
    if ($grMid) { $sql .= ' AND (e.marca_id = ? OR e.marca_id IS NULL)'; $args[] = $grMid; }
    if ($fTipo !== '') { $sql .= ' AND e.tipo = ?'; $args[] = $fTipo; }
    $sql .= ' ORDER BY e.id DESC LIMIT 120';
    $eq = $pdo->prepare($sql);
    $eq->execute($args);
    $eventos = $eq->fetchAll(PDO::FETCH_ASSOC);
    $tiposUsados = $pdo->query('SELECT DISTINCT tipo FROM gr_eventos ORDER BY tipo')->fetchAll(PDO::FETCH_COLUMN); ?>

    <div class="rounded-2xl border bg-white p-4">
        <div class="flex flex-wrap items-center gap-2 mb-3">
            <h3 class="font-semibold text-sm" style="color:#1e293b">Registro unificado de eventos</h3>
            <form method="get" style="margin-left:auto;display:flex;gap:8px" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
                <input type="hidden" name="view" value="rrss_automatizacion"><input type="hidden" name="tab" value="eventos">
                <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
                    <option value="">Todos los tipos</option>
                    <?php foreach ($tiposUsados as $t): ?>
                        <option value="<?= s((string) $t) ?>"<?= $fTipo === $t ? ' selected' : '' ?>><?= s($grEventos[$t] ?? (string) $t) ?></option>
                    <?php endforeach; ?>
                </select>
                <a href="router.php?view=rrss_automatizacion&action=eventos_export&tipo=<?= s(rawurlencode($fTipo)) ?>&formato=csv"
                   hx-boost="false" target="_blank" class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-sm" style="color:#334155">
                    <i data-lucide="download" style="width:14px;height:14px"></i>CSV</a>
                <a href="router.php?view=rrss_automatizacion&action=eventos_export&tipo=<?= s(rawurlencode($fTipo)) ?>&formato=xlsx"
                   hx-boost="false" target="_blank" class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-sm" style="color:#334155">
                    <i data-lucide="file-spreadsheet" style="width:14px;height:14px"></i>Excel</a>
            </form>
        </div>
        <?php if (!$eventos): ?>
            <p class="text-sm" style="color:#64748b">Sin eventos registrados.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table class="w-full text-sm" style="border-collapse:collapse">
            <thead><tr style="background:#f8fafc;color:#475569">
                <th style="text-align:left;padding:8px">Evento</th><th style="text-align:left;padding:8px">Marca</th>
                <th style="text-align:left;padding:8px">Detalle</th><th style="text-align:left;padding:8px">Fecha</th>
            </tr></thead><tbody>
            <?php foreach ($eventos as $e): ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:8px"><span class="text-xs rounded-full px-2 py-0.5" style="background:#eef2ff;color:#4338ca"><?= s($grEventos[$e['tipo']] ?? $e['tipo']) ?></span></td>
                    <td style="padding:8px;color:#64748b"><?= s((string) ($e['marca_nombre'] ?? '—')) ?></td>
                    <td style="padding:8px;color:#1e293b"><?= s(mb_substr((string) $e['detalle'], 0, 90)) ?></td>
                    <td style="padding:8px;color:#94a3b8"><?= s(gr_time_ago($e['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </div>

<?php elseif ($grTab === 'reglas'):
    if (!$grMid): ?>
        <div class="rounded-2xl border bg-white p-8 text-center">
            <i data-lucide="git-branch" style="width:34px;height:34px;margin:0 auto;color:#94a3b8"></i>
            <h3 class="mt-3 font-semibold" style="color:#1e293b">Selecciona una marca</h3>
            <p class="text-sm mt-1" style="color:#64748b">Las reglas internas se definen por marca para garantizar el aislamiento.</p>
        </div>
    <?php else:
        $rq = $pdo->prepare('SELECT * FROM gr_reglas WHERE marca_id = ? ORDER BY id DESC');
        $rq->execute([$grMid]);
        $reglas = $rq->fetchAll(PDO::FETCH_ASSOC); ?>
        <div class="rounded-2xl border bg-white p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h3 class="font-semibold text-sm" style="color:#1e293b">Reglas de <?= s($grMarca['nombre']) ?></h3>
                    <p class="text-xs" style="color:#64748b">Si ocurre X en esta marca, haz Y automáticamente.</p>
                </div>
                <button type="button" class="gr-rg-new inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs text-white" style="background:<?= s($grP) ?>">
                    <i data-lucide="plus" style="width:13px;height:13px"></i>Nueva regla</button>
            </div>

            <form id="gr-rg-form" class="gr-ajax-form" method="post" style="display:none;background:#f8fafc;border-radius:12px;padding:14px;margin-bottom:14px"
                  action="router.php?view=rrss_automatizacion&action=regla_save" hx-boost="false">
                <input type="hidden" name="id" id="gr-rg-id" value="">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:10px">
                    <input name="nombre" id="gr-rg-nombre" required placeholder="Nombre de la regla" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
                    <select name="disparador" id="gr-rg-disp" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>">
                        <?php foreach ($grDisparadores as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v) ?></option><?php endforeach; ?>
                    </select>
                    <select name="accion" id="gr-rg-acc" class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>">
                        <?php foreach ($grAcciones as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v) ?></option><?php endforeach; ?>
                    </select>
                    <input name="keywords" id="gr-rg-kw" placeholder="Palabras clave (separadas por coma)" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?>">
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="rounded-lg px-3 py-1.5 text-xs text-white" style="background:<?= s($grP) ?>">Guardar regla</button>
                    <button type="button" class="gr-rg-cancel rounded-lg border px-3 py-1.5 text-xs" style="color:#64748b">Cancelar</button>
                </div>
            </form>

            <?php if (!$reglas): ?>
                <p class="text-sm" style="color:#64748b">Esta marca aún no tiene reglas automáticas.</p>
            <?php endif; ?>
            <?php foreach ($reglas as $r):
                $cond = gr_json_dec($r['condiciones_json']); ?>
                <div class="rounded-xl border p-3 mb-2" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;border-color:#e2e8f0">
                    <span style="width:9px;height:9px;border-radius:9999px;background:<?= (int) $r['activa'] === 1 ? '#22c55e' : '#cbd5e1' ?>"></span>
                    <div style="flex:1;min-width:220px">
                        <div class="text-sm font-medium" style="color:#1e293b"><?= s($r['nombre']) ?></div>
                        <div class="text-xs" style="color:#64748b">
                            Si <strong><?= s($grDisparadores[$r['disparador']] ?? $r['disparador']) ?></strong>
                            → <strong><?= s($grAcciones[$r['accion']] ?? $r['accion']) ?></strong>
                            <?php if (!empty($cond['keywords'])): ?> · palabras: <?= s(implode(', ', (array) $cond['keywords'])) ?><?php endif; ?>
                        </div>
                    </div>
                    <div class="text-xs" style="color:#94a3b8"><?= $r['last_run_at'] ? 'Última: ' . s(gr_time_ago($r['last_run_at'])) : 'Nunca ejecutada' ?></div>
                    <div style="display:flex;gap:6px">
                        <button type="button" class="text-xs rounded-lg border px-2.5 py-1" style="color:#334155"
                                data-gr-action="router.php?view=rrss_automatizacion&action=regla_toggle"
                                data-gr-params='{"id":<?= (int) $r['id'] ?>}'><?= (int) $r['activa'] === 1 ? 'Desactivar' : 'Activar' ?></button>
                        <button type="button" class="gr-rg-edit text-xs rounded-lg border px-2.5 py-1" style="color:<?= s($grP) ?>"
                                data-r='<?= s(gr_json_enc(['id' => (int) $r['id'], 'nombre' => $r['nombre'], 'disparador' => $r['disparador'],
                                    'accion' => $r['accion'], 'keywords' => implode(', ', (array) ($cond['keywords'] ?? []))])) ?>'>Editar</button>
                        <button type="button" class="text-xs rounded-lg border px-2.5 py-1" style="color:#dc2626"
                                data-gr-action="router.php?view=rrss_automatizacion&action=regla_delete"
                                data-gr-params='{"id":<?= (int) $r['id'] ?>}'
                                data-gr-confirm="¿Eliminar esta regla?">Eliminar</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

<?php endif; else: /* integracion */
    $urlWebhook = app_public_url('gestor-rrss/webhook');
    $base = (string) ($_SERVER['HTTP_HOST'] ?? 'tu-crm');
    ?>
    <div class="rounded-2xl border bg-white p-5 mb-4">
        <h3 class="font-semibold mb-2" style="color:#1e293b">Conecta el ecosistema con n8n, Make o Zapier</h3>
        <p class="text-sm mb-4" style="color:#64748b">
            Todo lo que puedes hacer desde esta interfaz puede automatizarse, siempre respetando el aislamiento por cliente y marca:
            cada evento y cada acción llevan su <code>marca_id</code> y nunca cruzan datos entre clientes.
        </p>

        <h4 class="font-semibold text-sm mt-4 mb-2" style="color:#334155">1 · Recibir eventos (salida)</h4>
        <p class="text-sm" style="color:#64748b">Crea un webhook en la pestaña «Webhooks» apuntando a la URL que te dé tu herramienta.
            Recibirás un POST JSON con esta forma:</p>
        <pre style="background:#0f172a;color:#e2e8f0;border-radius:10px;padding:12px;font-size:12px;overflow-x:auto">{
  "evento": "inbox.resena",
  "marca_id": <?= (int) ($grMid ?: 1) ?>,
  "detalle": "Nueva interacción: resena",
  "payload": { "texto": "…", "sentimiento": "negativo", "rating": 1 }
}</pre>
        <p class="text-xs mt-1" style="color:#94a3b8">Si defines un secreto, cada envío incluye la cabecera
            <code>X-GR-Signature</code> con el HMAC-SHA256 del cuerpo.</p>

        <h4 class="font-semibold text-sm mt-4 mb-2" style="color:#334155">2 · Enviar eventos al módulo (entrada)</h4>
        <p class="text-sm" style="color:#64748b">Endpoint público para que SocialAPI.AI o tus flujos notifiquen al módulo:</p>
        <div class="flex items-center gap-2 mt-1">
            <code style="background:#f1f5f9;border-radius:8px;padding:8px 10px;font-size:12px;flex:1;word-break:break-all"><?= s($base . '/' . $urlWebhook) ?></code>
            <button type="button" class="rounded-lg border px-3 py-2 text-xs" style="color:#334155"
                    onclick="grCopy('<?= s($base . '/' . $urlWebhook) ?>')">Copiar</button>
        </div>

        <h4 class="font-semibold text-sm mt-4 mb-2" style="color:#334155">3 · Disparadores y acciones disponibles</h4>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
            <div>
                <p class="text-xs font-semibold mb-1" style="color:#64748b">DISPARADORES</p>
                <?php foreach ($grEventos as $k => $v): ?>
                    <div class="text-sm" style="color:#334155;padding:3px 0"><code style="color:#4338ca"><?= s($k) ?></code> — <?= s($v) ?></div>
                <?php endforeach; ?>
            </div>
            <div>
                <p class="text-xs font-semibold mb-1" style="color:#64748b">ACCIONES</p>
                <?php foreach ($grAcciones as $k => $v): ?>
                    <div class="text-sm" style="color:#334155;padding:3px 0"><code style="color:#0d9488"><?= s($k) ?></code> — <?= s($v) ?></div>
                <?php endforeach; ?>
            </div>
        </div>

        <h4 class="font-semibold text-sm mt-4 mb-2" style="color:#334155">Ejemplos de flujo listos para montar</h4>
        <ul class="text-sm" style="color:#64748b;padding-left:18px">
            <li style="padding:2px 0">DM con intención de compra → crear lead en el CRM y avisar al comercial.</li>
            <li style="padding:2px 0">Reseña negativa → abrir ticket de incidencia y notificar al responsable del cliente.</li>
            <li style="padding:2px 0">Tendencia viral relevante → generar borrador con IA y programarlo para revisión.</li>
            <li style="padding:2px 0">Publicación fallida → reintentar y, si vuelve a fallar, avisar por Slack/email.</li>
            <li style="padding:2px 0">Cuenta expirada → enviar al cliente el enlace de reconexión automáticamente.</li>
        </ul>
    </div>
<?php endif; ?>

<script data-fragment-script>
(function () {
    if (window.__grAutoInit) { if (window.grIcons) grIcons(); return; }
    window.__grAutoInit = true;

    document.addEventListener('click', function (ev) {
        var f = document.getElementById('gr-wh-form');
        if (f) {
            if (ev.target.closest('.gr-wh-new')) {
                f.style.display = 'block'; f.reset(); document.getElementById('gr-wh-id').value = '';
                return;
            }
            if (ev.target.closest('.gr-wh-cancel')) { f.style.display = 'none'; return; }
            var e = ev.target.closest('.gr-wh-edit');
            if (e) {
                var w = {};
                try { w = JSON.parse(e.dataset.w || '{}'); } catch (x) {}
                f.style.display = 'block';
                document.getElementById('gr-wh-id').value = w.id || '';
                document.getElementById('gr-wh-nombre').value = w.nombre || '';
                document.getElementById('gr-wh-url').value = w.url || '';
                document.getElementById('gr-wh-secreto').value = w.secreto || '';
                document.getElementById('gr-wh-ambito').value = w.ambito || 'agencia';
                var sel = (w.eventos || []);
                Array.prototype.forEach.call(document.querySelectorAll('.gr-wh-ev'), function (cb) {
                    cb.checked = sel.indexOf(cb.value) !== -1;
                });
                return;
            }
        }
        var g = document.getElementById('gr-rg-form');
        if (g) {
            if (ev.target.closest('.gr-rg-new')) {
                g.style.display = 'block'; g.reset(); document.getElementById('gr-rg-id').value = '';
                return;
            }
            if (ev.target.closest('.gr-rg-cancel')) { g.style.display = 'none'; return; }
            var r2 = ev.target.closest('.gr-rg-edit');
            if (r2) {
                var r = {};
                try { r = JSON.parse(r2.dataset.r || '{}'); } catch (x) {}
                g.style.display = 'block';
                document.getElementById('gr-rg-id').value = r.id || '';
                document.getElementById('gr-rg-nombre').value = r.nombre || '';
                document.getElementById('gr-rg-disp').value = r.disparador || 'comentario_negativo';
                document.getElementById('gr-rg-acc').value = r.accion || 'notificar';
                document.getElementById('gr-rg-kw').value = r.keywords || '';
            }
        }
    });
})();
</script>
<script data-fragment-script="gr-guide-steps-automatizacion">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.automatizacion = [
  { sel: null, title: 'Automatización', text: 'Conecta el ecosistema RRSS con herramientas externas (n8n, Make, Zapier o tu propio backend) y define reglas internas, todo respetando el aislamiento por cliente y marca.' },
  { sel: 'a[href*="tab=webhooks"]', title: 'Pestaña Webhooks', text: 'Reenvía eventos (publicación publicada/fallida, nuevo comentario/DM/reseña, cuenta expirada…) a una URL externa. «Probar» lanza un envío de prueba y el registro de entregas de abajo muestra el resultado de cada disparo.' },
  { sel: 'a[href*="tab=eventos"]', title: 'Pestaña Eventos', text: 'Registro unificado de todo lo que ha ido ocurriendo en el módulo, filtrable por tipo y exportable a CSV/Excel — útil para auditar o depurar una automatización.' },
  { sel: 'a[href*="tab=reglas"]', title: 'Pestaña Reglas internas', text: 'Automatizaciones «si pasa X en esta marca, haz Y» sin salir del CRM: por ejemplo, un comentario negativo que crea automáticamente un ticket.' },
  { sel: 'a[href*="tab=integracion"]', title: 'Pestaña Integración externa', text: 'Documentación técnica: formato del payload que reciben tus webhooks, endpoint de entrada para que SocialAPI.AI notifique al módulo, y ejemplos de flujos listos para montar.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php
gr_shell_close();
