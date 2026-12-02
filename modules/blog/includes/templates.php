<?php
/**
 * BLOG · Plantillas de diseño predefinidas.
 *
 * Cada plantilla es un preset de tema (colores/fuentes/fondo) + estilo de
 * tarjeta, pensado para aplicarse sobre un blog y luego seguir editándolo a
 * mano en Diseño (blog_design). Solo describe los campos que DIFIEREN de
 * bg_theme_defaults()/bg_layout_defaults(); bg_apply_template() rellena el
 * resto con lo que ya tuviera el blog.
 */

if (!function_exists('bg_templates')) {
    function bg_templates(): array {
        return [
            'minimal_light' => [
                'name'  => 'Minimalista claro',
                'desc'  => 'Blanco y negro, mucho aire, tipografía limpia.',
                'theme' => [
                    'primary' => '#111827', 'secondary' => '#6b7280',
                    'bg' => '#ffffff', 'surface' => '#f9fafb', 'text' => '#111827', 'muted' => '#6b7280',
                    'font_head' => 'Inter', 'font_body' => 'Inter', 'radius' => '10px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'editorial_dark' => [
                'name'  => 'Editorial oscuro',
                'desc'  => 'Fondo negro, acentos ámbar, look de revista nocturna.',
                'theme' => [
                    'primary' => '#f97316', 'secondary' => '#fbbf24',
                    'bg' => '#0a0a0a', 'surface' => '#1a1a1a', 'text' => '#f5f5f5', 'muted' => '#a3a3a3',
                    'font_head' => 'Playfair Display', 'font_body' => 'Inter', 'radius' => '4px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'magazine_color' => [
                'name'  => 'Revista vibrante',
                'desc'  => 'Rosa y ámbar sobre degradado suave, tarjetas redondeadas.',
                'theme' => [
                    'primary' => '#e11d48', 'secondary' => '#f59e0b',
                    'bg' => '#fff7ed', 'surface' => '#ffffff', 'text' => '#1c1917', 'muted' => '#78716c',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '18px',
                    'bg_type' => 'gradient', 'bg_color2' => '#ffedd5', 'bg_grad_dir' => '135deg',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'corporate_blue' => [
                'name'  => 'Corporativo azul',
                'desc'  => 'Sobrio y profesional, tarjetas en lista.',
                'theme' => [
                    'primary' => '#2563eb', 'secondary' => '#0ea5e9',
                    'bg' => '#f8fafc', 'surface' => '#ffffff', 'text' => '#0f172a', 'muted' => '#64748b',
                    'font_head' => 'Inter', 'font_body' => 'Inter', 'radius' => '8px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'list'],
            ],
            'neon_night' => [
                'name'  => 'Neón noche',
                'desc'  => 'Morado y cian sobre degradado oscuro, muy llamativo.',
                'theme' => [
                    'primary' => '#a855f7', 'secondary' => '#22d3ee',
                    'bg' => '#0b0414', 'surface' => '#170a29', 'text' => '#f5f3ff', 'muted' => '#c4b5fd',
                    'font_head' => 'Outfit', 'font_body' => 'Inter', 'radius' => '20px',
                    'bg_type' => 'gradient', 'bg_color2' => '#1e0a3c', 'bg_grad_dir' => '135deg',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'nature_green' => [
                'name'  => 'Natural verde',
                'desc'  => 'Tonos verdes cálidos, ideal para blogs de bienestar o eco.',
                'theme' => [
                    'primary' => '#16a34a', 'secondary' => '#84cc16',
                    'bg' => '#f7faf5', 'surface' => '#ffffff', 'text' => '#14532d', 'muted' => '#57715a',
                    'font_head' => 'Merriweather', 'font_body' => 'Inter', 'radius' => '14px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'bold_pink' => [
                'name'  => 'Creativo rosa',
                'desc'  => 'Rosa y violeta con esquinas muy redondeadas, tono desenfadado.',
                'theme' => [
                    'primary' => '#ec4899', 'secondary' => '#8b5cf6',
                    'bg' => '#fdf2f8', 'surface' => '#ffffff', 'text' => '#1f2937', 'muted' => '#6b7280',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '24px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'high_contrast' => [
                'name'  => 'Alto contraste',
                'desc'  => 'Negro y amarillo, esquinas rectas, máxima legibilidad.',
                'theme' => [
                    'primary' => '#facc15', 'secondary' => '#ffffff',
                    'bg' => '#000000', 'surface' => '#121212', 'text' => '#ffffff', 'muted' => '#9ca3af',
                    'font_head' => 'Arial', 'font_body' => 'Arial', 'radius' => '0px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'pastel_soft' => [
                'name'  => 'Pastel suave',
                'desc'  => 'Lavanda y rosa muy claros, aspecto delicado y ligero.',
                'theme' => [
                    'primary' => '#a78bfa', 'secondary' => '#f9a8d4',
                    'bg' => '#faf5ff', 'surface' => '#ffffff', 'text' => '#4c1d95', 'muted' => '#9d8bb0',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '16px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'vintage_sepia' => [
                'name'  => 'Vintage sepia',
                'desc'  => 'Marrones cálidos y tipografía serif, look de papel antiguo.',
                'theme' => [
                    'primary' => '#92400e', 'secondary' => '#b45309',
                    'bg' => '#f5ecdc', 'surface' => '#fffaf0', 'text' => '#3f2d1c', 'muted' => '#8a7358',
                    'font_head' => 'Merriweather', 'font_body' => 'Georgia', 'radius' => '6px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'list'],
            ],
            'tech_bluedark' => [
                'name'  => 'Tecnológico azul oscuro',
                'desc'  => 'Azul marino profundo con acentos cian, estilo SaaS/dev.',
                'theme' => [
                    'primary' => '#38bdf8', 'secondary' => '#818cf8',
                    'bg' => '#0f172a', 'surface' => '#1e293b', 'text' => '#e2e8f0', 'muted' => '#94a3b8',
                    'font_head' => 'Outfit', 'font_body' => 'Inter', 'radius' => '10px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'luxury_gold' => [
                'name'  => 'Lujo dorado',
                'desc'  => 'Negro y dorado, elegante y sobrio, esquinas rectas.',
                'theme' => [
                    'primary' => '#d4af37', 'secondary' => '#8c7327',
                    'bg' => '#111111', 'surface' => '#1c1c1c', 'text' => '#f5f1e6', 'muted' => '#a89f8a',
                    'font_head' => 'Playfair Display', 'font_body' => 'Inter', 'radius' => '2px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'list'],
            ],
            'ocean_teal' => [
                'name'  => 'Océano turquesa',
                'desc'  => 'Degradado azul-turquesa, fresco y luminoso.',
                'theme' => [
                    'primary' => '#0d9488', 'secondary' => '#0ea5e9',
                    'bg' => '#ecfeff', 'surface' => '#ffffff', 'text' => '#134e4a', 'muted' => '#5f8f8a',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '16px',
                    'bg_type' => 'gradient', 'bg_color2' => '#cffafe', 'bg_grad_dir' => '180deg',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'autumn_warm' => [
                'name'  => 'Otoño cálido',
                'desc'  => 'Naranjas y marrones cálidos, ambiente acogedor.',
                'theme' => [
                    'primary' => '#c2410c', 'secondary' => '#a16207',
                    'bg' => '#fef3e2', 'surface' => '#fffaf3', 'text' => '#431407', 'muted' => '#8a6a52',
                    'font_head' => 'Merriweather', 'font_body' => 'Inter', 'radius' => '12px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid'],
            ],
            'monochrome_gray' => [
                'name'  => 'Monocromo gris',
                'desc'  => 'Escala de grises pura, muy neutro y versátil.',
                'theme' => [
                    'primary' => '#374151', 'secondary' => '#9ca3af',
                    'bg' => '#f3f4f6', 'surface' => '#ffffff', 'text' => '#111827', 'muted' => '#6b7280',
                    'font_head' => 'Inter', 'font_body' => 'Inter', 'radius' => '8px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'list'],
            ],
            'sunset_gradient' => [
                'name'  => 'Atardecer degradado',
                'desc'  => 'Degradado rosa-naranja de fondo completo, muy expresivo.',
                'theme' => [
                    'primary' => '#f43f5e', 'secondary' => '#fb923c',
                    'bg' => '#7c2d12', 'surface' => '#fff7ed', 'text' => '#431407', 'muted' => '#9a5b3a',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '20px',
                    'bg_type' => 'gradient', 'bg_color2' => '#f43f5e', 'bg_grad_dir' => '135deg',
                ],
                'layout' => ['card_style' => 'grid'],
            ],

            // ── Formatos estructurales: no solo cambian el color, cambian qué
            // elementos se muestran y cómo se organiza la portada ──────────────
            'lista_compacta' => [
                'name'  => 'Lista compacta',
                'desc'  => 'Formato lista sin extracto ni autor: solo título, fecha y like, muy denso y rápido de escanear.',
                'theme' => [
                    'primary' => '#4338ca', 'secondary' => '#64748b',
                    'bg' => '#f1f5f9', 'surface' => '#ffffff', 'text' => '#1e1b4b', 'muted' => '#64748b',
                    'font_head' => 'Inter', 'font_body' => 'Inter', 'radius' => '6px',
                    'bg_type' => 'color',
                ],
                'layout' => [
                    'card_style' => 'list', 'show_excerpt' => false, 'show_author' => false,
                    'show_hashtags' => false, 'show_views' => false, 'posts_per_page' => 12,
                ],
            ],
            'lista_editorial_oscura' => [
                'name'  => 'Lista editorial oscura',
                'desc'  => 'Formato lista con foto grande a la izquierda sobre fondo oscuro cálido, estilo diario digital.',
                'theme' => [
                    'primary' => '#f59e0b', 'secondary' => '#ef4444',
                    'bg' => '#1c1917', 'surface' => '#292524', 'text' => '#fafaf9', 'muted' => '#a8a29e',
                    'font_head' => 'Playfair Display', 'font_body' => 'Inter', 'radius' => '14px',
                    'bg_type' => 'color',
                ],
                'layout' => [
                    'card_style' => 'list', 'show_excerpt' => true, 'show_author' => true,
                    'show_date' => true, 'posts_per_page' => 8,
                ],
            ],
            'revista_bloques' => [
                'name'  => 'Revista con secciones',
                'desc'  => 'Añade un titular y una nota al pie alrededor de los posts, como una portada de revista con secciones.',
                'theme' => [
                    'primary' => '#dc2626', 'secondary' => '#1d4ed8',
                    'bg' => '#fafafa', 'surface' => '#ffffff', 'text' => '#18181b', 'muted' => '#71717a',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '14px',
                    'bg_type' => 'color',
                ],
                'layout' => [
                    'card_style' => 'grid', 'show_cover_header' => true, 'show_categories_nav' => true,
                    'header_blocks' => [['type' => 'heading', 'text' => 'Lo último']],
                    'footer_blocks' => [
                        ['type' => 'divider', 'text' => ''],
                        ['type' => 'text', 'text' => '¿Quieres más? Vuelve pronto para nuevos artículos.'],
                    ],
                ],
            ],
            'minimal_esencial' => [
                'name'  => 'Solo lo esencial',
                'desc'  => 'Sin categorías, autor ni fecha: únicamente título, extracto y like, lo más limpio posible.',
                'theme' => [
                    'primary' => '#059669', 'secondary' => '#34d399',
                    'bg' => '#ffffff', 'surface' => '#f1fdf6', 'text' => '#052e1c', 'muted' => '#6b8f7c',
                    'font_head' => 'Inter', 'font_body' => 'Inter', 'radius' => '12px',
                    'bg_type' => 'color',
                ],
                'layout' => [
                    'card_style' => 'grid', 'show_categories_nav' => false, 'show_author' => false,
                    'show_date' => false, 'show_views' => false, 'show_hashtags' => false, 'show_share' => false,
                ],
            ],
            'completo_social' => [
                'name'  => 'Completo y social',
                'desc'  => 'Todos los datos visibles y todos los canales de compartir activos, pensado para maximizar difusión.',
                'theme' => [
                    'primary' => '#7c3aed', 'secondary' => '#db2777',
                    'bg' => '#fdfbff', 'surface' => '#ffffff', 'text' => '#2e1065', 'muted' => '#7c6f99',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '14px',
                    'bg_type' => 'color',
                ],
                'layout' => [
                    'card_style' => 'grid', 'show_cover_header' => true, 'show_categories_nav' => true,
                    'show_excerpt' => true, 'show_hashtags' => true, 'show_author' => true, 'show_date' => true,
                    'show_likes' => true, 'show_share' => true, 'show_views' => true,
                    'share_channels' => ['whatsapp', 'facebook', 'twitter', 'email', 'copy'], 'posts_per_page' => 9,
                ],
            ],
            'sin_cabecera' => [
                'name'  => 'Sin cabecera',
                'desc'  => 'Va directo a los posts, sin título ni subtítulo de portada: ideal para embeber en una web que ya tiene su propia cabecera.',
                'theme' => [
                    'primary' => '#0f766e', 'secondary' => '#f59e0b',
                    'bg' => '#ffffff', 'surface' => '#f4fbfa', 'text' => '#0c2a26', 'muted' => '#5f7d78',
                    'font_head' => 'Inter', 'font_body' => 'Inter', 'radius' => '10px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid', 'show_cover_header' => false],
            ],

            // ── Inspiradas en referencias visuales del usuario (portfolios,
            // agencias y editoriales oscuras, streetwear, revista de viajes) ──
            'portfolio_oscuro' => [
                'name'  => 'Portfolio creativo oscuro',
                'desc'  => 'Negro casi puro con degradado naranja-óxido de fondo, tipografía muy grande y tarjetas redondeadas: aire de portfolio de estudio creativo.',
                'theme' => [
                    'primary' => '#f4511e', 'secondary' => '#7c2d12',
                    'bg' => '#0d0d0d', 'surface' => '#181818', 'text' => '#f5f5f5', 'muted' => '#a3a3a3',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '18px',
                    'bg_type' => 'gradient', 'bg_color2' => '#3b0a02', 'bg_grad_dir' => '135deg',
                ],
                'layout' => ['card_style' => 'grid', 'show_categories_nav' => true, 'show_author' => true, 'posts_per_page' => 6],
            ],
            'agencia_impacto' => [
                'name'  => 'Agencia con impacto',
                'desc'  => 'Fondo negro con resplandor naranja radial y tarjetas en lista tipo panel de resultados, estilo agencia/estudio con datos.',
                'theme' => [
                    'primary' => '#ff6a00', 'secondary' => '#111111',
                    'bg' => '#0a0a0a', 'surface' => '#161616', 'text' => '#ffffff', 'muted' => '#9c9c9c',
                    'font_head' => 'Outfit', 'font_body' => 'Inter', 'radius' => '10px',
                    'bg_type' => 'gradient', 'bg_color2' => '#2a0a00', 'bg_grad_dir' => 'radial',
                ],
                'layout' => ['card_style' => 'list', 'show_hashtags' => false, 'show_views' => true],
            ],
            'cartel_monocromo' => [
                'name'  => 'Cartel musical monocromo',
                'desc'  => 'Blanco y negro puro, tipografía condensada muy grande, esquinas rectas: look de cartel editorial/musical de alto contraste.',
                'theme' => [
                    'primary' => '#ffffff', 'secondary' => '#000000',
                    'bg' => '#000000', 'surface' => '#111111', 'text' => '#ffffff', 'muted' => '#8a8a8a',
                    'font_head' => 'Oswald', 'font_body' => 'Inter', 'radius' => '0px',
                    'bg_type' => 'color',
                ],
                'layout' => [
                    'card_style' => 'list', 'show_excerpt' => false, 'show_author' => false,
                    'show_categories_nav' => false, 'show_date' => false, 'posts_per_page' => 5,
                ],
            ],
            'streetwear_urbano' => [
                'name'  => 'Streetwear urbano azul',
                'desc'  => 'Crema y azul eléctrico con tipografía condensada en mayúsculas y esquinas casi rectas: estética de marca de ropa urbana.',
                'theme' => [
                    'primary' => '#1a3fd6', 'secondary' => '#0a0a0a',
                    'bg' => '#f5f1e6', 'surface' => '#ffffff', 'text' => '#0a0a0a', 'muted' => '#6b6558',
                    'font_head' => 'Oswald', 'font_body' => 'Inter', 'radius' => '2px',
                    'bg_type' => 'color',
                ],
                'layout' => ['card_style' => 'grid', 'show_categories_nav' => true, 'posts_per_page' => 9],
            ],
            'revista_viajes' => [
                'name'  => 'Revista de viajes',
                'desc'  => 'Crema neutro y tarjetas de foto grande con categorías destacadas, más una franja final invitando a suscribirse: estilo revista/blog editorial.',
                'theme' => [
                    'primary' => '#111827', 'secondary' => '#a8a29e',
                    'bg' => '#f7f5f2', 'surface' => '#ffffff', 'text' => '#1c1917', 'muted' => '#78716c',
                    'font_head' => 'Poppins', 'font_body' => 'Inter', 'radius' => '14px',
                    'bg_type' => 'color',
                ],
                'layout' => [
                    'card_style' => 'grid', 'show_categories_nav' => true, 'show_author' => true, 'show_date' => true,
                    'posts_per_page' => 9,
                    'footer_blocks' => [
                        ['type' => 'divider', 'text' => ''],
                        ['type' => 'heading', 'text' => 'Suscríbete a nuestro boletín'],
                        ['type' => 'text', 'text' => 'Recibe las novedades directamente en tu correo.'],
                    ],
                ],
            ],
        ];
    }

    /** Plantilla por clave, o null si no existe. */
    function bg_template(string $key): ?array {
        $t = bg_templates();
        return $t[$key] ?? null;
    }

    /**
     * Aplica una plantilla sobre el tema/estructura actual del blog: SOLO
     * sobrescribe los campos que la plantilla define (colores, fuentes, fondo,
     * radio, estilo de tarjeta); respeta todo lo demás (textos de portada,
     * elementos visibles, canales de compartir, bloques…) para que el usuario
     * pueda seguir afinándolo en Diseño sin perder su configuración de
     * contenido. Fuerza modo manual: una plantilla es una elección explícita,
     * no debe sobrescribirse en el siguiente "Analizar web".
     */
    function bg_apply_template(array $blog, string $key): ?array {
        $tpl = bg_template($key);
        if (!$tpl) return null;

        $theme = array_merge(bg_theme($blog), (array)$tpl['theme']);
        $theme['mode'] = 'manual';
        $layout = array_merge(bg_layout($blog), (array)$tpl['layout']);

        return ['theme' => $theme, 'layout' => $layout];
    }
}
