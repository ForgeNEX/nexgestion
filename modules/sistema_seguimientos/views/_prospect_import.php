<?php
/**
 * Partial · importación CSV / Google Sheet (asistida).
 * Phase 1: subida + preview. La validación/dedupe/clasificación se ejecutan
 * en la acción `prospect_import_preview` (siguiente fase).
 */
$gpcIniSizeBytes = static function (string $value): int {
    if (!preg_match('/^\s*(\d+)\s*([KMGTP]?)B?\s*$/i', $value, $match) || (int) $match[1] === 0) return PHP_INT_MAX;
    $power = match (strtoupper($match[2] ?? '')) {
        'K' => 1, 'M' => 2, 'G' => 3, 'T' => 4, 'P' => 5, default => 0,
    };
    $bytes = (float) $match[1] * (1024 ** $power);
    return $bytes >= PHP_INT_MAX ? PHP_INT_MAX : (int) $bytes;
};
$gpcUploadMaxBytes = min(
    $gpcIniSizeBytes((string) ini_get('upload_max_filesize')),
    $gpcIniSizeBytes((string) ini_get('post_max_size'))
);
$gpcFilePondMaxSize = $gpcUploadMaxBytes > 0 && $gpcUploadMaxBytes < PHP_INT_MAX
    ? number_format($gpcUploadMaxBytes / 1048576, 3, '.', '') . 'MB'
    : '1024GB';
?>
<section class="bg-surface rounded-lg border border-secondary/15 p-5 space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <h3 class="font-display font-bold text-primary text-base">Importar lista de prospectos</h3>
            <p class="text-[12px] text-secondary mt-0.5">
                Modo A · Asistido: el sistema lee, clasifica por sector y propone. Tú aceptas o rediriges los que no encajen.
            </p>
        </div>
        <a href="<?php echo s(gpc_url('gpc_prospects')); ?>"
           hx-get="<?php echo s(gpc_url('gpc_prospects')); ?>"
           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?>">← Volver al listado</a>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <article class="rounded-md border border-secondary/15 p-4">
            <p class="text-[10px] label-mono text-secondary uppercase">Paso 1</p>
            <h4 class="font-semibold text-primary text-[13px] mt-0.5">Plantilla CSV</h4>
            <p class="text-[11px] text-secondary mt-1">Descarga el modelo con las columnas correctas para evitar errores.</p>
            <a href="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_template_csv'])); ?>"
               class="<?= s(ui_button_classes('secondary', 'sm')) ?> mt-2">
                <i data-lucide="download" class="w-3.5 h-3.5"></i> Descargar plantilla
            </a>
        </article>
        <article class="rounded-md border border-secondary/15 p-4">
            <p class="text-[10px] label-mono text-secondary uppercase">Paso 2</p>
            <h4 class="font-semibold text-primary text-[13px] mt-0.5">Sube CSV o pega URL de Google Sheet</h4>
            <form class="gpc-form mt-2 space-y-2"
                  x-data="{
                      token: '',
                      progress: { status: 'idle', rows_done: 0, dups: 0, invalid: 0 },
                      polling: null,
                      start() {
                          this.token = Array.from(crypto.getRandomValues(new Uint8Array(8))).map(b => b.toString(16).padStart(2,'0')).join('');
                          this.$refs.tokenField.value = this.token;
                          this.progress = { status: 'starting', rows_done: 0, dups: 0, invalid: 0 };
                          this.polling = setInterval(() => this.poll(), 500);
                      },
                      async poll() {
                          try {
                              const r = await fetch('router.php?view=gpc_prospects&action=prospect_import_progress&token=' + this.token);
                              const d = await r.json();
                              this.progress = d;
                              if (d.status === 'done') { clearInterval(this.polling); this.polling = null; }
                          } catch(e) {}
                      }
                  }"
                  @htmx:after-request="if (polling) { clearInterval(polling); polling = null; }"
                  @submit="start()"
                  enctype="multipart/form-data"
                  hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_import_preview'])); ?>"
                  hx-encoding="multipart/form-data"
                  hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="progress_token" x-ref="tokenField">

                <label for="gpc-import-csv" class="<?= s(ui_field_label_classes('sm')) ?>">Archivo CSV</label>
                <input id="gpc-import-csv" type="file" name="csv_file" accept=".csv,text/csv"
                       data-core-filepond data-core-filepond-store-as-file="true"
                       data-core-filepond-multiple="false" data-core-filepond-max-files="1"
                       data-core-filepond-max-file-size="<?php echo s($gpcFilePondMaxSize); ?>"
                       data-core-filepond-allow-image-preview="false" data-core-filepond-expected-types="Solo CSV"
                       data-core-filepond-label-idle="Arrastra el CSV aquí o explora tu equipo">
                <p class="text-[10px] text-secondary text-center">— o —</p>
                <label for="gpc-import-sheet-url" class="<?= s(ui_field_label_classes('sm')) ?>">URL de Google Sheet (opcional)</label>
                <input id="gpc-import-sheet-url" type="url" name="sheet_url" placeholder="https://docs.google.com/spreadsheets/d/…"
                       class="<?= s(ui_field_classes('text', 'sm')) ?>">
                <details class="text-[11px] text-secondary">
                    <summary class="cursor-pointer">Varias fuentes a la vez (URLs múltiples)</summary>
                    <label for="gpc-import-sheet-urls" class="<?= s(ui_field_label_classes('sm')) ?> mt-2">URLs adicionales, una por línea</label>
                    <textarea id="gpc-import-sheet-urls" name="sheet_urls" rows="3"
                              placeholder="https://docs.google.com/.../pub?output=csv&#10;https://otra-fuente.com/leads.csv&#10;…"
                              class="<?= s(ui_field_classes('textarea', 'sm', 'block', 'mono')) ?> mt-1"></textarea>
                    <p class="mt-1">Una URL por línea. Cada fila importada queda marcada con su fuente.</p>
                </details>
                <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Previsualizar</button>

                <div x-show="progress.status !== 'idle'" x-cloak class="mt-2 bg-neutral/40 rounded-md border border-secondary/15 p-2">
                    <div class="flex items-center justify-between text-[10px] text-secondary mb-1">
                        <span class="label-mono uppercase">Procesando…</span>
                        <span>
                            <span x-text="progress.status"></span> ·
                            <strong x-text="progress.rows_done"></strong> filas ·
                            <span data-ds-accent="warning" data-ds-accent-role="text">duplicados <strong x-text="progress.dups"></strong></span> ·
                            <span data-ds-accent="danger" data-ds-accent-role="text">inválidos <strong x-text="progress.invalid"></strong></span>
                        </span>
                    </div>
                    <div class="h-2 bg-surface rounded-full overflow-hidden">
                        <div class="h-full bg-tertiary transition-all"
                             :style="'width: ' + Math.min(100, (progress.rows_done % 100)) + '%'"></div>
                    </div>
                </div>
            </form>
        </article>
    </div>

</section>
