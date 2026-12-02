<?php
require_once __DIR__ . '/../../../db.php';

// Register module in core_media_collections so the media picker accepts uploads for this entity type
try {
    $pdo->exec("INSERT INTO core_media_collections (slug, name, module_slug, entity_type_prefix, default_entity_id, is_active)
        SELECT 'clientes_peludos','Clientes Peludos','clientes_peludos','clientes_peludos_pet',1,1
        WHERE NOT EXISTS (SELECT 1 FROM core_media_collections WHERE slug='clientes_peludos')");
} catch (Throwable $_e) { /* tabla puede no existir aún en instalaciones antiguas */ }

$q               = trim((string) ($_GET['q'] ?? ''));
$breedFilter     = trim((string) ($_GET['breed'] ?? ''));
$statusFilter    = trim((string) ($_GET['status'] ?? ''));
$insightFilter   = trim((string) ($_GET['insight'] ?? ''));
$tagFilter       = trim((string) ($_GET['tag'] ?? ''));
$alertFilter     = trim((string) ($_GET['alert'] ?? ''));
$clientIdFilter  = (int) ($_GET['client_id'] ?? 0);
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = in_array((int) ($_GET['per_page'] ?? 50), [25, 50, 100], true) ? (int) ($_GET['per_page'] ?? 50) : 50;

$rows   = [];
$breeds = [];
$allTags = [];
$coreClients = [];
$params = [];
$where  = [];
$total  = 0;
$pages  = 1;

try { $_cpDriver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); } catch (\Throwable $_e) { $_cpDriver = 'mysql'; }

// Contadores para filtros
$statusCounts = ['activo' => 0, 'inactivo' => 0, 'en_tratamiento' => 0];
$insightCounts = ['reciente' => 0, 'sin_cita' => 0, 'alerta' => 0, 'nuevo' => 0];
$tagCounts = [];

if ($q !== '') {
    $qNorm = $q;
    if (class_exists('Normalizer')) {
        $nfd = \Normalizer::normalize($q, \Normalizer::FORM_D);
        if ($nfd !== false) {
            $qNorm = preg_replace('/\p{Mn}/u', '', $nfd) ?? $q;
        }
    }
    $qNorm = mb_strtolower($qNorm, 'UTF-8');
    $where[] = '(p.pet_name LIKE :q1 OR p.owner_name LIKE :q2 OR p.breed LIKE :q3 OR c.name LIKE :q4)';
    $params[':q1'] = '%' . $qNorm . '%';
    $params[':q2'] = '%' . $qNorm . '%';
    $params[':q3'] = '%' . $qNorm . '%';
    $params[':q4'] = '%' . $qNorm . '%';
}
if ($breedFilter !== '') {
    $where[] = 'p.breed = :breed';
    $params[':breed'] = $breedFilter;
}
if ($statusFilter !== '') {
    $statusNorm = strtolower(str_replace(' ', '_', $statusFilter));
    $where[] = '(p.status = :status OR p.status = :status_norm)';
    $params[':status'] = $statusFilter;
    $params[':status_norm'] = $statusNorm;
}
if ($alertFilter === 'con_alerta') {
    $where[] = "p.medical_alert IS NOT NULL AND p.medical_alert != ''";
} elseif ($alertFilter === 'sin_alerta') {
    $where[] = "(p.medical_alert IS NULL OR p.medical_alert = '')";
} elseif (in_array($alertFilter, ['alta', 'media', 'baja'], true)) {
    $where[] = 'p.medical_alert LIKE :alert_sev';
    $params[':alert_sev'] = '[' . $alertFilter . ']%';
}
if ($insightFilter === 'sin_cita') {
    $sinCitaDate = $_cpDriver === 'sqlite'
        ? "datetime('now', '-60 days')"
        : 'DATE_SUB(NOW(), INTERVAL 60 DAY)';
    $where[] = "(h_last.last_visit_at IS NULL OR h_last.last_visit_at < {$sinCitaDate})";
} elseif ($insightFilter === 'alerta') {
    $where[] = "p.medical_alert IS NOT NULL AND p.medical_alert != ''";
} elseif ($insightFilter === 'nuevo') {
    $where[] = "DATE(p.created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
}
if ($tagFilter !== '' && $tagFilter !== 'all') {
    $where[] = "(p.temperament_tag LIKE :tag1 OR p.coat_type LIKE :tag2)";
    $params[':tag1'] = '%' . $tagFilter . '%';
    $params[':tag2'] = '%' . $tagFilter . '%';
}
if ($clientIdFilter > 0) {
    $where[] = 'p.client_id = :client_id';
    $params[':client_id'] = $clientIdFilter;
}

$baseFrom    = 'FROM mod_clientes_peludos_pets p LEFT JOIN clients c ON c.id = p.client_id LEFT JOIN (SELECT pet_id, MAX(created_at) AS last_visit_at FROM mod_clientes_peludos_historial GROUP BY pet_id) h_last ON h_last.pet_id = p.id';
$whereClause = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

try {
    // Verificar que la tabla existe y tiene datos
    $debugStmt = $pdo->query("SELECT COUNT(*) as total FROM mod_clientes_peludos_pets");
    $debugRow = $debugStmt->fetch(PDO::FETCH_ASSOC);
    error_log('DEBUG clientes_peludos panel: total pets in table = ' . ($debugRow['total'] ?? 'ERROR'));

    // Cargar razas
    try {
        $breedStmt = $pdo->query("SELECT DISTINCT breed FROM mod_clientes_peludos_pets WHERE breed IS NOT NULL AND breed <> '' ORDER BY breed ASC");
        $breeds = $breedStmt ? $breedStmt->fetchAll(PDO::FETCH_COLUMN) : [];
    } catch (Exception $e) {
        error_log('clientes_peludos breeds query error (ignorado): ' . $e->getMessage());
        $breeds = [];
    }

    // Cargar razas predefinidas
    try {
        $breedsListStmt = $pdo->query("SELECT id, name FROM mod_clientes_peludos_breeds ORDER BY name ASC");
        $allBreeds = $breedsListStmt ? $breedsListStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Exception $e) {
        error_log('clientes_peludos breeds list query error: ' . $e->getMessage());
        $allBreeds = [];
    }

    // Cargar estados personalizados
    try {
        $statesStmt = $pdo->query("SELECT id, name, color, is_default FROM mod_clientes_peludos_states ORDER BY name ASC");
        $allStates = $statesStmt ? $statesStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Exception $e) {
        error_log('clientes_peludos states query error: ' . $e->getMessage());
        $allStates = [];
    }

    // Cargar todas las etiquetas disponibles
    try {
        $tagsStmt = $pdo->query('SELECT id, name, color FROM mod_clientes_peludos_tags ORDER BY name ASC');
        $allTags = $tagsStmt ? $tagsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Exception $e) {
        error_log('clientes_peludos tags query error (ignorado): ' . $e->getMessage());
        $allTags = [];
    }
    try {
        $clientsStmt = $pdo->query("SELECT id, name, phone, address FROM clients ORDER BY name ASC LIMIT 5000");
        $coreClients = $clientsStmt ? ($clientsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        $coreClients = [];
    }
    $tagColorMap = [];
    foreach ($allTags as $_t) {
        $tagColorMap[strtolower(trim((string) $_t['name']))] = (string) $_t['color'];
    }

    // Calcular contadores por estado (sin aplicar otros filtros, solo para contar)
    $baseTotalWhere = [];
    if ($q !== '') {
        $baseTotalWhere[] = "(p.pet_name LIKE :q1 OR p.owner_name LIKE :q2 OR p.breed LIKE :q3)";
    }
    if ($breedFilter !== '') $baseTotalWhere[] = "p.breed = :breed";
    if ($clientIdFilter > 0) $baseTotalWhere[] = "p.client_id = :client_id";

    $baseParams = [];
    if ($q !== '') {
        $baseParams[':q1'] = '%' . $qNorm . '%';
        $baseParams[':q2'] = '%' . $qNorm . '%';
        $baseParams[':q3'] = '%' . $qNorm . '%';
    }
    if ($breedFilter !== '') $baseParams[':breed'] = $breedFilter;
    if ($clientIdFilter > 0) $baseParams[':client_id'] = $clientIdFilter;

    $baseTotalClause = $baseTotalWhere !== [] ? ' WHERE ' . implode(' AND ', $baseTotalWhere) : '';

    $stmtS = $pdo->prepare('SELECT status, COUNT(*) as cnt FROM mod_clientes_peludos_pets p' . $baseTotalClause . ' GROUP BY status');
    $stmtS->execute($baseParams);
    foreach ($stmtS->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $statusCounts[(string) $row['status']] = (int) $row['cnt'];
    }

    // Contar total
    $countStmt = $pdo->prepare('SELECT COUNT(*) ' . $baseFrom . $whereClause);
    $countStmt->execute($params);
    $total = (int) ($countStmt->fetchColumn() ?: 0);

    $pages  = max(1, (int) ceil($total / $perPage));
    $page   = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    if ($q !== '') {
        $_orderBy = 'ORDER BY CASE WHEN (p.pet_name LIKE :q_s1 OR p.owner_name LIKE :q_s2 OR p.breed LIKE :q_s3 OR c.name LIKE :q_s4) THEN 0 ELSE 1 END, p.updated_at DESC, p.id DESC';
    } else {
        $_orderBy = 'ORDER BY p.updated_at DESC, p.id DESC';
    }
    $stmt = $pdo->prepare('SELECT p.*, c.name AS crm_client_name, c.phone AS crm_client_phone, c.address AS crm_client_address, h_last.last_visit_at ' . $baseFrom . $whereClause . ' ' . $_orderBy . ' LIMIT :limit OFFSET :offset');
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    if ($q !== '') {
        $stmt->bindValue(':q_s1', $qNorm . '%');
        $stmt->bindValue(':q_s2', $qNorm . '%');
        $stmt->bindValue(':q_s3', $qNorm . '%');
        $stmt->bindValue(':q_s4', $qNorm . '%');
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Flag inactivity per row (no visit in historial for 60+ days)
    $_inactiveTs = time() - 60 * 86400;
    foreach ($rows as &$_row) {
        $_lvTs = !empty($_row['last_visit_at']) ? strtotime((string) $_row['last_visit_at']) : null;
        $_refTs = $_lvTs ?? strtotime((string) ($_row['created_at'] ?? ''));
        $_row['_inactive']        = $_refTs !== false && $_refTs < $_inactiveTs;
        $_row['_days_since_visit'] = $_lvTs !== null ? (int) round((time() - $_lvTs) / 86400) : null;
    }
    unset($_row);
} catch (Throwable $e) {
    error_log('clientes_peludos panel error: ' . $e->getMessage());
}

// Count total inactive pets (independent of current page/filters)
$totalInactive = 0;
try {
    $_inactDate = $_cpDriver === 'sqlite' ? "datetime('now', '-60 days')" : 'DATE_SUB(NOW(), INTERVAL 60 DAY)';
    $_inactStmt = $pdo->query(
        "SELECT COUNT(*) FROM mod_clientes_peludos_pets p
         LEFT JOIN (SELECT pet_id, MAX(created_at) AS last_visit_at FROM mod_clientes_peludos_historial GROUP BY pet_id) h_last ON h_last.pet_id = p.id
         WHERE (h_last.last_visit_at IS NULL OR h_last.last_visit_at < {$_inactDate})"
    );
    $totalInactive = $_inactStmt ? (int) $_inactStmt->fetchColumn() : 0;
} catch (Throwable $_e) {}

$mediaCountMap = [];
if (!empty($rows)) {
    $ids = array_values(array_filter(array_unique(array_map(static fn($r) => (int) ($r['id'] ?? 0), $rows)), static fn($v) => $v > 0));
    if ($ids !== []) {
        try {
            $ph    = implode(',', array_fill(0, count($ids), '?'));
            $mStmt = $pdo->prepare("SELECT entity_id, COUNT(*) AS total FROM core_media WHERE entity_type = 'clientes_peludos_pet' AND entity_id IN ($ph) GROUP BY entity_id");
            $mStmt->execute($ids);
            foreach ($mStmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $mediaCountMap[(int) ($m['entity_id'] ?? 0)] = (int) ($m['total'] ?? 0);
            }
        } catch (Throwable $e) {}
    }
}

$shown = count($rows);
$paginationBase = 'router.php?view=clientes_peludos_panel'
    . ($q !== '' ? '&q=' . urlencode($q) : '')
    . ($breedFilter !== '' ? '&breed=' . urlencode($breedFilter) : '')
    . ($statusFilter !== '' ? '&status=' . urlencode($statusFilter) : '')
    . ($insightFilter !== '' ? '&insight=' . urlencode($insightFilter) : '')
    . ($tagFilter !== '' ? '&tag=' . urlencode($tagFilter) : '')
    . ($alertFilter !== '' ? '&alert=' . urlencode($alertFilter) : '')
    . ($clientIdFilter > 0 ? '&client_id=' . $clientIdFilter : '')
    . '&per_page=' . $perPage;

// Helper for building filter base URLs
$_qp = ($q !== '' ? '&q=' . urlencode($q) : '')
     . ($breedFilter !== '' ? '&breed=' . urlencode($breedFilter) : '')
     . ($clientIdFilter > 0 ? '&client_id=' . $clientIdFilter : '')
     . '&per_page=' . $perPage;
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Clientes Peludos';
    $moduleHeroDescription = 'Gestión operativa de Clientes Peludos.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div x-data="{
  showNew: false,
  suppressNewUntil: 0,
  savingNewPet: false,
  viewMode: localStorage.getItem('clientes_peludos_viewMode') || 'list',
  loading: false,
  selectedPets: [],
  selectAll: false,
  assigningTagId: null,
  sdOpen: false, sdResults: [], sdLoading: false, sdTotal: 0, sdQ: '',
  async sdFetch(q) {
    this.sdQ = q;
    if (q.length < 2) { this.sdOpen = false; this.sdResults = []; return; }
    this.sdLoading = true; this.sdOpen = true;
    try {
      const r = await fetch('router.php?view=clientes_peludos_panel&action=search_pets&q=' + encodeURIComponent(q));
      const d = await r.json();
      if (d.ok) { this.sdResults = d.results; this.sdTotal = d.total; }
    } catch(e) {}
    finally { this.sdLoading = false; }
  },
  sdClear() {
    this.sdQ = ''; this.sdOpen = false; this.sdResults = [];
    const inp = document.getElementById('cp-search-input');
    if (inp) { inp.value = ''; inp.dispatchEvent(new Event('input')); inp.focus(); }
  },
  sdHL(text, q) {
    if (!q || !text) return String(text || '').replace(/</g,'&lt;');
    const safe = String(text || '').replace(/</g,'&lt;');
    const re = new RegExp('(' + q.replace(/[.*+?^${}()|[\]\\]/g,'\\$&') + ')', 'gi');
    return safe.replace(re,'<strong>$1</strong>');
  },
  sdGo(id) {
    this.sdOpen = false;
    htmx.ajax('GET','router.php?view=clientes_peludos_expediente&id='+id,{target:'#main-content',swap:'innerHTML'});
  },
  openNewForm() {
    if (Date.now() < this.suppressNewUntil) return;
    this.showNew = true;
  },
  closeNewForm() {
    this.showNew = false;
    this.suppressNewUntil = Date.now() + 500;
    try { localStorage.removeItem('clientes_peludos_showNew'); } catch(_) {}
    try {
      const form = document.getElementById('formNewPet');
      if (form && typeof form.reset === 'function') form.reset();
    } catch(_) {}
  },
  allMasterTags: <?php echo htmlspecialchars(json_encode($allTags), ENT_QUOTES, 'UTF-8'); ?>,
  allMasterStates: <?php
    if (!empty($allStates)) {
        $_statesForPicker = array_map(function($_s) {
            return [
                'id'         => $_s['id'],
                'name'       => $_s['name'],
                'slug'       => strtolower(str_replace(' ', '_', (string) $_s['name'])),
                'color'      => $_s['color'],
                'is_default' => $_s['is_default'],
            ];
        }, $allStates);
    } else {
        $_statesForPicker = [
            ['id' => 'activo',         'name' => 'Activo',         'slug' => 'activo',         'color' => '#10B981', 'is_default' => 1],
            ['id' => 'inactivo',       'name' => 'Inactivo',       'slug' => 'inactivo',       'color' => '#64748B', 'is_default' => 0],
            ['id' => 'en_tratamiento', 'name' => 'En tratamiento', 'slug' => 'en_tratamiento', 'color' => '#F59E0B', 'is_default' => 0],
        ];
    }
    echo htmlspecialchars(json_encode($_statesForPicker), ENT_QUOTES, 'UTF-8');
  ?>,
  statusPickerOpen: false,
  statusPickerPetId: null,
  statusPickerPetName: '',
  statusPickerCurrent: '',
  statusPickerSaving: false,
  suppressTagPickerUntil: 0,
  openStatusPicker(petId, petName, currentStatus) {
    this.statusPickerPetId = petId;
    this.statusPickerPetName = petName;
    this.statusPickerCurrent = currentStatus;
    this.statusPickerOpen = true;
  },
  closeStatusPicker() {
    this.statusPickerOpen = false;
    this.statusPickerPetId = null;
    this.statusPickerPetName = '';
    this.statusPickerCurrent = '';
  },
  async selectStatus(newSlug) {
    if (this.statusPickerSaving || newSlug === this.statusPickerCurrent) { this.closeStatusPicker(); return; }
    this.statusPickerSaving = true;
    const fd = new FormData();
    fd.append('pet_id', this.statusPickerPetId);
    fd.append('status', newSlug);
    try {
      const r = await fetch('router.php?view=clientes_peludos_panel&action=update_pet_status', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
      const d = await r.json();
      if (d.ok) {
        this.statusPickerCurrent = newSlug;
        this.suppressTagPickerUntil = Date.now() + 700;
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Estado actualizado', type: 'success' } }));
        this.closeStatusPicker();
        htmx.ajax('GET', 'router.php?view=clientes_peludos_panel<?php
          echo $q !== '' ? "&q=" . urlencode($q) : "";
          echo $statusFilter !== '' ? "&status=" . urlencode($statusFilter) : "";
          echo $tagFilter !== '' && $tagFilter !== 'all' ? "&tag=" . urlencode($tagFilter) : "";
          echo $alertFilter !== '' ? "&alert=" . urlencode($alertFilter) : "";
          echo "&per_page=" . $perPage;
        ?>', {target: '#main-content', swap: 'innerHTML'});
      } else {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error al guardar', type: 'error' } }));
      }
    } catch(e) {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
    } finally { this.statusPickerSaving = false; }
  },
  tagPickerSaving: false,
  inlineTagPetId: null,
  inlineTagSelected: [],
  _parseTagsCsv(raw) {
    return String(raw || '').split(',').map(t => t.trim()).filter(Boolean);
  },
  _serializeTagsCsv(arr) {
    return (arr || []).map(v => String(v || '').trim()).filter(Boolean).join(', ');
  },
  openInlineTagPicker(petId, currentTags) {
    if (Date.now() < this.suppressTagPickerUntil) return;
    if (this.inlineTagPetId === petId) {
      this.inlineTagPetId = null;
      this.inlineTagSelected = [];
      return;
    }
    this.inlineTagPetId = petId;
    this.inlineTagSelected = this._parseTagsCsv(currentTags);
  },
  closeInlineTagPicker() {
    this.inlineTagPetId = null;
    this.inlineTagSelected = [];
  },
  inlineTagIsSelected(tagName) {
    return this.inlineTagSelected.includes(String(tagName || ''));
  },
  inlineTagToggle(tagName) {
    const name = String(tagName || '');
    const idx = this.inlineTagSelected.indexOf(name);
    if (idx === -1) this.inlineTagSelected.push(name);
    else this.inlineTagSelected.splice(idx, 1);
  },
  async _savePickerTags() {
    if (!this.inlineTagPetId) return;
    const fd = new FormData();
    fd.append('pet_id', this.inlineTagPetId);
    fd.append('temperament_tag', this._serializeTagsCsv(this.inlineTagSelected));
    try {
      const r = await fetch('router.php?view=clientes_peludos_panel&action=update_pet_tags', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
      const d = await r.json();
      if (!d.ok) window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error al guardar', type: 'error' } }));
    } catch(e) {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
    }
  },
  async saveInlineTags() {
    if (this.tagPickerSaving) return;
    this.tagPickerSaving = true;
    try {
      await this._savePickerTags();
    } finally {
      this.tagPickerSaving = false;
    }
    this.closeInlineTagPicker();
    htmx.ajax('GET', 'router.php?view=clientes_peludos_panel<?php
      echo $q !== '' ? "&q=" . urlencode($q) : "";
      echo $statusFilter !== '' ? "&status=" . urlencode($statusFilter) : "";
      echo $tagFilter !== '' && $tagFilter !== 'all' ? "&tag=" . urlencode($tagFilter) : "";
      echo $alertFilter !== '' ? "&alert=" . urlencode($alertFilter) : "";
      echo "&per_page=" . $perPage;
    ?>', {target: '#main-content', swap: 'innerHTML'});
  },
  toggleView(mode) {
    this.viewMode = mode;
    localStorage.setItem('clientes_peludos_viewMode', mode);
  },
  togglePet(petId) {
    const idx = this.selectedPets.indexOf(petId);
    if (idx === -1) {
      this.selectedPets.push(petId);
    } else {
      this.selectedPets.splice(idx, 1);
    }
    this.updateSelectAllCheckbox();
  },
  toggleSelectAll(totalInPage) {
    if (this.selectAll) {
      this.selectedPets = [];
      this.selectAll = false;
    } else {
      this.selectedPets = Array.from(document.querySelectorAll('.pet-checkbox:not(:checked)')).map(cb => parseInt(cb.value));
      this.selectAll = true;
    }
  },
  updateSelectAllCheckbox() {
    const checkboxes = document.querySelectorAll('.pet-checkbox');
    this.selectAll = checkboxes.length > 0 && Array.from(checkboxes).every(cb => cb.checked);
  },
  async assignTagToPets() {
    if (this.selectedPets.length === 0) { alert('Selecciona al menos un peludo'); return; }
    if (!this.assigningTagId) { alert('Selecciona una etiqueta'); return; }
    try {
      const formData = new FormData();
      formData.append('action', 'assign_tags');
      formData.append('pet_ids', JSON.stringify(this.selectedPets));
      formData.append('tag_id', this.assigningTagId);
      const resp = await fetch('router.php?view=clientes_peludos_panel&action=bulk_actions', { method: 'POST', body: formData, headers: { 'Accept': 'application/json' } });
      const result = await resp.json();
      if (result.ok) { location.reload(); } else { alert('Error: ' + (result.error || 'Error desconocido')); }
    } catch (e) { alert('Error: ' + e.message); }
  },
  bulkMode: false,
  bulkStatusOpen: false,
  confirmDeleteOpen: false,
  deletingPetId: null,
  deletingPetName: '',
  enterBulkMode() {
    this.bulkMode = true;
    this.selectedPets = [];
    this.selectAll = false;
  },
  exitBulkMode() {
    this.bulkMode = false;
    this.selectedPets = [];
    this.selectAll = false;
  },
  openConfirmDelete(petId, petName) {
    this.deletingPetId = petId;
    this.deletingPetName = petName;
    this.confirmDeleteOpen = true;
  },
  cancelConfirmDelete() {
    this.confirmDeleteOpen = false;
    this.deletingPetId = null;
    this.deletingPetName = '';
  },
  async confirmSingleDelete() {
    if (!this.deletingPetId) return;
    const fd = new FormData();
    fd.append('action', 'delete_pets');
    fd.append('pet_ids', JSON.stringify([this.deletingPetId]));
    try {
      const r = await fetch('router.php?view=clientes_peludos_panel&action=bulk_actions', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
      const raw = await r.text();
      let d = null;
      try { d = JSON.parse(raw); } catch (_) {}
      if (!d || typeof d !== 'object') {
        throw new Error('Respuesta inválida del servidor al eliminar.');
      }
      if (d.ok) {
        this.confirmDeleteOpen = false;
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Registro eliminado correctamente', type: 'success' } }));
        htmx.ajax('GET', 'router.php?view=clientes_peludos_panel<?php
          echo $q !== '' ? "&q=".urlencode($q) : "";
          echo $statusFilter !== '' ? "&status=".urlencode($statusFilter) : "";
          echo $tagFilter !== '' && $tagFilter !== 'all' ? "&tag=".urlencode($tagFilter) : "";
          echo $alertFilter !== '' ? "&alert=".urlencode($alertFilter) : "";
          echo "&per_page=".$perPage;
        ?>', {target: '#main-content', swap: 'innerHTML'});
      } else {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error al eliminar', type: 'error' } }));
      }
    } catch(e) {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: e.message || 'Error de red', type: 'error' } }));
    }
  },
  async exportSelected() {
    if (this.selectedPets.length === 0) {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Selecciona al menos un registro', type: 'error' } }));
      return;
    }
    try {
      const fd = new FormData();
      fd.append('pet_ids', JSON.stringify(this.selectedPets));
      const resp = await fetch('router.php?view=clientes_peludos_panel&action=export_pets', { method: 'POST', body: fd });
      if (!resp.ok) throw new Error('Error del servidor');
      const blob = await resp.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'clientes_peludos_' + new Date().toISOString().slice(0,10) + '.csv';
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      URL.revokeObjectURL(url);
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'CSV exportado correctamente', type: 'success' } }));
    } catch(e) {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error al exportar', type: 'error' } }));
    }
  },
  async bulkChangeStatus(newStatus, statusLabel) {
    if (this.selectedPets.length === 0) return;
    this.bulkStatusOpen = false;
    const fd = new FormData();
    fd.append('action', 'change_status');
    fd.append('pet_ids', JSON.stringify(this.selectedPets));
    fd.append('new_status', newStatus);
    try {
      const r = await fetch('router.php?view=clientes_peludos_panel&action=bulk_actions', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
      const d = await r.json();
      if (d.ok) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: `Estado cambiado a: ${statusLabel}`, type: 'success' } }));
        location.reload();
      } else {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error al cambiar estado', type: 'error' } }));
      }
    } catch(e) {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
    }
  },
  async deletePets() {
    if (this.selectedPets.length === 0) { alert('Selecciona al menos un peludo'); return; }
    if (!(await nxConfirm('¿Eliminar ' + this.selectedPets.length + ' peludo(s) seleccionado(s)? Esta acción no se puede deshacer.', { tone: 'danger' }))) return;
    try {
      const formData = new FormData();
      formData.append('action', 'delete_pets');
      formData.append('pet_ids', JSON.stringify(this.selectedPets));
      const resp = await fetch('router.php?view=clientes_peludos_panel&action=bulk_actions', { method: 'POST', body: formData, headers: { 'Accept': 'application/json' } });
      const raw = await resp.text();
      let result = null;
      try { result = JSON.parse(raw); } catch (_) {}
      if (!result || typeof result !== 'object') {
        throw new Error('Respuesta inválida del servidor al eliminar.');
      }
      if (result.ok) { location.reload(); } else { alert('Error: ' + (result.error || 'Error desconocido')); }
    } catch (e) { alert('Error: ' + e.message); }
  },
  async saveNewPet() {
    if (this.savingNewPet) return;
    const form = document.getElementById('formNewPet');
    if (!form) return;

    this.savingNewPet = true;
    try {
      const formData = new FormData(form);
      const resp = await fetch('router.php?view=clientes_peludos_panel&action=create_pet', {
        method: 'POST',
        body: formData
      });

      const raw = await resp.text();
      let data = null;
      try { data = JSON.parse(raw); } catch(_) {}
      if (!data || typeof data !== 'object') {
        throw new Error('Respuesta inesperada del servidor.');
      }

      if (data.ok) {
        this.showNew = false;
        this.suppressNewUntil = Date.now() + 800;
        this.suppressTagPickerUntil = Date.now() + 1200;
        try { localStorage.removeItem('clientes_peludos_showNew'); } catch(_) {}
        const newInline = document.getElementById('cp-new-inline');
        if (newInline) newInline.style.display = 'none';
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: data.message || 'Mascota guardada correctamente', type: 'success' } }));
        htmx.ajax('GET', 'router.php?view=clientes_peludos_panel', {target: '#main-content', swap: 'innerHTML'});
      } else {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: data.error || 'Error desconocido', type: 'error' } }));
      }
    } catch (e) {
      console.error('Error saving pet:', e);
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error: ' + e.message, type: 'error' } }));
    } finally {
      this.savingNewPet = false;
    }
  }
}" x-init="
  this.showNew = false; this.suppressNewUntil = 0;
  window.addEventListener('htmx:beforeSwap', () => {
    this.closeInlineTagPicker();
    this.statusPickerOpen = false;
    this.closeNewForm();
    this.suppressTagPickerUntil = Date.now() + 900;
  });
  window.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') {
      this.closeInlineTagPicker();
      if (this.statusPickerOpen) this.closeStatusPicker();
      if (this.showNew) this.closeNewForm();
    }
  });
" data-module-root="clientes_peludos" class="space-y-4 font-sans">

  <!-- Barra superior: búsqueda + botón nuevo -->
  <div class="flex items-center gap-3">
    <div class="flex-1 relative" @click.outside="sdOpen = false">
      <form hx-get="router.php?view=clientes_peludos_panel" hx-target="#main-content" hx-swap="innerHTML" class="relative">
        <input type="text" id="cp-search-input" name="q" value="<?php echo s($q); ?>"
               placeholder="Buscar por perro, dueño o raza..."
               @input.debounce.300ms="sdFetch($event.target.value)"
               @keydown.escape="sdOpen = false"
               hx-include="closest form"
               hx-preserve
               autocomplete="off"
               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> pl-4 pr-9">
        <button type="button" x-show="sdQ.length > 0" @click.prevent="sdClear()"
                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-secondary/50 hover:text-primary transition-colors">
          <i data-core-icon="x" class="w-3.5 h-3.5"></i>
        </button>
        <input type="hidden" name="breed" value="<?php echo s($breedFilter); ?>">
        <input type="hidden" name="status" value="<?php echo s($statusFilter); ?>">
        <input type="hidden" name="tag" value="<?php echo s($tagFilter); ?>">
        <input type="hidden" name="alert" value="<?php echo s($alertFilter); ?>">
        <input type="hidden" name="insight" value="<?php echo s($insightFilter); ?>">
        <?php if ($clientIdFilter > 0): ?><input type="hidden" name="client_id" value="<?php echo $clientIdFilter; ?>"><?php endif; ?>
        <input type="hidden" name="per_page" value="<?php echo $perPage; ?>">
        <input type="hidden" name="page" value="1">
      </form>

      <!-- Dropdown resultados -->
      <div x-show="sdOpen" x-cloak
           class="absolute top-full left-0 right-0 mt-1.5 bg-surface border border-secondary/20 rounded-xl shadow-2xl z-50 overflow-hidden"
           style="max-height:420px;overflow-y:auto;">

        <!-- Cargando -->
        <div x-show="sdLoading" class="flex items-center gap-2 px-4 py-3 text-[12px] text-secondary">
          <svg class="w-3.5 h-3.5 animate-spin opacity-60" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/></svg>
          Buscando...
        </div>

        <!-- Sin resultados -->
        <div x-show="!sdLoading && sdResults.length === 0"
             class="px-4 py-4 text-[12px] text-secondary italic text-center">
          No se encontraron resultados para "<span class="font-medium not-italic text-primary" x-text="sdQ"></span>"
        </div>

        <!-- Resultados -->
        <template x-for="(r, idx) in sdResults" :key="r.id">
          <div @click="sdGo(r.id)"
               class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-neutral/30 transition-colors select-none"
               :class="idx < sdResults.length - 1 || sdTotal > sdResults.length ? 'border-b border-secondary/10' : ''">
            <div class="w-8 h-8 rounded-full bg-tertiary/15 text-tertiary flex items-center justify-center text-[11px] font-bold shrink-0 uppercase"
                 x-text="r.initial"></div>
            <div class="min-w-0 flex-1">
              <p class="text-[13px] font-medium text-primary leading-snug truncate"
                 x-html="sdHL(r.pet_name, sdQ)"></p>
              <p class="text-[11px] text-secondary leading-snug truncate"
                 x-html="sdHL(r.owner_name, sdQ)"></p>
            </div>
            <i data-core-icon="chevron-right" class="w-3 h-3 text-secondary/30 shrink-0"></i>
          </div>
        </template>

        <!-- Ver todos -->
        <div x-show="!sdLoading && sdTotal > sdResults.length"
             class="px-4 py-2.5 text-center text-[11px] text-tertiary hover:bg-tertiary/5 cursor-pointer transition-colors border-t border-secondary/10 font-medium"
             @click="sdOpen = false; document.getElementById('cp-search-input').form.requestSubmit()">
          Ver todos los resultados (<span x-text="sdTotal"></span>)
        </div>
      </div>
    </div>

    <button id="cp-open-new-btn" type="button" @click.stop="openNewForm()" data-motion-pop="1"
            class="px-4 py-2.5 rounded-md bg-tertiary text-white font-display font-bold text-sm shrink-0"
            x-text="showNew ? 'Cerrar alta' : '+ Nueva Mascota'"></button>

    <?php if ($totalInactive > 0): ?>
    <button type="button"
            @click.stop="$dispatch('cp-open-inactive-modal')"
            class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-md border border-orange-400/60 bg-orange-50 text-orange-700 text-[12px] font-semibold shrink-0 hover:bg-orange-100 transition-colors">
      <span class="w-2 h-2 rounded-full bg-orange-500 shrink-0 animate-pulse"></span>
      <?php echo $totalInactive; ?> sin visita
    </button>
    <?php endif; ?>
  </div>

  <!-- Filtros + Toggle vista + Modal Filtros Avanzados -->
  <div x-data="{
    showFilterModal: false,
    activeTab: 'estados',
    states: <?php echo htmlspecialchars(json_encode($allStates), ENT_QUOTES, 'UTF-8'); ?>,
    tags: <?php echo htmlspecialchars(json_encode($allTags), ENT_QUOTES, 'UTF-8'); ?>,
    addingState: false, newStateName: '', newStateColor: '#3B82F6', savingState: false,
    editingStateId: null, editingStateName: '', editingStateColor: '#3B82F6',
    addingTag: false, newTagName: '', newTagColor: '#8B5CF6', savingTag: false,
    editingTagId: null, editingTagName: '', editingTagColor: '#8B5CF6',
    async createState() {
      const name = this.newStateName.trim();
      if (!name || this.savingState) return;
      this.savingState = true;
      const fd = new FormData();
      fd.append('sub_action', 'create'); fd.append('type', 'state');
      fd.append('name', name); fd.append('color', this.newStateColor);
      try {
        const r = await fetch('router.php?view=clientes_peludos_panel&action=settings', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (d.ok) {
          this.states.push({ id: d.id, name, color: this.newStateColor, is_default: 0 });
          this.newStateName = ''; this.addingState = false;
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Estado guardado', type: 'success' } }));
        } else {
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error', type: 'error' } }));
        }
      } catch(e) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
      } finally { this.savingState = false; }
    },
    startEditState(st) { this.editingStateId = st.id; this.editingStateName = st.name; this.editingStateColor = st.color; },
    cancelEditState() { this.editingStateId = null; },
    async updateState() {
      const name = this.editingStateName.trim();
      if (!name) return;
      const fd = new FormData();
      fd.append('sub_action', 'update'); fd.append('type', 'state');
      fd.append('id', this.editingStateId); fd.append('name', name); fd.append('color', this.editingStateColor);
      try {
        const r = await fetch('router.php?view=clientes_peludos_panel&action=settings', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (d.ok) {
          const idx = this.states.findIndex(s => s.id === this.editingStateId);
          if (idx !== -1) this.states[idx] = { ...this.states[idx], name, color: this.editingStateColor };
          this.cancelEditState();
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Estado actualizado', type: 'success' } }));
        } else {
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error', type: 'error' } }));
        }
      } catch(e) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
      }
    },
    async deleteState(id) {
      if (!(await nxConfirm('¿Eliminar este estado?', { tone: 'danger' }))) return;
      const fd = new FormData();
      fd.append('sub_action', 'delete'); fd.append('type', 'state'); fd.append('id', id);
      try {
        const r = await fetch('router.php?view=clientes_peludos_panel&action=settings', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (d.ok) {
          this.states = this.states.filter(s => s.id !== id);
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Estado eliminado', type: 'success' } }));
        } else {
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error', type: 'error' } }));
        }
      } catch(e) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
      }
    },
    async createTag() {
      const name = this.newTagName.trim();
      if (!name || this.savingTag) return;
      this.savingTag = true;
      const fd = new FormData();
      fd.append('sub_action', 'create'); fd.append('type', 'tag');
      fd.append('name', name); fd.append('color', this.newTagColor);
      try {
        const r = await fetch('router.php?view=clientes_peludos_panel&action=settings', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (d.ok) {
          this.tags.push({ id: d.id, name, color: this.newTagColor });
          this.newTagName = ''; this.addingTag = false;
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Etiqueta guardada', type: 'success' } }));
        } else {
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error', type: 'error' } }));
        }
      } catch(e) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
      } finally { this.savingTag = false; }
    },
    startEditTag(tg) { this.editingTagId = tg.id; this.editingTagName = tg.name; this.editingTagColor = tg.color; },
    cancelEditTag() { this.editingTagId = null; },
    async updateTag() {
      const name = this.editingTagName.trim();
      if (!name) return;
      const fd = new FormData();
      fd.append('sub_action', 'update'); fd.append('type', 'tag');
      fd.append('id', this.editingTagId); fd.append('name', name); fd.append('color', this.editingTagColor);
      try {
        const r = await fetch('router.php?view=clientes_peludos_panel&action=settings', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (d.ok) {
          const idx = this.tags.findIndex(t => t.id === this.editingTagId);
          if (idx !== -1) this.tags[idx] = { ...this.tags[idx], name, color: this.editingTagColor };
          this.cancelEditTag();
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Etiqueta actualizada', type: 'success' } }));
        } else {
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error', type: 'error' } }));
        }
      } catch(e) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
      }
    },
    async deleteTag(id) {
      if (!(await nxConfirm('¿Eliminar esta etiqueta?', { tone: 'danger' }))) return;
      const fd = new FormData();
      fd.append('sub_action', 'delete'); fd.append('type', 'tag'); fd.append('id', id);
      try {
        const r = await fetch('router.php?view=clientes_peludos_panel&action=settings', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (d.ok) {
          this.tags = this.tags.filter(t => t.id !== id);
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Etiqueta eliminada', type: 'success' } }));
        } else {
          window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.error || 'Error', type: 'error' } }));
        }
      } catch(e) {
        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: 'Error de red', type: 'error' } }));
      }
    },
    applyStateFilter(stateName) {
      htmx.ajax('GET', 'router.php?view=clientes_peludos_panel&q=<?php echo urlencode($q); ?>&status=' + encodeURIComponent(stateName) + '&per_page=<?php echo $perPage; ?>', {target: '#main-content', swap: 'innerHTML'});
      this.showFilterModal = false;
    },
    applyTagFilter(tagName) {
      htmx.ajax('GET', 'router.php?view=clientes_peludos_panel&q=<?php echo urlencode($q); ?>&tag=' + encodeURIComponent(tagName) + '&per_page=<?php echo $perPage; ?>', {target: '#main-content', swap: 'innerHTML'});
      this.showFilterModal = false;
    },
    clearFilters() {
      htmx.ajax('GET', 'router.php?view=clientes_peludos_panel', {target: '#main-content', swap: 'innerHTML'});
      this.showFilterModal = false;
    }
  }" class="space-y-4">

    <div class="flex flex-wrap items-center gap-3 justify-between">
      <div class="flex flex-wrap items-center gap-3">
        <span class="label-mono text-[10px] text-secondary">FILTRAR POR:</span>
        <?php if ($q !== '' || $breedFilter !== '' || $statusFilter !== '' || $tagFilter !== '' || $alertFilter !== ''): ?>
          <a href="router.php?view=clientes_peludos_panel"
             hx-get="router.php?view=clientes_peludos_panel"
             hx-target="#main-content"
             hx-swap="innerHTML"
             class="h-9 px-3 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary inline-flex items-center hover:text-primary transition-colors">
            Limpiar filtros
          </a>
        <?php endif; ?>
      </div>
      <div class="flex items-center gap-2">
        <button @click="toggleView('list')"
                :class="viewMode === 'list' ? 'bg-tertiary text-white' : 'bg-surface border border-secondary/20 text-secondary'"
                class="p-2 rounded-md transition-all hover:bg-tertiary/90" title="Vista lista">
          <i data-core-icon="list" class="w-4 h-4"></i>
        </button>
        <button @click="toggleView('grid')"
                :class="viewMode === 'grid' ? 'bg-tertiary text-white' : 'bg-surface border border-secondary/20 text-secondary'"
                class="p-2 rounded-md transition-all hover:bg-tertiary/90" title="Vista tarjetas">
          <i data-core-icon="layout-grid" class="w-4 h-4"></i>
        </button>
        <button @click="showFilterModal = true"
                class="px-3 py-2 rounded-md text-[13px] transition-all flex items-center gap-1.5 <?php echo ($statusFilter !== '' || ($tagFilter !== '' && $tagFilter !== 'all')) ? 'bg-tertiary/10 border border-tertiary/40 text-tertiary' : 'bg-surface border border-secondary/20 text-secondary hover:text-primary'; ?>">
          <i data-core-icon="sliders-horizontal" class="w-3.5 h-3.5"></i>Filtros avanzados
        </button>
      </div>
    </div>

    <!-- FILTROS INLINE DROPDOWNS -->
    <?php
    $_statusNorm = strtolower(str_replace(' ', '_', $statusFilter));
    $_statusLabel = 'Todos';
    if ($statusFilter !== '') {
        foreach ($allStates as $_s) {
            if (strtolower(str_replace(' ', '_', $_s['name'])) === $_statusNorm || $_s['name'] === $statusFilter) {
                $_statusLabel = $_s['name']; break;
            }
        }
        if ($_statusLabel === 'Todos') $_statusLabel = $statusFilter;
    }
    $_tagLabel = ($tagFilter === '' || $tagFilter === 'all') ? 'Todas' : $tagFilter;
    $_alertLabelMap = ['' => 'Todos', 'con_alerta' => 'Con alerta', 'sin_alerta' => 'Sin alerta', 'alta' => 'Sev. alta', 'media' => 'Sev. media', 'baja' => 'Sev. baja'];
    $_alertLabel = $_alertLabelMap[$alertFilter] ?? $alertFilter;
    $_hasActive = $statusFilter !== '' || ($tagFilter !== '' && $tagFilter !== 'all') || $alertFilter !== '';
    $_sBase = 'router.php?view=clientes_peludos_panel' . $_qp . ($tagFilter !== '' && $tagFilter !== 'all' ? '&tag=' . urlencode($tagFilter) : '') . ($alertFilter !== '' ? '&alert=' . urlencode($alertFilter) : '');
    $_tBase = 'router.php?view=clientes_peludos_panel' . $_qp . ($statusFilter !== '' ? '&status=' . urlencode($statusFilter) : '') . ($alertFilter !== '' ? '&alert=' . urlencode($alertFilter) : '');
    $_aBase = 'router.php?view=clientes_peludos_panel' . $_qp . ($statusFilter !== '' ? '&status=' . urlencode($statusFilter) : '') . ($tagFilter !== '' && $tagFilter !== 'all' ? '&tag=' . urlencode($tagFilter) : '');
    $_clearUrl = 'router.php?view=clientes_peludos_panel' . $_qp;
    ?>
    <div class="flex flex-wrap items-center gap-2">

      <!-- Dropdown: ESTADO -->
      <div x-data="{ open: false }" class="relative">
        <button type="button" @click="open = !open"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[12px] border transition-all select-none font-medium
                       <?php echo $statusFilter !== '' ? 'bg-tertiary text-white border-tertiary shadow-xs' : 'bg-surface border-secondary/20 text-secondary hover:border-secondary/40 hover:text-primary'; ?>">
          <span class="label-mono text-[9px] <?php echo $statusFilter !== '' ? 'opacity-75' : 'opacity-60'; ?>">ESTADO</span>
          <span><?php echo s($_statusLabel); ?></span>
          <i data-core-icon="chevron-down" class="w-3 h-3 transition-transform shrink-0" :class="open ? 'rotate-180' : ''"></i>
        </button>
        <div x-show="open" x-cloak @click.outside="open = false"
             class="absolute top-full left-0 mt-1.5 z-50 bg-surface border border-secondary/20 rounded-xl shadow-xl py-1.5 min-w-[176px]">
          <a href="<?php echo s($_sBase); ?>" hx-get="<?php echo s($_sBase); ?>" hx-target="#main-content" hx-swap="innerHTML"
             @click="open = false"
             class="flex items-center gap-2.5 px-3 py-2 text-[13px] hover:bg-neutral/20 transition-colors rounded-md mx-1 <?php echo $statusFilter === '' ? 'text-tertiary font-semibold bg-tertiary/5' : 'text-primary'; ?>">
            <span class="w-2 h-2 rounded-full shrink-0 <?php echo $statusFilter === '' ? 'bg-tertiary' : 'bg-secondary/30'; ?>"></span>
            Todos
          </a>
          <?php foreach ($allStates as $_st):
            $_stSlug = strtolower(str_replace(' ', '_', $_st['name']));
            $_stActive = $_statusNorm === $_stSlug;
            $_stUrl = $_sBase . '&status=' . urlencode($_st['name']);
          ?>
          <a href="<?php echo s($_stUrl); ?>" hx-get="<?php echo s($_stUrl); ?>" hx-target="#main-content" hx-swap="innerHTML"
             @click="open = false"
             class="flex items-center gap-2.5 px-3 py-2 text-[13px] hover:bg-neutral/20 transition-colors rounded-md mx-1 <?php echo $_stActive ? 'text-tertiary font-semibold bg-tertiary/5' : 'text-primary'; ?>">
            <span class="w-2 h-2 rounded-full shrink-0" style="background-color:<?php echo s($_st['color']); ?>"></span>
            <?php echo s($_st['name']); ?>
          </a>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Dropdown: ETIQUETA -->
      <div x-data="{ open: false }" class="relative">
        <button type="button" @click="open = !open"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[12px] border transition-all select-none font-medium
                       <?php echo ($tagFilter !== '' && $tagFilter !== 'all') ? 'bg-tertiary text-white border-tertiary shadow-xs' : 'bg-surface border-secondary/20 text-secondary hover:border-secondary/40 hover:text-primary'; ?>">
          <span class="label-mono text-[9px] <?php echo ($tagFilter !== '' && $tagFilter !== 'all') ? 'opacity-75' : 'opacity-60'; ?>">ETIQUETA</span>
          <span><?php echo s($_tagLabel); ?></span>
          <i data-core-icon="chevron-down" class="w-3 h-3 transition-transform shrink-0" :class="open ? 'rotate-180' : ''"></i>
        </button>
        <div x-show="open" x-cloak @click.outside="open = false"
             class="absolute top-full left-0 mt-1.5 z-50 bg-surface border border-secondary/20 rounded-xl shadow-xl py-1.5 min-w-[176px] max-h-56 overflow-y-auto">
          <a href="<?php echo s($_tBase); ?>" hx-get="<?php echo s($_tBase); ?>" hx-target="#main-content" hx-swap="innerHTML"
             @click="open = false"
             class="flex items-center gap-2.5 px-3 py-2 text-[13px] hover:bg-neutral/20 transition-colors rounded-md mx-1 <?php echo ($tagFilter === '' || $tagFilter === 'all') ? 'text-tertiary font-semibold bg-tertiary/5' : 'text-primary'; ?>">
            <span class="w-2 h-2 rounded-full shrink-0 <?php echo ($tagFilter === '' || $tagFilter === 'all') ? 'bg-tertiary' : 'bg-secondary/30'; ?>"></span>
            Todas
          </a>
          <?php if (empty($allTags)): ?>
          <p class="px-4 py-2 text-[12px] text-secondary italic">Sin etiquetas creadas</p>
          <?php else: foreach ($allTags as $_tg):
            $_tgActive = ($tagFilter === $_tg['name']);
            $_tgUrl = $_tBase . '&tag=' . urlencode($_tg['name']);
          ?>
          <a href="<?php echo s($_tgUrl); ?>" hx-get="<?php echo s($_tgUrl); ?>" hx-target="#main-content" hx-swap="innerHTML"
             @click="open = false"
             class="flex items-center gap-2.5 px-3 py-2 text-[13px] hover:bg-neutral/20 transition-colors rounded-md mx-1 <?php echo $_tgActive ? 'text-tertiary font-semibold bg-tertiary/5' : 'text-primary'; ?>">
            <span class="w-2 h-2 rounded-full shrink-0" style="background-color:<?php echo s($_tg['color']); ?>"></span>
            <?php echo s($_tg['name']); ?>
          </a>
          <?php endforeach; endif; ?>
        </div>
      </div>

      <!-- Dropdown: ALERTA -->
      <div x-data="{ open: false }" class="relative">
        <button type="button" @click="open = !open"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[12px] border transition-all select-none font-medium
                       <?php echo $alertFilter !== '' ? 'bg-tertiary text-white border-tertiary shadow-xs' : 'bg-surface border-secondary/20 text-secondary hover:border-secondary/40 hover:text-primary'; ?>">
          <span class="label-mono text-[9px] <?php echo $alertFilter !== '' ? 'opacity-75' : 'opacity-60'; ?>">ALERTA</span>
          <span><?php echo s($_alertLabel); ?></span>
          <i data-core-icon="chevron-down" class="w-3 h-3 transition-transform shrink-0" :class="open ? 'rotate-180' : ''"></i>
        </button>
        <div x-show="open" x-cloak @click.outside="open = false"
             class="absolute top-full left-0 mt-1.5 z-50 bg-surface border border-secondary/20 rounded-xl shadow-xl py-1.5 min-w-[176px]">
          <?php foreach ($_alertLabelMap as $_av => $_al):
            $_avActive = $alertFilter === $_av;
            $_avUrl = $_aBase . ($_av !== '' ? '&alert=' . urlencode($_av) : '');
          ?>
          <a href="<?php echo s($_avUrl); ?>" hx-get="<?php echo s($_avUrl); ?>" hx-target="#main-content" hx-swap="innerHTML"
             @click="open = false"
             class="flex items-center gap-2.5 px-3 py-2 text-[13px] hover:bg-neutral/20 transition-colors rounded-md mx-1 <?php echo $_avActive ? 'text-tertiary font-semibold bg-tertiary/5' : 'text-primary'; ?>">
            <span class="w-2 h-2 rounded-full shrink-0 <?php echo $_avActive ? 'bg-tertiary' : 'bg-secondary/30'; ?>"></span>
            <?php echo s($_al); ?>
          </a>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($_hasActive): ?>
      <a href="<?php echo s($_clearUrl); ?>" hx-get="<?php echo s($_clearUrl); ?>" hx-target="#main-content" hx-swap="innerHTML"
         class="text-[11px] text-secondary/60 hover:text-red-500 transition-colors ml-1">× Limpiar filtros</a>
      <?php endif; ?>

    </div>

    <!-- MODAL FILTROS AVANZADOS -->
    <template x-teleport="body">
      <div id="cp-filter-modal" x-show="showFilterModal" x-cloak x-transition.opacity
           class="fixed inset-0 z-[140] overflow-y-auto"
           @keydown.escape.window="showFilterModal = false">
        <div class="fixed inset-0 bg-black/55 backdrop-blur-xs"></div>
        <div class="relative min-h-full flex items-start lg:items-center justify-center px-3 lg:px-4 pt-16 pb-6 lg:py-8"
             @click.self="showFilterModal = false">
        <div class="relative bg-surface rounded-xl border border-secondary/20 w-full max-w-[760px] shadow-2xl flex flex-col mx-auto" style="max-height: 86vh;">

        <!-- Cabecera -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/20 shrink-0">
          <div>
            <h2 class="text-base font-display font-bold text-primary">Filtros avanzados</h2>
            <p class="text-[11px] text-secondary mt-0.5">Gestiona y aplica estados y etiquetas</p>
          </div>
          <button @click="showFilterModal = false"
                  class="h-8 w-8 rounded-md border border-secondary/20 text-secondary hover:text-primary text-xl leading-none flex items-center justify-center transition-colors">&times;</button>
        </div>

        <!-- Pestañas -->
        <div class="flex border-b border-secondary/20 shrink-0 px-2">
          <button @click="activeTab = 'estados'"
                  :class="activeTab === 'estados' ? 'border-b-2 border-tertiary text-tertiary font-semibold' : 'text-secondary hover:text-primary'"
                  class="px-4 py-3 text-[13px] transition-colors -mb-px">Estados</button>
          <button @click="activeTab = 'etiquetas'"
                  :class="activeTab === 'etiquetas' ? 'border-b-2 border-tertiary text-tertiary font-semibold' : 'text-secondary hover:text-primary'"
                  class="px-4 py-3 text-[13px] transition-colors -mb-px">Etiquetas</button>
        </div>

        <!-- Contenido con scroll -->
        <div class="overflow-y-auto flex-1 min-h-0">

          <!-- TAB: ESTADOS -->
          <div x-show="activeTab === 'estados'" class="p-5 space-y-2">
            <div class="flex items-center justify-between mb-3">
              <p class="label-mono text-[10px] text-secondary">ESTADOS DISPONIBLES</p>
              <button @click="addingState = !addingState; if(addingState) $nextTick(() => $refs.newStateNameInput && $refs.newStateNameInput.focus())"
                      class="text-[12px] text-tertiary hover:text-tertiary/70 font-semibold transition-colors">+ Nuevo estado</button>
            </div>

            <!-- Opción Todos -->
            <div class="flex items-center justify-between py-2.5 px-3 rounded-md border border-secondary/15 hover:bg-neutral/20 transition-colors cursor-pointer group"
                 @click="clearFilters()">
              <div class="flex items-center gap-2.5">
                <span class="w-3 h-3 rounded-full bg-secondary/40 shrink-0 border border-secondary/20"></span>
                <span class="text-[13px] text-primary">Todos los estados</span>
              </div>
              <span class="label-mono text-[9px] text-transparent group-hover:text-tertiary transition-all">Aplicar →</span>
            </div>

            <!-- Lista de estados -->
            <template x-for="st in states" :key="st.id">
              <div class="rounded-md border border-secondary/15 overflow-hidden">
                <div x-show="editingStateId !== st.id"
                     class="flex items-center justify-between px-3 py-2.5 hover:bg-neutral/10 transition-colors">
                  <div class="flex items-center gap-2.5 cursor-pointer flex-1 min-w-0" @click="applyStateFilter(st.name)">
                    <span class="w-3 h-3 rounded-full shrink-0" :style="`background-color: ${st.color}`"></span>
                    <span class="text-[13px] text-primary truncate" x-text="st.name"></span>
                    <span x-show="st.is_default" class="label-mono text-[8px] text-secondary bg-neutral/40 px-1.5 py-0.5 rounded shrink-0">DEFAULT</span>
                  </div>
                  <div class="flex items-center gap-1 shrink-0 ml-2">
                    <button @click.stop="startEditState(st)"
                            class="px-2.5 py-1 rounded text-[11px] text-secondary hover:text-primary border border-secondary/20 hover:border-secondary/40 transition-all">Editar</button>
                    <button x-show="!st.is_default" @click.stop="deleteState(st.id)"
                            class="px-2.5 py-1 rounded text-[11px] text-red-600 hover:text-red-700 border border-red-500/20 hover:border-red-500/40 transition-all">Eliminar</button>
                  </div>
                </div>
                <div x-show="editingStateId === st.id" class="p-3 space-y-2.5 bg-neutral/20">
                  <div class="flex items-center gap-2">
                    <input type="color" x-model="editingStateColor"
                           class="w-8 h-8 rounded cursor-pointer border border-secondary/20 p-0.5 shrink-0">
                    <input type="text" x-model="editingStateName" placeholder="Nombre del estado"
                           @keydown.enter="updateState()" @keydown.escape="cancelEditState()"
                           class="flex-1 bg-surface px-3 py-1.5 rounded-md border border-secondary/20 text-[12px] outline-hidden focus:border-tertiary">
                  </div>
                  <div class="flex items-center gap-2 justify-end">
                    <button @click="cancelEditState()"
                            class="px-3 py-1.5 rounded border border-secondary/20 text-[11px] text-secondary hover:text-primary transition-colors">Cancelar</button>
                    <button @click="updateState()"
                            class="px-3 py-1.5 rounded bg-tertiary text-white text-[11px] font-medium hover:bg-tertiary/90 transition-colors">Guardar</button>
                  </div>
                </div>
              </div>
            </template>

            <!-- Formulario nuevo estado -->
            <div x-show="addingState" x-cloak class="rounded-md border border-tertiary/30 bg-tertiary/5 p-3 space-y-2.5">
              <p class="label-mono text-[10px] text-tertiary">NUEVO ESTADO</p>
              <div class="flex items-center gap-2">
                <input type="color" x-model="newStateColor"
                       class="w-8 h-8 rounded cursor-pointer border border-secondary/20 p-0.5 shrink-0">
                <input type="text" x-ref="newStateNameInput" x-model="newStateName" placeholder="Nombre del estado..."
                       @keydown.enter="createState()" @keydown.escape="addingState = false; newStateName = ''"
                       class="flex-1 bg-surface px-3 py-1.5 rounded-md border border-secondary/20 text-[12px] outline-hidden focus:border-tertiary">
              </div>
              <div class="flex items-center gap-2 justify-end">
                <button @click="addingState = false; newStateName = ''"
                        class="px-3 py-1.5 rounded border border-secondary/20 text-[11px] text-secondary hover:text-primary transition-colors">Cancelar</button>
                <button @click="createState()" :disabled="savingState || !newStateName.trim()"
                        class="px-3 py-1.5 rounded bg-tertiary text-white text-[11px] font-medium disabled:opacity-40 hover:bg-tertiary/90 transition-colors">
                  <span x-text="savingState ? 'Guardando...' : 'Guardar'"></span>
                </button>
              </div>
            </div>
          </div>

          <!-- TAB: ETIQUETAS -->
          <div x-show="activeTab === 'etiquetas'" class="p-5 space-y-2">
            <div class="flex items-center justify-between mb-3">
              <p class="label-mono text-[10px] text-secondary">ETIQUETAS DISPONIBLES</p>
              <button @click="addingTag = !addingTag; if(addingTag) $nextTick(() => $refs.newTagNameInput && $refs.newTagNameInput.focus())"
                      class="text-[12px] text-tertiary hover:text-tertiary/70 font-semibold transition-colors">+ Nueva etiqueta</button>
            </div>

            <!-- Opción Todas -->
            <div class="flex items-center justify-between py-2.5 px-3 rounded-md border border-secondary/15 hover:bg-neutral/20 transition-colors cursor-pointer group"
                 @click="clearFilters()">
              <div class="flex items-center gap-2.5">
                <span class="w-3 h-3 rounded-full bg-secondary/40 shrink-0 border border-secondary/20"></span>
                <span class="text-[13px] text-primary">Todas las etiquetas</span>
              </div>
              <span class="label-mono text-[9px] text-transparent group-hover:text-tertiary transition-all">Aplicar →</span>
            </div>

            <!-- Lista de etiquetas -->
            <template x-for="tg in tags" :key="tg.id">
              <div class="rounded-md border border-secondary/15 overflow-hidden">
                <div x-show="editingTagId !== tg.id"
                     class="flex items-center justify-between px-3 py-2.5 hover:bg-neutral/10 transition-colors">
                  <div class="flex items-center gap-2.5 cursor-pointer flex-1 min-w-0" @click="applyTagFilter(tg.name)">
                    <span class="w-3 h-3 rounded-full shrink-0" :style="`background-color: ${tg.color}`"></span>
                    <span class="text-[13px] text-primary truncate" x-text="tg.name"></span>
                  </div>
                  <div class="flex items-center gap-1 shrink-0 ml-2">
                    <button @click.stop="startEditTag(tg)"
                            class="px-2.5 py-1 rounded text-[11px] text-secondary hover:text-primary border border-secondary/20 hover:border-secondary/40 transition-all">Editar</button>
                    <button @click.stop="deleteTag(tg.id)"
                            class="px-2.5 py-1 rounded text-[11px] text-red-600 hover:text-red-700 border border-red-500/20 hover:border-red-500/40 transition-all">Eliminar</button>
                  </div>
                </div>
                <div x-show="editingTagId === tg.id" class="p-3 space-y-2.5 bg-neutral/20">
                  <div class="flex items-center gap-2">
                    <input type="color" x-model="editingTagColor"
                           class="w-8 h-8 rounded cursor-pointer border border-secondary/20 p-0.5 shrink-0">
                    <input type="text" x-model="editingTagName" placeholder="Nombre de la etiqueta"
                           @keydown.enter="updateTag()" @keydown.escape="cancelEditTag()"
                           class="flex-1 bg-surface px-3 py-1.5 rounded-md border border-secondary/20 text-[12px] outline-hidden focus:border-tertiary">
                  </div>
                  <div class="flex items-center gap-2 justify-end">
                    <button @click="cancelEditTag()"
                            class="px-3 py-1.5 rounded border border-secondary/20 text-[11px] text-secondary hover:text-primary transition-colors">Cancelar</button>
                    <button @click="updateTag()"
                            class="px-3 py-1.5 rounded bg-tertiary text-white text-[11px] font-medium hover:bg-tertiary/90 transition-colors">Guardar</button>
                  </div>
                </div>
              </div>
            </template>

            <!-- Formulario nueva etiqueta -->
            <div x-show="addingTag" x-cloak class="rounded-md border border-tertiary/30 bg-tertiary/5 p-3 space-y-2.5">
              <p class="label-mono text-[10px] text-tertiary">NUEVA ETIQUETA</p>
              <div class="flex items-center gap-2">
                <input type="color" x-model="newTagColor"
                       class="w-8 h-8 rounded cursor-pointer border border-secondary/20 p-0.5 shrink-0">
                <input type="text" x-ref="newTagNameInput" x-model="newTagName" placeholder="Nombre de la etiqueta..."
                       @keydown.enter="createTag()" @keydown.escape="addingTag = false; newTagName = ''"
                       class="flex-1 bg-surface px-3 py-1.5 rounded-md border border-secondary/20 text-[12px] outline-hidden focus:border-tertiary">
              </div>
              <div class="flex items-center gap-2 justify-end">
                <button @click="addingTag = false; newTagName = ''"
                        class="px-3 py-1.5 rounded border border-secondary/20 text-[11px] text-secondary hover:text-primary transition-colors">Cancelar</button>
                <button @click="createTag()" :disabled="savingTag || !newTagName.trim()"
                        class="px-3 py-1.5 rounded bg-tertiary text-white text-[11px] font-medium disabled:opacity-40 hover:bg-tertiary/90 transition-colors">
                  <span x-text="savingTag ? 'Guardando...' : 'Guardar'"></span>
                </button>
              </div>
            </div>
          </div>

        </div>

        <!-- Footer del modal -->
        <div class="px-6 py-4 border-t border-secondary/20 shrink-0 flex justify-end">
          <button @click="showFilterModal = false"
                  class="px-5 py-2 rounded-md border border-secondary/20 text-[13px] text-secondary hover:text-primary transition-colors">Cerrar</button>
        </div>

        </div>
        </div>
      </div>
    </template>

  </div>



  <!-- Alta inline de mascota -->
  <div id="cp-new-inline" x-show="showNew" x-cloak style="display:none" class="relative">
    <form id="formNewPet" @submit.prevent="saveNewPet()" class="bg-surface rounded-lg border border-secondary/20 shadow-xl w-full p-6 space-y-5">
      <?php if ($clientIdFilter > 0): ?>
        <input type="hidden" name="client_id" value="<?php echo $clientIdFilter; ?>">
      <?php endif; ?>
      <div class="flex items-start justify-between gap-4">
        <div>
          <h3 class="text-xl font-display font-bold text-primary">Nueva Ficha de Mascota</h3>
          <p class="text-[13px] text-secondary mt-1">Completa los datos de la mascota y vincúlala a un cliente del CRM core.</p>
        </div>
        <button type="button" @click="closeNewForm()" class="h-10 w-10 rounded-md border border-secondary/20 text-primary text-2xl leading-none">&times;</button>
      </div>
      <section class="space-y-3">
        <h4 class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Datos de la mascota</h4>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nombre Mascota *</label><input type="text" name="pet_name" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
          <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Raza</label><input type="text" name="breed" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
          <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Edad</label><input type="number" min="0" name="age_years" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
          <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Color / Manto</label><input type="text" name="coat_type" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
          <div class="md:col-span-2"><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Estado</label><select name="status" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>"><?php if (!empty($allStates)): ?><?php foreach ($allStates as $_s): ?><option value="<?php echo s(strtolower(str_replace(' ', '_', $_s['name']))); ?>" <?php echo $_s['is_default'] ? 'selected' : ''; ?>><?php echo s($_s['name']); ?></option><?php endforeach; ?><?php else: ?><option value="activo" selected>Activo</option><option value="inactivo">Inactivo</option><option value="en_tratamiento">En tratamiento</option><?php endif; ?></select></div>
        </div>
      </section>
      <section class="space-y-3">
        <h4 class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Propietario (Cliente del CRM)</h4>
        <?php if ($clientIdFilter > 0): ?>
          <p class="text-[13px] text-primary bg-neutral px-3 py-2 rounded-md border border-secondary/20">Cliente vinculado por contexto (#<?php echo (int) $clientIdFilter; ?>).</p>
        <?php else: ?>
          <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Cliente *</label><select name="client_id" required class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>"><option value="">Selecciona un cliente...</option><?php foreach ($coreClients as $_cc): ?><option value="<?php echo (int) ($_cc['id'] ?? 0); ?>"><?php echo s((string) ($_cc['name'] ?? 'Cliente sin nombre')); ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
      </section>
      <section class="space-y-3">
        <h4 class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Etiquetas</h4>
        <div>
          <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Etiquetas de comportamiento</label>
          <input type="text" id="cp-new-pet-tags" name="temperament_tag" placeholder="Añadir etiquetas..."
                 class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
        </div>
      </section>
      <section class="space-y-3">
        <h4 class="text-[11px] font-medium uppercase tracking-[0.06em] text-red-600">Información médica</h4>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Severidad de Alerta</label><select name="medical_severity" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>"><option value="">Selecciona nivel</option><option value="alta">Severidad Alta (Rojo)</option><option value="media">Severidad Media (Naranja)</option><option value="baja">Severidad Baja (Amarillo)</option></select></div>
          <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Detalles Alerta / Alergia</label><input type="text" name="medical_alert" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
        </div>
        <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Notas / Observaciones de Comportamiento</label><textarea name="last_service" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"></textarea></div>
      </section>
      <div class="flex items-center justify-end gap-3 pt-2">
        <button type="button" @click="closeNewForm()" :disabled="savingNewPet" class="px-5 py-2 rounded-md border border-secondary/20 text-[13px] text-primary disabled:opacity-50">Cancelar</button>
        <button type="submit" data-motion-pop="1"
                :disabled="savingNewPet"
                class="px-5 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm disabled:opacity-60 flex items-center gap-2">
          <svg x-show="savingNewPet" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
          </svg>
          <span x-text="savingNewPet ? 'Guardando...' : 'Guardar Ficha Completa'"></span>
        </button>
      </div>
    </form>
  </div>

  <!-- BARRA DE ACCIONES MASIVAS -->
  <div x-show="bulkMode && selectedPets.length > 0" x-cloak
       class="bg-tertiary/10 border border-tertiary/30 rounded-md px-4 py-3 flex flex-wrap items-center justify-between gap-3">
    <p class="text-[13px] font-semibold text-tertiary">
      <span x-text="selectedPets.length"></span> seleccionado(s)
    </p>
    <div class="flex flex-wrap items-center gap-2">
      <!-- Cambiar estado -->
      <div class="relative" x-data="{ open: false }">
        <button @click="open = !open" @click.outside="open = false"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-surface border border-secondary/20 text-[12px] text-primary hover:bg-neutral/10 transition-colors">
          Cambiar estado
          <i data-core-icon="chevron-down" class="w-3 h-3 transition-transform" :class="open ? 'rotate-180' : ''"></i>
        </button>
        <div x-show="open" x-cloak @click.outside="open = false"
             class="absolute top-full left-0 mt-1 z-50 bg-surface border border-secondary/20 rounded-xl shadow-xl py-1.5 min-w-[180px]">
          <?php
          $statesForBulk = !empty($allStates) ? $allStates : [
            ['name' => 'Activo', 'color' => '#10B981'],
            ['name' => 'Inactivo', 'color' => '#94A3B8'],
            ['name' => 'En tratamiento', 'color' => '#F59E0B'],
          ];
          foreach ($statesForBulk as $_bs):
            $_bsSlug = strtolower(str_replace(' ', '_', $_bs['name']));
          ?>
          <button @click="bulkChangeStatus('<?php echo addslashes($_bsSlug); ?>', '<?php echo addslashes($_bs['name']); ?>'); open = false"
                  class="w-full flex items-center gap-2.5 px-3 py-2 text-[13px] text-primary hover:bg-neutral/20 transition-colors rounded-md mx-1">
            <span class="w-2 h-2 rounded-full shrink-0" style="background-color:<?php echo s($_bs['color']); ?>"></span>
            <?php echo s($_bs['name']); ?>
          </button>
          <?php endforeach; ?>
        </div>
      </div>
      <!-- Exportar CSV -->
      <button @click="exportSelected()"
              class="px-3 py-1.5 rounded-md bg-surface border border-secondary/20 text-[12px] text-primary hover:bg-neutral/10 transition-colors flex items-center gap-1.5">
        <i data-core-icon="download" class="w-3.5 h-3.5"></i>
        Exportar CSV
      </button>
      <!-- Eliminar seleccionados -->
      <button @click="deletePets()"
              class="px-3 py-1.5 rounded-md bg-red-500/10 border border-red-500/30 text-[12px] text-red-700 hover:bg-red-500/20 transition-colors font-medium">
        Eliminar seleccionados
      </button>
      <!-- Cancelar selección -->
      <button @click="exitBulkMode()"
              class="px-3 py-1.5 rounded-md border border-secondary/20 text-[12px] text-secondary hover:text-primary transition-colors">
        Cancelar selección
      </button>
    </div>
  </div>

  <!-- VISTA LISTA -->
  <div x-show="viewMode === 'list'" class="bg-surface rounded-md border border-secondary/10 overflow-visible">
<?php
$_tabData = [];
foreach ($rows as $_r) {
    $_pId = (int) ($_r['id'] ?? 0);
    $_pName = trim((string) ($_r['pet_name'] ?? ''));
    $_rawTags = trim((string) ($_r['temperament_tag'] ?? ''));
    $_tagArr = array_filter(array_map('trim', explode(',', $_rawTags)));
    $_tagData = [];
    foreach ($_tagArr as $_t) {
        $_tagData[] = ['name' => $_t, 'color' => $tagColorMap[strtolower($_t)] ?? ''];
    }
    $_tabData[] = [
        'id'              => $_pId,
        'pet_name'        => $_pName,
        'initial'         => $_pName !== '' ? mb_strtoupper(mb_substr($_pName, 0, 1, 'UTF-8'), 'UTF-8') : '?',
        'breed'           => trim((string) ($_r['breed'] ?? '')),
        'age_years'       => (int) ($_r['age_years'] ?? 0),
        'medical_alert'   => trim((string) ($_r['medical_alert'] ?? '')),
        'status'          => strtolower(trim((string) ($_r['status'] ?? 'activo'))),
        'owner_name'      => trim((string) ($_r['crm_client_name'] ?? '')) ?: trim((string) ($_r['owner_name'] ?? '')),
        'owner_phone'     => trim((string) ($_r['crm_client_phone'] ?? '')) ?: trim((string) ($_r['owner_phone'] ?? '')),
        'last_service'    => trim((string) ($_r['last_service'] ?? '')),
        'temperament_tag' => $_rawTags,
        'tags'            => $_tagData,
        'media_count'      => (int) ($mediaCountMap[$_pId] ?? 0),
        'inactive'         => (bool) ($_r['_inactive'] ?? false),
        'days_since_visit' => $_r['_days_since_visit'] ?? null,
    ];
}
?>
    <!-- Cabecera de lista + Bulk buttons -->
    <div class="flex items-center justify-between px-4 py-2.5 bg-neutral/30 border-b border-secondary/10">
      <p class="label-mono text-[10px] text-secondary">LISTA · <?php echo $shown; ?> registros</p>
      <div class="flex items-center gap-2">
        <button x-show="!bulkMode" @click="enterBulkMode()"
                class="label-mono text-[9px] px-2 py-1 rounded border border-secondary/20 text-secondary hover:text-primary hover:border-secondary/40 font-normal normal-case tracking-normal transition-all">
          Acc. masivas
        </button>
        <button x-show="bulkMode" @click="exitBulkMode()"
                class="label-mono text-[9px] px-2 py-1 rounded border border-tertiary/40 text-tertiary bg-tertiary/10 font-normal normal-case tracking-normal transition-all">
          Cancelar selección
        </button>
      </div>
    </div>

    <!-- Tabulator container (or fallback to HTML table if Tabulator unavailable) -->
    <div id="cp-tabulator-list" class="w-full" style="display:none"></div>

    <!-- Fallback HTML table (shown if Tabulator not available) -->
    <div id="cp-table-fallback" class="overflow-x-auto overflow-y-visible">
      <table class="w-full text-left border-collapse min-w-[860px]">
        <thead>
          <tr class="bg-neutral/40 border-b border-secondary/10">
            <th :style="bulkMode ? 'width:40px;padding:8px 12px' : 'width:0;padding:0;overflow:hidden;border:none'" class="align-middle">
              <input type="checkbox" x-show="bulkMode" @change="toggleSelectAll(<?php echo count($rows); ?>)" x-model="selectAll" class="w-4 h-4 rounded border border-secondary/20">
            </th>
            <th class="px-4 py-3 label-mono text-[10px] text-secondary">NOMBRE / RAZA</th>
            <th class="px-4 py-3 label-mono text-[10px] text-secondary">PROPIETARIO</th>
            <th class="px-4 py-3 label-mono text-[10px] text-secondary">ÚLTIMO SERVICIO</th>
            <th class="px-4 py-3 label-mono text-[10px] text-secondary">ESTADO</th>
            <th class="px-4 py-3 label-mono text-[10px] text-secondary">ETIQUETAS</th>
            <th class="px-4 py-3 label-mono text-[10px] text-secondary text-right">ACCIONES</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-secondary/10" data-auto-animate="1">
          <?php if (empty($rows)): ?>
            <tr>
              <td :colspan="bulkMode ? 8 : 7" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">
                Sin peludos para los filtros actuales.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($rows as $r):
              $petId   = (int) ($r['id'] ?? 0);
              $petName = trim((string) ($r['pet_name'] ?? ''));
              $initial = $petName !== '' ? mb_strtoupper(mb_substr($petName, 0, 1, 'UTF-8'), 'UTF-8') : '?';
              $medicalAlertRaw  = trim((string) ($r['medical_alert'] ?? ''));
              $status = strtolower(trim((string) ($r['status'] ?? 'activo')));
              [$statusBadgeClass, $statusLabel] = match ($status) {
                  'activo'        => ['bg-emerald-500/10 border-emerald-500/30 text-emerald-700', 'ACTIVO'],
                  'inactivo'      => ['bg-slate-500/10 border-slate-500/30 text-slate-600',     'INACTIVO'],
                  'en_tratamiento'=> ['bg-amber-500/10 border-amber-500/30 text-amber-700',     'EN TRATAMIENTO'],
                  default         => ['bg-slate-500/10 border-slate-500/30 text-slate-600',     strtoupper($status)],
              };
              $lastService   = trim((string) ($r['last_service'] ?? ''));
              $temperamentTag = trim((string) ($r['temperament_tag'] ?? ''));
              $tags = array_filter(array_map('trim', explode(',', $temperamentTag)));
            ?>
            <tr class="hover:bg-neutral/10 transition-colors">
              <td :style="bulkMode ? 'width:40px;padding:8px 12px' : 'width:0;padding:0;overflow:hidden;border:none'" class="align-middle">
                <input type="checkbox" x-show="bulkMode" value="<?php echo $petId; ?>" class="pet-checkbox w-4 h-4 rounded border border-secondary/20"
                       @change="togglePet(<?php echo $petId; ?>); updateSelectAllCheckbox()"
                       :checked="selectedPets.includes(<?php echo $petId; ?>)">
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <div class="w-9 h-9 rounded-full bg-tertiary/15 text-tertiary flex items-center justify-center text-[13px] font-semibold shrink-0 select-none">
                    <?php echo s($initial); ?>
                  </div>
                  <div class="min-w-0">
                    <p class="text-[13px] font-normal text-primary leading-snug"><?php echo s($petName); ?></p>
                    <p class="text-[12px] text-secondary leading-snug">
                      <?php echo s((string) ($r['breed'] ?? '')); ?><?php echo (int) ($r['age_years'] ?? 0) > 0 ? ' · ' . (int) $r['age_years'] . ' años' : ''; ?>
                    </p>
                    <?php if ($medicalAlertRaw !== ''): ?>
                      <span class="inline-flex mt-1 px-2 py-0.5 rounded-xs border label-mono text-[9px] bg-red-500/10 border-red-500/30 text-red-700 uppercase tracking-wider">
                        ALERTA MÉDICA
                      </span>
                    <?php endif; ?>
                    <?php if (!empty($r['_inactive'])): ?>
                      <span class="inline-flex mt-1 px-2 py-0.5 rounded-xs border label-mono text-[9px] bg-orange-500/10 border-orange-500/30 text-orange-700 uppercase tracking-wider"
                            title="<?php echo $r['_days_since_visit'] !== null ? 'Último historial hace ' . (int) $r['_days_since_visit'] . ' días' : 'Sin historial'; ?>">
                        SIN VISITA RECIENTE
                      </span>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <?php $displayOwner = trim((string) ($r['crm_client_name'] ?? '')) !== '' ? (string) ($r['crm_client_name'] ?? '') : (string) ($r['owner_name'] ?? ''); ?>
              <?php $displayOwnerPhone = trim((string) ($r['crm_client_phone'] ?? '')) !== '' ? (string) ($r['crm_client_phone'] ?? '') : (string) ($r['owner_phone'] ?? ''); ?>
              <td class="px-4 py-3">
                <p class="text-[13px] font-normal text-primary leading-snug"><?php echo s($displayOwner); ?></p>
                <p class="text-[12px] text-secondary leading-snug"><?php echo s($displayOwnerPhone); ?></p>
              </td>
              <td class="px-4 py-3">
                <p class="text-[13px] font-normal text-primary"><?php echo $lastService !== '' ? s($lastService) : '—'; ?></p>
              </td>
              <td class="px-4 py-3">
                <button type="button"
                        @click.stop="openStatusPicker(<?php echo $petId; ?>, '<?php echo addslashes((string) ($r['pet_name'] ?? '')); ?>', '<?php echo addslashes($status); ?>')"
                        title="Cambiar estado"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-xs border label-mono text-[9px] cursor-pointer hover:opacity-75 transition-opacity <?php echo s($statusBadgeClass); ?>">
                  <?php echo s($statusLabel); ?>
                  <i data-core-icon="chevron-down" class="w-2.5 h-2.5 opacity-60"></i>
                </button>
              </td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-1">
                  <?php foreach ($tags as $tag):
                    $tagKey = strtolower(trim((string) $tag));
                    $tagColor = $tagColorMap[$tagKey] ?? '';
                  ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-xs label-mono text-[9px]"
                          style="<?php echo $tagColor !== '' ? 'background-color:' . s($tagColor) . '22;border:1px solid ' . s($tagColor) . '55;color:' . s($tagColor) : 'background:rgba(0,0,0,.08);color:var(--color-secondary)'; ?>">
                      <?php if ($tagColor !== ''): ?><span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color:<?php echo s($tagColor); ?>"></span><?php endif; ?>
                      <?php echo s((string) $tag); ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              </td>
              <td class="px-4 py-3 text-right">
                <div x-show="!bulkMode" class="inline-flex items-center gap-1 justify-end">
                  <a href="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>"
                     hx-get="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>"
                     hx-target="#main-content"
                     hx-swap="innerHTML"
                     title="Ver ficha"
                     class="w-7 h-7 rounded-md border border-secondary/20 text-secondary hover:text-primary hover:border-secondary/40 transition-all flex items-center justify-center">
                    <i data-core-icon="eye" class="w-3.5 h-3.5"></i>
                  </a>
                  <a href="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&autoEdit=1"
                     hx-get="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&autoEdit=1"
                     hx-target="#main-content"
                     hx-swap="innerHTML"
                     title="Editar ficha"
                     class="w-7 h-7 rounded-md border border-secondary/20 text-secondary hover:text-primary hover:border-secondary/40 transition-all flex items-center justify-center">
                    <i data-core-icon="pencil" class="w-3.5 h-3.5"></i>
                  </a>
                  <div class="relative" @click.outside="if(inlineTagPetId===<?php echo $petId; ?> && typeof closeInlineTagPicker === 'function') closeInlineTagPicker()">
                    <button type="button"
                            @click.stop="openInlineTagPicker(<?php echo $petId; ?>, '<?php echo addslashes((string) ($r['temperament_tag'] ?? '')); ?>')"
                            title="Gestionar etiquetas"
                            class="w-7 h-7 rounded-md border border-secondary/20 text-secondary hover:text-primary hover:border-secondary/40 transition-all flex items-center justify-center">
                      <i data-core-icon="tag" class="w-3.5 h-3.5"></i>
                    </button>
                    <div x-show="inlineTagPetId===<?php echo $petId; ?>" x-cloak class="absolute right-0 top-9 z-50 w-64 rounded-md border border-secondary/20 bg-surface shadow-2xl p-2">
                      <p class="px-2 py-1 text-[10px] label-mono text-secondary">ETIQUETAS</p>
                      <div class="max-h-52 overflow-y-auto space-y-1">
                        <?php foreach ($allTags as $_tag): ?>
                          <button type="button" @click.prevent.stop="inlineTagToggle('<?php echo addslashes((string) ($_tag['name'] ?? '')); ?>')"
                                  class="w-full flex items-center justify-between px-2 py-1.5 rounded text-[12px] hover:bg-neutral/20">
                            <span class="inline-flex items-center gap-2 text-primary">
                              <span class="w-2 h-2 rounded-full" style="background:<?php echo s((string) ($_tag['color'] ?? '#3B82F6')); ?>;"></span>
                              <?php echo s((string) ($_tag['name'] ?? 'Etiqueta')); ?>
                            </span>
                            <span class="text-tertiary" x-show="inlineTagIsSelected('<?php echo addslashes((string) ($_tag['name'] ?? '')); ?>')">✓</span>
                          </button>
                        <?php endforeach; ?>
                      </div>
                      <div class="pt-2 mt-2 border-t border-secondary/20 flex items-center justify-end gap-2">
                        <button type="button" @click.stop="if (typeof closeInlineTagPicker === 'function') closeInlineTagPicker()" class="px-2 py-1 rounded border border-secondary/20 text-[11px] text-secondary">Cancelar</button>
                        <button type="button" @click.stop="saveInlineTags()" :disabled="tagPickerSaving" class="px-2 py-1 rounded bg-tertiary text-white text-[11px]">Guardar</button>
                      </div>
                    </div>
                  </div>
                  <button type="button"
                          title="Fotos (<?php echo (int) ($mediaCountMap[$petId] ?? 0); ?>)"
                          class="w-7 h-7 rounded-md border border-secondary/20 text-secondary hover:text-primary hover:border-secondary/40 transition-all flex items-center justify-center cp-open-media"
                          data-pet-id="<?php echo $petId; ?>">
                    <i data-core-icon="image" class="w-3.5 h-3.5"></i>
                  </button>
                  <button type="button"
                          @click="openConfirmDelete(<?php echo $petId; ?>, '<?php echo addslashes((string) ($r['pet_name'] ?? '')); ?>')"
                          title="Eliminar"
                          class="w-7 h-7 rounded-md border border-secondary/20 text-secondary hover:text-red-600 hover:border-red-300 hover:bg-red-50 transition-all flex items-center justify-center">
                    <i data-core-icon="trash-2" class="w-3.5 h-3.5"></i>
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Sync Tabulator bulk column when bulkMode/selectedPets changes -->
    <div x-effect="
      const _s = JSON.stringify(selectedPets);
      if (window._cpTabulatorInstance) {
        try {
          if (bulkMode) { window._cpTabulatorInstance.showColumn('_cb'); }
          else { window._cpTabulatorInstance.hideColumn('_cb'); }
          window._cpTabulatorInstance.redraw();
        } catch(_e) {}
      }
    " style="display:none"></div>

    <!-- Floating tag picker for Tabulator list rows -->
    <div id="cp-floating-tag-picker"
         x-show="inlineTagPetId !== null"
         style="position:fixed;z-index:200;width:256px"
         class="rounded-md border border-secondary/20 bg-surface shadow-2xl p-2">
      <p class="px-2 py-1 text-[10px] label-mono text-secondary">ETIQUETAS</p>
      <div class="max-h-52 overflow-y-auto space-y-1">
        <?php foreach ($allTags as $_tag): ?>
          <button type="button" @click.prevent.stop="inlineTagToggle('<?php echo addslashes((string) ($_tag['name'] ?? '')); ?>')"
                  class="w-full flex items-center justify-between px-2 py-1.5 rounded text-[12px] hover:bg-neutral/20">
            <span class="inline-flex items-center gap-2 text-primary">
              <span class="w-2 h-2 rounded-full" style="background:<?php echo s((string) ($_tag['color'] ?? '#3B82F6')); ?>;"></span>
              <?php echo s((string) ($_tag['name'] ?? 'Etiqueta')); ?>
            </span>
            <span class="text-tertiary" x-show="inlineTagIsSelected('<?php echo addslashes((string) ($_tag['name'] ?? '')); ?>')">✓</span>
          </button>
        <?php endforeach; ?>
      </div>
      <div class="pt-2 mt-2 border-t border-secondary/20 flex items-center justify-end gap-2">
        <button type="button" @click.stop="if (typeof closeInlineTagPicker === 'function') closeInlineTagPicker()" class="px-2 py-1 rounded border border-secondary/20 text-[11px] text-secondary">Cancelar</button>
        <button type="button" @click.stop="saveInlineTags()" :disabled="tagPickerSaving" class="px-2 py-1 rounded bg-tertiary text-white text-[11px]">Guardar</button>
      </div>
    </div>

    <!-- Pie de paginación -->
    <div class="px-4 py-3 border-t border-secondary/10 flex items-center justify-between gap-4 bg-neutral/10">
      <p class="label-mono text-[10px] text-secondary">
        PELUDOS_MOSTRADOS: <?php echo $shown; ?> / TOTAL: <?php echo $total; ?> / PÁGINA: <?php echo $page; ?> DE <?php echo $pages; ?>
      </p>
      <div class="flex items-center gap-3">
        <!-- Selector LISTAR -->
        <form hx-get="router.php?view=clientes_peludos_panel" hx-target="#main-content" hx-swap="innerHTML"
              class="inline-flex items-center gap-1.5">
          <input type="hidden" name="q"       value="<?php echo s($q); ?>">
          <input type="hidden" name="breed"   value="<?php echo s($breedFilter); ?>">
          <input type="hidden" name="status"  value="<?php echo s($statusFilter); ?>">
          <input type="hidden" name="insight" value="<?php echo s($insightFilter); ?>">
          <input type="hidden" name="tag"     value="<?php echo s($tagFilter); ?>">
          <?php if ($clientIdFilter > 0): ?><input type="hidden" name="client_id" value="<?php echo $clientIdFilter; ?>"><?php endif; ?>
          <input type="hidden" name="page" value="1">
          <span class="label-mono text-[10px] text-secondary">LISTAR</span>
          <select name="per_page" onchange="this.form.requestSubmit()"
                  class="bg-neutral px-2 py-1 rounded-xs label-mono text-[10px] border border-secondary/20 outline-hidden">
            <option value="25"  <?php echo $perPage === 25  ? 'selected' : ''; ?>>25</option>
            <option value="50"  <?php echo $perPage === 50  ? 'selected' : ''; ?>>50</option>
            <option value="100" <?php echo $perPage === 100 ? 'selected' : ''; ?>>100</option>
          </select>
        </form>
        <!-- Flechas prev/next -->
        <div class="flex items-center gap-1">
          <?php if ($page > 1): ?>
            <a href="<?php echo s($paginationBase . '&page=' . ($page - 1)); ?>"
               hx-get="<?php echo s($paginationBase . '&page=' . ($page - 1)); ?>"
               hx-target="#main-content"
               class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary transition-colors">‹ Anterior</a>
          <?php else: ?>
            <span class="px-3 py-1 rounded-xs border border-secondary/10 label-mono text-[10px] text-secondary/30">‹ Anterior</span>
          <?php endif; ?>
          <?php if ($page < $pages): ?>
            <a href="<?php echo s($paginationBase . '&page=' . ($page + 1)); ?>"
               hx-get="<?php echo s($paginationBase . '&page=' . ($page + 1)); ?>"
               hx-target="#main-content"
               class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary transition-colors">Siguiente ›</a>
          <?php else: ?>
            <span class="px-3 py-1 rounded-xs border border-secondary/10 label-mono text-[10px] text-secondary/30">Siguiente ›</span>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- VISTA TARJETAS -->
  <div x-show="viewMode === 'grid'" class="grid grid-cols-3 gap-3 auto-rows-fr">
    <?php foreach ($rows as $r):
      $petId = (int) ($r['id'] ?? 0);
      $medicalAlertRaw = trim((string) ($r['medical_alert'] ?? ''));
      $medicalSeverity = '';
      $medicalAlertText = $medicalAlertRaw;
      if ($medicalAlertRaw !== '' && preg_match('/^\[(alta|media|baja)\]\s*(.*)$/ui', $medicalAlertRaw, $m)) {
        $medicalSeverity = strtolower((string) ($m[1] ?? ''));
        $medicalAlertText = trim((string) ($m[2] ?? ''));
      }
      $style = [
        'alta'   => ['box' => 'border-red-500/30 bg-red-500/10', 'title' => 'text-red-700', 'text' => 'text-red-700', 'label' => 'Severidad Alta (Rojo)'],
        'media'  => ['box' => 'border-orange-500/30 bg-orange-500/10', 'title' => 'text-orange-700', 'text' => 'text-orange-700', 'label' => 'Severidad Media (Naranja)'],
        'baja'   => ['box' => 'border-yellow-500/30 bg-yellow-500/10', 'title' => 'text-yellow-700', 'text' => 'text-yellow-700', 'label' => 'Severidad Baja (Amarillo)'],
      ][$medicalSeverity] ?? ['box' => 'border-red-500/30 bg-red-500/10', 'title' => 'text-red-700', 'text' => 'text-red-700', 'label' => 'Severidad Alta (Rojo)'];
    ?>
      <div class="h-full">
        <article class="bg-surface rounded-md border-2 border-secondary/40 p-4 space-y-3 shadow-xs flex flex-col h-full">
          <div class="mx-auto h-28 w-28 rounded-md bg-neutral/50"></div>
          <div class="text-center">
            <h3 class="text-[17px] font-semibold text-primary"><?php echo s((string) ($r['pet_name'] ?? '')); ?></h3>
            <p class="text-[13px] text-secondary"><?php echo s((string) ($r['breed'] ?? 'Raza no definida')); ?>, <?php echo (int) ($r['age_years'] ?? 0); ?> años</p>
          </div>

          <?php if ($medicalAlertRaw !== ''): ?>
            <div class="rounded-md border px-4 py-3 <?php echo s($style['box']); ?>">
              <p class="text-[12px] font-semibold uppercase tracking-[0.08em] <?php echo s($style['title']); ?>">ALERTA MÉDICA</p>
              <p class="text-[13px] font-normal mt-1 <?php echo s($style['text']); ?>"><?php echo s($style['label']); ?></p>
              <?php if ($medicalAlertText !== ''): ?>
                <p class="text-[14px] font-normal mt-1 <?php echo s($style['text']); ?>"><?php echo s($medicalAlertText); ?></p>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
              <p class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">PROPIETARIO</p>
              <p class="text-[14px] font-normal text-primary leading-tight"><?php echo s(trim((string) ($r['crm_client_name'] ?? '')) !== '' ? (string) ($r['crm_client_name'] ?? '') : (string) ($r['owner_name'] ?? '')); ?></p>
              <p class="text-[14px] font-normal text-secondary leading-tight"><?php echo s(trim((string) ($r['crm_client_phone'] ?? '')) !== '' ? (string) ($r['crm_client_phone'] ?? '') : (string) ($r['owner_phone'] ?? '')); ?></p>
            </div>
            <div>
              <p class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">UBICACIÓN</p>
              <p class="text-[14px] font-normal text-secondary leading-tight"><?php echo s(trim((string) ($r['crm_client_address'] ?? '')) !== '' ? (string) ($r['crm_client_address'] ?? '') : (string) ($r['owner_address'] ?? '')); ?></p>
            </div>
          </div>

          <?php
          // Estado badge en grid
          $gridStatus = strtolower(trim((string) ($r['status'] ?? 'activo')));
          [$gridStatusClass, $gridStatusLabel] = match ($gridStatus) {
            'activo'         => ['bg-emerald-500/10 border-emerald-500/30 text-emerald-700', 'ACTIVO'],
            'inactivo'       => ['bg-slate-500/10 border-slate-500/30 text-slate-600',       'INACTIVO'],
            'en_tratamiento' => ['bg-amber-500/10 border-amber-500/30 text-amber-700',       'EN TRATAMIENTO'],
            default          => ['bg-slate-500/10 border-slate-500/30 text-slate-600',       strtoupper($gridStatus)],
          };
          // Etiquetas con color en grid
          $gridTags = array_filter(array_map('trim', explode(',', (string)($r['temperament_tag'] ?? ''))));
          ?>
          <div class="flex flex-wrap gap-1.5 justify-center">
            <span class="inline-flex px-2 py-0.5 rounded-xs border label-mono text-[9px] <?php echo s($gridStatusClass); ?>"><?php echo s($gridStatusLabel); ?></span>
            <?php foreach ($gridTags as $gTag):
              $gColor = $tagColorMap[strtolower(trim($gTag))] ?? '';
            ?>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-xs label-mono text-[9px]"
                  style="<?php echo $gColor !== '' ? 'background-color:' . s($gColor) . '22;border:1px solid ' . s($gColor) . '55;color:' . s($gColor) : 'background:rgba(0,0,0,.08);border:1px solid rgba(0,0,0,.1);color:var(--color-secondary)'; ?>">
              <?php if ($gColor !== ''): ?><span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color:<?php echo s($gColor); ?>"></span><?php endif; ?>
              <?php echo s($gTag); ?>
            </span>
            <?php endforeach; ?>
            <?php if (trim((string) ($r['coat_type'] ?? '')) !== ''): ?>
            <span class="inline-flex px-2 py-0.5 rounded-xs bg-neutral/20 border border-secondary/15 label-mono text-[9px] text-secondary"><?php echo s((string) $r['coat_type']); ?></span>
            <?php endif; ?>
            <?php if (!empty($r['_inactive'])): ?>
            <span class="inline-flex px-2 py-0.5 rounded-xs border label-mono text-[9px] bg-orange-500/10 border-orange-500/30 text-orange-700"
                  title="<?php echo $r['_days_since_visit'] !== null ? 'Último historial hace ' . (int) $r['_days_since_visit'] . ' días' : 'Sin historial'; ?>">
              SIN VISITA RECIENTE
            </span>
            <?php endif; ?>
          </div>

          <div class="pt-2 border-t border-secondary/20 space-y-2 mt-auto">
            <p class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Último Servicio</p>
            <p class="text-[13px] font-normal text-primary"><?php echo s((string) (($r['last_service'] ?? '') !== '' ? $r['last_service'] : 'Sin servicio')); ?></p>
            <div x-show="!bulkMode" class="space-y-2">
              <div class="flex gap-2">
                <a href="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>"
                   hx-get="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>"
                   hx-target="#main-content"
                   hx-swap="innerHTML"
                   title="Ver ficha"
                   class="flex-1 px-3 py-2 rounded-md border border-secondary/20 text-secondary hover:text-primary flex items-center justify-center gap-1.5 text-[12px] transition-colors">
                  <i data-core-icon="eye" class="w-3.5 h-3.5"></i>
                  Ver ficha
                </a>
                <a href="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&autoEdit=1"
                   hx-get="router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&autoEdit=1"
                   hx-target="#main-content"
                   hx-swap="innerHTML"
                   title="Editar"
                   class="flex-1 px-3 py-2 rounded-md border border-secondary/20 text-secondary hover:text-primary flex items-center justify-center gap-1.5 text-[12px] transition-colors">
                  <i data-core-icon="pencil" class="w-3.5 h-3.5"></i>
                  Editar
                </a>
              </div>
              <div class="flex gap-2">
                <div class="relative flex-1" @click.outside="if(inlineTagPetId===<?php echo $petId; ?> && typeof closeInlineTagPicker === 'function') closeInlineTagPicker()">
                  <button type="button"
                          @click.stop="openInlineTagPicker(<?php echo $petId; ?>, '<?php echo addslashes((string) ($r['temperament_tag'] ?? '')); ?>')"
                          class="w-full px-3 py-2 rounded-md border border-secondary/20 text-secondary hover:text-primary flex items-center justify-center gap-1.5 text-[12px] transition-colors">
                    <i data-core-icon="tag" class="w-3.5 h-3.5"></i>
                    Etiquetas
                  </button>
                  <div x-show="inlineTagPetId===<?php echo $petId; ?>" x-cloak class="absolute left-0 top-11 z-50 w-64 rounded-md border border-secondary/20 bg-surface shadow-2xl p-2">
                    <p class="px-2 py-1 text-[10px] label-mono text-secondary">ETIQUETAS</p>
                    <div class="max-h-52 overflow-y-auto space-y-1">
                      <?php foreach ($allTags as $_tag): ?>
                        <button type="button" @click.prevent.stop="inlineTagToggle('<?php echo addslashes((string) ($_tag['name'] ?? '')); ?>')"
                                class="w-full flex items-center justify-between px-2 py-1.5 rounded text-[12px] hover:bg-neutral/20">
                          <span class="inline-flex items-center gap-2 text-primary">
                            <span class="w-2 h-2 rounded-full" style="background:<?php echo s((string) ($_tag['color'] ?? '#3B82F6')); ?>;"></span>
                            <?php echo s((string) ($_tag['name'] ?? 'Etiqueta')); ?>
                          </span>
                          <span class="text-tertiary" x-show="inlineTagIsSelected('<?php echo addslashes((string) ($_tag['name'] ?? '')); ?>')">✓</span>
                        </button>
                      <?php endforeach; ?>
                    </div>
                    <div class="pt-2 mt-2 border-t border-secondary/20 flex items-center justify-end gap-2">
                      <button type="button" @click.stop="if (typeof closeInlineTagPicker === 'function') closeInlineTagPicker()" class="px-2 py-1 rounded border border-secondary/20 text-[11px] text-secondary">Cancelar</button>
                      <button type="button" @click.stop="saveInlineTags()" :disabled="tagPickerSaving" class="px-2 py-1 rounded bg-tertiary text-white text-[11px]">Guardar</button>
                    </div>
                  </div>
                </div>
                <button type="button"
                        class="cp-open-media flex-1 px-3 py-2 rounded-md border border-secondary/20 text-secondary hover:text-primary flex items-center justify-center gap-1.5 text-[12px] transition-colors"
                        data-pet-id="<?php echo $petId; ?>">
                  <i data-core-icon="image" class="w-3.5 h-3.5"></i>
                  Fotos (<?php echo (int) ($mediaCountMap[$petId] ?? 0); ?>)
                </button>
              </div>
              <button type="button"
                      @click="openConfirmDelete(<?php echo $petId; ?>, '<?php echo addslashes((string) ($r['pet_name'] ?? '')); ?>')"
                      class="w-full px-3 py-2 rounded-md border border-red-200 text-red-600 hover:bg-red-50 hover:border-red-300 flex items-center justify-center gap-1.5 text-[12px] transition-colors">
                <i data-core-icon="trash-2" class="w-3.5 h-3.5"></i>
                Eliminar
              </button>
            </div>
            <div x-show="bulkMode" class="flex items-center justify-center gap-2 py-1">
              <input type="checkbox" value="<?php echo $petId; ?>" class="pet-checkbox w-5 h-5 rounded border border-secondary/30"
                     @change="togglePet(<?php echo $petId; ?>); updateSelectAllCheckbox()"
                     :checked="selectedPets.includes(<?php echo $petId; ?>)">
              <span class="text-[12px] text-secondary">Seleccionar</span>
            </div>
          </div>
        </article>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- MODAL CONFIRMACIÓN ELIMINACIÓN INDIVIDUAL -->
<div x-show="confirmDeleteOpen" x-cloak
     class="fixed inset-0 z-[80] flex items-center justify-center px-4"
     @keydown.escape.window="if(confirmDeleteOpen) cancelConfirmDelete()">
  <div class="absolute inset-0 bg-black/60 backdrop-blur-xs"></div>
  <div class="relative bg-surface rounded-xl border border-secondary/20 w-full max-w-sm shadow-2xl p-6 space-y-5">
    <div class="flex items-start gap-4">
      <div class="w-10 h-10 rounded-full bg-red-500/10 border border-red-500/20 flex items-center justify-center shrink-0">
        <i data-core-icon="alert-triangle" class="w-5 h-5 text-red-600"></i>
      </div>
      <div class="min-w-0">
        <h3 class="text-base font-display font-bold text-primary">Confirmar eliminación</h3>
        <p class="text-[13px] text-secondary mt-1 leading-snug">
          ¿Seguro que quieres eliminar a <strong class="text-primary" x-text="deletingPetName"></strong>?
          Esta acción no se puede deshacer.
        </p>
      </div>
    </div>
    <div class="flex items-center gap-3 justify-end">
      <button @click="cancelConfirmDelete()"
              class="px-4 py-2 rounded-md border border-secondary/20 text-[13px] text-secondary hover:text-primary transition-colors">
        Cancelar
      </button>
      <button @click="confirmSingleDelete()"
              class="px-4 py-2 rounded-md bg-red-600 text-white text-[13px] font-semibold hover:bg-red-700 transition-colors">
        Sí, eliminar
      </button>
    </div>
  </div>
</div>

<!-- TAG PICKER MODAL -->
<!-- STATUS PICKER MODAL -->
<div x-show="statusPickerOpen" x-cloak
     class="fixed inset-0 z-[70] flex items-center justify-center px-4"
     @keydown.escape.window="if(statusPickerOpen) closeStatusPicker()">
  <div class="absolute inset-0 bg-black/50 backdrop-blur-xs" @click="closeStatusPicker()"></div>
  <div class="relative bg-surface rounded-xl border border-secondary/20 w-full max-w-xs shadow-2xl flex flex-col" style="max-height:70vh;">

    <div class="flex items-center justify-between px-5 py-4 border-b border-secondary/20 shrink-0">
      <div>
        <h2 class="text-base font-display font-bold text-primary">Cambiar estado</h2>
        <p class="text-[11px] text-secondary mt-0.5" x-text="statusPickerPetName"></p>
      </div>
      <button @click="closeStatusPicker()"
              class="h-8 w-8 rounded-md border border-secondary/20 text-secondary hover:text-primary text-xl leading-none flex items-center justify-center transition-colors">&times;</button>
    </div>

    <div class="overflow-y-auto flex-1 p-3 space-y-1 min-h-0">
      <template x-if="allMasterStates.length === 0">
        <p class="text-[12px] text-secondary text-center py-4 italic">No hay estados configurados</p>
      </template>
      <template x-for="st in allMasterStates" :key="st.id">
        <div @click.stop="selectStatus(st.slug)"
             class="flex items-center gap-3 px-3 py-2.5 rounded-md cursor-pointer transition-colors select-none"
             :class="statusPickerCurrent === st.slug ? 'border' : 'hover:bg-neutral/20 border border-transparent'"
             :style="statusPickerCurrent === st.slug ? `background-color:${st.color}18;border-color:${st.color}55` : ''">
          <div class="w-3 h-3 rounded-full shrink-0" :style="`background-color:${st.color}`"></div>
          <span class="text-[13px] text-primary flex-1" x-text="st.name"></span>
          <svg x-show="statusPickerCurrent === st.slug" class="w-3.5 h-3.5 text-tertiary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
          </svg>
        </div>
      </template>
    </div>

    <div class="px-5 py-3 bg-neutral/20 border-t border-secondary/20 shrink-0 text-center">
      <p class="text-[11px] text-secondary" x-show="!statusPickerSaving">Haz clic en un estado para cambiarlo</p>
      <p class="text-[11px] text-tertiary" x-show="statusPickerSaving">Guardando...</p>
    </div>
  </div>
</div><!-- /status-picker-modal -->

 

</div><!-- /main-alpine-component -->

<!-- MODAL CAMPAÑA REACTIVACIÓN -->
<div x-data="{
  open: false,
  loading: false,
  pets: [],
  total: 0,
  days: 60,
  err: '',
  showWaPanel: false,
  waMessage: 'Hola {nombre}, hace más de {dias} días que no vemos a {mascota} por aquí. ¿Cuándo podemos programar su próxima visita? ¡Te esperamos! 🐾',
  waSent: [],
  async fetch() {
    this.loading = true; this.err = ''; this.pets = []; this.total = 0;
    try {
      const r = await window.fetch('router.php?view=clientes_peludos_panel&action=get_inactive_pets&days='+this.days+'&limit=200');
      const d = await r.json();
      if (d.ok) { this.pets = d.pets; this.total = d.total; }
      else { this.err = d.error || 'Error al cargar la lista.'; }
    } catch(e) { this.err = 'Error de red: ' + e.message; }
    this.loading = false;
  },
  formatPhone(phone) {
    if (!phone) return null;
    let p = String(phone).replace(/[^\d+]/g, '');
    if (p.startsWith('+')) p = p.slice(1);
    if (/^\d{9}$/.test(p)) p = '34' + p;
    return p || null;
  },
  waLink(pet) {
    const phone = this.formatPhone(pet.owner_phone);
    if (!phone) return null;
    const msg = this.waMessage
      .replace(/\{nombre\}/g, pet.owner_name || '')
      .replace(/\{mascota\}/g, pet.pet_name || '')
      .replace(/\{dias\}/g, pet.days_since || '');
    return 'https://wa.me/' + phone + '?text=' + encodeURIComponent(msg);
  },
  openWa(pet) {
    const link = this.waLink(pet);
    if (!link) {
      window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg:'Sin número de teléfono',type:'error'}}));
      return;
    }
    if (!this.waSent.includes(pet.id)) this.waSent.push(pet.id);
    window.open(link, '_blank', 'noopener');
  },
  copyList() {
    const lines = this.pets.map(p =>
      p.owner_name + (p.pet_name ? ' (' + p.pet_name + ')' : '') + (p.owner_phone ? ' · ' + p.owner_phone : '')
    ).join('\n');
    navigator.clipboard.writeText(lines).then(
      () => window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg:'Lista copiada al portapapeles',type:'success'}})),
      () => window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg:'No se pudo copiar',type:'error'}}))
    );
  }
}"
@cp-open-inactive-modal.window="open = true; showWaPanel = false; waSent = []; fetch()"
x-show="open" x-cloak
class="fixed inset-0 z-[130] flex items-start lg:items-center justify-center px-3 pt-16 lg:pt-4 overflow-y-auto"
@keydown.escape.window="if(open) { if(showWaPanel) showWaPanel = false; else open = false; }">
  <div class="absolute inset-0 bg-black/55 backdrop-blur-xs" @click="open = false"></div>
  <div class="relative bg-surface rounded-2xl border border-secondary/20 w-full max-w-2xl shadow-2xl flex flex-col mb-4" style="max-height:88vh">

    <!-- Cabecera -->
    <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/20 shrink-0"
         :class="showWaPanel ? 'bg-green-50/60' : 'bg-orange-50/50'">
      <div class="flex items-center gap-3">
        <template x-if="showWaPanel">
          <button @click="showWaPanel = false"
                  class="flex items-center gap-1.5 text-[13px] text-secondary hover:text-primary transition-colors mr-1">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Volver
          </button>
        </template>
        <template x-if="!showWaPanel">
          <div class="w-8 h-8 rounded-lg bg-orange-100 border border-orange-200 flex items-center justify-center">
            <i data-core-icon="bell" class="w-4 h-4 text-orange-600"></i>
          </div>
        </template>
        <div>
          <h2 class="text-base font-display font-bold text-primary"
              x-text="showWaPanel ? 'Campaña WhatsApp' : 'Mascotas sin visita reciente'"></h2>
          <p class="text-[11px] text-secondary mt-0.5"
             x-text="showWaPanel ? waSent.length + ' enviados de ' + pets.filter(p => p.owner_phone).length + ' con teléfono' : 'Sin historial en los últimos ' + days + ' días'"></p>
        </div>
      </div>
      <div class="flex items-center gap-3">
        <template x-if="!showWaPanel">
          <select x-model="days" @change="fetch()"
                  class="bg-neutral px-2 py-1 rounded-xs border border-secondary/20 text-[11px] outline-hidden">
            <option value="30">30 días</option>
            <option value="60" selected>60 días</option>
            <option value="90">90 días</option>
            <option value="120">120 días</option>
          </select>
        </template>
        <button @click="open = false"
                class="h-8 w-8 rounded-md border border-secondary/20 text-secondary hover:text-primary text-xl leading-none flex items-center justify-center transition-colors">&times;</button>
      </div>
    </div>

    <!-- Cuerpo -->
    <div class="overflow-y-auto flex-1 min-h-0">

      <!-- ====== VISTA LISTA ====== -->
      <div x-show="!showWaPanel">

        <!-- Cargando -->
        <div x-show="loading" class="flex items-center justify-center py-12 gap-3">
          <svg class="w-5 h-5 animate-spin text-orange-400" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
          </svg>
          <span class="text-[13px] text-secondary">Cargando lista…</span>
        </div>

        <!-- Error -->
        <div x-show="!loading && err !== ''" class="px-6 py-4">
          <p class="text-[13px] text-red-600" x-text="err"></p>
        </div>

        <!-- Sin resultados -->
        <div x-show="!loading && err === '' && pets.length === 0" class="px-6 py-10 text-center">
          <p class="text-[13px] text-secondary italic">No hay mascotas inactivas para este período.</p>
        </div>

        <!-- Lista -->
        <div x-show="!loading && pets.length > 0" class="divide-y divide-secondary/10">
          <div class="px-5 py-2.5 bg-orange-50/40 flex items-center justify-between">
            <p class="label-mono text-[10px] text-orange-700"><span x-text="total"></span> MASCOTAS · INACTIVAS <span x-text="days"></span>+ DÍAS</p>
          </div>
          <template x-for="p in pets" :key="p.id">
            <div class="flex items-center justify-between gap-4 px-5 py-3 hover:bg-neutral/10 transition-colors">
              <div class="min-w-0 flex-1">
                <p class="text-[13px] font-semibold text-primary truncate" x-text="p.pet_name + (p.breed ? ' · ' + p.breed : '')"></p>
                <p class="text-[12px] text-secondary truncate" x-text="p.owner_name + (p.owner_phone ? ' · ' + p.owner_phone : 'Sin teléfono')"></p>
              </div>
              <div class="flex items-center gap-2 shrink-0">
                <span class="label-mono text-[9px] px-2 py-0.5 rounded border bg-orange-500/8 border-orange-500/25 text-orange-700"
                      x-text="p.days_since + ' días'"></span>
                <button x-show="p.owner_phone" @click="openWa(p)" title="Enviar WhatsApp"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-[#25D366]/40 bg-[#25D366]/10 text-[#1a9e4e] hover:bg-[#25D366] hover:text-white text-[11px] font-semibold transition-colors">
                  <svg class="w-3 h-3 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                  WhatsApp
                </button>
                <a :href="'router.php?view=clientes_peludos_expediente&id='+p.id"
                   :hx-get="'router.php?view=clientes_peludos_expediente&id='+p.id"
                   hx-target="#main-content" hx-swap="innerHTML"
                   @click="open = false"
                   class="text-[11px] px-2.5 py-1 rounded border border-secondary/20 text-secondary hover:text-primary transition-colors">
                  Ver ficha
                </a>
              </div>
            </div>
          </template>
        </div>
      </div>

      <!-- ====== VISTA CAMPAÑA WHATSAPP ====== -->
      <div x-show="showWaPanel">

        <!-- Editor de mensaje -->
        <div class="px-5 py-4 bg-green-50/60 border-b border-green-100">
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Mensaje a enviar</label>
          <textarea x-model="waMessage" rows="3"
                    class="w-full bg-white border border-green-200 rounded-md px-3 py-2 text-[12px] text-primary outline-hidden resize-none focus:border-green-400 transition-colors"
                    placeholder="Escribe el mensaje..."></textarea>
          <p class="text-[10px] text-green-700 mt-1.5">Variables disponibles: <code class="bg-green-100 px-1 rounded">{nombre}</code> · <code class="bg-green-100 px-1 rounded">{mascota}</code> · <code class="bg-green-100 px-1 rounded">{dias}</code></p>
        </div>

        <!-- Lista de contactos -->
        <div class="divide-y divide-secondary/10">
          <template x-for="p in pets" :key="'wa-'+p.id">
            <div class="flex items-center gap-4 px-5 py-3 hover:bg-neutral/10 transition-colors"
                 :class="waSent.includes(p.id) ? 'opacity-55' : ''">
              <div class="min-w-0 flex-1">
                <p class="text-[13px] font-semibold text-primary truncate" x-text="p.pet_name + (p.breed ? ' · ' + p.breed : '')"></p>
                <p class="text-[12px] text-secondary truncate" x-text="p.owner_name + (p.owner_phone ? ' · ' + p.owner_phone : '')"></p>
              </div>
              <div class="shrink-0 flex items-center gap-2">
                <span x-show="waSent.includes(p.id)" class="text-[11px] text-green-600 font-semibold">✓ Enviado</span>
                <button x-show="p.owner_phone" @click="openWa(p)"
                        :class="waSent.includes(p.id) ? 'bg-green-50 text-green-600 border border-green-200 hover:bg-green-100' : 'bg-[#25D366] text-white hover:bg-[#1ebe5d] border border-transparent'"
                        class="px-3 py-1.5 rounded-md text-[11px] font-semibold transition-colors flex items-center gap-1.5">
                  <svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                  <span x-text="waSent.includes(p.id) ? 'Reenviar' : 'Abrir WhatsApp'"></span>
                </button>
                <span x-show="!p.owner_phone" class="text-[11px] text-secondary/40 italic">Sin teléfono</span>
              </div>
            </div>
          </template>
        </div>
      </div>

    </div>

    <!-- Footer -->
    <div class="px-6 py-4 border-t border-secondary/20 shrink-0 flex flex-wrap items-center justify-between gap-3">
      <p class="text-[11px] text-secondary">
        <span x-show="!showWaPanel"><span x-text="total"></span> propietarios a contactar</span>
        <span x-show="showWaPanel" class="text-green-700"><span x-text="waSent.length"></span> enviados de <span x-text="pets.filter(p => p.owner_phone).length"></span> con teléfono</span>
      </p>
      <div class="flex items-center gap-2">
        <div x-show="!showWaPanel" class="flex items-center gap-2">
          <button @click="copyList()" :disabled="pets.length === 0"
                  class="px-3 py-2 rounded-md border border-secondary/20 text-[12px] text-secondary hover:text-primary disabled:opacity-40 transition-colors flex items-center gap-1.5">
            <i data-core-icon="copy" class="w-3.5 h-3.5"></i>
            Copiar lista
          </button>
          <button @click="showWaPanel = true" :disabled="pets.length === 0"
                  class="px-3 py-2 rounded-md bg-[#25D366] text-white text-[12px] font-semibold hover:bg-[#1ebe5d] disabled:opacity-40 transition-colors flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
            Campaña WhatsApp masiva
          </button>
        </div>
        <button x-show="showWaPanel" @click="showWaPanel = false"
                class="px-3 py-2 rounded-md border border-secondary/20 text-[12px] text-secondary hover:text-primary transition-colors flex items-center gap-1.5">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
          Volver a la lista
        </button>
      </div>
    </div>

  </div>
</div>

<!-- TOAST SYSTEM -->
<div x-data="{
  toasts: [],
  add(msg, type) {
    const id = Date.now();
    this.toasts.push({ id, msg, type });
    setTimeout(() => this.remove(id), 3000);
  },
  remove(id) {
    this.toasts = this.toasts.filter(t => t.id !== id);
  }
}" 
@cp-toast.window="add($event.detail.msg, $event.detail.type)"
class="fixed bottom-4 right-4 z-[80] space-y-2">
  <template x-for="t in toasts" :key="t.id">
    <div x-transition class="px-4 py-2 rounded-md shadow-lg text-white text-sm font-medium"
         :class="t.type === 'success' ? 'bg-emerald-500' : 'bg-red-500'">
      <span x-text="t.msg"></span>
    </div>
  </template>
</div>

<script data-fragment-script="clientes-peludos-panel-tagify">
if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="inline-flex items-center rounded-lg border border-slate-300 px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"></button>'
        + '<button type="button" data-nx-ok class="inline-flex items-center rounded-lg px-3 py-1.5 text-[12.5px] font-semibold text-white ' + (opts.tone === 'danger' ? 'bg-red-600 hover:bg-red-500' : 'bg-slate-900 hover:bg-slate-700') + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}

(function () {
  const tagWhitelist = <?php echo json_encode(array_column($allTags, 'name'), JSON_UNESCAPED_UNICODE); ?>;
  const initTagify = () => {
    const inp = document.getElementById('cp-new-pet-tags');
    if (!inp || inp.dataset.tagifyInit === '1') return;
    if (typeof window.CoreTagify !== 'function') return;
    inp.dataset.tagifyInit = '1';
    new window.CoreTagify(inp, {
      whitelist: tagWhitelist,
      enforceWhitelist: false,
      dropdown: { enabled: 0, maxItems: 20 },
      originalInputValueFormat: vals => vals.map(v => v.value).join(', '),
    });
  };
  if (document.readyState !== 'loading') { initTagify(); }
  else { document.addEventListener('DOMContentLoaded', initTagify); }
  document.addEventListener('htmx:afterSwap', initTagify);
})();
</script>
<script data-fragment-script="clientes-peludos-panel-enter-nav">
(function () {
  const FORM_ID = 'formNewPet';

  const init = () => {
    const form = document.getElementById(FORM_ID);
    if (!form || form.dataset.enterNav === '1') return;
    form.dataset.enterNav = '1';

    form.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;

      const el = e.target;
      if (el.tagName === 'TEXTAREA') return;
      if (el.tagName === 'BUTTON' || el.type === 'submit') return;
      if (el.closest('.tagify')) return;

      e.preventDefault();
      e.stopPropagation();

      const fields = Array.from(form.querySelectorAll(
        'input:not([type="hidden"]):not([disabled]):not([type="submit"]), select:not([disabled]), textarea:not([disabled])'
      )).filter(function (f) {
        return !f.closest('.tagify') && f.offsetParent !== null;
      });

      const idx = fields.indexOf(el);
      if (idx === -1) return;

      if (idx < fields.length - 1) {
        fields[idx + 1].focus();
      } else {
        // Último campo → lanzar submit igual que el botón
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.click();
      }
    });
  };

  if (document.readyState !== 'loading') init();
  else document.addEventListener('DOMContentLoaded', init);
  document.addEventListener('htmx:afterSwap', init);

  // Re-init cuando Alpine muestra el form (x-show lo reactiva desde el DOM)
  document.addEventListener('alpine:initialized', init);
})();
</script>
<script data-fragment-script="clientes-peludos-panel-tabulator">
(function () {
  const tabData = <?php echo json_encode($_tabData ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;

  function getAlp() {
    const r = document.querySelector('[data-module-root="clientes_peludos"]');
    return r && r._x_dataStack ? r._x_dataStack[0] : null;
  }

  function statusInfo(st) {
    const m = {
      activo:          { bg: '#D1FAE5', fg: '#065F46', label: 'ACTIVO' },
      inactivo:        { bg: '#F1F5F9', fg: '#475569', label: 'INACTIVO' },
      en_tratamiento:  { bg: '#FEF3C7', fg: '#92400E', label: 'EN TRATAMIENTO' },
    };
    return m[st] || { bg: '#F1F5F9', fg: '#475569', label: st.replace(/_/g, ' ').toUpperCase() };
  }

  function ico(path) {
    return `<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">${path}</svg>`;
  }
  const ICO = {
    eye:    ico('<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>'),
    pencil: ico('<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>'),
    tag:    ico('<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>'),
    image:  ico('<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>'),
    trash:  ico('<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>'),
  };
  const BTN = 'style="width:28px;height:28px;border-radius:6px;border:1px solid rgba(100,116,139,.2);display:inline-flex;align-items:center;justify-content:center;color:var(--color-secondary,#64748b);background:none;cursor:pointer;flex-shrink:0;text-decoration:none"';

  function positionPicker(btn) {
    const p = document.getElementById('cp-floating-tag-picker');
    if (!p) return;
    const r = btn.getBoundingClientRect();
    p.style.top  = (r.bottom + window.scrollY + 4) + 'px';
    p.style.left = Math.max(8, r.right - 256) + 'px';
  }

  const init = () => {
    const el = document.getElementById('cp-tabulator-list');
    const fallback = document.getElementById('cp-table-fallback');

    if (!el || !fallback || el.dataset.tabInit === '1') return;
    el.dataset.tabInit = '1';

    // Show fallback by default
    fallback.style.display = '';
    el.style.display = 'none';

    // If Tabulator not available, stick with fallback
    if (typeof window.Tabulator === 'undefined') return;

    try {
      // Attempt to initialize Tabulator
      el.style.display = '';
      fallback.style.display = 'none';

      const table = new window.Tabulator('#cp-tabulator-list', {
      data: tabData,
      layout: 'fitColumns',
      height: false,
      movableColumns: false,
      pagination: false,
      placeholder: '<p style="padding:40px 20px;text-align:center;color:var(--color-secondary,#64748b);font-size:12px">Sin peludos para los filtros actuales.</p>',
      columns: [
        {
          title: '<input type="checkbox" id="cp-tab-sa" style="width:16px;height:16px;cursor:pointer">',
          field: '_cb', width: 44, minWidth: 44, maxWidth: 44,
          headerSort: false, resizable: false,
          formatter: function(cell) {
            const id = cell.getRow().getData().id;
            const alp = getAlp();
            const chk = alp && alp.selectedPets && alp.selectedPets.includes(id) ? ' checked' : '';
            return `<input type="checkbox" class="pet-checkbox" value="${id}"${chk} style="width:16px;height:16px;cursor:pointer">`;
          },
        },
        {
          title: 'NOMBRE / RAZA', field: 'pet_name', minWidth: 180, headerSort: true,
          formatter: function(cell) {
            const d = cell.getRow().getData();
            const alert = d.medical_alert
              ? `<span style="display:inline-flex;margin-top:3px;padding:1px 6px;border-radius:3px;font-size:9px;font-family:monospace;background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.25);color:#B91C1C;letter-spacing:.06em;text-transform:uppercase">ALERTA MÉDICA</span>`
              : '';
            const inactive = d.inactive
              ? `<span style="display:inline-flex;margin-top:3px;padding:1px 6px;border-radius:3px;font-size:9px;font-family:monospace;background:rgba(249,115,22,.08);border:1px solid rgba(249,115,22,.30);color:#C2410C;letter-spacing:.06em;text-transform:uppercase" title="${d.days_since_visit != null ? 'Último historial hace '+d.days_since_visit+' días' : 'Sin historial'}">SIN VISITA RECIENTE</span>`
              : '';
            return `<div style="display:flex;align-items:center;gap:10px;padding:4px 0">
              <div style="width:36px;height:36px;border-radius:50%;background:rgba(139,92,246,.12);color:#7C3AED;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;flex-shrink:0">${d.initial}</div>
              <div>
                <p style="font-size:13px;color:var(--color-primary,#0f172a);margin:0;line-height:1.3">${d.pet_name}</p>
                <p style="font-size:12px;color:var(--color-secondary,#64748b);margin:0;line-height:1.3">${d.breed || ''}${d.age_years > 0 ? (d.breed ? ' · ' : '') + d.age_years + ' años' : ''}</p>
                ${alert}${inactive}
              </div>
            </div>`;
          },
        },
        {
          title: 'PROPIETARIO', field: 'owner_name', minWidth: 140, headerSort: true,
          formatter: function(cell) {
            const d = cell.getRow().getData();
            return `<div style="padding:4px 0">
              <p style="font-size:13px;color:var(--color-primary,#0f172a);margin:0">${d.owner_name || '—'}</p>
              <p style="font-size:12px;color:var(--color-secondary,#64748b);margin:0">${d.owner_phone || ''}</p>
            </div>`;
          },
        },
        {
          title: 'ÚLTIMO SERVICIO', field: 'last_service', minWidth: 130, headerSort: true,
          formatter: function(cell) {
            const v = cell.getValue();
            return `<p style="font-size:13px;color:var(--color-primary,#0f172a);margin:0;padding:4px 0">${v || '—'}</p>`;
          },
        },
        {
          title: 'ESTADO', field: 'status', minWidth: 100, headerSort: true,
          formatter: function(cell) {
            const d = cell.getRow().getData();
            const s = statusInfo(d.status);
            const pn = d.pet_name.replace(/"/g, '&quot;');
            return `<button type="button" data-cpaction="status" data-pet-id="${d.id}" data-pet-name="${pn}" data-status="${d.status}"
              style="background:${s.bg};color:${s.fg};border:1px solid ${s.fg}55;padding:2px 8px;border-radius:3px;font-size:9px;font-family:monospace;cursor:pointer;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap">
              ${s.label} ▾</button>`;
          },
        },
        {
          title: 'ETIQUETAS', field: 'temperament_tag', minWidth: 110, headerSort: false,
          formatter: function(cell) {
            const d = cell.getRow().getData();
            if (!d.tags || !d.tags.length) return '<span style="color:var(--color-secondary,#64748b);font-size:11px">—</span>';
            return '<div style="display:flex;flex-wrap:wrap;gap:3px;padding:4px 0">' + d.tags.map(function(t) {
              const c = t.color;
              const style = c ? `background:${c}22;border:1px solid ${c}55;color:${c}` : 'background:rgba(0,0,0,.06);color:var(--color-secondary,#64748b)';
              const dot = c ? `<span style="width:6px;height:6px;border-radius:50%;background:${c};display:inline-block;margin-right:3px;flex-shrink:0"></span>` : '';
              return `<span style="${style};padding:1px 7px;border-radius:3px;font-size:9px;font-family:monospace;display:inline-flex;align-items:center">${dot}${t.name}</span>`;
            }).join('') + '</div>';
          },
        },
        {
          title: 'ACCIONES', field: '_act', minWidth: 150, maxWidth: 170, headerSort: false, hozAlign: 'right',
          formatter: function(cell) {
            const d = cell.getRow().getData();
            const pn = d.pet_name.replace(/"/g, '&quot;');
            const pt = (d.temperament_tag || '').replace(/"/g, '&quot;');
            return `<div style="display:flex;align-items:center;justify-content:flex-end;gap:3px;padding:2px 0">
              <a href="router.php?view=clientes_peludos_expediente&id=${d.id}" hx-get="router.php?view=clientes_peludos_expediente&id=${d.id}" hx-target="#main-content" hx-swap="innerHTML" title="Ver ficha" ${BTN}>${ICO.eye}</a>
              <a href="router.php?view=clientes_peludos_expediente&id=${d.id}&autoEdit=1" hx-get="router.php?view=clientes_peludos_expediente&id=${d.id}&autoEdit=1" hx-target="#main-content" hx-swap="innerHTML" title="Editar" ${BTN}>${ICO.pencil}</a>
              <button type="button" data-cpaction="tags" data-pet-id="${d.id}" data-pet-tags="${pt}" title="Etiquetas" ${BTN}>${ICO.tag}</button>
              <button type="button" data-cpaction="media" data-pet-id="${d.id}" title="Fotos (${d.media_count})" ${BTN} class="cp-open-media">${ICO.image}</button>
              <button type="button" data-cpaction="delete" data-pet-id="${d.id}" data-pet-name="${pn}" title="Eliminar" ${BTN}>${ICO.trash}</button>
            </div>`;
          },
        },
      ],
      tableBuilt: function() {
        try {
          if (window.htmx) htmx.process(el);
          // Hide bulk checkbox column initially (will be shown by x-effect)
          if (typeof table !== 'undefined' && table) {
            try { table.hideColumn('_cb'); } catch(_) {}
          }
        } catch(e) {
          console.warn('tableBuilt setup error:', e);
        }
        // Setup select-all checkbox
        try {
          const sa = document.getElementById('cp-tab-sa');
          if (sa && typeof table !== 'undefined' && table) {
            sa.addEventListener('change', function() {
              const alp = getAlp();
              if (!alp) return;
              alp.selectedPets = sa.checked ? tabData.map(function(r) { return r.id; }) : [];
              alp.selectAll = sa.checked;
              try { table.redraw(true); } catch(_) {}
            });
          }
        } catch(e) {
          console.warn('select-all setup error:', e);
        }
      },
      rowFormatter: function(row) {
        const alp = getAlp();
        if (!alp) return;
        const cb = row.getElement().querySelector('input.pet-checkbox');
        if (cb) cb.checked = alp.selectedPets && alp.selectedPets.includes(row.getData().id);
      },
    });

    window._cpTabulatorInstance = table;

    el.addEventListener('click', function(e) {
      const btn = e.target.closest('[data-cpaction]');
      if (!btn) return;
      const action = btn.dataset.cpaction;
      const petId = parseInt(btn.dataset.petId, 10);
      const alp = getAlp();
      if (action === 'status') {
        e.preventDefault(); e.stopPropagation();
        if (alp) alp.openStatusPicker(petId, btn.dataset.petName || '', btn.dataset.status || 'activo');
      } else if (action === 'tags') {
        e.preventDefault(); e.stopPropagation();
        if (alp) {
          const wasOpen = alp.inlineTagPetId === petId;
          alp.openInlineTagPicker(petId, btn.dataset.petTags || '');
          if (!wasOpen) positionPicker(btn);
        }
      } else if (action === 'delete') {
        e.preventDefault(); e.stopPropagation();
        if (alp) alp.openConfirmDelete(petId, btn.dataset.petName || '');
      }
    });

    el.addEventListener('change', function(e) {
      const cb = e.target.closest('input.pet-checkbox');
      if (!cb) return;
      const alp = getAlp();
      if (!alp) return;
      alp.togglePet(parseInt(cb.value, 10));
      alp.updateSelectAllCheckbox();
    });
    } catch (err) {
      console.error('Tabulator init error:', err);
      fallback.style.display = '';
      el.style.display = 'none';
    }
  };

  // Global click listener for floating tag picker (outside init)
  document.addEventListener('click', function(e) {
    const p = document.getElementById('cp-floating-tag-picker');
    if (!p || !p.style.display || p.style.display === 'none') return;
    if (!p.contains(e.target) && !e.target.closest('[data-cpaction="tags"]')) {
      const alp = getAlp();
      if (alp) alp.closeInlineTagPicker();
    }
  }, true);

  if (document.readyState !== 'loading') init();
  else document.addEventListener('DOMContentLoaded', init);
  document.addEventListener('htmx:afterSwap', function() {
    const el = document.getElementById('cp-tabulator-list');
    if (el) delete el.dataset.tabInit;
    setTimeout(init, 0);
  });
})();
</script>
<script data-fragment-script="clientes-peludos-panel-media">
(() => {
  const bind = () => {
    document.querySelectorAll('.cp-open-media[data-pet-id]').forEach((btn) => {
      btn.onclick = () => {
        const id = parseInt(btn.getAttribute('data-pet-id') || '0', 10);
        if (id <= 0 || typeof window.coreOpenMediaPicker !== 'function') {
          alert('No se pudo abrir Medios en este momento.');
          return;
        }
        window.coreOpenMediaPicker({ entityType: 'clientes_peludos_pet', entityId: id, targetLabel: 'Cliente peludo #' + id });
      };
    });
  };
  bind();
  document.addEventListener('htmx:afterSwap', bind);
})();
</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
