(function () {
  'use strict';

  const tablePageSizeKey = 'cp.table.page-size.v1';
  const chartInstances = new Set();
  let echartsPromise = null;

  function parseStoredPageSize() {
    let stored = 15;
    try { stored = window.localStorage.getItem(tablePageSizeKey) || 15; } catch (_) {}
    const value = Number(stored);
    return [10, 15, 25, 50].includes(value) ? value : 15;
  }

  function storeValue(key, value) {
    try { window.localStorage.setItem(key, value); } catch (_) {}
  }

  function tableDataRows(table) {
    const body = table.tBodies && table.tBodies[0];
    if (!body) return [];
    const rows = Array.from(body.rows);
    if (rows.length === 1 && rows[0].cells.length === 1 && rows[0].cells[0].hasAttribute('colspan')) {
      return [];
    }
    return rows;
  }

  function renderTablePage(state) {
    const total = state.rows.length;
    const pages = Math.max(1, Math.ceil(total / state.pageSize));
    state.page = Math.min(Math.max(1, state.page), pages);
    const start = (state.page - 1) * state.pageSize;
    const end = start + state.pageSize;

    state.rows.forEach(function (row, index) {
      row.hidden = index < start || index >= end;
    });
    state.summary.textContent = total
      ? (start + 1) + '-' + Math.min(end, total) + ' de ' + total
      : '0 registros';
    state.pageLabel.textContent = 'Página ' + state.page + ' de ' + pages;
    state.previous.disabled = state.page <= 1;
    state.next.disabled = state.page >= pages;
    state.controls.hidden = total <= state.pageSize;
  }

  function initTablePager(table) {
    if (table.dataset.cpTablePager === 'off' || table.dataset.cpPagerReady === '1') return;
    const rows = tableDataRows(table);
    table.dataset.cpPagerReady = '1';
    if (!rows.length) return;

    const host = table.parentElement;
    if (!host) return;
    host.classList.add('cp-table-shell');

    const footer = document.createElement('div');
    footer.className = 'cp-table-footer';
    footer.innerHTML = [
      '<div class="cp-table-summary" aria-live="polite"></div>',
      '<div class="cp-table-controls">',
      '  <label>Filas <select class="cp-table-page-size" aria-label="Filas por página"><option value="10">10</option><option value="15">15</option><option value="25">25</option><option value="50">50</option></select></label>',
      '  <button type="button" class="cp-table-page-button" data-page-action="previous">Anterior</button>',
      '  <span class="cp-table-page-label" aria-live="polite"></span>',
      '  <button type="button" class="cp-table-page-button" data-page-action="next">Siguiente</button>',
      '</div>'
    ].join('');
    host.appendChild(footer);

    const state = {
      table: table,
      rows: rows,
      page: 1,
      pageSize: Number(table.dataset.cpPageSize || parseStoredPageSize()),
      summary: footer.querySelector('.cp-table-summary'),
      controls: footer.querySelector('.cp-table-controls'),
      pageLabel: footer.querySelector('.cp-table-page-label'),
      previous: footer.querySelector('[data-page-action="previous"]'),
      next: footer.querySelector('[data-page-action="next"]'),
      size: footer.querySelector('.cp-table-page-size')
    };
    state.size.value = String(state.pageSize);
    state.previous.addEventListener('click', function () {
      state.page -= 1;
      renderTablePage(state);
    });
    state.next.addEventListener('click', function () {
      state.page += 1;
      renderTablePage(state);
    });
    state.size.addEventListener('change', function () {
      state.pageSize = Number(state.size.value || 15);
      state.page = 1;
      storeValue(tablePageSizeKey, String(state.pageSize));
      renderTablePage(state);
    });
    renderTablePage(state);
  }

  function initTables(root) {
    root.querySelectorAll('table').forEach(initTablePager);
  }

  function syncAccountFields(root) {
    const accountType = root.querySelector('[data-account-type]');
    if (!accountType) return;
    const visible = accountType.value === 'partner';
    root.querySelectorAll('[data-account-partner-field]').forEach(function (field) {
      field.classList.toggle('hidden', !visible);
      field.querySelectorAll('input, select, textarea').forEach(function (control) {
        control.disabled = !visible;
      });
    });
  }

  function initActivity(root) {
    const tableBody = root.querySelector('#activity-table-body');
    if (!tableBody || tableBody.dataset.activityReady === '1') return;
    tableBody.dataset.activityReady = '1';
    const searchInput = root.querySelector('#activity-filter-search');
    const statusInput = root.querySelector('#activity-filter-status');
    const levelInput = root.querySelector('#activity-filter-level');
    const riskInput = root.querySelector('#activity-filter-risk');
    const resetButton = root.querySelector('#activity-filter-reset');
    const resultsCount = root.querySelector('#activity-results-count');
    const paginationInfo = root.querySelector('#activity-pagination-info');
    const previous = root.querySelector('#activity-prev-page');
    const next = root.querySelector('#activity-next-page');
    if (!searchInput || !statusInput || !levelInput || !riskInput || !resetButton || !resultsCount || !paginationInfo || !previous || !next) return;

    const storageKey = 'cp.activity.filters.v1';
    const pageSize = 20;
    const rank = { active: 4, warm: 3, inactive: 2, failed: 1, unknown: 0 };
    const rows = Array.from(tableBody.querySelectorAll('tr'));
    let state = { search: '', status: '', level: '', risk: '', page: 1 };
    try {
      state = Object.assign(state, JSON.parse(window.localStorage.getItem(storageKey) || '{}'));
    } catch (_) {}

    function syncInputs() {
      searchInput.value = state.search || '';
      statusInput.value = state.status || '';
      levelInput.value = state.level || '';
      riskInput.value = state.risk || '';
    }

    function matches(row) {
      const term = String(state.search || '').trim().toLowerCase();
      return (!term || String(row.dataset.search || '').includes(term))
        && (!state.status || row.dataset.status === state.status)
        && (!state.level || row.dataset.level === state.level)
        && (!state.risk || row.dataset.risk === state.risk);
    }

    function compare(a, b) {
      const level = (rank[b.dataset.level] || 0) - (rank[a.dataset.level] || 0);
      if (level) return level;
      const recent = String(b.dataset.last || '').localeCompare(String(a.dataset.last || ''));
      if (recent) return recent;
      return Number(a.dataset.inactive || 999999) - Number(b.dataset.inactive || 999999);
    }

    function render() {
      const filtered = rows.filter(matches).sort(compare);
      const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
      state.page = Math.min(Math.max(1, state.page), pages);
      const visible = new Set(filtered.slice((state.page - 1) * pageSize, state.page * pageSize));
      rows.forEach(function (row) { row.hidden = !visible.has(row); });
      filtered.forEach(function (row) { tableBody.appendChild(row); });
      resultsCount.textContent = String(filtered.length);
      paginationInfo.textContent = 'Página ' + state.page + ' de ' + pages;
      previous.disabled = state.page <= 1;
      next.disabled = state.page >= pages;
      storeValue(storageKey, JSON.stringify(state));
    }

    [
      [searchInput, 'search'], [statusInput, 'status'], [levelInput, 'level'], [riskInput, 'risk']
    ].forEach(function (entry) {
      ['input', 'change'].forEach(function (eventName) {
        entry[0].addEventListener(eventName, function () {
          state[entry[1]] = entry[0].value;
          state.page = 1;
          render();
        });
      });
    });
    resetButton.addEventListener('click', function () {
      state = { search: '', status: '', level: '', risk: '', page: 1 };
      syncInputs();
      render();
    });
    previous.addEventListener('click', function () { if (state.page > 1) { state.page -= 1; render(); } });
    next.addEventListener('click', function () { state.page += 1; render(); });
    syncInputs();
    render();
  }

  function ensureEcharts() {
    if (window.echarts) return Promise.resolve(window.echarts);
    if (echartsPromise) return echartsPromise;
    echartsPromise = new Promise(function (resolve, reject) {
      const script = document.createElement('script');
      script.src = document.body.dataset.echartsSrc || '/static/runtime/echarts.min.js';
      script.async = true;
      script.onload = function () { resolve(window.echarts); };
      script.onerror = reject;
      document.head.appendChild(script);
    });
    return echartsPromise;
  }

  function initCharts(root) {
    const payload = root.querySelector('#admin-channel-charts-data');
    if (!payload) return;
    let charts;
    try { charts = JSON.parse(payload.textContent || '{}'); } catch (_) { return; }
    ensureEcharts().then(function (echarts) {
      if (!payload.isConnected || !echarts) return;
      const specs = [
        ['admin-tier-chart', {
          color: ['#b48a18', '#8493a6', '#bf7131'], tooltip: { trigger: 'item' },
          series: [{ type: 'pie', radius: ['48%', '72%'], label: { fontWeight: 600 }, data: charts.partner_tiers.labels.map(function (label, index) { return { name: label, value: charts.partner_tiers.values[index] }; }) }]
        }],
        ['admin-growth-chart', {
          color: ['#061a33', '#c13b35'], tooltip: { trigger: 'axis' }, legend: { bottom: 0 },
          xAxis: { type: 'category', data: charts.growth.labels }, yAxis: { type: 'value' },
          series: [{ name: 'Partners', type: 'line', smooth: true, data: charts.growth.partners }, { name: 'Tenants', type: 'line', smooth: true, data: charts.growth.tenants }]
        }],
        ['admin-tenant-chart', {
          color: ['#061a33', '#c13b35'], tooltip: { trigger: 'axis' }, legend: { bottom: 0 },
          xAxis: { type: 'category', data: charts.tenant_ownership.labels }, yAxis: { type: 'value' },
          series: [{ name: 'Totales', type: 'bar', data: charts.tenant_ownership.totals }, { name: 'Activos', type: 'bar', data: charts.tenant_ownership.active }]
        }]
      ];
      specs.forEach(function (spec) {
        const element = root.querySelector('#' + spec[0]);
        if (!element) return;
        const chart = echarts.init(element);
        chart.setOption(Object.assign({ animation: false }, spec[1]));
        chartInstances.add(chart);
      });
    }).catch(function () {});
  }

  function disposeCharts() {
    chartInstances.forEach(function (chart) {
      try { chart.dispose(); } catch (_) {}
    });
    chartInstances.clear();
  }

  function init(root) {
    const scope = root || document;
    initActivity(scope);
    initTables(scope);
    syncAccountFields(scope);
    initCharts(scope);
  }

  document.addEventListener('click', function (event) {
    const openTrigger = event.target.closest('[data-modal-open]');
    if (openTrigger) {
      event.preventDefault();
      const modal = document.getElementById(openTrigger.getAttribute('data-modal-open'));
      if (!modal) return;
      modal.classList.remove('hidden');
      document.body.style.overflow = 'hidden';
      const focusTarget = modal.querySelector('input, select, textarea, button');
      if (focusTarget) focusTarget.focus();
      return;
    }
    const closeTrigger = event.target.closest('[data-modal-close]');
    const backdrop = event.target.closest('[data-modal-root]');
    if (!closeTrigger && !(backdrop && event.target === backdrop)) return;
    event.preventDefault();
    const modal = closeTrigger ? document.getElementById(closeTrigger.getAttribute('data-modal-close')) : backdrop;
    if (!modal) return;
    modal.classList.add('hidden');
    if (!document.querySelector('[data-modal-root]:not(.hidden)')) document.body.style.overflow = '';
  });

  document.addEventListener('change', function (event) {
    const selectAll = event.target.closest('[data-select-all]');
    if (selectAll) {
      document.querySelectorAll('[data-module-choice="' + selectAll.dataset.selectAll + '"]').forEach(function (choice) {
        choice.checked = selectAll.checked;
      });
    }
    if (event.target.matches('[data-account-type]')) syncAccountFields(document);
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('[data-modal-root]:not(.hidden)').forEach(function (modal) { modal.classList.add('hidden'); });
    document.body.style.overflow = '';
  });

  document.addEventListener('htmx:beforeSwap', disposeCharts);
  document.addEventListener('htmx:afterSwap', function (event) { init(event.detail.target || document); });
  document.addEventListener('DOMContentLoaded', function () { init(document); });
  window.addEventListener('resize', function () {
    chartInstances.forEach(function (chart) { try { chart.resize(); } catch (_) {} });
  }, { passive: true });

  window.ControlPlane = { init: init };
})();
