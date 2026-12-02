<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Edición: cargar datos_json si se pasa ?id=X
$sim_id  = (int) ($_GET['id'] ?? 0);
$sim_init = ['id' => null, 'titulo' => '', 'notaria_id' => '', 'inmueble_id' => '', 'datos' => null, 'estado' => 'borrador'];

if ($sim_id > 0) {
    try {
        $stmt = $pdo->prepare('SELECT id, titulo, notaria_id, inmueble_id, datos_json, estado FROM broker_simulaciones WHERE id=?');
        $stmt->execute([$sim_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $sim_init['id']         = (int)$row['id'];
            $sim_init['titulo']     = (string)($row['titulo'] ?? '');
            $sim_init['notaria_id'] = (string)($row['notaria_id'] ?? '');
            $sim_init['inmueble_id']= (string)($row['inmueble_id'] ?? '');
            $sim_init['estado']     = (string)($row['estado'] ?? 'borrador');
            if ($row['datos_json']) {
                $sim_init['datos'] = json_decode($row['datos_json'], true);
            }
        }
    } catch (Throwable $e) {}
}

// Listas para selectores
$notarias   = [];
$inmuebles  = [];
$gastos_pred = [];
try {
    $notarias  = $pdo->query('SELECT id, nombre FROM broker_notarias ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
    $inmuebles = $pdo->query("SELECT id, referencia, direccion FROM broker_inmuebles WHERE estado != 'vendido' ORDER BY referencia")->fetchAll(PDO::FETCH_ASSOC);
    try {
        $gastos_pred = $pdo->query('SELECT id, nombre, tipo, valor, base, descripcion FROM broker_gastos_predefinidos WHERE activo=1 ORDER BY orden, nombre')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($gastos_pred as &$gp) {
            $base = (string)($gp['base'] ?? 'escrituracion');
            if ($base === 'precio_escrituracion') $base = 'escrituracion';
            if ($base === 'hipoteca_solicitada')  $base = 'hipoteca';
            if ($base === 'precio_compraventa')   $base = 'compraventa';
            if (!in_array($base, ['escrituracion', 'hipoteca', 'compraventa'], true)) $base = 'escrituracion';
            $gp['base'] = $base;
        }
        unset($gp);
    } catch (Throwable $e) {
        $gastos_pred = $pdo->query('SELECT id, nombre, tipo, valor, descripcion FROM broker_gastos_predefinidos WHERE activo=1 ORDER BY orden, nombre')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($gastos_pred as &$gp) {
            $gp['base'] = 'escrituracion';
        }
        unset($gp);
    }
} catch (Throwable $e) {}

$init_json = json_encode($sim_init, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$gastos_pred_json = json_encode($gastos_pred, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

function fmtEur(float $v): string { return number_format($v, 0, ',', '.') . ' €'; }
?>

<script type="application/json" id="broker-sim-init"><?php echo $init_json; ?></script>
<script type="application/json" id="broker-sim-gastos-pred"><?php echo $gastos_pred_json; ?></script>

<div id="broker-sim-root"
     x-ignore
     x-data="simEngine()"
     x-init="boot()"
     @calcular.window="calcular()"
     class="p-4 md:p-6">

    <!-- Breadcrumb + título -->
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <button hx-get="router.php?view=broker_simulador" hx-target="#main-content"
                        class="label-mono text-[9px] text-tertiary hover:text-primary">← Simulaciones</button>
            </div>
            <h1 class="font-display text-xl font-bold text-primary tracking-tight"
                x-text="savedId ? (titulo || 'Simulación guardada') : 'Nueva Simulación'"></h1>
        </div>
        <div class="flex items-center gap-2">
            <span x-show="saveMsg" x-text="saveMsg"
                  :class="saveMsg.startsWith('✓') ? 'text-emerald-700' : 'text-red-600'"
                  class="label-mono text-[9px]"></span>
            <button @click="guardar()" :disabled="saving"
                    class="label-mono text-[9px] text-white bg-primary hover:bg-primary/90 disabled:opacity-50 px-4 py-2 rounded">
                <span x-show="!saving">Guardar</span>
                <span x-show="saving">Guardando…</span>
            </button>
            <button x-show="savedId" @click="convertirExpediente()"
                    class="label-mono text-[9px] text-primary border border-primary/30 bg-primary/5 hover:bg-primary/10 px-4 py-2 rounded">
                + Expediente
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">

        <!-- ══════════════════════════════════
             COLUMNA IZQUIERDA — INPUTS
             ══════════════════════════════════ -->
        <div class="space-y-4">

            <!-- TÍTULO -->
            <div>
                <input type="text" x-model="titulo" placeholder="Nombre de la simulación (opcional)"
                       class="w-full bg-surface border border-secondary/20 rounded-lg px-4 py-2.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
            </div>

            <!-- TITULARES -->
            <div class="bg-surface rounded-xl border border-secondary/10 p-4">
                <div class="flex items-center justify-between mb-3">
                    <p class="label-mono text-[10px] text-secondary font-bold uppercase tracking-wider">Titulares</p>
                    <button @click="addHolder()"
                            class="label-mono text-[9px] text-primary border border-primary/30 rounded px-2 py-1 hover:bg-primary/5">
                        + Titular
                    </button>
                </div>

                <div class="space-y-3">
                    <template x-for="(h, idx) in holders" :key="h.uid">
                        <div class="border border-secondary/10 rounded-lg p-3 bg-neutral/20">
                            <div class="flex items-center justify-between mb-2">
                                <p class="label-mono text-[9px] text-secondary" x-text="'Titular ' + (idx+1)"></p>
                                <button x-show="holders.length > 1" @click="removeHolder(h.uid)"
                                        class="label-mono text-[9px] text-red-500 hover:text-red-700">✕</button>
                            </div>
                            <!-- Buscador cliente -->
                            <div class="relative mb-2">
                                <div class="flex gap-1">
                                    <input type="text"
                                           :value="h.search_text"
                                           @input="onSearchInput(h, $event.target.value)"
                                           @blur="setTimeout(() => h.results = [], 250)"
                                           placeholder="Buscar cliente por nombre…"
                                           class="flex-1 bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                                    <button x-show="h.client_id" @click="clearClient(h)"
                                            class="label-mono text-[9px] text-tertiary border border-secondary/20 rounded px-2 hover:text-red-500">✕</button>
                                </div>
                                <!-- Resultados búsqueda -->
                                <div x-show="h.results.length > 0"
                                     class="absolute top-full left-0 right-0 z-50 bg-surface border border-secondary/20 rounded-b shadow-lg max-h-48 overflow-y-auto">
                                    <template x-for="c in h.results" :key="c.id">
                                        <div @mousedown.prevent="selectClient(h, c)"
                                             class="px-3 py-2 text-sm text-primary hover:bg-neutral/60 cursor-pointer border-b border-secondary/10 last:border-0"
                                             x-text="c.name"></div>
                                    </template>
                                </div>
                                <p x-show="h.searching" class="label-mono text-[9px] text-tertiary mt-1">Buscando…</p>
                            </div>
                            <!-- Datos financieros titular -->
                            <div class="grid grid-cols-3 gap-2">
                                <div>
                                    <label class="label-mono text-[9px] text-secondary block mb-1">Ingresos €/mes</label>
                                    <input type="number" x-model.number="h.ingresos" min="0" step="100"
                                           @input="calcular()"
                                           class="w-full bg-neutral border border-secondary/20 rounded px-2 py-1.5 text-sm text-primary focus:outline-hidden">
                                </div>
                                <div>
                                    <label class="label-mono text-[9px] text-secondary block mb-1">Deudas €/mes</label>
                                    <input type="number" x-model.number="h.deudas" min="0" step="50"
                                           @input="calcular()"
                                           class="w-full bg-neutral border border-secondary/20 rounded px-2 py-1.5 text-sm text-primary focus:outline-hidden">
                                </div>
                                <div>
                                    <label class="label-mono text-[9px] text-secondary block mb-1">Edad</label>
                                    <input type="number" x-model.number="h.edad" min="18" max="80"
                                           @input="calcular()"
                                           class="w-full bg-neutral border border-secondary/20 rounded px-2 py-1.5 text-sm text-primary focus:outline-hidden">
                                </div>
                            </div>
                            <p x-show="h.loaded && h.client_id"
                               class="label-mono text-[9px] text-emerald-700 mt-1.5">✓ Perfil financiero cargado del CRM</p>
                        </div>
                    </template>
                </div>

                <!-- Resumen titulares -->
                <div class="mt-3 pt-3 border-t border-secondary/10 grid grid-cols-2 gap-2">
                    <div class="text-center">
                        <p class="label-mono text-[9px] text-secondary">Ingresos totales</p>
                        <p class="text-sm font-bold text-emerald-600" x-text="'€' + fmt(totalIngresos)"></p>
                    </div>
                    <div class="text-center">
                        <p class="label-mono text-[9px] text-secondary">Deudas existentes</p>
                        <p class="text-sm font-bold text-red-500" x-text="'€' + fmt(totalDeudas)"></p>
                    </div>
                </div>
            </div>

            <!-- OPERACIÓN -->
            <div class="bg-surface rounded-xl border border-secondary/10 p-4 space-y-3">
                <p class="label-mono text-[10px] text-secondary font-bold uppercase tracking-wider mb-1">Operación</p>

                <!-- Precio compraventa + honorarios -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Precio compraventa €</label>
                        <input type="number" x-model.number="precio" min="0" step="1000"
                               @input="calcular()"
                               class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                    </div>
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Honorarios inmobiliaria €</label>
                        <input type="number" x-model.number="honorarios_inmo" min="0" step="100"
                               @input="calcular()"
                               class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                    </div>
                </div>

                <!-- Señal + arras -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Señal €</label>
                        <input type="number" x-model.number="senal" min="0" step="500"
                               @input="calcular()"
                               class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                    </div>
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Ampliación C.Arras €</label>
                        <input type="number" x-model.number="aportacion" min="0" step="1000"
                               @input="calcular()"
                               class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                    </div>
                </div>

                <!-- Precio escrituración -->
                <div class="rounded-lg border border-primary/20 bg-primary/5 p-3">
                    <div class="flex items-center justify-between mb-2">
                        <p class="label-mono text-[9px] text-primary font-bold">Precio escrituración</p>
                        <p class="label-mono text-[10px] font-bold text-primary" x-text="'= €' + fmt(r_escrituracion)"></p>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <select x-model="escrit_modo" @change="calcular()"
                                class="bg-neutral border border-secondary/20 rounded px-2 py-1.5 text-xs text-primary focus:outline-hidden">
                            <option value="porcentaje">Añadir %</option>
                            <option value="fijo">Añadir € fijo</option>
                            <option value="manual">Total manual</option>
                        </select>
                        <div class="flex items-center gap-1">
                            <input type="number" x-model.number="escrit_valor" step="0.5"
                                   @input="calcular()"
                                   class="flex-1 bg-neutral border border-secondary/20 rounded px-2 py-1.5 text-sm text-primary focus:outline-hidden">
                            <span class="label-mono text-[9px] text-secondary w-6"
                                  x-text="escrit_modo === 'porcentaje' ? '%' : (escrit_modo === 'fijo' ? '€' : '€T')"></span>
                        </div>
                    </div>
                    <p class="label-mono text-[8px] text-secondary mt-1">Precio inflado para cobertura bancaria</p>
                </div>

                <!-- Valor tasación -->
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">
                        Valor tasación €
                        <span class="ml-1 text-amber-600" x-text="r_tasacion_req > 0 ? '(req. 80% LTV: €' + fmt(r_tasacion_req) + ')' : ''"></span>
                    </label>
                    <input type="number" x-model.number="valor_garantia" min="0" step="1000"
                           @input="calcular()"
                           placeholder="0 = usar precio escrituración"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>

                <!-- Hipoteca solicitada -->
                <div class="rounded-lg border border-primary/20 bg-primary/5 p-3">
                    <div class="flex items-center justify-between mb-2">
                        <p class="label-mono text-[9px] text-primary font-bold">Hipoteca solicitada</p>
                        <p class="label-mono text-[10px] font-bold text-primary" x-text="'= €' + fmt(r_hipoteca)"></p>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <select x-model="hip_modo" @change="calcular()"
                                class="bg-neutral border border-secondary/20 rounded px-2 py-1.5 text-xs text-primary focus:outline-hidden">
                            <option value="porcentaje">% escrituración</option>
                            <option value="manual">Importe fijo €</option>
                            <option value="auto">Auto (resto)</option>
                        </select>
                        <div class="flex items-center gap-1">
                            <input type="number" x-model.number="hip_valor" step="0.5"
                                   @input="calcular()"
                                   class="flex-1 bg-neutral border border-secondary/20 rounded px-2 py-1.5 text-sm text-primary focus:outline-hidden">
                            <span class="label-mono text-[9px] text-secondary w-6"
                                  x-text="hip_modo === 'porcentaje' ? '%' : (hip_modo === 'manual' ? '€' : '~')"></span>
                        </div>
                    </div>
                </div>

                <!-- TIN + Plazo -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">TIN anual %</label>
                        <input type="number" x-model.number="tin" min="0" step="0.05"
                               @input="calcular()"
                               class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                    </div>
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Plazo (años)</label>
                        <input type="number" x-model.number="plazo_anios" min="1" max="40"
                               @input="calcular()"
                               class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                    </div>
                </div>
            </div>

            <!-- GASTOS -->
            <div class="bg-surface rounded-xl border border-secondary/10 p-4">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary font-bold uppercase tracking-wider">Gastos de la operación</p>
                    </div>
                    <p class="label-mono text-[10px] font-bold text-primary" x-text="'€' + fmt(r_total_gastos)"></p>
                </div>

                <div class="space-y-1.5 mb-3">
                    <template x-for="g in gastos" :key="g.id">
                        <div class="flex items-center gap-2">
                            <p class="flex-1 text-xs text-secondary truncate" x-text="g.nombre"></p>
                            <template x-if="g.tipo === 'porcentaje'">
                                <div class="flex items-center gap-1 shrink-0">
                                    <input type="number" :value="g.porcentaje" step="0.1" min="0"
                                           @input="g.porcentaje = parseFloat($event.target.value)||0; calcular()"
                                           class="w-16 bg-neutral border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden text-right">
                                    <span class="label-mono text-[8px] text-secondary">%</span>
                                    <span class="label-mono text-[8px] text-tertiary w-20 text-right"
                                          x-text="'= €' + fmt(g.valor)"></span>
                                </div>
                            </template>
                            <template x-if="g.tipo !== 'porcentaje'">
                                <div class="flex items-center gap-1 shrink-0">
                                    <input type="number" :value="g.valor" step="100" min="0"
                                           @input="g.valor = parseFloat($event.target.value)||0; calcular()"
                                           class="w-24 bg-neutral border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden text-right">
                                    <span class="label-mono text-[8px] text-secondary">€</span>
                                </div>
                            </template>
                            <button x-show="!g.key" @click="removeGasto(g.id)"
                                    class="label-mono text-[9px] text-tertiary hover:text-red-500 shrink-0">✕</button>
                            <div x-show="g.key" class="w-4 shrink-0"></div>
                        </div>
                    </template>
                </div>

                <div class="flex gap-2">
                    <?php if (!empty($gastos_pred)): ?>
                    <button @click="showGastosPred = true"
                            class="flex-1 label-mono text-[9px] text-primary border border-primary/30 bg-primary/5 hover:bg-primary/10 rounded px-3 py-1.5">
                        + Predefinido
                    </button>
                    <?php endif; ?>
                    <button @click="showGastoManual = true"
                            class="flex-1 label-mono text-[9px] text-secondary border border-secondary/20 hover:bg-neutral rounded px-3 py-1.5">
                        + Manual
                    </button>
                </div>

                <!-- Modal gastos predefinidos -->
                <?php if (!empty($gastos_pred)): ?>
                <div x-show="showGastosPred" x-transition.opacity
                     class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4">
                    <div @click.outside="showGastosPred = false"
                         class="bg-surface rounded-xl border border-secondary/10 w-full max-w-md p-5 shadow-xl max-h-[70vh] overflow-y-auto">
                        <h3 class="font-display font-bold text-primary mb-4">Gastos predefinidos</h3>
                        <div class="space-y-1.5">
                            <?php foreach ($gastos_pred as $gp): ?>
                            <button
                                    data-gp="<?php echo htmlspecialchars(json_encode([
                                        'id'     => $gp['id'],
                                        'nombre' => $gp['nombre'],
                                        'tipo'   => $gp['tipo'],
                                        'valor'  => $gp['valor'],
                                        'base'   => $gp['base'] ?? 'escrituracion',
                                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES); ?>"
                                    @click="addGastoPredefinido(JSON.parse($el.dataset.gp))"
                                    class="w-full flex items-center justify-between rounded border border-secondary/10 px-3 py-2 hover:bg-neutral/60 transition-colors">
                                <span class="text-sm text-primary text-left"><?php echo s($gp['nombre']); ?></span>
                                <span class="label-mono text-[9px] text-secondary ml-2">
                                    <?php echo $gp['tipo'] === 'porcentaje'
                                        ? number_format((float)$gp['valor'], 4) . '%'
                                        : '€' . number_format((float)$gp['valor'], 0, ',', '.'); ?>
                                </span>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <button @click="showGastosPred = false"
                                class="mt-4 w-full label-mono text-[9px] text-secondary border border-secondary/20 rounded py-2 hover:bg-neutral">
                            Cerrar
                        </button>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Modal gasto manual -->
                <div x-show="showGastoManual" x-transition.opacity @keydown.escape.window="showGastoManual = false"
                     class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4">
                    <div @click.outside="showGastoManual = false"
                         class="bg-surface rounded-xl border border-secondary/10 w-80 p-5 shadow-xl">
                        <h3 class="font-display font-bold text-primary mb-4">Gasto manual</h3>
                        <div class="space-y-3">
                            <div>
                                <label class="label-mono text-[9px] text-secondary block mb-1">Nombre</label>
                                <input type="text" x-model="gastoManualNombre" placeholder="Ej: Comunidad, Reforma…"
                                       class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden">
                            </div>
                            <div>
                                <label class="label-mono text-[9px] text-secondary block mb-1">Importe €</label>
                                <input type="number" x-model.number="gastoManualValor" min="0"
                                       class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden">
                            </div>
                        </div>
                        <div class="flex gap-2 mt-4">
                            <button @click="showGastoManual = false"
                                    class="flex-1 label-mono text-[9px] text-secondary border border-secondary/20 rounded py-2 hover:bg-neutral">Cancelar</button>
                            <button @click="if(String(gastoManualNombre || '').trim()) { addGastoManualDirect(gastoManualNombre, gastoManualValor); showGastoManual=false; gastoManualNombre=''; gastoManualValor=0; }"
                                    class="flex-1 label-mono text-[9px] text-white bg-primary hover:bg-primary/90 rounded py-2">Añadir</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- REFERENCIAS -->
            <div class="bg-surface rounded-xl border border-secondary/10 p-4 space-y-3">
                <p class="label-mono text-[10px] text-secondary font-bold uppercase tracking-wider mb-1">Referencias</p>
                <?php if (!empty($notarias)): ?>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Notaría</label>
                    <select x-model="notaria_id"
                            class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden">
                        <option value="">Sin notaría</option>
                        <?php foreach ($notarias as $n): ?>
                        <option value="<?php echo $n['id']; ?>"><?php echo s($n['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if (!empty($inmuebles)): ?>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Inmueble</label>
                    <select x-model="inmueble_id"
                            class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:outline-hidden">
                        <option value="">Sin inmueble</option>
                        <?php foreach ($inmuebles as $inm): ?>
                        <option value="<?php echo $inm['id']; ?>">
                            <?php echo s($inm['referencia'] ?: '#' . $inm['id']); ?>
                            <?php echo $inm['direccion'] ? ' — ' . s(substr($inm['direccion'], 0, 40)) : ''; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>

        </div><!-- fin columna izquierda -->

        <!-- ══════════════════════════════════
             COLUMNA DERECHA — RESULTADOS LIVE
             ══════════════════════════════════ -->
        <div class="space-y-4 lg:sticky lg:top-4">

            <!-- KPIs 5 en fila -->
            <div class="grid grid-cols-5 gap-2">

                <!-- CUOTA -->
                <div class="bg-surface rounded-lg border border-secondary/10 p-3 text-center col-span-2">
                    <p class="label-mono text-[8px] text-secondary mb-1">CUOTA/MES</p>
                    <p class="font-display text-lg font-bold text-primary"
                       x-text="'€' + fmt2(r_cuota)"></p>
                </div>

                <!-- LTV -->
                <div class="bg-surface rounded-lg p-3 text-center border-2 transition-colors"
                     :class="r_ltv > 80 ? 'border-red-500 bg-red-500/5' : (r_ltv > 70 ? 'border-amber-400 bg-amber-400/5' : 'border-emerald-500/30 bg-emerald-500/5')">
                    <p class="label-mono text-[8px] text-secondary mb-1">LTV</p>
                    <p class="font-display text-base font-bold"
                       :class="r_ltv > 80 ? 'text-red-600' : (r_ltv > 70 ? 'text-amber-600' : 'text-emerald-600')"
                       x-text="fmt1(r_ltv) + '%'"></p>
                </div>

                <!-- R.E./DTI -->
                <div class="bg-surface rounded-lg p-3 text-center border-2 transition-colors"
                     :class="r_dti >= 40 ? 'border-red-500 bg-red-500/5' : (r_dti > 35 ? 'border-amber-400 bg-amber-400/5' : 'border-emerald-500/30 bg-emerald-500/5')">
                    <p class="label-mono text-[8px] text-secondary mb-1">R.E.</p>
                    <p class="font-display text-base font-bold"
                       :class="r_dti >= 40 ? 'text-red-600' : (r_dti > 35 ? 'text-amber-600' : 'text-emerald-600')"
                       x-text="fmt1(r_dti) + '%'"></p>
                </div>

                <!-- FONDOS -->
                <div class="bg-surface rounded-lg p-3 text-center border-2 transition-colors"
                     :class="r_fondos < 0 ? 'border-red-500 bg-red-500/5' : (r_fondos < 2000 ? 'border-amber-400 bg-amber-400/5' : 'border-emerald-500/30 bg-emerald-500/5')">
                    <p class="label-mono text-[8px] text-secondary mb-1">FONDOS</p>
                    <p class="font-display text-sm font-bold"
                       :class="r_fondos < 0 ? 'text-red-600' : 'text-emerald-600'"
                       x-text="(r_fondos >= 0 ? '+' : '') + fmtK(r_fondos) + '€'"></p>
                </div>
            </div>

            <!-- Edad fin -->
            <div x-show="r_edad_fin > 0"
                 class="rounded-lg border px-4 py-2.5 flex items-center justify-between"
                 :class="r_edad_fin > 75 ? 'border-red-500/30 bg-red-500/10' : 'border-secondary/10 bg-surface'">
                <p class="label-mono text-[9px] text-secondary">Edad al vencimiento (titular mayor)</p>
                <p class="label-mono text-[10px] font-bold"
                   :class="r_edad_fin > 75 ? 'text-red-600' : 'text-primary'"
                   x-text="Math.round(r_edad_fin) + ' años'"></p>
            </div>

            <!-- ALERTAS -->
            <div class="space-y-1.5">
                <template x-if="r_edad_fin > 0 && r_edad_fin > 75">
                    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2 label-mono text-[9px] text-red-700">
                        ⚠ Edad al vencimiento (<span x-text="Math.round(r_edad_fin)"></span> años) supera el límite bancario de 75 años
                    </div>
                </template>
                <template x-if="r_ltv > 80">
                    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2 label-mono text-[9px] text-red-700">
                        ⚠ LTV (<span x-text="fmt1(r_ltv)"></span>%) supera el 80% — operación muy difícil de aprobar
                    </div>
                </template>
                <template x-if="r_ltv <= 80 && r_ltv > 70">
                    <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 label-mono text-[9px] text-amber-700">
                        ⚡ LTV (<span x-text="fmt1(r_ltv)"></span>%) elevado — considera aumentar la aportación
                    </div>
                </template>
                <template x-if="r_dti >= 40">
                    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2 label-mono text-[9px] text-red-700">
                        ⚠ Ratio endeudamiento (<span x-text="fmt1(r_dti)"></span>%) ≥ 40% — riesgo alto de denegación
                    </div>
                </template>
                <template x-if="r_dti < 40 && r_dti > 35">
                    <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 label-mono text-[9px] text-amber-700">
                        ⚡ Ratio endeudamiento (<span x-text="fmt1(r_dti)"></span>%) elevado — límite recomendado: ≤ 35%
                    </div>
                </template>
                <template x-if="r_fondos < 0">
                    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2 label-mono text-[9px] text-red-700">
                        ⚠ Faltan €<span x-text="fmt(Math.abs(r_fondos))"></span> para cubrir la operación
                    </div>
                </template>
            </div>

            <!-- DESGLOSE -->
            <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
                <p class="label-mono text-[9px] text-secondary font-bold uppercase tracking-wider px-4 pt-4 pb-2">Desglose</p>
                <table class="w-full text-left">
                    <tbody class="divide-y divide-secondary/10">
                        <tr class="px-4">
                            <td class="px-4 py-2 text-xs text-secondary">Precio compraventa</td>
                            <td class="px-4 py-2 text-xs text-right text-secondary" x-text="'€' + fmt(precio)"></td>
                        </tr>
                        <tr x-show="honorarios_inmo > 0">
                            <td class="px-4 py-2 text-xs text-secondary">Honorarios inmobiliaria</td>
                            <td class="px-4 py-2 text-xs text-right text-secondary" x-text="'€' + fmt(honorarios_inmo)"></td>
                        </tr>
                        <tr class="bg-primary/5">
                            <td class="px-4 py-2 text-xs font-bold text-primary">Precio escrituración</td>
                            <td class="px-4 py-2 text-xs font-bold text-right text-primary" x-text="'€' + fmt(r_escrituracion)"></td>
                        </tr>
                        <template x-for="g in gastos.filter(g => g.valor > 0)" :key="g.id">
                            <tr>
                                <td class="px-4 py-1.5 text-xs text-secondary pl-7" x-text="g.nombre"></td>
                                <td class="px-4 py-1.5 text-xs text-right text-secondary" x-text="'€' + fmt(g.valor)"></td>
                            </tr>
                        </template>
                        <tr x-show="honorarios_inmo > 0">
                            <td class="px-4 py-1.5 text-xs text-secondary pl-7">Honorarios inmobiliaria</td>
                            <td class="px-4 py-1.5 text-xs text-right text-secondary" x-text="'€' + fmt(honorarios_inmo)"></td>
                        </tr>
                        <tr class="bg-neutral/30">
                            <td class="px-4 py-2 text-xs font-semibold text-primary">Total gastos</td>
                            <td class="px-4 py-2 text-xs font-semibold text-right text-primary" x-text="'€' + fmt(r_total_gastos)"></td>
                        </tr>
                        <tr class="bg-primary/10">
                            <td class="px-4 py-2.5 text-sm font-bold text-primary">COSTE TOTAL</td>
                            <td class="px-4 py-2.5 text-sm font-bold text-right text-primary" x-text="'€' + fmt(r_coste_total)"></td>
                        </tr>
                        <tr><td colspan="2" class="px-4 pt-3 pb-1 label-mono text-[8px] text-secondary uppercase tracking-wider">Financiación</td></tr>
                        <tr>
                            <td class="px-4 py-1.5 text-xs text-secondary pl-7">Hipoteca solicitada</td>
                            <td class="px-4 py-1.5 text-xs text-right font-bold text-primary" x-text="'€' + fmt(r_hipoteca)"></td>
                        </tr>
                        <tr x-show="aportacion > 0">
                            <td class="px-4 py-1.5 text-xs text-secondary pl-7">Ampliación C.Arras</td>
                            <td class="px-4 py-1.5 text-xs text-right text-secondary" x-text="'€' + fmt(aportacion)"></td>
                        </tr>
                        <tr x-show="senal > 0">
                            <td class="px-4 py-1.5 text-xs text-secondary pl-7">Señal</td>
                            <td class="px-4 py-1.5 text-xs text-right text-secondary" x-text="'€' + fmt(senal)"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- RESUMEN FINAL -->
            <div class="grid grid-cols-3 gap-2">
                <div class="bg-surface rounded-lg border border-secondary/10 p-3 text-center">
                    <p class="label-mono text-[8px] text-secondary">Coste total</p>
                    <p class="text-sm font-bold text-primary" x-text="'€' + fmt(r_coste_total)"></p>
                </div>
                <div class="bg-surface rounded-lg border border-secondary/10 p-3 text-center">
                    <p class="label-mono text-[8px] text-secondary">Hipoteca</p>
                    <p class="text-sm font-bold text-primary" x-text="'€' + fmt(r_hipoteca)"></p>
                </div>
                <div class="bg-surface rounded-lg border-2 p-3 text-center transition-colors"
                     :class="(typeof r_necesitas !== 'undefined' && r_necesitas > 0) ? 'border-amber-400 bg-amber-400/5' : 'border-emerald-500/30 bg-emerald-500/5'">
                    <p class="label-mono text-[8px] text-secondary">Necesitas</p>
                    <p class="text-sm font-bold"
                       :class="(typeof r_necesitas !== 'undefined' && r_necesitas > 0) ? 'text-amber-700' : 'text-emerald-600'"
                       x-text="((typeof r_necesitas !== 'undefined' && r_necesitas > 0) ? '€' + fmt(r_necesitas) : 'Cubierto')"></p>
                </div>
            </div>

        </div><!-- fin columna derecha -->
    </div>
</div>

<script>
// Escuchar evento de gasto manual desde modal anidado
document.addEventListener('add-gasto-manual', (e) => {
    const comp = document.querySelector('[x-data]').__x.$data ?? Alpine.$data(document.querySelector('[x-data]'));
    // Alpine stores the component on the element
});

function simEngine() {
    return {
        _initData: null,
        gastosPred: [],
        showGastoManual: false,
        gastoManualNombre: '',
        gastoManualValor: 0,
        boot() {
            try {
                const el = document.getElementById('broker-sim-init');
                this._initData = el ? JSON.parse(el.textContent || '{}') : {};
            } catch (e) {
                this._initData = {};
            }
            try {
                const elPred = document.getElementById('broker-sim-gastos-pred');
                const parsed = elPred ? JSON.parse(elPred.textContent || '[]') : [];
                this.gastosPred = Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                this.gastosPred = [];
            }
            this.init();
        },
        toNum(v, fallback = 0) {
            const n = parseFloat(v);
            return Number.isFinite(n) ? n : fallback;
        },
        pick(obj, keys, fallback = null) {
            if (!obj || typeof obj !== 'object') return fallback;
            for (const key of keys) {
                if (Object.prototype.hasOwnProperty.call(obj, key) && obj[key] !== null && obj[key] !== '') {
                    return obj[key];
                }
            }
            return fallback;
        },
        normalizeBase(base) {
            const b = String(base || '').trim().toLowerCase();
            if (b === 'hipoteca' || b === 'hipoteca_solicitada') return 'hipoteca';
            if (b === 'compraventa' || b === 'precio_compraventa' || b === 'precio') return 'compraventa';
            return 'escrituracion';
        },
        normalizeGasto(raw, idx = 0) {
            const g = (raw && typeof raw === 'object') ? raw : {};
            const legacyKind = String(g.kind || '').toLowerCase();
            const tipoRaw = this.pick(g, ['tipo', 'type'], '');
            const tipoNorm = String(tipoRaw || (legacyKind === 'percent' ? 'porcentaje' : '')).toLowerCase();
            const tipo = (tipoNorm === 'porcentaje' || tipoNorm === 'percent') ? 'porcentaje' : 'fijo';
            const porcentaje = tipo === 'porcentaje'
                ? this.toNum(this.pick(g, ['porcentaje', 'percent', 'pct', 'valor', 'value'], 0), 0)
                : null;
            const valor = tipo === 'porcentaje'
                ? this.toNum(this.pick(g, ['valor', 'amount', 'importe'], 0), 0)
                : this.toNum(this.pick(g, ['valor', 'amount', 'importe'], 0), 0);
            return {
                id: this.pick(g, ['id'], Date.now() + idx),
                key: this.pick(g, ['key', 'slug'], null),
                nombre: String(this.pick(g, ['nombre', 'name', 'label'], 'Gasto')).trim() || 'Gasto',
                tipo,
                porcentaje,
                base: tipo === 'porcentaje' ? this.normalizeBase(this.pick(g, ['base', 'base_calculo'], 'escrituracion')) : null,
                valor,
                predefinido_id: this.pick(g, ['predefinido_id'], null),
            };
        },
        holders: [],
        precio: 150000, honorarios_inmo: 0, senal: 0, aportacion: 30000,
        escrit_modo: 'porcentaje', escrit_valor: 10,
        valor_garantia: 0,
        hip_modo: 'porcentaje', hip_valor: 80,
        tin: 3.5, plazo_anios: 30,
        notaria_id: '', inmueble_id: '', titulo: '',
        gastos: [], showGastosPred: false,
        saving: false, saveMsg: '', savedId: null,

        r_escrituracion: 0, r_hipoteca: 0, r_total_gastos: 0, r_coste_total: 0,
        r_cuota: 0, r_ltv: 0, r_dti: 0, r_fondos: 0, r_edad_fin: 0,
        r_tasacion_req: 0, r_necesitas: 0,

        get totalIngresos() { return this.holders.reduce((s, h) => s + (parseFloat(h.ingresos)||0), 0); },
        get totalDeudas()   { return this.holders.reduce((s, h) => s + (parseFloat(h.deudas)||0), 0); },

        fmt(v)  { return Math.round(v).toLocaleString('es-ES'); },
        fmt1(v) { return parseFloat(v).toFixed(1); },
        fmt2(v) { return parseFloat(v).toLocaleString('es-ES', {minimumFractionDigits:2,maximumFractionDigits:2}); },
        fmtK(v) { return Math.abs(v) >= 1000 ? (Math.round(v/100)/10).toFixed(1) + 'k' : Math.round(v).toLocaleString('es-ES'); },

        calcular() {
            const precio = parseFloat(this.precio)||0;
            // Escrituración
            const ev = parseFloat(this.escrit_valor)||0;
            let e = precio;
            if (this.escrit_modo === 'porcentaje') e = precio*(1+ev/100);
            else if (this.escrit_modo === 'fijo') e = precio+ev;
            else e = ev;
            this.r_escrituracion = e;
            // Hipoteca
            const hv = parseFloat(this.hip_valor)||0, ap = parseFloat(this.aportacion)||0;
            let h = 0;
            if (this.hip_modo === 'porcentaje') h = e*(hv/100);
            else if (this.hip_modo === 'manual') h = hv;
            else h = Math.max(0, e-ap);
            this.r_hipoteca = h;
            this.r_tasacion_req = h/0.8;
            // Gastos porcentaje
            this.gastos.forEach(g => {
                if (g.tipo === 'porcentaje') {
                    const baseKey = this.normalizeBase(g.base);
                    const base = baseKey === 'hipoteca' ? h : (baseKey === 'compraventa' ? precio : e);
                    g.base = baseKey;
                    g.valor = base*((parseFloat(g.porcentaje)||0)/100);
                }
            });
            const gtotal = this.gastos.reduce((s,g)=>s+(parseFloat(g.valor)||0),0);
            const hinmo = parseFloat(this.honorarios_inmo)||0;
            this.r_total_gastos = gtotal+hinmo;
            this.r_coste_total = precio+gtotal+hinmo;
            // PMT
            const n = (parseInt(this.plazo_anios)||0)*12;
            const t = parseFloat(this.tin)||0;
            if (h>0&&n>0) {
                if (t>0) { const r=t/100/12,f=Math.pow(1+r,n); this.r_cuota=h*r*f/(f-1); }
                else this.r_cuota = h/n;
            } else this.r_cuota=0;
            // LTV
            const vg = parseFloat(this.valor_garantia)||0;
            const base_ltv = vg>0?vg:e;
            this.r_ltv = base_ltv>0?(h/base_ltv)*100:0;
            // DTI = (cuota + deudas existentes) / ingresos
            const ti=this.totalIngresos, td=this.totalDeudas;
            this.r_dti = ti>0?((this.r_cuota+td)/ti)*100:0;
            // Fondos = hipoteca + arras + señal - coste
            const sn = parseFloat(this.senal)||0;
            this.r_fondos = h+ap+sn-this.r_coste_total;
            this.r_necesitas = this.r_coste_total-h-ap-sn;
            // Edad fin
            const me = this.holders.reduce((m,hd)=>Math.max(m,parseInt(hd.edad)||0),0);
            this.r_edad_fin = me>0 ? me+(parseInt(this.plazo_anios)||0) : 0;
        },

        initGastos(seed) {
            seed=seed||{};
            const t=Date.now();
            this.gastos=[
                {id:t+1,key:'itp',nombre:'ITP',tipo:'porcentaje',porcentaje:seed.itp_pct??7,base:'escrituracion',valor:0},
                {id:t+2,key:'notaria',nombre:'Notaría',tipo:'fijo',valor:seed.notaria??1400,porcentaje:null,base:null},
                {id:t+3,key:'registro',nombre:'Registro',tipo:'fijo',valor:seed.registro??500,porcentaje:null,base:null},
                {id:t+4,key:'gestoria',nombre:'Gestoría',tipo:'fijo',valor:seed.gestoria??500,porcentaje:null,base:null},
                {id:t+5,key:'otros',nombre:'Otros',tipo:'fijo',valor:seed.otros??500,porcentaje:null,base:null},
                {id:t+6,key:'comision',nombre:'Comisión apertura',tipo:'porcentaje',porcentaje:seed.comision??0,base:'hipoteca',valor:0},
                {id:t+7,key:'tasacion',nombre:'Tasación',tipo:'fijo',valor:seed.tasacion??0,porcentaje:null,base:null},
                {id:t+8,key:'seguro_hogar',nombre:'Seguro hogar/año',tipo:'fijo',valor:seed.seguro_hogar??0,porcentaje:null,base:null},
                {id:t+9,key:'seguro_vida',nombre:'Seguro vida/año',tipo:'fijo',valor:seed.seguro_vida??0,porcentaje:null,base:null},
                {id:t+10,key:'honorarios',nombre:'Honorarios intermediación',tipo:'fijo',valor:seed.honorarios??0,porcentaje:null,base:null},
            ];
        },

        initGastosFromPredefinidos() {
            if (!Array.isArray(this.gastosPred) || this.gastosPred.length === 0) {
                this.initGastos();
                return;
            }
            this.gastos = this.gastosPred.map((gp, i) => {
                const tipo = gp.tipo === 'porcentaje' ? 'porcentaje' : 'fijo';
                return {
                    id: Date.now() + i + 1,
                    key: `pred_${gp.id ?? i}`,
                    nombre: String(gp.nombre || 'Gasto'),
                    tipo,
                    porcentaje: tipo === 'porcentaje' ? this.toNum(gp.valor, 0) : null,
                    base: tipo === 'porcentaje' ? this.normalizeBase(gp.base) : null,
                    valor: tipo === 'fijo' ? this.toNum(gp.valor, 0) : 0,
                    predefinido_id: gp.id ?? null
                };
            });
        },

        addHolder() {
            this.holders.push({uid:Date.now()+this.holders.length,client_id:'',nombre:'Titular '+(this.holders.length+1),ingresos:0,deudas:0,edad:35,search_text:'',results:[],searching:false,loaded:false,_timer:null});
        },

        removeHolder(uid) {
            if(this.holders.length<=1)return;
            this.holders=this.holders.filter(h=>h.uid!==uid);
            this.calcular();
        },

        onSearchInput(holder,val) {
            holder.search_text=val;
            clearTimeout(holder._timer);
            if(val.length<2){holder.results=[];return;}
            holder._timer=setTimeout(()=>{
                holder.searching=true;
                fetch('router.php?view=broker_simulador_form&action=ajax_search_clients&q='+encodeURIComponent(val))
                    .then(r=>r.json()).then(d=>{holder.results=d;holder.searching=false;})
                    .catch(()=>{holder.searching=false;});
            },280);
        },

        selectClient(holder,client) {
            holder.client_id=client.id; holder.nombre=client.name; holder.search_text=client.name; holder.results=[];
            fetch('router.php?view=broker_simulador_form&action=ajax_client_profile&client_id='+client.id)
                .then(r=>r.json()).then(d=>{holder.ingresos=d.ingresos_mensual||0;holder.deudas=d.deudas_mensual||0;holder.loaded=true;this.calcular();});
        },

        clearClient(holder) {
            holder.client_id='';holder.nombre='';holder.search_text='';holder.ingresos=0;holder.deudas=0;holder.loaded=false;
            this.calcular();
        },

        removeGasto(id) { this.gastos=this.gastos.filter(g=>g.id!==id); this.calcular(); },

        addGastoPredefinido(gp) {
            const e=this.r_escrituracion, h=this.r_hipoteca;
            const baseKey=this.normalizeBase(gp.base);
            let val=parseFloat(gp.valor)||0;
            if(gp.tipo==='porcentaje'){
                const base=baseKey==='hipoteca'?h:(baseKey==='compraventa'?this.precio:e);
                val=base*(val/100);
            }
            this.gastos.push({id:Date.now(),key:null,nombre:gp.nombre,tipo:gp.tipo==='porcentaje'?'porcentaje':'fijo',porcentaje:gp.tipo==='porcentaje'?parseFloat(gp.valor):null,base:baseKey,valor:val,predefinido_id:gp.id});
            this.showGastosPred=false; this.calcular();
        },

        addGastoManualDirect(n,v) {
            if(!n.trim())return;
            this.gastos.push({id:Date.now(),key:null,nombre:n,tipo:'fijo',valor:parseFloat(v)||0,porcentaje:null,base:null,predefinido_id:null});
            this.calcular();
        },

        async guardar() {
            const clientIds=this.holders.map(h=>h.client_id).filter(Boolean);
            if(!clientIds.length){this.saveMsg='⚠ Añade al menos un titular vinculado.';return;}
            this.saving=true; this.saveMsg='';
            const fd=new FormData();
            fd.append('_ajax','1');
            if(this.savedId) fd.append('id',this.savedId);
            fd.append('titulo',this.titulo||'');
            fd.append('precio_inmueble',this.precio);
            fd.append('hipoteca',Math.round(this.r_hipoteca*100)/100);
            fd.append('plazo_anios',this.plazo_anios);
            fd.append('tin',this.tin);
            fd.append('cuota_mensual',Math.round(this.r_cuota*100)/100);
            fd.append('ltv',Math.round(this.r_ltv*100)/100);
            fd.append('dti',Math.round(this.r_dti*100)/100);
            fd.append('precio_escrituracion',Math.round(this.r_escrituracion));
            fd.append('notaria_id',this.notaria_id||'');
            fd.append('inmueble_id',this.inmueble_id||'');
            fd.append('gastos_json',JSON.stringify(this.gastos));
            fd.append('datos_json',JSON.stringify({
                precio:this.precio,honorarios_inmo:this.honorarios_inmo,senal:this.senal,aportacion:this.aportacion,
                escrit_modo:this.escrit_modo,escrit_valor:this.escrit_valor,valor_garantia:this.valor_garantia,
                hip_modo:this.hip_modo,hip_valor:this.hip_valor,tin:this.tin,plazo_anios:this.plazo_anios,
                holders:this.holders.map(h=>({client_id:h.client_id,nombre:h.nombre,ingresos:h.ingresos,deudas:h.deudas,edad:h.edad})),
                gastos:this.gastos
            }));
            clientIds.forEach(id=>fd.append('client_ids[]',id));
            try {
                const res=await fetch('router.php?view=broker_simulador&action=save_simulacion',{method:'POST',body:fd});
                const json=await res.json();
                if(json.ok){this.savedId=json.id;this.saveMsg='✓ Guardado · SIM-'+String(json.id).padStart(4,'0');}
                else this.saveMsg='✗ '+(json.error||'Error al guardar.');
            } catch(e){this.saveMsg='✗ Error de conexión.';}
            this.saving=false;
        },

        convertirExpediente() {
            if(!this.savedId){alert('Guarda primero la simulación.');return;}
            htmx.ajax('GET','router.php?view=broker_expedientes&convert='+this.savedId,'#main-content');
        },

        init() {
            const d=this._initData||{};
            if(d.datos){
                const datos=d.datos;
                this.precio=datos.precio??150000;
                this.honorarios_inmo=datos.honorarios_inmo??0;
                this.senal=datos.senal??0;
                this.aportacion=datos.aportacion??30000;
                this.escrit_modo=datos.escrit_modo??'porcentaje';
                this.escrit_valor=datos.escrit_valor??10;
                this.valor_garantia=datos.valor_garantia??0;
                this.hip_modo=datos.hip_modo??'porcentaje';
                this.hip_valor=datos.hip_valor??80;
                this.tin=datos.tin??3.5;
                this.plazo_anios=datos.plazo_anios??30;
                if(datos.gastos&&datos.gastos.length){
                    this.gastos=datos.gastos.map((g, i)=>this.normalizeGasto(g, i));
                } else {
                    this.initGastosFromPredefinidos();
                }
                const holdersRaw = (Array.isArray(datos.holders) && datos.holders.length)
                    ? datos.holders
                    : (Array.isArray(datos.titulares) ? datos.titulares : []);
                if(holdersRaw.length){
                    this.holders=holdersRaw.map((h,i)=>{
                        const clientId = this.pick(h, ['client_id', 'clientId', 'id_cliente'], '');
                        const nombre = this.pick(h, ['nombre', 'name'], 'Titular '+(i+1));
                        return {
                            uid:Date.now()+i,
                            client_id:clientId||'',
                            nombre:String(nombre||'Titular '+(i+1)),
                            ingresos:this.toNum(this.pick(h, ['ingresos', 'ingreso_mensual', 'monthlyIncome'], 0), 0),
                            deudas:this.toNum(this.pick(h, ['deudas', 'deuda_mensual', 'monthlyDebt'], 0), 0),
                            edad:this.toNum(this.pick(h, ['edad', 'age'], 35), 35),
                            search_text:String(nombre||''),
                            results:[],
                            searching:false,
                            loaded:!!clientId,
                            _timer:null
                        };
                    });
                } else {
                    this.addHolder();
                }
            } else {
                this.initGastosFromPredefinidos();
                this.addHolder();
            }
            this.titulo=d.titulo||'';
            this.notaria_id=String(d.notaria_id||'');
            this.inmueble_id=String(d.inmueble_id||'');
            this.savedId=d.id||null;

            this.calcular();
        }
    };
}

window.crmAlpineFactory('simEngine', simEngine);
</script>
