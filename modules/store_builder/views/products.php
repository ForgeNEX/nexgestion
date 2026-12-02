<?php
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);
?>

<div class="p-4 md:p-6 space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <p class="label-mono text-[10px] text-secondary">STORE BUILDER · CATÁLOGO</p>
            <h1 class="text-2xl font-bold text-primary">Productos</h1>
        </div>
        <div class="flex gap-2">
            <a href="admin.php?view=store_builder_categories" hx-get="router.php?view=store_builder_categories" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_categories" class="h-10 px-4 rounded-md border border-secondary/20 text-primary text-sm inline-flex items-center">Categorías</a>
            <a href="admin.php?view=store_builder_design" hx-get="router.php?view=store_builder_design" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_design" class="h-10 px-4 rounded-md bg-tertiary text-white text-sm inline-flex items-center">Diseño</a>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[460px_1fr] gap-4">
        <section class="bg-white border border-secondary/15 rounded-lg p-4">
            <form id="sb-prod-form" class="space-y-3">
                <input type="hidden" id="sb-prod-id" value="">
                <div><label class="label-mono text-[11px]">Nombre</label><input id="sb-prod-name" class="w-full h-10 px-3 rounded border border-secondary/20" required></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label-mono text-[11px]">SKU</label><input id="sb-prod-sku" class="w-full h-10 px-3 rounded border border-secondary/20"></div>
                    <div><label class="label-mono text-[11px]">Precio</label><input id="sb-prod-price" type="number" min="0" step="0.01" class="w-full h-10 px-3 rounded border border-secondary/20" value="0"></div>
                </div>
                <div><label class="label-mono text-[11px]">URL imagen</label><input id="sb-prod-image" class="w-full h-10 px-3 rounded border border-secondary/20"></div>
                <div><label class="label-mono text-[11px]">Descripción corta</label><textarea id="sb-prod-desc" class="w-full h-20 px-3 py-2 rounded border border-secondary/20"></textarea></div>
                <div><label class="label-mono text-[11px]">Categorías</label><div id="sb-prod-categories" class="max-h-40 overflow-y-auto border border-secondary/15 rounded p-2 space-y-1"></div></div>
                <div class="grid grid-cols-3 gap-2">
                    <div><label class="label-mono text-[11px]">Estado</label><select id="sb-prod-status" class="w-full h-10 px-3 rounded border border-secondary/20"><option value="active">Activo</option><option value="draft">Borrador</option><option value="archived">Archivado</option></select></div>
                    <div><label class="label-mono text-[11px]">Orden</label><input id="sb-prod-sort" type="number" class="w-full h-10 px-3 rounded border border-secondary/20" value="0"></div>
                    <div class="flex items-end"><label class="h-10 w-full border border-secondary/20 rounded px-3 flex items-center gap-2"><input id="sb-prod-featured" type="checkbox" class="h-4 w-4">Destacado</label></div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button class="h-10 rounded bg-tertiary text-white font-semibold" type="submit">Guardar</button>
                    <button id="sb-prod-reset" class="h-10 rounded border border-secondary/20" type="button">Nuevo</button>
                </div>
            </form>
        </section>

        <section class="bg-white border border-secondary/15 rounded-lg p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-base font-bold">Listado de productos</h2>
                <button id="sb-prod-refresh" class="h-9 px-3 rounded border border-secondary/20 text-xs">Refrescar</button>
            </div>
            <div id="sb-prod-list" class="space-y-2"></div>
        </section>
    </div>
</div>

<script>
(() => {
  const toast = (m,t) => (window.crmToast ? window.crmToast(m,t) : window.showToast && window.showToast(m,t));
  const epProd = (a) => `router.php?view=store_builder_products&action=${a}`;
  const epCat = (a) => `router.php?view=store_builder_categories&action=${a}`;
  let products = [];
  let categories = [];
  const esc = (v) => String(v ?? '').replace(/[&<>"]/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[s]));
  const fetchJson = async (url, method='GET', payload=null) => {
    const opts = { method, credentials:'same-origin' };
    if (payload) { const fd = new FormData(); Object.keys(payload).forEach(k=>fd.append(k,payload[k])); opts.body = fd; }
    const rsp = await fetch(url, opts); const data = await rsp.json().catch(()=>({ok:false,error:'Respuesta inválida'}));
    if (!rsp.ok || !data.ok) throw new Error(data.error || 'Error');
    return data;
  };

  const renderCategoryChecks = (selected=[]) => {
    const wrap = document.getElementById('sb-prod-categories'); if (!wrap) return;
    wrap.innerHTML = '';
    if (!categories.length) { wrap.innerHTML = '<p class="text-xs text-secondary">Sin categorías. Crea categorías primero.</p>'; return; }
    const selectedSet = new Set((selected || []).map(v => Number(v)));
    categories.forEach(c => {
      const row = document.createElement('label');
      row.className = 'flex items-center gap-2 text-sm';
      row.innerHTML = `<input type="checkbox" class="sb-prod-cat-check h-4 w-4" value="${c.id}" ${selectedSet.has(Number(c.id)) ? 'checked' : ''}>${esc(c.name)} <span class="text-secondary text-xs">(${esc(c.slug)})</span>`;
      wrap.appendChild(row);
    });
  };

  const renderProducts = () => {
    const wrap = document.getElementById('sb-prod-list'); if (!wrap) return;
    wrap.innerHTML = '';
    if (!products.length) { wrap.innerHTML = '<p class="text-sm text-secondary">Sin productos.</p>'; return; }
    products.forEach(p => {
      const cats = Array.isArray(p.categories) ? p.categories.map(c => c.name).join(', ') : '';
      const card = document.createElement('article');
      card.className = 'border border-secondary/15 rounded p-2';
      card.innerHTML = `
        <div class="flex items-center justify-between gap-2">
          <div>
            <p class="font-semibold text-sm">${esc(p.name)}</p>
            <p class="text-xs text-secondary">${Number(p.price || 0).toFixed(2)} € · ${esc(p.status)} ${Number(p.is_featured||0)===1 ? '· destacado' : ''}</p>
            <p class="text-xs text-secondary">${esc(cats)}</p>
          </div>
          <div class="flex gap-1">
            <button class="h-8 px-2 rounded border border-secondary/20 text-xs sb-prod-edit" data-id="${p.id}">Editar</button>
            <button class="h-8 px-2 rounded border border-red-400/40 text-red-700 text-xs sb-prod-del" data-id="${p.id}">Eliminar</button>
          </div>
        </div>`;
      wrap.appendChild(card);
    });
  };

  const resetForm = () => {
    document.getElementById('sb-prod-id').value = '';
    document.getElementById('sb-prod-name').value = '';
    document.getElementById('sb-prod-sku').value = '';
    document.getElementById('sb-prod-price').value = '0';
    document.getElementById('sb-prod-image').value = '';
    document.getElementById('sb-prod-desc').value = '';
    document.getElementById('sb-prod-status').value = 'active';
    document.getElementById('sb-prod-sort').value = '0';
    document.getElementById('sb-prod-featured').checked = false;
    renderCategoryChecks([]);
  };

  const loadCategories = async () => {
    const data = await fetchJson(epCat('list_categories'));
    categories = Array.isArray(data.categories) ? data.categories : [];
  };
  const loadProducts = async () => {
    const data = await fetchJson(epProd('list_products'));
    products = Array.isArray(data.products) ? data.products : [];
    renderProducts();
  };
  const selectedCategoryIds = () => Array.from(document.querySelectorAll('.sb-prod-cat-check:checked')).map(el => Number(el.value)).filter(Boolean);
  const fillForm = (p) => {
    document.getElementById('sb-prod-id').value = String(p.id || '');
    document.getElementById('sb-prod-name').value = String(p.name || '');
    document.getElementById('sb-prod-sku').value = String(p.sku || '');
    document.getElementById('sb-prod-price').value = String(p.price || 0);
    document.getElementById('sb-prod-image').value = String(p.image_url || '');
    document.getElementById('sb-prod-desc').value = String(p.short_description || '');
    document.getElementById('sb-prod-status').value = String(p.status || 'active');
    document.getElementById('sb-prod-sort').value = String(p.sort_order || 0);
    document.getElementById('sb-prod-featured').checked = Number(p.is_featured || 0) === 1;
    renderCategoryChecks(Array.isArray(p.category_ids) ? p.category_ids : []);
  };

  document.getElementById('sb-prod-form')?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      await fetchJson(epProd('save_product'), 'POST', {
        id: document.getElementById('sb-prod-id').value.trim(),
        name: document.getElementById('sb-prod-name').value.trim(),
        sku: document.getElementById('sb-prod-sku').value.trim(),
        price: document.getElementById('sb-prod-price').value.trim(),
        image_url: document.getElementById('sb-prod-image').value.trim(),
        short_description: document.getElementById('sb-prod-desc').value.trim(),
        status: document.getElementById('sb-prod-status').value,
        sort_order: document.getElementById('sb-prod-sort').value,
        is_featured: document.getElementById('sb-prod-featured').checked ? '1' : '0',
        category_ids: selectedCategoryIds().join(',')
      });
      await loadProducts();
      resetForm();
      toast('Producto guardado', 'success');
    } catch (e) { toast(e.message || 'No se pudo guardar', 'error'); }
  });
  document.getElementById('sb-prod-reset')?.addEventListener('click', resetForm);
  document.getElementById('sb-prod-refresh')?.addEventListener('click', async () => { try { await loadProducts(); toast('Actualizado', 'success'); } catch(e){ toast(e.message,'error'); }});
  document.getElementById('sb-prod-list')?.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('button'); if (!btn) return;
    const id = Number(btn.getAttribute('data-id') || 0); if (!id) return;
    const p = products.find(x => Number(x.id) === id); if (!p) return;
    if (btn.classList.contains('sb-prod-edit')) { fillForm(p); return; }
    if (btn.classList.contains('sb-prod-del')) {
      if (!confirm('¿Eliminar producto?')) return;
      try { await fetchJson(epProd('delete_product'),'POST',{id}); await loadProducts(); toast('Producto eliminado','success'); }
      catch(e){ toast(e.message || 'No se pudo eliminar', 'error'); }
    }
  });

  (async () => {
    try {
      await loadCategories();
      renderCategoryChecks([]);
      await loadProducts();
    } catch (e) {
      toast(e.message || 'No se pudo cargar catálogo', 'error');
    }
  })();
})();
</script>

