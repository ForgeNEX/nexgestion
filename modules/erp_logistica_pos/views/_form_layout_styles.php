<?php require __DIR__ . '/../../../views/partials/erp_operation_form_styles.php'; ?>
<style>
    .erp-pos-composer { display: grid; gap: 1.5rem; }
    .erp-pos-main { display: grid; gap: 1rem; min-width: 0; }
    .erp-pos-sidebar { display: grid; gap: 1rem; align-self: start; }
    .erp-pos-block { border: 1px solid rgba(148,163,184,.14); border-radius: 24px; background: linear-gradient(180deg, rgba(255,255,255,.98), rgba(248,250,252,.96)); padding: 1.25rem; }
    .erp-pos-block__header { display: flex; align-items: flex-start; gap: .875rem; margin-bottom: 1rem; }
    .erp-pos-block__header > :not(.erp-pos-step) { min-width: 0; flex: 1 1 auto; }
    .erp-pos-step { width: 2rem; height: 2rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font: 700 .8rem/1 inherit; background: rgba(37,99,235,.10); color: #1d4ed8; flex: 0 0 auto; }
    .erp-pos-block__title { margin: 0; font-size: 1.05rem; line-height: 1.2; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: -.01em; }
    .erp-pos-block__copy { margin: .25rem 0 0; font-size: .85rem; color: #64748b; }
    .erp-pos-fields { display: grid; gap: 1rem; grid-template-columns: repeat(12, minmax(0, 1fr)); }
    .erp-pos-fields > * { display: grid; align-content: start; min-width: 0; }
    .erp-pos-fields > * > :is(input, select, textarea) { width: 100%; min-width: 0; max-width: 100%; }
    .erp-pos-field-span-4 { grid-column: span 12; }
    .erp-pos-field-span-6 { grid-column: span 12; }
    .erp-pos-field-span-12 { grid-column: span 12; }
    .erp-pos-line-list { display: grid; gap: .875rem; }
    .erp-pos-line-card { display: grid; gap: .875rem; border: 1px solid rgba(148,163,184,.14); border-radius: 20px; background: rgba(248,250,252,.9); padding: 1rem; }
    .erp-pos-line-card__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
    .erp-pos-line-card__head > :first-child { min-width: 0; flex: 1 1 280px; }
    .erp-pos-line-card__index { display: inline-flex; align-items: center; gap: .5rem; font-size: .75rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #475569; }
    .erp-pos-line-card__badge { min-width: 1.75rem; height: 1.75rem; padding: 0 .45rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; background: rgba(15,23,42,.06); color: #0f172a; }
    .erp-pos-line-card__meta { font-size: .75rem; color: #64748b; text-align: right; }
    .erp-pos-line-card__grid { display: grid; gap: .875rem; grid-template-columns: minmax(0, 1fr); }
    .erp-pos-line-card__grid > * { display: grid; align-content: start; min-width: 0; }
    .erp-pos-line-card__grid > * > :is(input, select, textarea) { width: 100%; min-width: 0; max-width: 100%; }
    .erp-pos-sidebar-card { border: 1px solid rgba(148,163,184,.14); border-radius: 24px; background: linear-gradient(180deg, rgba(15,23,42,.98), rgba(30,41,59,.96)); color: #fff; padding: 1.25rem; }
    .erp-pos-sidebar-card--soft { background: linear-gradient(180deg, rgba(255,255,255,.98), rgba(248,250,252,.96)); color: #0f172a; }
    .erp-pos-checklist { display: grid; gap: .75rem; margin: 0; padding: 0; list-style: none; }
    .erp-pos-checklist li { display: flex; align-items: flex-start; gap: .65rem; font-size: .85rem; line-height: 1.4; }
    .erp-pos-check { width: 1.1rem; height: 1.1rem; border-radius: 999px; border: 1px solid rgba(255,255,255,.22); display: inline-flex; align-items: center; justify-content: center; font-size: .65rem; flex: 0 0 auto; margin-top: .1rem; }
    .erp-pos-summary-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
    .erp-pos-summary-kpi { border-radius: 18px; background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.10); padding: .9rem; }
    .erp-pos-summary-kpi p { margin: 0; }
    .erp-pos-summary-kpi .kpi-label { font-size: .68rem; text-transform: uppercase; letter-spacing: .08em; color: rgba(255,255,255,.68); }
    .erp-pos-summary-kpi .kpi-value { margin-top: .35rem; font-size: 1.35rem; font-weight: 700; color: #fff; }
    .erp-pos-actions { display: grid; gap: .75rem; }
    .erp-pos-help { padding: .9rem 1rem; border-radius: 18px; border: 1px dashed rgba(148,163,184,.28); background: rgba(248,250,252,.85); }
    @media (min-width: 960px) {
        .erp-pos-composer { grid-template-columns: minmax(0, 1.7fr) minmax(300px, .92fr); }
        .erp-pos-sidebar { position: sticky; top: 1.5rem; }
        .erp-pos-field-span-4 { grid-column: span 4; }
        .erp-pos-field-span-6 { grid-column: span 6; }
        .erp-pos-line-card__grid { grid-template-columns: minmax(0, 1fr) 160px; align-items: end; }
    }
</style>
