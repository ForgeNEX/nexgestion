<?php
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);
?>

<div class="p-4 md:p-6 space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <p class="label-mono text-[10px] text-secondary">STORE BUILDER · CATÁLOGO</p>
            <h1 class="text-2xl font-bold text-primary">Categorías</h1>
        </div>
        <div class="flex gap-2">
            <a href="admin.php?view=store_builder_products" hx-get="router.php?view=store_builder_products" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_products" class="h-10 px-4 rounded-md border border-secondary/20 text-primary text-sm inline-flex items-center">Productos</a>
            <a href="admin.php?view=store_builder_design" hx-get="router.php?view=store_builder_design" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_design" class="h-10 px-4 rounded-md bg-tertiary text-white text-sm inline-flex items-center">Diseño</a>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[420px_1fr] gap-4">
        <section class="bg-white border border-secondary/15 rounded-lg p-4">
            <form id="sb-cat-form" class="space-y-3">
                <input type="hidden" id="sb-cat-id" value="">
                <div><label class="label-mono text-[11px]">Nombre</label><input id="sb-cat-name" class="w-full h-10 px-3 rounded border border-secondary/20" required></div>
                <div><label class="label-mono text-[11px]">Slug</label><input id="sb-cat-slug" class="w-full h-10 px-3 rounded border border-secondary/20" placeholder="auto desde nombre"></div>
                <div><label class="label-mono text-[11px]">Categoría padre</label><select id="sb-cat-parent" class="w-full h-10 px-3 rounded border border-secondary/20"><option value="0">Sin padre</option></select></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label-mono text-[11px]">Estado</label><select id="sb-cat-status" class="w-full h-10 px-3 rounded border border-secondary/20"><option value="active">Activa</option><option value="draft">Borrador</option><option value="archived">Archivada</option></select></div>
                    <div><label class="label-mono text-[11px]">Orden</label><input id="sb-cat-sort" type="number" class="w-full h-10 px-3 rounded border border-secondary/20" value="0"></div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button class="h-10 rounded bg-tertiary text-white font-semibold" type="submit">Guardar</button>
                    <button id="sb-cat-reset" class="h-10 rounded border border-secondary/20" type="button">Nueva</button>
                </div>
            </form>
        </section>

        <section class="bg-white border border-secondary/15 rounded-lg p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-base font-bold">Árbol de categorías</h2>
                <button id="sb-cat-refresh" class="h-9 px-3 rounded border border-secondary/20 text-xs">Refrescar</button>
            </div>
            <div id="sb-cat-list" class="space-y-2"></div>
        </section>
    </div>
</div>

<script>
(() => {
  const toast = (m,t) => (window.crmToast ? window.crmToast(m,t) : window.showToast && window.showToast(m,t));
  const endpoint = (a) => `router.php?view=store_builder_categories&action=${a}`;
  let categories = [];
  const byId = (id) => categories.find(c => Number(c.id) === Number(id));
  const esc = (v) => String(v ?? '').replace(/[&<>"]/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[s]));
  const fetchJson = async (url, method='GET', payload=null) => {
    const opts = { method, credentials:'same-origin' };
    if (payload) { const fd = new FormData(); Object.keys(payload).forEach(k=>fd.append(k,payload[k])); opts.body = fd; }
    const rsp = await fetch(url, opts); const data = await rsp.json().catch(()=>({ok:false,error:'Respuesta inválida'}));
    if (!rsp.ok || !data.ok) throw new Error(data.error || 'Error');
    return data;
  };

  const renderParentSelect = () => {
    const select = document.getElementById('sb-cat-parent'); if (!select) return;
    const curId = Number(document.getElementById('sb-cat-id').value || 0);
    select.innerHTML = '<option value="0">Sin padre</option>';
    categories.forEach(c => {
      if (Number(c.id) === curId) return;
      const o = document.createElement('option');
      o.value = String(c.id);
      o.textContent = `${c.name} (${c.slug})`;
      select.appendChild(o);
    });
  };

  const renderTree = () => {
    const wrap = document.getElementById('sb-cat-list'); if (!wrap) return;
    wrap.innerHTML = '';
    if (!categories.length) { wrap.innerHTML = '<p class="text-sm text-secondary">Sin categorías.</p>'; return; }
    const map = new Map(); categories.forEach(c => map.set(Number(c.id), { ...c, children: [] }));
    const roots = [];
    map.forEach(n => {
      const pid = Number(n.parent_id || 0);
      if (pid > 0 && map.has(pid)) map.get(pid).children.push(n); else roots.push(n);
    });
    const draw = (node, depth=0) => {
      const card = document.createElement('div');
      card.className = 'border border-secondary/15 rounded p-2';
      card.style.marginLeft = `${Math.min(depth * 18, 72)}px`;
      card.innerHTML = `
        <div class="flex items-center justify-between gap-2">
          <div><p class="font-semibold text-sm">${esc(node.name)}</p><p class="text-xs text-secondary">${esc(node.slug)} · ${esc(node.status)}</p></div>
          <div class="flex gap-1">
            <button class="h-8 px-2 rounded border border-secondary/20 text-xs sb-cat-edit" data-id="${node.id}">Editar</button>
            <button class="h-8 px-2 rounded border border-red-400/40 text-red-700 text-xs sb-cat-del" data-id="${node.id}">Eliminar</button>
          </div>
        </div>`;
      wrap.appendChild(card);
      node.children.sort((a,b)=>(Number(a.sort_order||0)-Number(b.sort_order||0)) || (Number(a.id)-Number(b.id)));
      node.children.forEach(ch => draw(ch, depth + 1));
    };
    roots.sort((a,b)=>(Number(a.sort_order||0)-Number(b.sort_order||0)) || (Number(a.id)-Number(b.id)));
    roots.forEach(r => draw(r, 0));
  };

  const resetForm = () => {
    document.getElementById('sb-cat-id').value = '';
    document.getElementById('sb-cat-name').value = '';
    document.getElementById('sb-cat-slug').value = '';
    document.getElementById('sb-cat-parent').value = '0';
    document.getElementById('sb-cat-status').value = 'active';
    document.getElementById('sb-cat-sort').value = '0';
  };

  const load = async () => {
    const data = await fetchJson(endpoint('list_categories'));
    categories = Array.isArray(data.categories) ? data.categories : [];
    renderParentSelect();
    renderTree();
  };

  document.getElementById('sb-cat-form')?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      await fetchJson(endpoint('save_category'), 'POST', {
        id: document.getElementById('sb-cat-id').value.trim(),
        name: document.getElementById('sb-cat-name').value.trim(),
        slug: document.getElementById('sb-cat-slug').value.trim(),
        parent_id: document.getElementById('sb-cat-parent').value,
        status: document.getElementById('sb-cat-status').value,
        sort_order: document.getElementById('sb-cat-sort').value
      });
      await load();
      resetForm();
      toast('Categoría guardada', 'success');
    } catch (e) { toast(e.message || 'No se pudo guardar', 'error'); }
  });
  document.getElementById('sb-cat-reset')?.addEventListener('click', resetForm);
  document.getElementById('sb-cat-refresh')?.addEventListener('click', async () => { try { await load(); toast('Actualizado', 'success'); } catch(e){ toast(e.message,'error'); }});
  document.getElementById('sb-cat-list')?.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('button'); if (!btn) return;
    const id = Number(btn.getAttribute('data-id') || 0); if (!id) return;
    const cat = byId(id); if (!cat) return;
    if (btn.classList.contains('sb-cat-edit')) {
      document.getElementById('sb-cat-id').value = String(cat.id);
      document.getElementById('sb-cat-name').value = String(cat.name || '');
      document.getElementById('sb-cat-slug').value = String(cat.slug || '');
      renderParentSelect();
      document.getElementById('sb-cat-parent').value = String(cat.parent_id || 0);
      document.getElementById('sb-cat-status').value = String(cat.status || 'active');
      document.getElementById('sb-cat-sort').value = String(cat.sort_order || 0);
      return;
    }
    if (btn.classList.contains('sb-cat-del')) {
      if (!confirm('¿Eliminar categoría?')) return;
      try { await fetchJson(endpoint('delete_category'),'POST',{id}); await load(); toast('Categoría eliminada','success'); }
      catch(e){ toast(e.message || 'No se pudo eliminar', 'error');}
    }
  });
  load().catch((e) => toast(e.message || 'No se pudo cargar', 'error'));
})();
</script>

