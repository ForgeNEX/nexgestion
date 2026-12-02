<?php
declare(strict_types=1);
?>
<?php if (empty($themes_page)): ?>
    <p class="label-mono text-[10px] text-secondary">No hay temas disponibles con ese filtro.</p>
<?php else: ?>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <?php foreach ($themes_page as $theme): ?>
            <?php
            $slug = (string) ($theme['slug'] ?? '');
            $name = (string) ($theme['name'] ?? $slug);
            $description = (string) ($theme['description'] ?? '');
            $primary = (string) ($theme['primary'] ?? '#17191C');
            $secondary = (string) ($theme['secondary'] ?? '#636870');
            $tertiary = (string) ($theme['tertiary'] ?? '#FF6A00');
            $neutral = (string) ($theme['neutral'] ?? '#F2F3F5');
            $surface = (string) ($theme['surface'] ?? '#FFFFFF');
            $fontDisplay = (string) ($theme['font_display'] ?? 'Space Grotesk');
            $fontBody = (string) ($theme['font_body'] ?? 'Inter');
            $fontLabel = (string) ($theme['font_label'] ?? 'IBM Plex Mono');
            $radiusSm = (string) ($theme['radius_sm'] ?? '3px');
            $radiusMd = (string) ($theme['radius_md'] ?? '6px');
            $radiusLg = (string) ($theme['radius_lg'] ?? '10px');
            $fontsHref = (string) ($theme['fonts_href'] ?? app_path('assets/css/theme-fonts-local.css?v=1'));
            $sidebarBackground = (string) ($theme['sidebar_background'] ?? '#070E1A');
            $sidebarContent = (string) ($theme['sidebar_content'] ?? 'rgba(255,255,255,0.45)');
            $sidebarDivider = (string) ($theme['sidebar_divider'] ?? 'rgba(255,255,255,0.08)');
            $sidebarButtonBackground = (string) ($theme['sidebar_button_background'] ?? 'transparent');
            $sidebarButtonContent = (string) ($theme['sidebar_button_content'] ?? 'rgba(255,255,255,0.45)');
            $sidebarButtonHoverBackground = (string) ($theme['sidebar_button_hover_background'] ?? 'rgba(255,255,255,0.06)');
            $sidebarButtonHoverContent = (string) ($theme['sidebar_button_hover_content'] ?? '#FFFFFF');
            $sidebarButtonActiveBackground = (string) ($theme['sidebar_button_active_background'] ?? 'rgba(255,255,255,0.08)');
            $sidebarButtonActiveContent = (string) ($theme['sidebar_button_active_content'] ?? '#FFFFFF');
            $sidebarActiveBackground = (string) ($theme['sidebar_active_background'] ?? $tertiary);
            $sidebarActiveContent = (string) ($theme['sidebar_active_content'] ?? '#FFFFFF');
            $status = (string) ($theme['status'] ?? 'legacy');
            $replacementOf = (string) ($theme['replacement_of'] ?? '');
            $isActive = $slug === $active_slug;
            ?>
            <article
                class="theme-catalog-card group rounded-[1.5rem] border border-secondary/15 bg-surface p-5 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] transition-all hover:-translate-y-0.5 hover:shadow-[0_24px_70px_-42px_rgba(15,23,42,0.4)]"
                data-theme-preview-card="1"
                data-theme-primary="<?php echo s($primary); ?>"
                data-theme-secondary="<?php echo s($secondary); ?>"
                data-theme-tertiary="<?php echo s($tertiary); ?>"
                data-theme-neutral="<?php echo s($neutral); ?>"
                data-theme-surface="<?php echo s($surface); ?>"
                data-theme-font-body="<?php echo s($fontBody); ?>"
                data-theme-font-display="<?php echo s($fontDisplay); ?>"
                data-theme-font-label="<?php echo s($fontLabel); ?>"
                data-theme-radius-sm="<?php echo s($radiusSm); ?>"
                data-theme-radius-md="<?php echo s($radiusMd); ?>"
                data-theme-radius-lg="<?php echo s($radiusLg); ?>"
                data-theme-fonts-href="<?php echo s($fontsHref); ?>"
                data-sidebar-background="<?php echo s($sidebarBackground); ?>"
                data-sidebar-content="<?php echo s($sidebarContent); ?>"
                data-sidebar-divider="<?php echo s($sidebarDivider); ?>"
                data-sidebar-button-background="<?php echo s($sidebarButtonBackground); ?>"
                data-sidebar-button-content="<?php echo s($sidebarButtonContent); ?>"
                data-sidebar-button-hover-background="<?php echo s($sidebarButtonHoverBackground); ?>"
                data-sidebar-button-hover-content="<?php echo s($sidebarButtonHoverContent); ?>"
                data-sidebar-button-active-background="<?php echo s($sidebarButtonActiveBackground); ?>"
                data-sidebar-button-active-content="<?php echo s($sidebarButtonActiveContent); ?>"
                data-sidebar-active-background="<?php echo s($sidebarActiveBackground); ?>"
                data-sidebar-active-content="<?php echo s($sidebarActiveContent); ?>"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="font-display text-xl font-bold tracking-tight text-primary"><?php echo s($name); ?></h4>
                            <span class="<?php echo $status === 'native-v2' ? ui_badge_classes('success', 'soft', 'md', true) : ui_badge_classes('warning', 'soft', 'md', true); ?>">
                                <?php echo $status === 'native-v2' ? 'V2' : 'LEGACY'; ?>
                            </span>
                            <?php if ($isActive): ?>
                                <span class="rounded-full px-2.5 py-1 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">ACTIVO</span>
                            <?php endif; ?>
                            <?php if (!empty($theme['has_draft'])): ?>
                                <span class="<?php echo ui_badge_classes('info', 'soft', 'sm', true); ?>">BORRADOR</span>
                            <?php endif; ?>
                        </div>
                        <p class="mt-1 label-mono text-[9px] text-secondary"><?php echo s($slug); ?></p>
                        <?php if ($description !== ''): ?>
                            <p class="mt-3 text-sm text-secondary"><?php echo s($description); ?></p>
                        <?php endif; ?>
                        <?php if ($replacementOf !== ''): ?>
                            <p class="mt-2 label-mono text-[9px] text-secondary">Reemplaza a: <?php echo s($replacementOf); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="shrink-0 rounded-2xl border border-secondary/10 bg-neutral/30 px-3 py-2 text-right">
                        <p class="label-mono text-[9px] text-secondary">Versiones</p>
                        <p class="text-sm font-semibold text-primary"><?php echo (int) ($theme['versions'] ?? 0); ?></p>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-5 gap-2">
                    <div class="h-10 rounded-xl border border-secondary/10" style="background: <?php echo s($primary); ?>;"></div>
                    <div class="h-10 rounded-xl border border-secondary/10" style="background: <?php echo s($secondary); ?>;"></div>
                    <div class="h-10 rounded-xl border border-secondary/10" style="background: <?php echo s($tertiary); ?>;"></div>
                    <div class="h-10 rounded-xl border border-secondary/10" style="background: <?php echo s($neutral); ?>;"></div>
                    <div class="h-10 rounded-xl border border-secondary/10" style="background: <?php echo s($surface); ?>;"></div>
                </div>

                <div class="mt-4 rounded-2xl border border-secondary/10 overflow-hidden">
                    <div class="px-4 py-3 text-xs" style="background: <?php echo s($sidebarBackground); ?>; color: <?php echo s($sidebarButtonContent); ?>;">
                        <div class="flex items-center justify-between">
                            <span class="label-mono text-[9px]" style="color: <?php echo s($sidebarContent); ?>;">Sidebar ClickUp</span>
                            <span class="rounded-full px-2 py-1" style="background: <?php echo s($sidebarButtonActiveBackground); ?>; color: <?php echo s($sidebarButtonActiveContent); ?>;">Activo</span>
                        </div>
                        <div class="mt-3 grid grid-cols-3 gap-2">
                            <span class="rounded-xl px-3 py-2 text-center" style="background: <?php echo s($sidebarButtonBackground); ?>; color: <?php echo s($sidebarButtonContent); ?>;">Base</span>
                            <span class="rounded-xl px-3 py-2 text-center" style="background: <?php echo s($sidebarButtonHoverBackground); ?>; color: <?php echo s($sidebarButtonHoverContent); ?>;">Hover</span>
                            <span class="rounded-xl px-3 py-2 text-center" style="background: <?php echo s($sidebarButtonActiveBackground); ?>; color: <?php echo s($sidebarButtonActiveContent); ?>;">Botón</span>
                        </div>
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap gap-2">
                    <?php if ($isActive): ?>
                        <span class="<?php echo ui_badge_classes('emerald', 'soft', 'lg'); ?>">Tema activo</span>
                    <?php else: ?>
                        <button
                            type="button"
                            data-theme-apply="1"
                            data-apply-slug="<?php echo s($slug); ?>"
                            class="<?php echo ui_button_classes('primary', 'md'); ?>"
                        >
                            Aplicar
                        </button>
                    <?php endif; ?>

                    <a
                        href="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas', 'studio_slug' => $slug])); ?>"
                        hx-get="<?php echo s('router.php?' . http_build_query(['view' => 'configuracion_temas', 'section' => 'studio', 'studio_slug' => $slug])); ?>"
                        hx-target="<?php echo s($temas_hx_target); ?>"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas', 'studio_slug' => $slug])); ?>"
                        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                    >
                        Editar en Studio
                    </a>

                    <?php if (!empty($canManageThemesConfig) && $replacementOf !== '' && !$isActive): ?>
                        <form
                            hx-post="router.php?view=configuracion_temas&section=catalog&action=delete_theme"
                            hx-target="<?php echo s($temas_hx_target); ?>"
                            hx-swap="innerHTML"
                            onsubmit="return confirm('¿Eliminar esta copia editable y volver a mostrar su legacy?');"
                        >
                            <input type="hidden" name="slug" value="<?php echo s($slug); ?>">
                            <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>">Eliminar copia</button>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="mt-5 pt-4 border-t border-secondary/10 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <p class="label-mono text-[10px] text-secondary">
            Mostrando <?php echo $total_themes > 0 ? ($offset_themes + 1) : 0; ?>-<?php echo min($offset_themes + $requested_per_page, $total_themes); ?>
            de <?php echo $total_themes; ?> temas
        </p>
        <div class="inline-flex items-center gap-2">
            <button
                type="button"
                <?php if ($requested_page > 1): ?>
                    hx-get="<?php echo s($build_themes_query(['section' => 'catalog', 'page' => $requested_page - 1])); ?>"
                    hx-target="<?php echo s($temas_hx_target); ?>"
                    hx-swap="innerHTML"
                <?php else: ?>
                    disabled
                <?php endif; ?>
                class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary disabled:text-secondary disabled:opacity-60 hover:bg-neutral transition-all"
            >Anterior</button>
            <span class="label-mono text-[9px] text-secondary px-2">Página <?php echo $requested_page; ?> / <?php echo $total_pages; ?></span>
            <button
                type="button"
                <?php if ($requested_page < $total_pages): ?>
                    hx-get="<?php echo s($build_themes_query(['section' => 'catalog', 'page' => $requested_page + 1])); ?>"
                    hx-target="<?php echo s($temas_hx_target); ?>"
                    hx-swap="innerHTML"
                <?php else: ?>
                    disabled
                <?php endif; ?>
                class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary disabled:text-secondary disabled:opacity-60 hover:bg-neutral transition-all"
            >Siguiente</button>
        </div>
    </div>
<?php endif; ?>

<script>
(function () {
    const root = document.documentElement;
    const cards = Array.from(document.querySelectorAll('[data-theme-preview-card="1"]'));
    const applyButtons = Array.from(document.querySelectorAll('[data-theme-apply="1"]'));
    const htmxTarget = <?php echo json_encode((string) $temas_hx_target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || '#config-seccion';
    if (!cards.length) return;
    let previewCommitted = false;

    const vars = [
        '--color-primary',
        '--color-secondary',
        '--color-tertiary',
        '--color-neutral',
        '--color-surface',
        '--font-body',
        '--font-display',
        '--font-label',
        '--radius-sm',
        '--radius-md',
        '--radius-lg',
        '--sidebar-clickup-bg',
        '--sidebar-clickup-content',
        '--sidebar-clickup-divider',
        '--sidebar-clickup-button-bg',
        '--sidebar-clickup-button-content',
        '--sidebar-clickup-button-hover-bg',
        '--sidebar-clickup-button-hover-content',
        '--sidebar-clickup-button-active-bg',
        '--sidebar-clickup-button-active-content',
        '--sidebar-clickup-active-accent',
        '--sidebar-clickup-active-content'
    ];

    const snapshot = {
        values: Object.fromEntries(vars.map((name) => [name, root.style.getPropertyValue(name)])),
        fontsHref: (document.getElementById('theme-fonts-link') || {}).href || '',
        logoColor: document.body ? document.body.style.getPropertyValue('--crm-logo-color') : ''
    };

    const reloadCurrentAdminView = function () {
        const url = new URL(window.location.href);
        url.searchParams.set('_theme_refresh', String(Date.now()));
        if (window.CoreConfigSpa && typeof window.CoreConfigSpa.reloadCurrentSection === 'function') {
            const studioSlug = url.searchParams.get('studio_slug') || '';
            if (window.CoreConfigSpa.reloadCurrentSection('configuracion_temas', {
                _theme_refresh: url.searchParams.get('_theme_refresh'),
                studio_slug: studioSlug
            })) {
                return;
            }
        }
        // Fallback técnico para páginas servidas sin HTMX.
        window.location.href = url.toString();
    };

    const pickLogoColor = function (tertiary, primary) {
        const hex = String(tertiary || '').trim();
        if (!/^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(hex)) return String(primary || tertiary || '');
        let normalized = hex;
        if (normalized.length === 4) {
            normalized = '#' + normalized[1] + normalized[1] + normalized[2] + normalized[2] + normalized[3] + normalized[3];
        }
        const r = parseInt(normalized.slice(1, 3), 16);
        const g = parseInt(normalized.slice(3, 5), 16);
        const b = parseInt(normalized.slice(5, 7), 16);
        const lum = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
        return lum > 0.72 ? String(primary || tertiary || '') : String(tertiary || primary || '');
    };

    const setFontsHref = function (href) {
        if (!href) return;
        let link = document.getElementById('theme-fonts-link');
        if (!link) {
            link = document.createElement('link');
            link.id = 'theme-fonts-link';
            link.rel = 'stylesheet';
            document.head.appendChild(link);
        }
        if (link.getAttribute('href') !== href) {
            link.setAttribute('href', href);
        }
    };

    const applyPreview = function (node) {
        const map = {
            '--color-primary': node.dataset.themePrimary,
            '--color-secondary': node.dataset.themeSecondary,
            '--color-tertiary': node.dataset.themeTertiary,
            '--color-neutral': node.dataset.themeNeutral,
            '--color-surface': node.dataset.themeSurface,
            '--font-body': node.dataset.themeFontBody,
            '--font-display': node.dataset.themeFontDisplay,
            '--font-label': node.dataset.themeFontLabel,
            '--radius-sm': node.dataset.themeRadiusSm,
            '--radius-md': node.dataset.themeRadiusMd,
            '--radius-lg': node.dataset.themeRadiusLg,
            '--sidebar-clickup-bg': node.dataset.sidebarBackground,
            '--sidebar-clickup-content': node.dataset.sidebarContent,
            '--sidebar-clickup-divider': node.dataset.sidebarDivider,
            '--sidebar-clickup-button-bg': node.dataset.sidebarButtonBackground,
            '--sidebar-clickup-button-content': node.dataset.sidebarButtonContent,
            '--sidebar-clickup-button-hover-bg': node.dataset.sidebarButtonHoverBackground,
            '--sidebar-clickup-button-hover-content': node.dataset.sidebarButtonHoverContent,
            '--sidebar-clickup-button-active-bg': node.dataset.sidebarButtonActiveBackground,
            '--sidebar-clickup-button-active-content': node.dataset.sidebarButtonActiveContent,
            '--sidebar-clickup-active-accent': node.dataset.sidebarActiveBackground,
            '--sidebar-clickup-active-content': node.dataset.sidebarActiveContent
        };
        Object.entries(map).forEach(([name, value]) => {
            if (value) root.style.setProperty(name, value);
        });
        setFontsHref(node.dataset.themeFontsHref || '');
        document.body.style.setProperty('--crm-logo-color', pickLogoColor(node.dataset.themeTertiary, node.dataset.themePrimary));
    };

    const restorePreview = function () {
        if (previewCommitted) return;
        Object.entries(snapshot.values).forEach(([name, value]) => root.style.setProperty(name, value || ''));
        if (snapshot.fontsHref) setFontsHref(snapshot.fontsHref);
        if (document.body) {
            document.body.style.setProperty('--crm-logo-color', snapshot.logoColor || '');
        }
    };

    cards.forEach((card) => {
        card.addEventListener('mouseenter', () => applyPreview(card));
        card.addEventListener('focusin', () => applyPreview(card));
        card.addEventListener('mouseleave', restorePreview);
        card.addEventListener('focusout', restorePreview);
    });

    applyButtons.forEach((button) => {
        button.addEventListener('click', async () => {
            const slug = button.getAttribute('data-apply-slug') || '';
            if (!slug) return;
            button.disabled = true;
            const originalText = button.textContent;
            button.textContent = 'Aplicando...';
            try {
                const response = await fetch('actions/usuarios/save_setting.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ key: 'theme_slug', value: slug })
                });
                const payload = await response.json();
                if (!response.ok || !payload?.ok) throw new Error(payload?.error || 'No se pudo aplicar el tema.');
                const card = button.closest('[data-theme-preview-card="1"]');
                previewCommitted = true;
                if (payload.theme_runtime && window.CoreThemeRuntime?.apply) {
                    window.CoreThemeRuntime.apply(payload.theme_runtime);
                } else if (card) {
                    applyPreview(card);
                }
                reloadCurrentAdminView();
            } catch (error) {
                button.disabled = false;
                button.textContent = originalText;
                window.CorePines?.toast?.(error?.message || 'No se pudo aplicar el tema.', 'error');
            }
        });
    });
})();
</script>
