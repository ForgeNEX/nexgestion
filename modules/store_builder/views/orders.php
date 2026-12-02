<?php
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Pedidos';
    $moduleHeroDescription = 'Gestión operativa de Store Builder · Pedidos.';
    $moduleHeroActionsHtml = '<a href="admin.php?view=store_builder_catalog" hx-get="router.php?view=store_builder_catalog" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_catalog" class="h-10 px-4 rounded-xl border border-secondary/20 text-primary text-sm inline-flex items-center">Catálogo</a>'
        . '<a href="admin.php?view=store_builder_design" hx-get="router.php?view=store_builder_design" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_design" class="h-10 px-4 rounded-xl bg-tertiary text-white text-sm inline-flex items-center">Diseño</a>';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="p-4 md:p-6 space-y-4" x-data="storeBuilderOrders()" x-init="init()">
    <section class="bg-white border border-secondary/15 rounded-[24px] p-4 lg:p-5 shadow-xs space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary mb-1">PEDIDOS COMERCIALES</p>
                <p class="text-sm text-secondary">Lectura operativa enlazada con el core de pagos, sin duplicar la verdad financiera.</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="clearFilters()" class="h-10 px-4 rounded-xl border border-secondary/20 text-primary text-sm" x-show="hasActiveFilters()" x-cloak>Limpiar</button>
                <button type="button" @click="load()" class="h-10 px-4 rounded-xl border border-secondary/20 text-primary text-sm" :disabled="loading">
                    <span x-text="loading ? 'Actualizando...' : 'Refrescar'"></span>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
            <article class="rounded-[20px] border border-secondary/15 bg-[#f8fafc] px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">PEDIDOS</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="kpis.total_orders"></p>
            </article>
            <article class="rounded-[20px] border border-emerald-200 bg-emerald-50 px-4 py-3">
                <p class="label-mono text-[10px] text-emerald-700">PAGADOS</p>
                <p class="text-2xl font-bold text-emerald-800 mt-1" x-text="kpis.paid_orders"></p>
            </article>
            <article class="rounded-[20px] border border-amber-200 bg-amber-50 px-4 py-3">
                <p class="label-mono text-[10px] text-amber-700">ABIERTOS</p>
                <p class="text-2xl font-bold text-amber-800 mt-1" x-text="kpis.open_orders"></p>
            </article>
            <article class="rounded-[20px] border border-secondary/15 bg-[#f8fafc] px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">VOLUMEN</p>
                <p class="text-2xl font-bold text-primary mt-1" x-text="formatMoney(kpis.total_volume_cents)"></p>
            </article>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.3fr)_220px_220px_220px] gap-3">
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">BUSCAR</span>
                <input x-model="filters.query" type="search" placeholder="Pedido, cliente, email, SKU..." class="h-11 px-4 rounded-xl border border-secondary/20 bg-white text-sm text-primary">
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">ESTADO</span>
                <select x-model="filters.status" class="h-11 px-4 rounded-xl border border-secondary/20 bg-white text-sm text-primary">
                    <option value="">Todos</option>
                    <option value="paid">Pagado</option>
                    <option value="pending">Pendiente</option>
                    <option value="checkout_error">Checkout error</option>
                    <option value="failed">Fallido</option>
                </select>
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">PROVEEDOR</span>
                <select x-model="filters.provider" class="h-11 px-4 rounded-xl border border-secondary/20 bg-white text-sm text-primary">
                    <option value="">Todos</option>
                    <template x-for="provider in providerOptions" :key="provider">
                        <option :value="provider" x-text="provider"></option>
                    </template>
                </select>
            </label>
            <label class="grid gap-2">
                <span class="label-mono text-[10px] text-secondary">ORDENAR</span>
                <select x-model="filters.sort" class="h-11 px-4 rounded-xl border border-secondary/20 bg-white text-sm text-primary">
                    <option value="recent">Más recientes</option>
                    <option value="oldest">Más antiguos</option>
                    <option value="amount_desc">Importe mayor</option>
                    <option value="amount_asc">Importe menor</option>
                </select>
            </label>
        </div>

        <div class="flex items-center justify-between gap-3 text-sm text-secondary">
            <p><strong class="text-primary" x-text="filteredOrders.length"></strong> pedidos visibles</p>
            <p x-show="error" x-text="error" class="text-red-700" x-cloak></p>
        </div>

        <div class="space-y-3" x-show="!loading" x-cloak>
            <template x-if="!filteredOrders.length">
                <article class="rounded-[20px] border border-dashed border-secondary/25 bg-[#f8fafc] px-5 py-8 text-center text-sm text-secondary">
                    No hay pedidos que coincidan con los filtros actuales.
                </article>
            </template>

            <template x-for="order in filteredOrders" :key="order.id">
                <article class="rounded-[22px] border border-secondary/15 bg-white shadow-xs overflow-hidden">
                    <button type="button" class="w-full text-left px-4 py-4 lg:px-5 lg:py-5" @click="toggleExpanded(order.id)">
                        <div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-4">
                            <div class="space-y-2 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-base lg:text-lg font-bold text-primary" x-text="order.order_code || ('Pedido #' + order.id)"></h3>
                                    <span class="inline-flex h-7 px-3 rounded-full items-center text-xs font-semibold border" :class="statusClass(order.status)" x-text="prettyStatus(order.status)"></span>
                                </div>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-secondary">
                                    <span x-text="order.customer_name || 'Sin nombre'"></span>
                                    <span x-text="order.customer_email || 'Sin email'"></span>
                                    <span x-show="order.customer_phone" x-text="order.customer_phone"></span>
                                </div>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-secondary">
                                    <span x-text="'Pedido local #' + order.id"></span>
                                    <span x-show="order.payment_order_id" x-text="'Cobro core #' + order.payment_order_id"></span>
                                    <a x-show="order.client_id" :href="'admin.php?view=clientes&modo=detalle&id=' + order.client_id" :hx-get="'router.php?view=clientes&modo=detalle&id=' + order.client_id" hx-target="#main-content" :hx-push-url="'admin.php?view=clientes&modo=detalle&id=' + order.client_id" class="text-tertiary hover:underline" x-text="'Cliente CRM #' + order.client_id"></a>
                                    <span x-show="order.provider_code" x-text="order.provider_code"></span>
                                    <span x-show="order.payment_method" x-text="order.payment_method"></span>
                                </div>
                            </div>
                            <div class="flex items-start gap-4 xl:justify-end">
                                <div class="text-left xl:text-right">
                                    <p class="text-xl font-bold text-primary" x-text="formatMoney(order.amount_total_cents)"></p>
                                    <p class="text-xs text-secondary" x-text="order.paid_at || order.created_at || ''"></p>
                                </div>
                                <div class="pt-1 text-secondary">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 transition-transform" :class="expanded[order.id] ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.51a.75.75 0 01-1.08 0l-4.25-4.51a.75.75 0 01.02-1.06z" clip-rule="evenodd"/>
                                    </svg>
                                </div>
                            </div>
                        </div>
                    </button>

                    <div x-show="expanded[order.id]" x-collapse>
                        <div class="border-t border-secondary/10 bg-[#f8fafc] px-4 py-4 lg:px-5 lg:py-5 space-y-4">
                            <div class="grid grid-cols-1 lg:grid-cols-4 gap-3 text-sm">
                                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                    <p class="label-mono text-[10px] text-secondary">MONEDA</p>
                                    <p class="font-semibold text-primary mt-1" x-text="order.currency || 'EUR'"></p>
                                </div>
                                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                    <p class="label-mono text-[10px] text-secondary">SUBTOTAL</p>
                                    <p class="font-semibold text-primary mt-1" x-text="formatMoney(order.items_subtotal_cents || 0)"></p>
                                </div>
                                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                    <p class="label-mono text-[10px] text-secondary">ENVÍO</p>
                                    <p class="font-semibold text-primary mt-1" x-text="formatMoney(order.shipping_amount_cents || 0)"></p>
                                </div>
                                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                    <p class="label-mono text-[10px] text-secondary">LÍNEAS</p>
                                    <p class="font-semibold text-primary mt-1" x-text="Array.isArray(order.items) ? order.items.length : 0"></p>
                                </div>
                                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                    <p class="label-mono text-[10px] text-secondary">CREADO</p>
                                    <p class="font-semibold text-primary mt-1" x-text="order.created_at || '-'"></p>
                                </div>
                                <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3">
                                    <p class="label-mono text-[10px] text-secondary">PAGADO</p>
                                    <p class="font-semibold text-primary mt-1" x-text="order.paid_at || 'Pendiente'"></p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 xl:grid-cols-3 gap-3 text-sm">
                                <div class="rounded-[20px] border border-secondary/10 bg-white px-4 py-4 space-y-2">
                                    <p class="label-mono text-[10px] text-secondary">ENTREGA</p>
                                    <p class="font-semibold text-primary" x-text="order.shipping_method_label || order.shipping_method_code || 'Sin método'"></p>
                                    <p class="text-secondary whitespace-pre-line" x-text="addressSummary(order.shipping_address)"></p>
                                </div>
                                <div class="rounded-[20px] border border-secondary/10 bg-white px-4 py-4 space-y-2">
                                    <p class="label-mono text-[10px] text-secondary">FACTURACIÓN</p>
                                    <p class="font-semibold text-primary" x-text="sameBilling(order) ? 'Misma que envío' : 'Dirección específica'"></p>
                                    <p class="text-secondary whitespace-pre-line" x-text="sameBilling(order) ? addressSummary(order.shipping_address) : addressSummary(order.billing_address)"></p>
                                </div>
                                <div class="rounded-[20px] border border-secondary/10 bg-white px-4 py-4 space-y-2">
                                    <p class="label-mono text-[10px] text-secondary">NOTAS CLIENTE</p>
                                    <p class="text-secondary whitespace-pre-line" x-text="order.customer_notes || 'Sin notas del comprador.'"></p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-[220px_minmax(0,1fr)] gap-4">
                                <label class="grid gap-2">
                                    <span class="label-mono text-[10px] text-secondary">ESTADO STAFF</span>
                                    <select :value="order.staff_status || 'new'" @change="updateDraft(order.id, 'staff_status', $event.target.value)" class="h-11 px-4 rounded-xl border border-secondary/20 bg-white text-sm text-primary">
                                        <option value="new">Nuevo</option>
                                        <option value="reviewed">Revisado</option>
                                        <option value="packed">Preparado</option>
                                        <option value="fulfilled">Completado</option>
                                        <option value="cancelled">Cancelado</option>
                                    </select>
                                </label>
                                <label class="grid gap-2">
                                    <span class="label-mono text-[10px] text-secondary">NOTAS INTERNAS</span>
                                    <textarea :value="draftValue(order.id, 'internal_notes', order.internal_notes || '')" @input="updateDraft(order.id, 'internal_notes', $event.target.value)" class="min-h-[120px] px-4 py-3 rounded-[20px] border border-secondary/20 bg-white text-sm text-primary" placeholder="Seguimiento comercial, incidencias, observaciones internas..."></textarea>
                                </label>
                            </div>

                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <button type="button" @click="resetDraft(order)" class="h-10 px-4 rounded-xl border border-secondary/20 text-sm text-primary">Restaurar</button>
                                <button type="button" @click="saveOrderStaff(order)" class="h-10 px-4 rounded-xl bg-tertiary text-white text-sm" :disabled="savingOrderId === order.id">
                                    <span x-text="savingOrderId === order.id ? 'Guardando...' : 'Guardar ficha staff'"></span>
                                </button>
                            </div>

                            <div class="rounded-[20px] border border-secondary/10 bg-white overflow-hidden">
                                <div class="px-4 py-3 border-b border-secondary/10">
                                    <p class="label-mono text-[10px] text-secondary">LÍNEAS DEL PEDIDO</p>
                                </div>
                                <div class="divide-y divide-secondary/10">
                                    <template x-if="!order.items || !order.items.length">
                                        <div class="px-4 py-4 text-sm text-secondary">Sin líneas registradas.</div>
                                    </template>
                                    <template x-for="item in (order.items || [])" :key="(item.product_slug || item.product_name || '') + '-' + item.sku">
                                        <div class="px-4 py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="font-semibold text-primary" x-text="item.product_name || 'Producto'"></p>
                                                <p class="text-sm text-secondary">
                                                    <span x-show="item.sku" x-text="item.sku"></span>
                                                    <span x-show="item.sku && item.product_slug"> · </span>
                                                    <span x-show="item.product_slug" x-text="item.product_slug"></span>
                                                </p>
                                            </div>
                                            <div class="text-left lg:text-right text-sm">
                                                <p class="font-semibold text-primary" x-text="(item.quantity || 0) + ' x ' + formatMoney(item.unit_price_cents)"></p>
                                                <p class="text-secondary" x-text="formatMoney(item.line_total_cents)"></p>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </article>
            </template>
        </div>
    </section>
</div>

<script>
function storeBuilderOrders() {
  return {
    endpoint: 'router.php?view=store_builder_orders&action=list_orders&ajax=1',
    loading: false,
    error: '',
    orders: [],
    expanded: {},
    staffDrafts: {},
    savingOrderId: 0,
    filters: {
      query: '',
      status: '',
      provider: '',
      sort: 'recent'
    },
    init() {
      this.load();
    },
    async load() {
      this.loading = true;
      this.error = '';
      try {
        const rsp = await fetch(this.endpoint, { credentials: 'same-origin' });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!rsp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar los pedidos');
        this.orders = Array.isArray(data.orders) ? data.orders : [];
        this.staffDrafts = {};
        this.orders.forEach((order) => {
          this.staffDrafts[order.id] = {
            staff_status: order.staff_status || 'new',
            internal_notes: order.internal_notes || ''
          };
        });
        if (!this.orders.length) this.expanded = {};
      } catch (e) {
        this.error = (e && e.message) ? e.message : 'No se pudieron cargar los pedidos';
        if (window.crmToast) window.crmToast(this.error, 'error');
        else if (window.showToast) window.showToast(this.error, 'error');
      } finally {
        this.loading = false;
      }
    },
    formatMoney(cents) {
      return (Number(cents || 0) / 100).toFixed(2).replace('.', ',') + ' EUR';
    },
    addressSummary(address) {
      const data = address && typeof address === 'object' ? address : {};
      const lines = [];
      const header = [data.full_name || '', data.line1 || ''].filter(Boolean).join(' · ');
      if (header) lines.push(header);
      if (data.line2) lines.push(String(data.line2));
      const cityLine = [data.zip_code || '', data.city || '', data.province || ''].filter(Boolean).join(' ');
      if (cityLine) lines.push(cityLine);
      if (data.country) lines.push(String(data.country));
      return lines.length ? lines.join('\n') : 'Sin dirección registrada.';
    },
    sameBilling(order) {
      const shipping = this.addressSummary(order.shipping_address);
      const billing = this.addressSummary(order.billing_address);
      return shipping === billing;
    },
    prettyStatus(status) {
      const s = String(status || '').toLowerCase();
      if (s === 'paid') return 'Pagado';
      if (s === 'failed') return 'Fallido';
      if (s === 'checkout_error') return 'Checkout error';
      return 'Pendiente';
    },
    statusClass(status) {
      const s = String(status || '').toLowerCase();
      if (s === 'paid') return 'border-emerald-200 bg-emerald-50 text-emerald-700';
      if (s === 'failed') return 'border-red-200 bg-red-50 text-red-700';
      if (s === 'checkout_error') return 'border-amber-200 bg-amber-50 text-amber-700';
      return 'border-slate-200 bg-slate-100 text-slate-700';
    },
    toggleExpanded(id) {
      this.expanded[id] = !this.expanded[id];
    },
    draftValue(id, field, fallback = '') {
      return this.staffDrafts[id] && Object.prototype.hasOwnProperty.call(this.staffDrafts[id], field)
        ? this.staffDrafts[id][field]
        : fallback;
    },
    updateDraft(id, field, value) {
      if (!this.staffDrafts[id]) this.staffDrafts[id] = {};
      this.staffDrafts[id][field] = value;
    },
    resetDraft(order) {
      this.staffDrafts[order.id] = {
        staff_status: order.staff_status || 'new',
        internal_notes: order.internal_notes || ''
      };
    },
    async saveOrderStaff(order) {
      const draft = this.staffDrafts[order.id] || {
        staff_status: order.staff_status || 'new',
        internal_notes: order.internal_notes || ''
      };
      this.savingOrderId = order.id;
      try {
        const fd = new FormData();
        fd.append('id', String(order.id));
        fd.append('staff_status', String(draft.staff_status || 'new'));
        fd.append('internal_notes', String(draft.internal_notes || ''));
        const rsp = await fetch('router.php?view=store_builder_orders&action=save_order_staff&ajax=1', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!rsp.ok || !data.ok) throw new Error(data.error || 'No se pudo guardar la ficha staff');
        order.staff_status = String(draft.staff_status || 'new');
        order.internal_notes = String(draft.internal_notes || '');
        if (window.crmToast) window.crmToast('Ficha staff guardada', 'success');
        else if (window.showToast) window.showToast('Ficha staff guardada', 'success');
      } catch (e) {
        const message = (e && e.message) ? e.message : 'No se pudo guardar la ficha staff';
        if (window.crmToast) window.crmToast(message, 'error');
        else if (window.showToast) window.showToast(message, 'error');
      } finally {
        this.savingOrderId = 0;
      }
    },
    clearFilters() {
      this.filters.query = '';
      this.filters.status = '';
      this.filters.provider = '';
      this.filters.sort = 'recent';
    },
    hasActiveFilters() {
      return !!(this.filters.query.trim() || this.filters.status || this.filters.provider || this.filters.sort !== 'recent');
    },
    get providerOptions() {
      return [...new Set(this.orders.map((o) => String(o.provider_code || '').trim()).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'es'));
    },
    get kpis() {
      const paidOrders = this.orders.filter((o) => String(o.status || '').toLowerCase() === 'paid').length;
      const openOrders = this.orders.filter((o) => ['pending', 'checkout_error', 'failed'].includes(String(o.status || '').toLowerCase())).length;
      const totalVolume = this.orders.reduce((acc, o) => acc + Number(o.amount_total_cents || 0), 0);
      return {
        total_orders: this.orders.length,
        paid_orders: paidOrders,
        open_orders: openOrders,
        total_volume_cents: totalVolume
      };
    },
    matchOrder(order) {
      const query = this.filters.query.trim().toLowerCase();
      const status = String(this.filters.status || '').toLowerCase();
      const provider = String(this.filters.provider || '').toLowerCase();
      const orderStatus = String(order.status || '').toLowerCase();
      const orderProvider = String(order.provider_code || '').toLowerCase();

      if (status && orderStatus !== status) return false;
      if (provider && orderProvider !== provider) return false;
      if (!query) return true;

      const itemText = Array.isArray(order.items)
        ? order.items.map((item) => [item.product_name || '', item.product_slug || '', item.sku || ''].join(' ')).join(' ')
        : '';

      const haystack = [
        order.order_code || '',
        order.customer_name || '',
        order.customer_email || '',
        order.provider_code || '',
        order.payment_method || '',
        itemText
      ].join(' ').toLowerCase();

      return haystack.includes(query);
    },
    sortOrders(list) {
      const copy = Array.isArray(list) ? [...list] : [];
      if (this.filters.sort === 'oldest') return copy.sort((a, b) => Number(a.id || 0) - Number(b.id || 0));
      if (this.filters.sort === 'amount_desc') return copy.sort((a, b) => Number(b.amount_total_cents || 0) - Number(a.amount_total_cents || 0));
      if (this.filters.sort === 'amount_asc') return copy.sort((a, b) => Number(a.amount_total_cents || 0) - Number(b.amount_total_cents || 0));
      return copy.sort((a, b) => Number(b.id || 0) - Number(a.id || 0));
    },
    get filteredOrders() {
      return this.sortOrders(this.orders.filter((order) => this.matchOrder(order)));
    }
  };
}
</script>
