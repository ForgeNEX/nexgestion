(function () {
    if (window.CRMECharts) {
        return;
    }

    const registry = new Map();
    let seq = 0;
    let assetLoadPromise = null;
    let viewportObserver = null;
    const STYLE_ID = 'crm-echarts-overrides';

    const readCssVar = function (name, fallback) {
        try {
            const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
            return value || fallback;
        } catch (_) {
            return fallback;
        }
    };

    /* -----------------------------------------------------------------------
     * Paleta de serie: una sola, derivada de tokens Theme V2.
     *
     * Un <canvas> no resuelve `var()`, asi que hasta ahora cada vista repetia
     * literales hexadecimales en su configuracion y el resultado era un
     * arcoiris por posicion: la serie 2 salia morada, la 4 ambar y la 5 roja
     * solo por ser la segunda, la cuarta y la quinta. Un color no puede
     * significar "vas el cuarto".
     *
     * Aqui se resuelven los tokens UNA vez y se ofrecen por NOMBRE
     * (`accent`, `positive`, `attention`, `negative`, `neutral`, `muted`,
     * `ink`) mas una rampa de un solo matiz. Las vistas piden intencion, no
     * hexadecimales, y un cambio de tema arrastra a todos los graficos.
     * -------------------------------------------------------------------- */

    /** Convierte un color CSS resuelto (#rgb, #rrggbb o rgb()) en [r,g,b]. */
    const toRgb = function (value) {
        const text = String(value || '').trim();
        const short = text.match(/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i);
        if (short) {
            return [
                parseInt(short[1] + short[1], 16),
                parseInt(short[2] + short[2], 16),
                parseInt(short[3] + short[3], 16)
            ];
        }
        const full = text.match(/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i);
        if (full) {
            return [parseInt(full[1], 16), parseInt(full[2], 16), parseInt(full[3], 16)];
        }
        const rgb = text.match(/rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/i);
        if (rgb) {
            return [Math.round(Number(rgb[1])), Math.round(Number(rgb[2])), Math.round(Number(rgb[3]))];
        }
        return null;
    };

    const toHex = function (rgb) {
        return '#' + rgb.map(function (channel) {
            const clamped = Math.max(0, Math.min(255, Math.round(channel)));
            return (clamped < 16 ? '0' : '') + clamped.toString(16);
        }).join('').toUpperCase();
    };

    /** Mezcla `color` con `towards`; `ratio` 1 = color intacto, 0 = `towards`. */
    const mix = function (color, towards, ratio) {
        const from = toRgb(color);
        const to = toRgb(towards);
        if (!from || !to) {
            return color;
        }
        const weight = Math.max(0, Math.min(1, ratio));
        return toHex([0, 1, 2].map(function (index) {
            return (from[index] * weight) + (to[index] * (1 - weight));
        }));
    };

    /**
     * Rampa de UN solo matiz, de intenso a claro, con tantos pasos como haga
     * falta y con `from`/`to` como proporcion de `base` que conserva cada
     * extremo. Distingue categorias sin fingir que una es buena y otra mala:
     * es el mismo recurso que ya usaba el donut de "Clientes por tipo".
     */
    const rampBetween = function (base, towards, count, from, to) {
        const steps = Math.max(0, count);
        if (steps === 0) {
            return [];
        }
        if (steps === 1) {
            return [mix(base, towards, from)];
        }
        const out = [];
        for (let index = 0; index < steps; index += 1) {
            out.push(mix(base, towards, from + ((to - from) * (index / (steps - 1)))));
        }
        return out;
    };

    /* Rampa completa: del tono pleno al 42%, que sigue siendo legible sobre la
       superficie de tarjeta. Es la que pide una vista con `colors: ['ramp']`. */
    const ramp = function (base, towards, count) {
        return rampBetween(base, towards, count, 1, 0.42);
    };

    const resolveTheme = function () {
        const text = readCssVar('--color-primary', '#0f172a');
        const surface = readCssVar('--ds-component-chart-tooltipbackground', readCssVar('--color-surface', '#ffffff'));
        const accent = readCssVar('--ds-component-chart-seriesprimary', readCssVar('--ds-semantic-data-series-1', readCssVar('--color-tertiary', '#3b82f6')));
        const muted = readCssVar('--ds-component-chart-axis', readCssVar('--ds-semantic-data-axis', readCssVar('--color-secondary', '#64748b')));
        const tones = {
            // El acento de marca, para la serie principal o el valor destacado.
            accent: accent,
            primary: accent,
            // Grises: lo que solo esta ahi para dar contexto.
            neutral: readCssVar('--ds-semantic-content-tertiary', muted),
            muted: muted,
            ink: readCssVar('--ds-semantic-content-primary', text),
            // Estado: los tokens semanticos que ya usa el resto de la interfaz.
            positive: readCssVar('--ds-semantic-status-success', readCssVar('--ds-component-chart-seriespositive', '#16794A')),
            success: readCssVar('--ds-semantic-status-success', readCssVar('--ds-component-chart-seriespositive', '#16794A')),
            attention: readCssVar('--ds-semantic-status-warning', readCssVar('--ds-component-chart-seriesattention', '#A15C07')),
            warning: readCssVar('--ds-semantic-status-warning', readCssVar('--ds-component-chart-seriesattention', '#A15C07')),
            negative: readCssVar('--ds-semantic-status-danger', readCssVar('--ds-component-chart-seriesnegative', '#C43737')),
            danger: readCssVar('--ds-semantic-status-danger', readCssVar('--ds-component-chart-seriesnegative', '#C43737')),
            info: readCssVar('--ds-semantic-status-info', accent),
            special: readCssVar('--ds-semantic-status-special', accent)
        };
        return {
            text: text,
            muted: muted,
            surface: surface,
            border: readCssVar('--ds-component-chart-grid', readCssVar('--ds-semantic-data-grid', '#e2e8f0')),
            tones: tones,
            ramp: function (count) {
                return ramp(accent, surface, count);
            },
            /**
             * Paleta por defecto: la serie principal lleva el acento y el resto
             * cae en la rampa del MISMO matiz. Antes eran cinco colores sueltos
             * repartidos por indice.
             */
            paletteFor: function (count) {
                const slots = Math.max(1, count);
                if (slots === 1) {
                    return [accent];
                }
                return [accent].concat(rampBetween(accent, surface, slots - 1, 0.62, 0.36));
            },
            palette: [accent].concat(rampBetween(accent, surface, 4, 0.62, 0.36))
        };
    };

    /**
     * Resuelve la lista `colors` de una vista. Acepta nombres de token
     * (`accent`, `positive`, `negative`, `attention`, `neutral`, `muted`,
     * `ink`, `info`, `special`), el valor especial `ramp` -una rampa de un
     * matiz dimensionada al numero de series- y, por compatibilidad, cualquier
     * color literal que una vista siga declarando.
     */
    const resolvePalette = function (requested, theme, slots) {
        if (!Array.isArray(requested) || requested.length === 0) {
            return theme.paletteFor(slots);
        }
        if (requested.length === 1 && String(requested[0]).toLowerCase() === 'ramp') {
            return theme.ramp(slots);
        }
        return requested.map(function (entry) {
            const key = String(entry || '').trim().toLowerCase();
            return Object.prototype.hasOwnProperty.call(theme.tones, key) ? theme.tones[key] : entry;
        });
    };

    const ensureStyles = function () {
        if (document.getElementById(STYLE_ID)) {
            return;
        }
        const style = document.createElement('style');
        style.id = STYLE_ID;
        style.textContent = [
            '[data-crm-chart="echarts"] { width: 100%; min-height: 280px; }',
            '[data-crm-chart="echarts"][data-crm-chart-fill="1"] { height: auto; min-height: 120px; flex: 1 1 auto; }',
            '[data-crm-chart="echarts"] > div { overflow: visible !important; }'
        ].join('\n');
        document.head.appendChild(style);
    };

    const ensureId = function (el) {
        if (!el) {
            return '';
        }
        if (!el.id) {
            seq += 1;
            el.id = 'crm-echart-' + seq;
        }
        return el.id;
    };

    const parseConfig = function (node) {
        const raw = String(node.getAttribute('data-chart-config') || '').trim();
        if (!raw) {
            return null;
        }
        try {
            return JSON.parse(raw);
        } catch (error) {
            console.error('CRMECharts config JSON inválido', error);
            return null;
        }
    };

    const collectChartNodes = function (root) {
        if (!(root instanceof HTMLElement)) {
            return [];
        }
        const nodes = [];
        if (root.matches('[data-crm-chart="echarts"]')) {
            nodes.push(root);
        }
        return nodes.concat(Array.from(root.querySelectorAll('[data-crm-chart="echarts"]')));
    };

    const clone = function (value) {
        try {
            return JSON.parse(JSON.stringify(value));
        } catch (_) {
            return value;
        }
    };

    const toFiniteNumber = function (value, fallback) {
        const n = Number(value);
        return Number.isFinite(n) ? n : (fallback || 0);
    };

    const normalizeCategories = function (config) {
        if (Array.isArray(config.categories) && config.categories.length > 0) {
            return config.categories.map(function (item, index) {
                return item === null || typeof item === 'undefined' ? ('Item ' + (index + 1)) : String(item);
            });
        }
        if (Array.isArray(config.labels) && config.labels.length > 0) {
            return config.labels.map(function (item, index) {
                return item === null || typeof item === 'undefined' ? ('Item ' + (index + 1)) : String(item);
            });
        }
        const xaxis = config.xaxis && typeof config.xaxis === 'object' ? config.xaxis : {};
        const categories = Array.isArray(xaxis.categories) ? xaxis.categories : [];
        return categories.map(function (item, index) {
            return item === null || typeof item === 'undefined' ? ('Item ' + (index + 1)) : String(item);
        });
    };

    const normalizeSeries = function (config, type) {
        const rawSeries = Array.isArray(config.series) ? config.series : [];
        if (type === 'radialBar') {
            return rawSeries.map(function (item) {
                return toFiniteNumber(item, 0);
            });
        }
        if (type === 'heatmap') {
            return rawSeries.map(function (entry, index) {
                const safeEntry = entry && typeof entry === 'object' ? entry : {};
                const data = Array.isArray(safeEntry.data) ? safeEntry.data.map(function (point) {
                    const safePoint = point && typeof point === 'object' ? point : {};
                    return {
                        x: String(safePoint.x || ''),
                        y: toFiniteNumber(safePoint.y ?? safePoint.value, 0)
                    };
                }) : [];
                return {
                    name: String(safeEntry.name || ('Serie ' + (index + 1))),
                    data: data
                };
            });
        }
        if (type === 'treemap') {
            const first = rawSeries.length > 0 && rawSeries[0] && typeof rawSeries[0] === 'object' ? rawSeries[0] : {};
            const data = Array.isArray(first.data) ? first.data : [];
            return data.map(function (item, index) {
                const safeItem = item && typeof item === 'object' ? item : {};
                return {
                    name: String(safeItem.x || safeItem.name || ('Item ' + (index + 1))),
                    value: toFiniteNumber(safeItem.y ?? safeItem.value, 0)
                };
            });
        }
        if (['pie', 'donut'].includes(type)) {
            const first = rawSeries.length > 0 ? rawSeries[0] : [];
            const flat = Array.isArray(first) ? first : rawSeries;
            return flat.map(function (item) {
                return toFiniteNumber(item, 0);
            });
        }
        return rawSeries.map(function (entry, index) {
            const safeEntry = entry && typeof entry === 'object' ? entry : {};
            const data = Array.isArray(safeEntry.data) ? safeEntry.data.map(function (point) {
                if (point && typeof point === 'object' && !Array.isArray(point)) {
                    if (Object.prototype.hasOwnProperty.call(point, 'value')) {
                        return toFiniteNumber(point.value, 0);
                    }
                    if (Object.prototype.hasOwnProperty.call(point, 'y')) {
                        return toFiniteNumber(point.y, 0);
                    }
                }
                return toFiniteNumber(point, 0);
            }) : [];
            return {
                name: String(safeEntry.name || ('Serie ' + (index + 1))),
                type: String(safeEntry.type || type),
                stack: safeEntry.stack ? String(safeEntry.stack) : undefined,
                smooth: !!safeEntry.smooth,
                areaStyle: safeEntry.areaStyle && typeof safeEntry.areaStyle === 'object'
                    ? safeEntry.areaStyle
                    : (safeEntry.type === 'area' || type === 'area' ? {} : undefined),
                lineStyle: safeEntry.lineStyle && typeof safeEntry.lineStyle === 'object' ? safeEntry.lineStyle : undefined,
                symbol: typeof safeEntry.symbol === 'string' ? safeEntry.symbol : undefined,
                symbolSize: Number.isFinite(Number(safeEntry.symbolSize)) ? Number(safeEntry.symbolSize) : undefined,
                barMaxWidth: Number.isFinite(Number(safeEntry.barMaxWidth)) ? Number(safeEntry.barMaxWidth) : undefined,
                emphasis: safeEntry.emphasis && typeof safeEntry.emphasis === 'object' ? safeEntry.emphasis : undefined,
                itemStyle: safeEntry.itemStyle && typeof safeEntry.itemStyle === 'object' ? safeEntry.itemStyle : undefined,
                data: data
            };
        });
    };

    const buildOption = function (config) {
        const safeConfig = clone(config || {}) || {};
        const theme = resolveTheme();
        const chart = safeConfig.chart && typeof safeConfig.chart === 'object' ? safeConfig.chart : {};
        const plotOptions = safeConfig.plotOptions && typeof safeConfig.plotOptions === 'object' ? safeConfig.plotOptions : {};
        const barOptions = plotOptions.bar && typeof plotOptions.bar === 'object' ? plotOptions.bar : {};
        const type = String(safeConfig.type || chart.type || 'line');
        const categories = normalizeCategories(safeConfig);
        const series = normalizeSeries(safeConfig, type);
        const height = toFiniteNumber(safeConfig.height || chart.height, 280);
        const isHorizontalBar = type === 'bar' && !!barOptions.horizontal;
        const showLabels = !!(safeConfig.dataLabels && safeConfig.dataLabels.enabled);
        const borderRadius = toFiniteNumber(barOptions.borderRadius, 0);
        const colorPalette = resolvePalette(safeConfig.colors, theme, Math.max(series.length, categories.length > 0 && ['pie', 'donut'].includes(type) ? categories.length : 1));
        const legendConfig = safeConfig.legend && typeof safeConfig.legend === 'object' ? safeConfig.legend : {};
        const base = {
            animation: true,
            color: colorPalette,
            backgroundColor: 'transparent',
            textStyle: {
                color: theme.text,
                fontFamily: 'inherit'
            },
            grid: {
                top: 36,
                left: 28,
                right: 20,
                bottom: 24,
                containLabel: true
            },
            legend: {
                show: legendConfig.show !== false,
                top: legendConfig.position === 'bottom' ? 'bottom' : 0,
                textStyle: {
                    color: theme.muted
                }
            },
            tooltip: {
                trigger: ['pie', 'donut'].includes(type) ? 'item' : 'axis',
                confine: false,
                appendToBody: true,
                backgroundColor: theme.surface,
                borderColor: theme.border,
                borderWidth: 1,
                textStyle: {
                    color: theme.text
                },
                extraCssText: 'box-shadow: 0 20px 50px -30px rgba(15,23,42,0.45); border-radius: 18px;'
            }
        };

        if (type === 'sparkline') {
            return {
                compact: true,
                option: Object.assign({}, base, {
                    animation: false,
                    grid: { top: 3, right: 2, bottom: 3, left: 2 },
                    // El nombre de serie ya está representado por el label de
                    // CoreKpiCard; una leyenda dentro del sparkline lo duplica
                    // y consume el espacio reservado para la tendencia.
                    legend: { show: false },
                    tooltip: { show: false },
                    xAxis: { type: 'category', show: false, boundaryGap: false, data: categories },
                    yAxis: { type: 'value', show: false, scale: true },
                    series: series.map(function (entry) {
                        return Object.assign({}, entry, {
                            type: 'line',
                            smooth: true,
                            symbol: 'none',
                            lineStyle: Object.assign({ width: 2 }, entry.lineStyle || {}),
                            areaStyle: Object.assign({ opacity: 0.14 }, entry.areaStyle || {})
                        });
                    })
                }),
                height: Math.max(28, height)
            };
        }

        if (['pie', 'donut'].includes(type)) {
            const hasPieData = series.some(function (value) {
                return toFiniteNumber(value, 0) > 0;
            });
            return {
                option: Object.assign({}, base, {
                    legend: Object.assign({}, base.legend, {
                        orient: 'horizontal',
                        left: 'center',
                        show: hasPieData && base.legend.show !== false
                    }),
                    graphic: hasPieData ? [] : [{
                        type: 'text',
                        left: 'center',
                        top: 'middle',
                        silent: true,
                        style: {
                            text: String(safeConfig.emptyText || 'Sin datos todavía'),
                            fill: theme.muted,
                            fontSize: 13,
                            fontWeight: 600,
                            textAlign: 'center'
                        }
                    }],
                    series: [{
                        name: String(safeConfig.title || 'Serie'),
                        type: 'pie',
                        radius: type === 'donut'
                            ? [String((((100 - toFiniteNumber((((safeConfig.plotOptions || {}).pie || {}).donut || {}).size, 68)) / 2) || 16) + '%'), '74%']
                            : '72%',
                        avoidLabelOverlap: true,
                        label: {
                            color: theme.text
                        },
                        stillShowZeroSum: false,
                        data: series.map(function (value, index) {
                            return {
                                value: toFiniteNumber(value, 0),
                                name: categories[index] || ('Item ' + (index + 1))
                            };
                        })
                    }]
                }),
                height: height
            };
        }

        if (type === 'radialBar') {
            const radialOptions = plotOptions.radialBar && typeof plotOptions.radialBar === 'object' ? plotOptions.radialBar : {};
            const hollow = radialOptions.hollow && typeof radialOptions.hollow === 'object' ? radialOptions.hollow : {};
            const track = radialOptions.track && typeof radialOptions.track === 'object' ? radialOptions.track : {};
            const radialLabels = radialOptions.dataLabels && typeof radialOptions.dataLabels === 'object' ? radialOptions.dataLabels : {};
            const radialName = radialLabels.name && typeof radialLabels.name === 'object' ? radialLabels.name : {};
            const radialValue = radialLabels.value && typeof radialLabels.value === 'object' ? radialLabels.value : {};
            const trackColor = String(track.background || '#eef2ff');
            const nameFontSize = Math.max(10, toFiniteNumber(radialName.fontSize, 12));
            const valueFontSize = Math.max(16, toFiniteNumber(radialValue.fontSize, 26));
            const labels = Array.isArray(safeConfig.labels) ? safeConfig.labels : [];
            const radialSeries = series.map(function (rawValue, index) {
                const value = Math.max(0, Math.min(100, toFiniteNumber(rawValue, 0)));
                const isPrimary = index === 0;
                const ringWidth = series.length > 1 ? 10 : 16;
                const ringRadius = Math.max(42, 88 - (index * 14));
                return {
                    type: 'gauge',
                    min: 0,
                    max: 100,
                    startAngle: 90,
                    endAngle: -270,
                    radius: ringRadius + '%',
                    pointer: { show: false },
                    progress: {
                        show: true,
                        roundCap: true,
                        overlap: false,
                        width: ringWidth
                    },
                    axisLine: {
                        roundCap: true,
                        lineStyle: {
                            width: ringWidth,
                            color: [[1, trackColor]]
                        }
                    },
                    splitLine: { show: false },
                    axisTick: { show: false },
                    axisLabel: { show: false },
                    anchor: { show: false },
                    detail: isPrimary ? {
                        valueAnimation: true,
                        offsetCenter: [0, '8%'],
                        formatter: function (current) {
                            return Math.round(toFiniteNumber(current, 0)) + '%';
                        },
                        color: theme.text,
                        fontSize: valueFontSize,
                        fontWeight: 700
                    } : { show: false },
                    title: isPrimary ? {
                        offsetCenter: [0, '-24%'],
                        color: theme.muted,
                        fontSize: nameFontSize
                    } : { show: false },
                    itemStyle: {
                        color: colorPalette[index % colorPalette.length] || theme.palette[index % theme.palette.length]
                    },
                    center: ['50%', '54%'],
                    data: [{
                        value: value,
                        name: labels[index] ? String(labels[index]) : ('Valor ' + (index + 1))
                    }]
                };
            });
            return {
                option: Object.assign({}, base, {
                    legend: series.length > 1 ? Object.assign({}, base.legend, {
                        orient: 'horizontal',
                        left: 'center',
                        top: 'bottom'
                    }) : { show: false },
                    series: radialSeries
                }),
                height: height
            };
        }

        if (type === 'radar') {
            return {
                option: Object.assign({}, base, {
                    tooltip: Object.assign({}, base.tooltip, {
                        trigger: 'item'
                    }),
                    legend: Object.assign({}, base.legend, {
                        orient: 'horizontal',
                        left: 'center'
                    }),
                    radar: {
                        radius: '64%',
                        indicator: categories.map(function (label, index) {
                            return {
                                name: label,
                                max: Math.max(1, ...series.map(function (entry) {
                                    return toFiniteNumber(entry.data[index], 0);
                                }))
                            };
                        }),
                        axisName: { color: theme.text },
                        splitLine: { lineStyle: { color: theme.border } },
                        splitArea: {
                            areaStyle: {
                                color: ['rgba(255,255,255,0.02)', 'rgba(148,163,184,0.04)']
                            }
                        }
                    },
                    series: series.map(function (entry) {
                        return {
                            type: 'radar',
                            name: entry.name,
                            data: [{ value: entry.data, name: entry.name }],
                            symbol: 'circle',
                            symbolSize: 6,
                            areaStyle: { opacity: 0.16 },
                            lineStyle: { width: 2 }
                        };
                    })
                }),
                height: height
            };
        }

        if (type === 'polarArea') {
            return {
                option: Object.assign({}, base, {
                    legend: Object.assign({}, base.legend, {
                        orient: 'horizontal',
                        left: 'center'
                    }),
                    tooltip: Object.assign({}, base.tooltip, {
                        trigger: 'item'
                    }),
                    series: [{
                        type: 'pie',
                        radius: ['18%', '74%'],
                        roseType: 'area',
                        itemStyle: {
                            borderColor: '#ffffff',
                            borderWidth: 2
                        },
                        data: series.map(function (value, index) {
                            return {
                                value: toFiniteNumber(value, 0),
                                name: categories[index] || ('Item ' + (index + 1))
                            };
                        })
                    }]
                }),
                height: height
            };
        }

        if (type === 'treemap') {
            return {
                option: Object.assign({}, base, {
                    legend: { show: false },
                    tooltip: Object.assign({}, base.tooltip, {
                        trigger: 'item'
                    }),
                    series: [{
                        type: 'treemap',
                        roam: false,
                        breadcrumb: { show: false },
                        nodeClick: false,
                        visibleMin: 1,
                        label: {
                            show: showLabels !== false,
                            color: '#ffffff',
                            formatter: function (params) {
                                const name = params && params.name ? String(params.name) : '';
                                const value = params && params.value ? String(params.value) : '0';
                                return name + '\n' + value;
                            }
                        },
                        upperLabel: { show: false },
                        itemStyle: {
                            borderColor: '#ffffff',
                            borderWidth: 3,
                            gapWidth: 3
                        },
                        levels: [{
                            colorSaturation: [0.35, 0.7],
                            itemStyle: {
                                borderColorSaturation: 0.7,
                                gapWidth: 3,
                                borderWidth: 3
                            }
                        }],
                        color: colorPalette,
                        data: series
                    }]
                }),
                height: height
            };
        }

        if (type === 'heatmap') {
            const xAxisLabels = [];
            const yAxisLabels = [];
            const matrix = [];
            series.forEach(function (entry, yIndex) {
                yAxisLabels.push(entry.name);
                entry.data.forEach(function (point) {
                    if (xAxisLabels.indexOf(point.x) === -1) {
                        xAxisLabels.push(point.x);
                    }
                });
                entry.data.forEach(function (point) {
                    matrix.push([xAxisLabels.indexOf(point.x), yIndex, toFiniteNumber(point.y, 0)]);
                });
            });
            return {
                option: Object.assign({}, base, {
                    grid: Object.assign({}, base.grid, {
                        top: 24,
                        left: 70,
                        right: 26,
                        bottom: 40
                    }),
                    tooltip: Object.assign({}, base.tooltip, {
                        trigger: 'item'
                    }),
                    xAxis: {
                        type: 'category',
                        data: xAxisLabels,
                        axisLine: { lineStyle: { color: theme.border } },
                        axisLabel: { color: theme.muted }
                    },
                    yAxis: {
                        type: 'category',
                        data: yAxisLabels,
                        axisLine: { lineStyle: { color: theme.border } },
                        axisLabel: { color: theme.text }
                    },
                    visualMap: {
                        min: 0,
                        max: Math.max(1, ...matrix.map(function (item) { return toFiniteNumber(item[2], 0); })),
                        calculable: false,
                        orient: 'horizontal',
                        left: 'center',
                        bottom: 0,
                        textStyle: { color: theme.muted },
                        inRange: {
                            color: ['#eff6ff', colorPalette[0] || theme.palette[0]]
                        }
                    },
                    series: [{
                        type: 'heatmap',
                        data: matrix,
                        label: showLabels ? {
                            show: true,
                            color: theme.text,
                            fontWeight: 600
                        } : { show: false },
                        itemStyle: {
                            borderColor: '#ffffff',
                            borderWidth: 2,
                            borderRadius: 6
                        }
                    }]
                }),
                height: height
            };
        }

        if (isHorizontalBar) {
            return {
                option: Object.assign({}, base, {
                    grid: Object.assign({}, base.grid, {
                        top: 24,
                        left: 110,
                        right: 28,
                        bottom: 20
                    }),
                    xAxis: {
                        type: 'value',
                        splitLine: {
                            lineStyle: {
                                color: theme.border
                            }
                        },
                        axisLabel: {
                            color: theme.muted
                        }
                    },
                    yAxis: {
                        type: 'category',
                        data: categories,
                        axisLine: {
                            lineStyle: {
                                color: theme.border
                            }
                        },
                        axisLabel: {
                            color: theme.text
                        }
                    },
                    series: series.map(function (entry) {
                        return Object.assign({}, entry, {
                            type: 'bar',
                            label: showLabels ? {
                                show: true,
                                position: 'right',
                                color: theme.text,
                                fontWeight: 600
                            } : undefined,
                            itemStyle: borderRadius > 0 ? {
                                borderRadius: borderRadius
                            } : undefined
                        });
                    })
                }),
                height: height
            };
        }

        return {
            option: Object.assign({}, base, {
                xAxis: {
                    type: 'category',
                    boundaryGap: type === 'bar',
                    data: categories,
                    axisLine: {
                        lineStyle: {
                            color: theme.border
                        }
                    },
                    axisLabel: {
                        color: theme.muted
                    }
                },
                yAxis: {
                    type: 'value',
                    splitLine: {
                        lineStyle: {
                            color: theme.border
                        }
                    },
                    axisLabel: {
                        color: theme.muted
                    }
                },
                series: series.map(function (entry) {
                    if (type !== 'bar') {
                        return entry;
                    }
                    return Object.assign({}, entry, {
                        label: showLabels ? {
                            show: true,
                            position: 'top',
                            color: theme.text,
                            fontWeight: 600
                        } : undefined,
                        itemStyle: borderRadius > 0 ? {
                            borderRadius: borderRadius
                        } : undefined
                    });
                })
            }),
            height: height
        };
    };

    const isRenderable = function (el) {
        if (!(el instanceof HTMLElement) || !document.body.contains(el)) {
            return false;
        }
        const rect = el.getBoundingClientRect();
        return Number.isFinite(rect.width) && rect.width > 24;
    };

    const mount = function (el, config) {
        if (!(el instanceof HTMLElement) || !window.echarts || typeof window.echarts.init !== 'function') {
            return null;
        }
        ensureStyles();
        const id = ensureId(el);
        if (registry.has(id)) {
            try {
                registry.get(id).dispose();
            } catch (_) {}
            registry.delete(id);
        }
        const built = buildOption(config || {});
        const compact = built.compact === true;
        const fillAvailableHeight = el.getAttribute('data-crm-chart-fill') === '1';
        el.style.width = compact ? 'var(--core-kpi-sparkline-width, 5.5rem)' : '100%';
        el.style.maxWidth = compact ? 'var(--core-kpi-sparkline-width, 5.5rem)' : '100%';
        el.style.minHeight = compact ? built.height + 'px' : (fillAvailableHeight ? '120px' : Math.max(120, built.height) + 'px');
        if (compact) {
            el.style.height = built.height + 'px';
            el.style.flex = '0 0 auto';
        } else if (fillAvailableHeight) {
            el.style.height = 'auto';
            el.style.flex = '1 1 auto';
        } else {
            el.style.height = '';
            el.style.flex = '';
        }
        const instance = window.echarts.init(el, null, {
            renderer: 'canvas'
        });
        instance.setOption(built.option, true);
        registry.set(id, instance);
        return instance;
    };

    const destroy = function (idOrEl) {
        const id = typeof idOrEl === 'string' ? idOrEl : ensureId(idOrEl);
        if (!id || !registry.has(id)) {
            return;
        }
        try {
            registry.get(id).dispose();
        } catch (_) {}
        registry.delete(id);
    };

    const destroyWithin = function (containerEl) {
        if (!(containerEl instanceof HTMLElement)) {
            return;
        }
        registry.forEach(function (_, id) {
            const node = document.getElementById(id);
            if (node && containerEl.contains(node)) {
                destroy(id);
            }
        });
    };

    const requestAsset = function (scope) {
        if (window.echarts && typeof window.echarts.init === 'function') {
            autoMount(scope);
            return;
        }
        if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
            return;
        }
        if (!assetLoadPromise) {
            assetLoadPromise = window.CRMAssetLoader.load('echarts').catch(function (error) {
                assetLoadPromise = null;
                throw error;
            });
        }
        assetLoadPromise.then(function () {
            autoMount(scope);
        }).catch(function (error) {
            console.warn('CRMECharts no pudo cargar ECharts', error);
        });
    };

    const render = function (el, config) {
        if (!(el instanceof HTMLElement)) {
            return Promise.resolve(null);
        }
        const mountWhenReady = function () {
            if (!isRenderable(el)) {
                return new Promise(function (resolve) {
                    window.requestAnimationFrame(function () {
                        resolve(isRenderable(el) ? mount(el, config) : null);
                    });
                });
            }
            return Promise.resolve(mount(el, config));
        };
        if (window.echarts && typeof window.echarts.init === 'function') {
            return mountWhenReady();
        }
        if (!window.CRMAssetLoader || typeof window.CRMAssetLoader.load !== 'function') {
            return Promise.resolve(null);
        }
        if (!assetLoadPromise) {
            assetLoadPromise = window.CRMAssetLoader.load('echarts').catch(function (error) {
                assetLoadPromise = null;
                throw error;
            });
        }
        return assetLoadPromise.then(mountWhenReady).catch(function (error) {
            console.warn('CRMECharts no pudo cargar ECharts', error);
            return null;
        });
    };

    const observeChartNodes = function (nodes, scope) {
        if (!('IntersectionObserver' in window)) {
            requestAsset(scope);
            return;
        }
        if (!viewportObserver) {
            viewportObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) {
                        return;
                    }
                    viewportObserver.unobserve(entry.target);
                    entry.target.removeAttribute('data-crm-echarts-observed');
                    requestAsset(entry.target.closest('#main-content') || entry.target);
                });
            }, { rootMargin: '180px 0px' });
        }
        nodes.forEach(function (node) {
            if (node.getAttribute('data-crm-echarts-observed') === '1') {
                return;
            }
            node.setAttribute('data-crm-echarts-observed', '1');
            viewportObserver.observe(node);
        });
    };

    const autoMount = function (root) {
        const scope = root instanceof HTMLElement ? root : document;
        if (!window.echarts || typeof window.echarts.init !== 'function') {
            observeChartNodes(collectChartNodes(scope), scope);
            return;
        }
        collectChartNodes(scope).forEach(function (node) {
            const config = parseConfig(node);
            if (!config) {
                return;
            }
            if (!isRenderable(node)) {
                window.setTimeout(function () {
                    if (isRenderable(node)) {
                        mount(node, config);
                    }
                }, 80);
                return;
            }
            mount(node, config);
        });
    };

    const resizeAll = function () {
        registry.forEach(function (instance) {
            try {
                instance.resize();
            } catch (_) {}
        });
    };

    if (window.htmx) {
        document.body.addEventListener('htmx:afterSwap', function (event) {
            if (event && event.detail && event.detail.target instanceof HTMLElement) {
                window.requestAnimationFrame(function () {
                    autoMount(event.detail.target);
                });
            }
        });
        document.body.addEventListener('htmx:beforeSwap', function (event) {
            if (event && event.detail && event.detail.target instanceof HTMLElement) {
                destroyWithin(event.detail.target);
            }
        });
        document.body.addEventListener('htmx:beforeHistorySave', function (event) {
            if (event && event.detail && event.detail.historyElt instanceof HTMLElement) {
                destroyWithin(event.detail.historyElt);
                return;
            }
            const mainContent = document.getElementById('main-content');
            if (mainContent instanceof HTMLElement) {
                destroyWithin(mainContent);
            }
        });
        document.body.addEventListener('htmx:beforeCleanupElement', function (event) {
            if (event && event.target instanceof HTMLElement) {
                destroyWithin(event.target);
            }
        });
        document.body.addEventListener('htmx:historyRestore', function (event) {
            const target = event && event.detail && event.detail.historyElt instanceof HTMLElement
                ? event.detail.historyElt
                : document;
            window.requestAnimationFrame(function () {
                autoMount(target);
            });
        });
    }

    window.addEventListener('resize', function () {
        window.requestAnimationFrame(resizeAll);
    });
    document.addEventListener('crm:theme-applied', function () {
        window.requestAnimationFrame(function () {
            autoMount(document);
        });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            autoMount(document);
        }, { once: true });
    } else {
        window.requestAnimationFrame(function () {
            autoMount(document);
        });
    }

    window.CRMECharts = {
        mount: mount,
        render: render,
        destroy: destroy,
        destroyWithin: destroyWithin,
        autoMount: autoMount,
        resizeAll: resizeAll,
        // Superficie aditiva: la paleta unica queda consultable desde fuera para
        // que una prueba pueda comprobar que un nombre de token resuelve al color
        // del tema activo, y para que un widget que pinte fuera de <canvas>
        // (barras HTML, leyendas) no vuelva a copiar hexadecimales.
        theme: resolveTheme,
        palette: function (colors, slots) {
            return resolvePalette(colors, resolveTheme(), Number(slots) || 1);
        },
        version: '1.0.0-echarts'
    };
})();
