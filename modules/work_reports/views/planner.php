<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../auth.php';

/** @var PDO $pdo */
$user = auth_get_current_user($pdo);
$selectedDate = trim((string) ($_GET['plan_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}
$selectedPlanId = max(0, (int) ($_GET['plan_id'] ?? 0));
$createNew = !empty($_GET['new']);
$plansPage = max(1, (int) ($_GET['page'] ?? 1));
$plansPerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($plansPerPage, [10, 25, 50], true)) {
    $plansPerPage = 10;
}
$selectedMonth = trim((string) ($_GET['plan_month'] ?? substr($selectedDate, 0, 7)));
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = substr($selectedDate, 0, 7);
}
$monthStart = new DateTimeImmutable($selectedMonth . '-01');
$monthEnd = $monthStart->modify('last day of this month');
$monthNames = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
$monthLabel = ucfirst($monthNames[(int) $monthStart->format('n')] ?? $monthStart->format('F')) . ' ' . $monthStart->format('Y');
$weekdayShortNames = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

$plan = null;
$points = [];
$users = [];
$clients = [];
$templates = [];
$planMembers = [];
$formAssignments = [];
$plansForDate = [];
$plansForMonth = [];
$plansByDate = [];
$plansForTable = [];
$plansForDateTotal = 0;
$plansPageCount = 1;
$isReadOnly = false;
$planStatusLabels = [
    'draft' => 'Borrador',
    'assigned' => 'Asignada',
    'in_progress' => 'En curso',
    'under_review' => 'En revisión',
    'closed' => 'Cerrada',
    'cancelled' => 'Cancelada',
];

try {
    $stmtPlans = $pdo->prepare("
        SELECT rp.id, rp.plan_date, rp.title, rp.status, rp.client_id, c.name AS client_name,
            (SELECT COUNT(*) FROM work_route_plan_points p WHERE p.plan_id = rp.id) AS point_count,
            (SELECT COUNT(*) FROM work_route_plan_members m WHERE m.plan_id = rp.id) AS member_count,
            (SELECT GROUP_CONCAT(m.user_id ORDER BY m.user_id SEPARATOR ',') FROM work_route_plan_members m WHERE m.plan_id = rp.id) AS member_ids,
            (SELECT COUNT(*) FROM work_route_form_assignments a WHERE a.plan_id = rp.id) AS form_count
        FROM work_route_plans rp
        LEFT JOIN clients c ON c.id = rp.client_id
        WHERE rp.plan_date BETWEEN ? AND ?
        ORDER BY rp.plan_date ASC, rp.id DESC
    ");
    $stmtPlans->execute([$monthStart->format('Y-m-d'), $monthEnd->format('Y-m-d')]);
    $plansForMonth = $stmtPlans->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($plansForMonth as $monthPlan) {
        $plansByDate[(string) $monthPlan['plan_date']][] = $monthPlan;
    }
    $plansForDate = $plansByDate[$selectedDate] ?? [];
    $plansForDateTotal = count($plansForDate);
    $plansPageCount = max(1, (int) ceil($plansForDateTotal / $plansPerPage));
    if ($plansPage > $plansPageCount) {
        $plansPage = $plansPageCount;
    }
    $plansForTable = array_slice($plansForDate, ($plansPage - 1) * $plansPerPage, $plansPerPage);
    if (!$createNew && $selectedPlanId > 0 && $plansForDate !== []) {
        foreach ($plansForDate as $candidate) {
            if ($selectedPlanId > 0 && (int) $candidate['id'] === $selectedPlanId) {
                $plan = $candidate;
                break;
            }
        }
        if ($plan === null) {
            throw new RuntimeException('La tarea seleccionada no pertenece a esta fecha.');
        }
        $stmtPlan = $pdo->prepare("SELECT rp.*, c.name AS client_name FROM work_route_plans rp LEFT JOIN clients c ON c.id = rp.client_id WHERE rp.id = ? LIMIT 1");
        $stmtPlan->execute([(int) $plan['id']]);
        $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if ($plan) {
        $stmtPoints = $pdo->prepare("
            SELECT p.*, c.name AS client_name, u.name AS assignee_name
            FROM work_route_plan_points p
            LEFT JOIN clients c ON c.id = p.client_id
            LEFT JOIN users u ON u.id = p.assignee_user_id
            WHERE p.plan_id = ?
            ORDER BY p.sort_order ASC, p.id ASC
        ");
        $stmtPoints->execute([(int) $plan['id']]);
        $points = $stmtPoints->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $users = $pdo->query("SELECT id, name, email, avatar_style, avatar_seed FROM users ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $clients = $pdo->query("SELECT id, name FROM clients ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $templates = $pdo->query("SELECT id, name FROM work_report_templates WHERE is_active = 1 AND usage_scope <> 'free' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($plan) {
        $stmtMembers = $pdo->prepare("SELECT user_id FROM work_route_plan_members WHERE plan_id = ? ORDER BY user_id ASC");
        $stmtMembers->execute([(int) $plan['id']]);
        $planMembers = array_map('intval', $stmtMembers->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $stmtForms = $pdo->prepare("SELECT a.id, a.point_id, a.template_id, a.scope, a.required, a.template_name_snapshot FROM work_route_form_assignments a WHERE a.plan_id = ? ORDER BY a.scope ASC, a.point_id ASC, a.id ASC");
        $stmtForms->execute([(int) $plan['id']]);
        $formAssignments = $stmtForms->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $uniqueAssignments = [];
        foreach ($formAssignments as $assignment) {
            $key = (int) ($assignment['point_id'] ?? 0) . '|' . (int) ($assignment['template_id'] ?? 0) . '|' . (string) ($assignment['scope'] ?? 'task');
            if (!isset($uniqueAssignments[$key])) {
                $uniqueAssignments[$key] = $assignment;
            }
        }
        $formAssignments = array_values($uniqueAssignments);
    }

    if ($plan !== null && (string) ($plan['status'] ?? 'draft') !== 'draft') {
        $isReadOnly = true;
    }
} catch (Throwable $e) {
    $plan = null;
    $points = [];
}

$usersById = [];
$userNamesById = [];
foreach ($users as $plannerUser) {
    $plannerUserId = (int) ($plannerUser['id'] ?? 0);
    $usersById[$plannerUserId] = $plannerUser;
    $userNamesById[$plannerUserId] = (string) ($plannerUser['name'] ?? '');
}
$assignedMemberNames = [];
foreach ($planMembers as $memberId) {
    if (isset($userNamesById[(int) $memberId])) {
        $assignedMemberNames[] = $userNamesById[(int) $memberId];
    }
}
$taskFormAssignments = array_values(array_filter($formAssignments, static fn(array $assignment): bool => (string) ($assignment['scope'] ?? '') === 'task'));
$pointFormAssignments = [];
foreach ($formAssignments as $assignment) {
    if ((string) ($assignment['scope'] ?? '') === 'point' && (int) ($assignment['point_id'] ?? 0) > 0) {
        $pointFormAssignments[(int) $assignment['point_id']][] = $assignment;
    }
}
$memberInitials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice(array_values(array_filter($parts)), 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    }
    return $initials !== '' ? $initials : '·';
};
?>

<style>
    .wr-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        border-radius: 0.55rem;
        border: 1px solid transparent;
        font-weight: 700;
        transition: background-color .15s ease, color .15s ease, border-color .15s ease;
        padding: .45rem .7rem;
        font-size: .72rem;
    }
    .wr-btn-primary {
        background: var(--color-tertiary);
        color: var(--color-on_primary);
    }
    .wr-btn-neutral {
        background: var(--color-neutral);
        border-color: color-mix(in srgb, var(--color-secondary) 24%, transparent);
        color: var(--color-primary);
    }
    .wr-btn-ghost {
        background: transparent;
        border-color: color-mix(in srgb, var(--color-secondary) 20%, transparent);
        color: var(--color-secondary);
    }
    .wr-btn-danger {
        background: color-mix(in srgb, var(--color-primary) 12%, transparent);
        border-color: color-mix(in srgb, var(--color-primary) 28%, transparent);
        color: var(--color-primary);
    }
    .wr-map-canvas:fullscreen,
    .wr-map-canvas:-webkit-full-screen {
        height: 100vh !important;
        min-height: 100vh !important;
        border-radius: 0 !important;
    }
    .wr-step-card {
        border-radius: 1rem;
        border: 1px solid color-mix(in srgb, var(--color-secondary) 18%, transparent);
        background: linear-gradient(180deg, color-mix(in srgb, var(--color-surface) 96%, white 4%), var(--color-surface));
        box-shadow: 0 14px 34px color-mix(in srgb, var(--color-primary) 7%, transparent);
    }
    .wr-step-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
    }
    .wr-step-meta {
        display: flex;
        align-items: flex-start;
        gap: .85rem;
    }
    .wr-step-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2rem;
        height: 2rem;
        border-radius: 999px;
        background: color-mix(in srgb, var(--color-tertiary) 14%, transparent);
        border: 1px solid color-mix(in srgb, var(--color-tertiary) 24%, transparent);
        color: var(--color-tertiary);
        font-weight: 800;
        font-size: .85rem;
        box-shadow: inset 0 1px 0 color-mix(in srgb, white 45%, transparent);
    }
    .wr-step-kicker {
        font-size: .68rem;
        letter-spacing: .24em;
        text-transform: uppercase;
        font-weight: 800;
        color: var(--color-secondary);
    }
    .wr-step-title {
        font-size: 1.45rem;
        line-height: 1.1;
        font-weight: 800;
        color: var(--color-primary);
        margin-top: .15rem;
    }
    .wr-step-copy {
        font-size: .95rem;
        color: var(--color-secondary);
        margin-top: .3rem;
    }
    .wr-step-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .5rem;
    }
    .wr-provider-chip {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 999px;
        border: 1px solid color-mix(in srgb, var(--color-secondary) 18%, transparent);
        background: color-mix(in srgb, var(--color-surface) 82%, white 18%);
        color: var(--color-secondary);
        font-size: .78rem;
        font-weight: 700;
        padding: .45rem .8rem;
        transition: all .15s ease;
    }
    .wr-provider-chip.is-active {
        background: color-mix(in srgb, var(--color-tertiary) 12%, white 88%);
        border-color: color-mix(in srgb, var(--color-tertiary) 30%, transparent);
        color: var(--color-primary);
        box-shadow: 0 10px 24px color-mix(in srgb, var(--color-tertiary) 12%, transparent);
    }
    .wr-month-strip { display: grid; grid-template-columns: repeat(31, minmax(0, 1fr)); gap: .25rem; padding: .15rem .1rem .4rem; }
    .wr-month-day { display: grid; min-width: 0; min-height: 4.25rem; place-content: center; gap: .12rem; border: 1px solid color-mix(in srgb, var(--color-secondary) 16%, transparent); border-radius: .7rem; background: var(--color-surface); color: var(--color-secondary); text-align: center; transition: border-color .15s ease, background-color .15s ease; }
    .wr-month-day.is-week-even { background: color-mix(in srgb, var(--color-neutral) 45%, var(--color-surface)); }
    .wr-month-day.is-week-start { border-left-color: color-mix(in srgb, var(--color-tertiary) 48%, transparent); }
    .wr-month-day.is-week-1 { border-top: 3px solid #2563eb; }
    .wr-month-day.is-week-2 { border-top: 3px solid #0f766e; }
    .wr-month-day.is-week-3 { border-top: 3px solid #9333ea; }
    .wr-month-day.is-week-4 { border-top: 3px solid #d97706; }
    .wr-month-day.is-week-5 { border-top: 3px solid #db2777; }
    .wr-month-day:hover { border-color: color-mix(in srgb, var(--color-tertiary) 44%, transparent); background: color-mix(in srgb, var(--color-tertiary) 5%, var(--color-surface)); }
    .wr-month-day.is-selected { border-color: var(--color-tertiary); background: color-mix(in srgb, var(--color-tertiary) 12%, var(--color-surface)); color: var(--color-primary); box-shadow: inset 0 0 0 1px var(--color-tertiary); }
    .wr-month-day.is-today .wr-month-number { color: var(--color-tertiary); }
    .wr-month-weekday { font-size: .58rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
    .wr-month-number { font-size: .92rem; font-weight: 800; }
    .wr-month-count { min-height: .85rem; font-size: .58rem; font-weight: 800; color: var(--color-tertiary); }
    .wr-month-week { min-height: .7rem; font-size: .52rem; font-weight: 800; letter-spacing: .04em; color: var(--color-secondary); }
    .wr-status-badge { display: inline-flex; align-items: center; border-radius: 999px; padding: .28rem .6rem; font-size: .7rem; font-weight: 800; background: color-mix(in srgb, var(--color-secondary) 11%, transparent); color: var(--color-primary); white-space: nowrap; }
    @media (max-width: 680px) {
        .wr-month-day { min-height: 3.6rem; border-radius: .45rem; }
        .wr-month-weekday { font-size: .48rem; }
        .wr-month-number { font-size: .75rem; }
        .wr-month-week, .wr-month-count { font-size: .46rem; }
    }
</style>

<script data-fragment-script="work-reports-planner">
(() => {
    const planDate = <?= json_encode($selectedDate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const existingPlan = <?= json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const initialPoints = <?= json_encode($points, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const users = <?= json_encode($users, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const clients = <?= json_encode($clients, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const templates = <?= json_encode($templates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const initialMemberIds = <?= json_encode($planMembers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const initialFormAssignments = <?= json_encode($formAssignments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const plansForDate = <?= json_encode($plansForDate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const dedupePoints = (items) => {
        const unique = new Map();
        (Array.isArray(items) ? items : []).forEach((point) => {
            const id = Number(point?.id || 0);
            if (id > 0) unique.set(id, point);
        });
        return Array.from(unique.values()).sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id || 0) - Number(b.id || 0));
    };
    const dedupeAssignments = (items) => {
        const unique = new Map();
        (Array.isArray(items) ? items : []).forEach((assignment) => {
            const id = Number(assignment?.id || 0);
            const pointId = Number(assignment?.point_id || 0);
            const templateId = Number(assignment?.template_id || 0);
            const scope = String(assignment?.scope || (pointId > 0 ? 'point' : 'task'));
            if (templateId <= 0) return;
            const key = `${pointId}|${templateId}|${scope}`;
            const current = unique.get(key);
            if (!current || (id > 0 && id < Number(current.id || 0))) {
                unique.set(key, { ...assignment });
            }
        });
        return Array.from(unique.values()).sort((a, b) => Number(a.id || 0) - Number(b.id || 0));
    };
    const toast = (type, message) => {
        if (window.CorePines && typeof window.CorePines.toast === 'function') {
            window.CorePines.toast({ type, message });
            return;
        }
        window.alert(message);
    };

    const plannerFactory = () => ({
        markerIcons: ['map-pin', 'briefcase', 'wrench', 'home', 'building-2', 'warehouse', 'package', 'truck', 'shield', 'flag', 'navigation', 'map'],
        markerColors: ['#2563eb', '#16a34a', '#dc2626', '#f59e0b', '#7c3aed', '#0891b2', '#334155', '#db2777'],
        planDate,
        plan: existingPlan ? { ...existingPlan } : { id: 0, client_id: '', title: '', notes: '' },
        points: dedupePoints(Array.isArray(initialPoints) ? initialPoints.map((point) => ({ ...point })) : []),
        users,
        clients,
        plansForDate,
        templates,
        memberIds: Array.isArray(initialMemberIds) ? initialMemberIds.map(String) : [],
        persistedMemberSignature: Array.isArray(initialMemberIds) ? initialMemberIds.map(String).sort((a, b) => Number(a) - Number(b)).join(',') : '',
        formAssignments: dedupeAssignments(initialFormAssignments),
        taskFormDraft: { template_id: '', required: true },
        pointFormDraft: { template_id: '', required: true },
        selectedPointId: 0,
        mapApi: null,
        mapFitTimer: null,
        mapInitTimer: null,
        mapDisposed: false,
        planSavePromise: null,
        pointSavePromise: null,
        pointMetaSavePromise: null,
        memberSavePromise: null,
        deletingPointId: 0,
        draft: {
            title: '',
            address: '',
            lat: '',
            lng: '',
            priority: 'medium',
            client_id: '',
            assignee_user_id: '',
            marker_icon: 'map-pin',
            marker_color: '#2563eb'
        },
        showAdvanced: false,
        routeProvider: 'google',
        routeStart: null,
        mapFullscreen: false,
        contextLatLng: null,
        dragIndex: -1,
        taskStatusLabel(status) {
            return ({ draft: 'Sin asignar', assigned: 'Asignada', in_progress: 'En ejecución', under_review: 'Pendiente de revisión', closed: 'Cerrada', cancelled: 'Cancelada' })[String(status || '')] || 'Sin asignar';
        },
        pointStatusLabel(status) {
            return ({ pending: 'Pendiente', assigned: 'Asignado', in_progress: 'En ruta', completed: 'Completado', blocked: 'Bloqueado' })[String(status || '')] || 'Pendiente';
        },
        pointStatusIcon(status) {
            return ({ pending: '○', assigned: '◔', in_progress: '➜', completed: '✓', blocked: '⛔' })[String(status || '')] || '○';
        },
        pointStatusAccent(status) {
            return ({
                pending: 'neutral',
                assigned: 'info',
                in_progress: 'warning',
                completed: 'success',
                blocked: 'danger'
            })[String(status || '')] || 'neutral';
        },
        assignedMembers() {
            const assignedIds = new Set(this.memberIds.map((id) => String(id)));
            return this.users.filter((member) => assignedIds.has(String(member.id)));
        },
        memberSignature() {
            return [...new Set(this.memberIds.map((memberId) => String(memberId)).filter(Boolean))]
                .sort((a, b) => Number(a) - Number(b))
                .join(',');
        },
        availableAssignees() {
            return this.assignedMembers();
        },
        normalizeDraftAssignee() {
            const currentAssigneeId = String(this.draft.assignee_user_id || '').trim();
            if (currentAssigneeId === '') return;
            const allowed = this.availableAssignees().some((member) => String(member.id) === currentAssigneeId);
            if (!allowed) {
                this.draft.assignee_user_id = '';
            }
        },
        memberInitials(member) {
            return String(member?.name || '?').trim().split(/\s+/).slice(0, 2).map((part) => part.charAt(0).toUpperCase()).join('');
        },
        pointAssigneeLabel(point) {
            if (String(point?.assignee_name || '').trim() !== '') return point.assignee_name;
            const team = this.assignedMembers().map((member) => member.name).filter(Boolean);
            return team.length > 0 ? team.join(', ') : 'Equipo sin definir';
        },
        pointDisplayTitle(point) {
            const pointId = Number(point?.id || 0);
            const selectedId = Number(this.selectedPointId || 0);
            if (pointId > 0 && pointId === selectedId) {
                const draftTitle = String(this.draft.title || '').trim();
                if (draftTitle !== '') return draftTitle;
            }
            const baseTitle = String(point?.title || '').trim();
            return baseTitle !== '' ? baseTitle : `Visita #${pointId > 0 ? pointId : '?'}`;
        },
        assignmentScopeLabel(assignment) {
            const pointId = Number(assignment?.point_id || 0);
            if (pointId <= 0) return 'Al finalizar toda la tarea';
            const point = this.points.find((item) => Number(item.id) === pointId);
            return point ? `En la parada: ${this.pointDisplayTitle(point)}` : 'En una parada de la ruta';
        },
        taskAssignments() {
            return dedupeAssignments(this.formAssignments).filter((assignment) => Number(assignment.point_id || 0) <= 0);
        },
        uniqueAssignments() {
            return dedupeAssignments(this.formAssignments);
        },
        pointAssignments(pointId) {
            const id = Number(pointId || 0);
            if (id <= 0) return [];
            return dedupeAssignments(this.formAssignments).filter((assignment) => Number(assignment.point_id || 0) === id);
        },
        formsForPoint(pointId) {
            const id = Number(pointId || 0);
            return dedupeAssignments(this.formAssignments).filter((assignment) => {
                const assignmentPointId = Number(assignment.point_id || 0);
                return assignmentPointId <= 0 || assignmentPointId === id;
            });
        },
        effectiveFormsForPoint(pointId) {
            const id = Number(pointId || 0);
            return this.formsForPoint(id).map((assignment) => ({
                ...assignment,
                inherited: Number(assignment.point_id || 0) <= 0
            }));
        },
        ownFormsForPoint(pointId) {
            return this.effectiveFormsForPoint(pointId).filter((assignment) => !assignment.inherited);
        },
        inheritedFormsForPoint(pointId) {
            return this.effectiveFormsForPoint(pointId).filter((assignment) => assignment.inherited);
        },
        formCountersForPoint(pointId) {
            return {
                own: this.ownFormsForPoint(pointId).length,
                inherited: this.inheritedFormsForPoint(pointId).length
            };
        },
        currentPoint() {
            const selectedId = Number(this.selectedPointId || 0);
            if (selectedId <= 0) return null;
            return this.points.find((point) => Number(point.id) === selectedId) || null;
        },
        pointFormDraftLabel() {
            const point = this.currentPoint();
            return point ? `Asignando a esta parada: ${this.pointDisplayTitle(point)}` : 'Selecciona una parada';
        },
        defaultPointTitle() {
            const address = String(this.draft.address || '').trim();
            if (address !== '') {
                const firstSegment = address.split(',')[0].trim();
                if (firstSegment !== '') return firstSegment;
            }
            return 'Visita #' + String(this.visiblePoints().length + 1);
        },
        resetTaskFormDraft() {
            this.taskFormDraft = { template_id: '', required: true };
        },
        resetPointFormDraft() {
            this.pointFormDraft = { template_id: '', required: true };
        },
        visiblePoints() {
            return dedupePoints(this.points);
        },
        publishPlan(mode = 'publish') {
            const prepare = this.saveRouteConfiguration({ quiet: true });
            prepare.then((planId) => {
                if (Number(planId || 0) <= 0) throw new Error('No se pudo guardar el borrador antes de publicar.');
                const fd = new FormData();
                fd.append('plan_id', String(planId));
                fd.append('mode', mode);
                return fetch('router.php?view=work_reports_planner&action=publish_work_route_plan', { method: 'POST', body: fd });
            }).then((response) => response.json()).then((data) => {
                if (data.status !== 'success') throw new Error(data.message || 'No se pudo actualizar la tarea.');
                this.plan.status = data.plan_status;
                toast('success', data.message || 'Tarea actualizada.');
                if (mode === 'publish') {
                    window.setTimeout(() => {
                        window.location.href = 'admin.php?view=work_reports_planner&plan_date=' + encodeURIComponent(this.planDate);
                    }, 250);
                }
            }).catch((error) => toast('error', error.message || 'No se pudo actualizar la tarea.'));
        },
        canonicalizePlanUrl() {
            const planId = Number(this.plan.id || 0);
            if (planId <= 0 || !window.history || typeof window.history.replaceState !== 'function') return;
            const url = new URL(window.location.href);
            url.searchParams.delete('new');
            url.searchParams.set('view', 'work_reports_planner');
            url.searchParams.set('plan_date', this.planDate);
            url.searchParams.set('plan_id', String(planId));
            window.history.replaceState({}, '', url.toString());
        },
        reloadCurrentPlan() {
            const planId = Number(this.plan.id || 0);
            if (planId <= 0 || !window.htmx) return;
            const query = 'plan_date=' + encodeURIComponent(this.planDate) + '&plan_id=' + encodeURIComponent(planId);
            htmx.ajax('GET', 'router.php?view=work_reports_planner&' + query, {
                target: '#main-content',
                pushUrl: 'admin.php?view=work_reports_planner&' + query
            });
        },
        init() {
            if (!(this.$refs.planMap instanceof HTMLElement)) return;
            if (this.$refs.planMap.dataset.wrPlannerInitialized === '1') return;
            this.$refs.planMap.dataset.wrPlannerInitialized = '1';
            this.initMap();
            document.addEventListener('fullscreenchange', () => {
                this.mapFullscreen = !!document.fullscreenElement;
                this.$nextTick(() => this.refreshMap());
            });
        },
        isMapReady() {
            const map = this.mapApi && this.mapApi.map;
            const container = this.$refs.planMap;
            return !this.mapDisposed
                && !!map
                && container instanceof HTMLElement
                && container.isConnected
                && typeof map.getContainer === 'function'
                && map.getContainer() === container
                && !!map._mapPane;
        },
        refreshMap() {
            if (!this.isMapReady()) return;
            try {
                this.mapApi.map.invalidateSize({ pan: false, animate: false });
                this.syncMap();
            } catch (_error) {
                // HTMX puede retirar el contenedor entre el chequeo y el repintado.
            }
        },
        initMap() {
            const run = (tries = 0) => {
                if (this.mapDisposed) return;
                if (!window.CoreGeoMap || !window.L) {
                    if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
                        window.CRMAssetLoader.load('geo').then(() => run(tries + 1)).catch(() => {});
                        return;
                    }
                    if (tries < 30) window.setTimeout(() => run(tries + 1), 120);
                    return;
                }
                if (!(this.$refs.planMap instanceof HTMLElement)) {
                    if (tries < 30) window.setTimeout(() => run(tries + 1), 120);
                    return;
                }
                this.mapApi = window.CoreGeoMap.create(this.$refs.planMap, {
                    center: { lat: 40.4168, lng: -3.7038 },
                    zoom: 6,
                    doubleClickZoom: true,
                    onMapClick: () => {},
                    onMarkerClick: (point) => {
                        this.loadDraftFromPoint(point);
                    },
                    onMapDoubleClick: () => {
                    }
                });
                this.syncMap();
                this.bindMapContextMenu();
                this.mapInitTimer = window.setTimeout(() => {
                    if (!this.isMapReady()) return;
                    this.refreshMap();
                    this.scheduleMapSync();
                }, 40);
            };
            this.$nextTick(() => run());
        },
        scheduleMapSync() {
            if (this.mapFitTimer) {
                window.clearTimeout(this.mapFitTimer);
            }
            this.mapFitTimer = window.setTimeout(() => {
                if (!this.isMapReady()) return;
                try {
                    if (typeof this.mapApi.map.invalidateSize === 'function') {
                        this.mapApi.map.invalidateSize({ pan: false, animate: false });
                    }
                } catch (_err) {}
                try {
                    this.mapApi.fitToPoints(this.points);
                } catch (_err2) {}
            }, 80);
        },
        toggleMapFullscreen() {
            const mapEl = this.$refs.planMap;
            if (!(mapEl instanceof HTMLElement)) return;
            if (document.fullscreenElement) {
                document.exitFullscreen().catch(() => {});
                return;
            }
            mapEl.requestFullscreen().catch(() => {
                toast('error', 'No se pudo activar pantalla completa.');
            });
        },
        bindMapContextMenu() {
            if (!this.mapApi || !this.mapApi.map) return;
            this.mapApi.map.on('contextmenu', (event) => {
                const latLng = {
                    lat: Number(event.latlng.lat),
                    lng: Number(event.latlng.lng)
                };
                this.contextLatLng = latLng;
                this.openMapContextMenu(event.originalEvent, latLng);
            });
            this.mapApi.map.on('popupopen', (event) => {
                const node = event && event.popup ? event.popup.getElement() : null;
                if (!(node instanceof HTMLElement)) return;
                const actionButtons = node.querySelectorAll('[data-point-action]');
                actionButtons.forEach((button) => {
                    button.addEventListener('click', (domEvent) => {
                        domEvent.preventDefault();
                        const action = String(button.getAttribute('data-point-action') || '');
                        const pointId = parseInt(String(button.getAttribute('data-point-id') || '0'), 10) || 0;
                        const point = this.points.find((item) => Number(item.id) === pointId);
                        if (!point) return;
                        if (action === 'context') {
                            this.openPointContextMenu(domEvent, point);
                        }
                    });
                });
            });
        },
        openContextMenuAt(eventLike, items) {
            if (!(window.CorePines && typeof window.CorePines.openContextMenu === 'function')) return;
            const x = Number(eventLike && typeof eventLike.clientX === 'number' ? eventLike.clientX : 0);
            const y = Number(eventLike && typeof eventLike.clientY === 'number' ? eventLike.clientY : 0);
            window.CorePines.openContextMenu({ x, y, items });
        },
        openMapContextMenu(domEvent, latLng) {
            const safeLatLng = latLng || this.contextLatLng;
            if (!safeLatLng) return;
            const map = this.mapApi && this.mapApi.map ? this.mapApi.map : null;
            const items = [
                {
                    label: 'Añadir parada aquí',
                    onClick: () => {
                        this.quickAddPoint(safeLatLng);
                    }
                },
                {
                    label: 'Iniciar ruta desde aqui',
                    onClick: () => {
                        this.routeStart = {
                            lat: Number(safeLatLng.lat),
                            lng: Number(safeLatLng.lng)
                        };
                        toast('success', 'Punto de inicio de ruta configurado.');
                    }
                },
                {
                    label: 'Centrar mapa aqui',
                    onClick: () => {
                        if (!map) return;
                        map.setView([safeLatLng.lat, safeLatLng.lng], Math.max(13, map.getZoom()));
                    }
                }
            ];
            if (this.visiblePoints().length > 1) {
                items.push({ separator: true });
                items.push({
                    label: 'Abrir ruta multipunto',
                    onClick: () => this.openMultiPointRoute(this.routeProvider)
                });
            }
            this.openContextMenuAt(domEvent, items);
        },
        openPointContextMenu(domEvent, point) {
            if (!point) return;
            const items = [
                {
                    label: 'Editar este destino',
                    onClick: () => this.loadDraftFromPoint(point)
                },
                {
                    label: 'Marcar en ruta',
                    onClick: () => this.setStatus(point, 'in_progress')
                },
                {
                    label: 'Marcar completado',
                    onClick: () => this.setStatus(point, 'completed')
                },
                {
                    label: 'Abrir en Google',
                    onClick: () => this.openNavForPoint(point, 'google')
                },
                {
                    label: 'Abrir en Apple',
                    onClick: () => this.openNavForPoint(point, 'apple')
                },
                {
                    label: 'Abrir en OSM',
                    onClick: () => this.openNavForPoint(point, 'osm')
                },
                { separator: true },
                {
                    label: 'Eliminar destino',
                    danger: true,
                    onClick: () => this.removePoint(point)
                }
            ];
            this.openContextMenuAt(domEvent, items);
        },
        loadDraftFromPoint(point) {
            if (!point) return;
            this.selectedPointId = Number(point.id || 0);
            this.draft.title = String(point.title || '');
            this.draft.address = String(point.address || '');
            this.draft.lat = Number(point.lat).toFixed(6);
            this.draft.lng = Number(point.lng).toFixed(6);
            this.draft.priority = String(point.priority || 'medium');
            this.draft.client_id = point.client_id ? String(point.client_id) : '';
            this.draft.assignee_user_id = point.assignee_user_id ? String(point.assignee_user_id) : '';
            this.draft.marker_icon = String(point.marker_icon || 'map-pin');
            this.draft.marker_color = String(point.marker_color || '#2563eb');
            this.normalizeDraftAssignee();
        },
        startNewPoint(latLng = null) {
            this.selectedPointId = 0;
            this.draft = {
                title: '',
                address: '',
                lat: latLng ? Number(latLng.lat).toFixed(6) : '',
                lng: latLng ? Number(latLng.lng).toFixed(6) : '',
                priority: 'medium',
                client_id: '',
                assignee_user_id: '',
                marker_icon: 'map-pin',
                marker_color: '#2563eb'
            };
            this.normalizeDraftAssignee();
            this.resetPointFormDraft();
        },
        quickAddPoint(latLng) {
            if (!latLng || !Number.isFinite(Number(latLng.lat)) || !Number.isFinite(Number(latLng.lng))) return;
            this.startNewPoint(latLng);
            this.draft.title = 'Visita #' + String(this.visiblePoints().length + 1);
            this.reverseGeocodeCoordinates(Number(latLng.lat), Number(latLng.lng), { updateDraft: true, quiet: true })
                .catch(() => null)
                .finally(() => {
                    this.addPoint({ selectAfterSave: true, quiet: true });
                });
        },
        beginInlineEdit(point) {
            if (!point) return;
            point._editing = true;
            point._editTitle = String(point.title || '');
            point._editIcon = String(point.marker_icon || 'map-pin');
            point._editColor = String(point.marker_color || '#2563eb');
            this.$nextTick(() => {
                const input = this.$el.querySelector('[data-inline-title="' + String(point.id) + '"]');
                if (input instanceof HTMLInputElement) input.focus();
            });
        },
        cancelInlineEdit(point) {
            if (!point) return;
            point._editing = false;
        },
        saveInlineEdit(point) {
            if (!point) return;
            const title = String(point._editTitle || '').trim();
            const markerIcon = String(point._editIcon || 'map-pin').trim();
            const markerColor = String(point._editColor || '#2563eb').trim();
            if (title === '') {
                toast('error', 'El titulo no puede estar vacio.');
                return;
            }
            const fd = new FormData();
            fd.append('point_id', String(point.id || 0));
            fd.append('title', title);
            fd.append('marker_icon', markerIcon);
            fd.append('marker_color', markerColor);
            fetch('router.php?view=work_reports_planner&action=update_work_route_point_meta', {
                method: 'POST',
                body: fd
            }).then((r) => r.json())
              .then((data) => {
                  if (data.status !== 'success') throw new Error(data.message || 'No se pudo actualizar el destino.');
                  point.title = title;
                  point.marker_icon = markerIcon;
                  point.marker_color = markerColor;
                  point._editing = false;
                  this.syncMap();
                  toast('success', 'Destino actualizado.');
              }).catch((error) => toast('error', error.message || 'No se pudo actualizar el destino.'));
        },
        removePoint(point) {
            if (!point) return;
            const pointId = Number(point.id || 0);
            if (pointId <= 0) return;
            if (Number(this.deletingPointId || 0) === pointId) return;
            if (!window.confirm(`¿Eliminar la parada "${String(point.title || 'sin nombre')}" de esta tarea?`)) return;
            this.deletingPointId = pointId;
            const fd = new FormData();
            fd.append('point_id', String(pointId));
            fetch('router.php?view=work_reports_planner&action=delete_work_route_point', { method: 'POST', body: fd })
                .then((r) => r.json())
                .then((data) => {
                    if (data.status !== 'success') throw new Error(data.message || 'No se pudo eliminar la parada.');
                    this.points = this.points.filter((item) => Number(item.id) !== pointId);
                    this.formAssignments = this.formAssignments.filter((assignment) => Number(assignment.point_id || 0) !== pointId);
                    if (Number(this.selectedPointId || 0) === pointId) {
                        this.startNewPoint();
                    }
                    this.resetPointFormDraft();
                    this.syncMap();
                    toast('success', 'Parada eliminada de la tarea.');
                })
                .catch((error) => toast('error', error.message || 'No se pudo eliminar la parada.'))
                .finally(() => {
                    if (Number(this.deletingPointId || 0) === pointId) {
                        this.deletingPointId = 0;
                    }
                });
        },
        openNavForPoint(point, provider) {
            if (!window.CoreGeoMap || !point) return;
            const url = window.CoreGeoMap.buildNavLink(provider || 'google', point, this.routeStart);
            if (url && url !== '#') window.open(url, '_blank', 'noopener');
        },
        buildMultiPointUrl(provider) {
            const valid = this.visiblePoints().filter((point) => {
                const lat = Number(point.lat);
                const lng = Number(point.lng);
                return Number.isFinite(lat) && Number.isFinite(lng)
                    && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;
            });
            if (valid.length < 2) return '';
            const p = String(provider || 'google').toLowerCase();
            const first = valid[0];
            const last = valid[valid.length - 1];
            const middle = valid.slice(1, -1);
            if (p === 'google') {
                const origin = this.routeStart ? `${this.routeStart.lat},${this.routeStart.lng}` : `${first.lat},${first.lng}`;
                const destination = `${last.lat},${last.lng}`;
                const waypoints = middle.map((point) => `${point.lat},${point.lng}`).join('|');
                return `https://www.google.com/maps/dir/?api=1&origin=${encodeURIComponent(origin)}&destination=${encodeURIComponent(destination)}&waypoints=${encodeURIComponent(waypoints)}&travelmode=driving`;
            }
            if (p === 'apple') {
                const origin = this.routeStart ? `${this.routeStart.lat},${this.routeStart.lng}` : `${first.lat},${first.lng}`;
                const destination = `${last.lat},${last.lng}`;
                return `https://maps.apple.com/?saddr=${encodeURIComponent(origin)}&daddr=${encodeURIComponent(destination)}&dirflg=d`;
            }
            const points = valid.map((point) => `${point.lat},${point.lng}`).join(';');
            return `https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=${encodeURIComponent(points)}`;
        },
        openMultiPointRoute(provider) {
            const url = this.buildMultiPointUrl(provider || this.routeProvider);
            if (!url) {
                toast('error', 'Se necesitan al menos 2 destinos para ruta multipunto.');
                return;
            }
            window.open(url, '_blank', 'noopener');
        },
        onDragStart(index) {
            this.dragIndex = Number(index);
        },
        onDragOver(event) {
            event.preventDefault();
        },
        onDrop(index) {
            const from = Number(this.dragIndex);
            const to = Number(index);
            this.dragIndex = -1;
            if (!Number.isInteger(from) || !Number.isInteger(to) || from < 0 || to < 0 || from === to) return;
            const orderedPoints = this.visiblePoints().map((point) => ({ ...point }));
            const moved = orderedPoints.splice(from, 1)[0];
            if (!moved) return;
            orderedPoints.splice(to, 0, moved);
            this.points = orderedPoints.map((point, idx) => ({ ...point, sort_order: idx + 1 }));
            this.syncMap();
            this.persistOrder();
        },
        persistOrder() {
            const ids = this.visiblePoints().map((point) => Number(point.id || 0)).filter((id) => id > 0);
            const planId = Number(this.plan.id || 0);
            if (ids.length === 0 || planId <= 0) return;
            const fd = new FormData();
            fd.append('plan_id', String(planId));
            fd.append('ordered_ids', ids.join(','));
            fetch('router.php?view=work_reports_planner&action=reorder_work_route_points', {
                method: 'POST',
                body: fd
            }).then((r) => r.json())
              .then((data) => {
                  if (data.status !== 'success') throw new Error(data.message || 'No se pudo guardar orden.');
                  toast('success', 'Orden de ruta actualizado.');
              })
              .catch((error) => toast('error', error.message || 'No se pudo actualizar orden.'));
        },
        syncMap() {
            if (!this.mapApi) return;
            this.mapApi.setPoints(this.visiblePoints().map((point) => ({
                id: point.id,
                title: point.title,
                address: point.address,
                lat: point.lat,
                lng: point.lng,
                status: point.status,
                priority: point.priority,
                order: Number((point.sort_order || 0)),
                draggable: true,
                marker_icon: point.marker_icon || 'map-pin',
                marker_color: point.marker_color || '#2563eb'
                })));
            this.scheduleMapSync();
            if (!this.mapApi.map) return;
            this.visiblePoints().forEach((point) => {
                const marker = this.mapApi.markerById && this.mapApi.markerById(String(point.id));
                if (!marker || typeof marker.bindPopup !== 'function') return;
                const title = String(point.title || 'Destino');
                const address = String(point.address || '');
                marker.bindPopup(
                    `<div style="min-width:220px">
                        <div style="font-weight:700; margin-bottom:4px;">${title}</div>
                        <div style="font-size:12px; opacity:.75; margin-bottom:8px;">${address}</div>
                        <button type="button" data-point-action="context" data-point-id="${String(point.id)}" class="wr-btn wr-btn-ghost wr-btn-sm">Acciones</button>
                    </div>`
                );
                marker.off('dragend');
                marker.on('dragend', (event) => {
                    const latlng = event && event.target && typeof event.target.getLatLng === 'function'
                        ? event.target.getLatLng()
                        : null;
                    if (!latlng) return;
                    this.persistPointPosition(point, Number(latlng.lat), Number(latlng.lng));
                });
            });
        },
        persistPointPosition(point, lat, lng) {
            if (!point) return;
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
            const fd = new FormData();
            fd.append('point_id', String(point.id || 0));
            fd.append('lat', String(lat));
            fd.append('lng', String(lng));
            fetch('router.php?view=work_reports_planner&action=update_work_route_point_position', {
                method: 'POST',
                body: fd
            }).then((r) => r.json())
              .then((data) => {
                  if (data.status !== 'success') throw new Error(data.message || 'No se pudo guardar la posicion.');
                  point.lat = lat;
                  point.lng = lng;
                  if (Number(this.selectedPointId || 0) === Number(point.id || 0)) {
                      this.draft.lat = Number(lat).toFixed(6);
                      this.draft.lng = Number(lng).toFixed(6);
                  }
                  this.reverseGeocodeCoordinates(lat, lng, {
                      point,
                      updateDraft: Number(this.selectedPointId || 0) === Number(point.id || 0),
                      persistPoint: true,
                      quiet: true
                  }).catch(() => null);
                  toast('success', 'Posicion del destino actualizada.');
              })
              .catch((error) => toast('error', error.message || 'No se pudo actualizar la posicion.'));
        },
        pointMetaPayload(point, overrides = {}) {
            if (!point) return null;
            return {
                point_id: Number(point.id || 0),
                title: String(overrides.title ?? point.title ?? '').trim(),
                address: String(overrides.address ?? point.address ?? '').trim(),
                lat: Number(overrides.lat ?? point.lat),
                lng: Number(overrides.lng ?? point.lng),
                priority: String(overrides.priority ?? point.priority ?? 'medium'),
                client_id: String(overrides.client_id ?? point.client_id ?? ''),
                assignee_user_id: String(overrides.assignee_user_id ?? point.assignee_user_id ?? ''),
                marker_icon: String(overrides.marker_icon ?? point.marker_icon ?? 'map-pin'),
                marker_color: String(overrides.marker_color ?? point.marker_color ?? '#2563eb')
            };
        },
        persistPointMetaSnapshot(point, overrides = {}, options = {}) {
            const payload = this.pointMetaPayload(point, overrides);
            if (!payload || payload.point_id <= 0 || payload.title === '' || !Number.isFinite(payload.lat) || !Number.isFinite(payload.lng)) {
                return Promise.reject(new Error('No se pudo preparar la parada.'));
            }
            const fd = new FormData();
            fd.append('point_id', String(payload.point_id));
            fd.append('title', payload.title);
            fd.append('address', payload.address);
            fd.append('lat', String(payload.lat));
            fd.append('lng', String(payload.lng));
            fd.append('priority', payload.priority);
            fd.append('client_id', payload.client_id);
            fd.append('assignee_user_id', payload.assignee_user_id);
            fd.append('marker_icon', payload.marker_icon);
            fd.append('marker_color', payload.marker_color);
            return fetch('router.php?view=work_reports_planner&action=update_work_route_point_meta', { method: 'POST', body: fd })
                .then((response) => response.json())
                .then((data) => {
                    if (data.status !== 'success' || !data.point) throw new Error(data.message || 'No se pudo actualizar la parada.');
                    const index = this.points.findIndex((item) => Number(item.id) === Number(payload.point_id));
                    if (index >= 0) this.points.splice(index, 1, data.point);
                    else this.points.push(data.point);
                    this.points = dedupePoints(this.points);
                    if (Number(this.selectedPointId || 0) === Number(payload.point_id)) {
                        this.loadDraftFromPoint(data.point);
                    } else {
                        this.syncMap();
                    }
                    return data.point;
                })
                .catch((error) => {
                    if (!options.quiet) toast('error', error.message || 'No se pudo actualizar la parada.');
                    throw error;
                });
        },
        reverseGeocodeCoordinates(lat, lng, options = {}) {
            if (!Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng))) {
                return Promise.reject(new Error('Coordenadas inválidas para resolver dirección.'));
            }
            const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=18&lat=${encodeURIComponent(String(lat))}&lon=${encodeURIComponent(String(lng))}`;
            return fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            }).then((response) => response.json())
              .then((data) => {
                  const resolvedAddress = String(data?.display_name || '').trim();
                  if (resolvedAddress === '') throw new Error('No se pudo resolver una dirección aproximada.');
                  if (options.updateDraft) {
                      this.draft.address = resolvedAddress;
                  }
                  if (options.point) {
                      options.point.address = resolvedAddress;
                  }
                  if (options.persistPoint && options.point && Number(options.point.id || 0) > 0) {
                      return this.persistPointMetaSnapshot(options.point, { lat, lng, address: resolvedAddress }, { quiet: true })
                          .then(() => resolvedAddress);
                  }
                  if (options.point) {
                      this.syncMap();
                  }
                  return resolvedAddress;
              })
              .catch((error) => {
                  if (!options.quiet) toast('error', error.message || 'No se pudo resolver la dirección.');
                  throw error;
              });
        },
        savePlanMeta(options = {}) {
            return this.persistPlan().then((planId) => {
                this.plan.id = planId;
                if (!options.quiet) toast('success', 'Plan guardado.');
                return planId;
            }).catch((error) => {
                if (!options.quiet) toast('error', error.message || 'No se pudo guardar plan.');
                throw error;
            });
        },
        persistPlan() {
            if (this.planSavePromise) return this.planSavePromise;
            const fd = new FormData();
            fd.append('plan_id', String(this.plan.id || 0));
            fd.append('plan_date', this.planDate);
            fd.append('client_id', String(this.plan.client_id || ''));
            fd.append('title', this.plan.title || 'Nueva tarea');
            fd.append('notes', this.plan.notes || '');
            this.planSavePromise = fetch('router.php?view=work_reports_planner&action=save_work_route_plan', {
                method: 'POST',
                body: fd
            }).then((r) => r.json()).then((data) => {
                if (data.status !== 'success') throw new Error(data.message || 'Error al guardar plan');
                this.plan.id = Number(data.plan_id || 0);
                this.canonicalizePlanUrl();
                return this.plan.id;
            }).finally(() => {
                this.planSavePromise = null;
            });
            return this.planSavePromise;
        },
        ensurePlanId() {
            if ((parseInt(this.plan.id, 10) || 0) > 0) return Promise.resolve(this.plan.id);
            return this.persistPlan();
        },
        saveRouteConfiguration(options = {}) {
            return this.savePlanMeta({ quiet: true })
                .then((planId) => this.saveMembers({ quiet: true }).then(() => planId))
                .then((planId) => {
                    if (!options.quiet) toast('success', 'Borrador guardado.');
                    return planId;
                }).catch((error) => {
                    if (!options.quiet) toast('error', error.message || 'No se pudo guardar el borrador.');
                    return false;
                });
        },
        saveMembers(options = {}) {
            if (this.memberSavePromise) return this.memberSavePromise;
            this.memberIds = [...new Set(this.memberIds.map((memberId) => String(memberId)))].sort((a, b) => Number(a) - Number(b));
            const signature = this.memberSignature();
            if (Number(this.plan.id || 0) > 0 && signature === this.persistedMemberSignature) {
                return Promise.resolve(true);
            }
            this.memberSavePromise = this.ensurePlanId().then((planId) => {
                const fd = new FormData();
                fd.append('plan_id', String(planId));
                this.memberIds.forEach((memberId) => fd.append('member_ids[]', String(memberId)));
                return fetch('router.php?view=work_reports_planner&action=save_work_route_members', { method: 'POST', body: fd });
            }).then((r) => r.json()).then((data) => {
                if (data.status !== 'success') throw new Error(data.message || 'No se pudo asignar el equipo.');
                this.persistedMemberSignature = signature;
                this.normalizeDraftAssignee();
                this.points = this.points.map((point) => ({ ...point }));
                if (!options.quiet) toast('success', 'Equipo asignado a la tarea.');
            }).catch((error) => {
                if (!options.quiet) toast('error', error.message || 'No se pudo guardar el equipo.');
                throw error;
            }).finally(() => {
                this.memberSavePromise = null;
            });
            return this.memberSavePromise;
        },
        addFormAssignment(pointId = 0, draft = null) {
            const payload = draft && typeof draft === 'object' ? draft : { template_id: '', required: true };
            const templateId = parseInt(payload.template_id, 10) || 0;
            if (templateId <= 0) {
                toast('error', 'Selecciona un formulario.');
                return Promise.resolve(false);
            }
            const normalizedPointId = parseInt(pointId, 10) || 0;
            return this.ensurePlanId().then((planId) => {
                if (normalizedPointId > 0 && !this.points.some((point) => Number(point.id) === normalizedPointId)) {
                    throw new Error('La parada seleccionada ya no existe. Selecciónala de nuevo antes de asignar el formulario.');
                }
                const fd = new FormData();
                fd.append('plan_id', String(planId));
                fd.append('template_id', String(templateId));
                fd.append('point_id', String(normalizedPointId || ''));
                if (payload.required) fd.append('required', '1');
                return fetch('router.php?view=work_reports_planner&action=save_work_route_form_assignment', { method: 'POST', body: fd });
            }).then((r) => r.json()).then((data) => {
                if (data.status !== 'success') throw new Error(data.message || 'No se pudo asignar el formulario.');
                const template = this.templates.find((item) => Number(item.id) === templateId);
                const assignment = data.assignment && typeof data.assignment === 'object' ? data.assignment : null;
                const assignmentId = Number(assignment?.id || data.assignment_id || 0);
                const alreadyListed = this.formAssignments.some((item) => Number(item.id) === assignmentId);
                if (!alreadyListed) {
                    this.formAssignments.push(assignment || {
                        id: assignmentId,
                        point_id: normalizedPointId > 0 ? normalizedPointId : null,
                        template_id: templateId,
                        scope: normalizedPointId > 0 ? 'point' : 'task',
                        required: payload.required ? 1 : 0,
                        template_name_snapshot: template?.name || 'Formulario'
                    });
                    this.formAssignments = dedupeAssignments(this.formAssignments);
                }
                if (normalizedPointId > 0) {
                    this.resetPointFormDraft();
                } else {
                    this.resetTaskFormDraft();
                }
                toast('success', data.existing
                    ? (normalizedPointId > 0 ? 'Ese formulario ya estaba asignado a esta parada.' : 'Ese formulario ya estaba asignado a la tarea.')
                    : (normalizedPointId > 0 ? 'Formulario asignado a esta parada.' : 'Formulario general asignado a la tarea.'));
            }).catch((error) => toast('error', error.message || 'No se pudo guardar el formulario.'));
        },
        addTaskFormAssignment() {
            return this.addFormAssignment(0, this.taskFormDraft);
        },
        addPointFormAssignment() {
            const pointId = Number(this.selectedPointId || 0);
            if (pointId <= 0) {
                toast('error', 'Selecciona primero una parada.');
                return;
            }
            return this.addFormAssignment(pointId, this.pointFormDraft);
        },
        openPlanPdfPreview() {
            return this.saveRouteConfiguration({ quiet: true })
                .then((planId) => {
                    planId = parseInt(planId, 10) || 0;
                    if (planId <= 0) throw new Error('Tarea no válida para PDF.');
                    window.open('router.php?view=work_reports_planner&action=preview_route_plan_pdf&plan_id=' + encodeURIComponent(String(planId)), '_blank', 'noopener');
                })
                .catch((error) => {
                    toast('error', error?.message || 'No se pudo preparar la vista previa del PDF.');
                });
        },
        exportPlanPdf() {
            return this.saveRouteConfiguration({ quiet: true })
                .then((planId) => {
                    planId = parseInt(planId, 10) || 0;
                    if (planId <= 0) throw new Error('Tarea no válida para PDF.');
                    window.open('router.php?view=work_reports_planner&action=export_route_plan_pdf&plan_id=' + encodeURIComponent(String(planId)), '_blank', 'noopener');
                })
                .catch((error) => {
                    toast('error', error?.message || 'No se pudo exportar el PDF.');
                });
        },
        removeFormAssignment(assignment) {
            const assignmentId = Number(assignment?.id || 0);
            if (assignmentId <= 0) return;
            const name = String(assignment?.template_name_snapshot || 'este formulario');
            if (!window.confirm(`¿Quitar ${name} de esta tarea?`)) return;
            const fd = new FormData();
            fd.append('assignment_id', String(assignmentId));
            fetch('router.php?view=work_reports_planner&action=delete_work_route_form_assignment', { method: 'POST', body: fd })
                .then((response) => response.json())
                .then((data) => {
                    if (data.status !== 'success') throw new Error(data.message || 'No se pudo quitar el formulario.');
                    this.formAssignments = this.formAssignments.filter((item) => Number(item.id) !== assignmentId);
                    toast('success', 'Formulario retirado de la tarea.');
                })
                .catch((error) => toast('error', error.message || 'No se pudo quitar el formulario.'));
        },
        addPoint(options = {}) {
            if (this.pointSavePromise) return this.pointSavePromise;
            const lat = Number(this.draft.lat);
            const lng = Number(this.draft.lng);
            let title = String(this.draft.title || '').trim();
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return toast('error', 'Latitud/longitud invalidas.');
            if (title === '') {
                title = this.defaultPointTitle();
                this.draft.title = title;
            }
            this.pointSavePromise = this.ensurePlanId().then((planId) => this.saveMembers({ quiet: true }).then(() => planId)).then((planId) => {
                const fd = new FormData();
                fd.append('plan_id', String(planId));
                fd.append('title', title);
                fd.append('address', String(this.draft.address || ''));
                fd.append('lat', String(lat));
                fd.append('lng', String(lng));
                fd.append('priority', String(this.draft.priority || 'medium'));
                fd.append('client_id', String(this.draft.client_id || ''));
                fd.append('assignee_user_id', String(this.draft.assignee_user_id || ''));
                fd.append('marker_icon', String(this.draft.marker_icon || 'map-pin'));
                fd.append('marker_color', String(this.draft.marker_color || '#2563eb'));
                return fetch('router.php?view=work_reports_planner&action=save_work_route_point', { method: 'POST', body: fd })
                    .then((r) => r.json())
                    .then((data) => {
                        if (data.status !== 'success') throw new Error(data.message || 'No se pudo guardar destino.');
                        this.points = dedupePoints([...this.points, data.point]);
                        this.syncMap();
                        if (options.selectAfterSave) {
                            this.loadDraftFromPoint(data.point);
                            if (!options.quiet) toast('success', data.existing ? 'La parada ya existía y se ha reutilizado.' : 'Parada añadida. Ahora puedes completar sus datos.');
                        } else {
                            this.startNewPoint();
                            if (!options.quiet) toast('success', data.existing ? 'La parada ya existía y se ha reutilizado.' : 'Destino agregado.');
                        }
                        return true;
                    })
                    .catch((error) => {
                        if (!options.quiet) toast('error', error.message || 'Error al agregar destino.');
                        return false;
                    });
            }).catch((error) => {
                if (!options.quiet) toast('error', error.message || 'No se pudo preparar el plan.');
                return false;
            })
              .finally(() => {
                  this.pointSavePromise = null;
              });
            return this.pointSavePromise;
        },
        updatePoint(options = {}) {
            if (this.pointMetaSavePromise) return this.pointMetaSavePromise;
            const pointId = Number(this.selectedPointId || 0);
            const lat = Number(this.draft.lat);
            const lng = Number(this.draft.lng);
            let title = String(this.draft.title || '').trim();
            if (pointId <= 0) return this.addPoint();
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return toast('error', 'Latitud/longitud inválidas.');
            if (title === '') {
                title = this.defaultPointTitle();
                this.draft.title = title;
            }
            const fd = new FormData();
            fd.append('point_id', String(pointId));
            fd.append('title', title);
            fd.append('address', String(this.draft.address || ''));
            fd.append('lat', String(lat));
            fd.append('lng', String(lng));
            fd.append('priority', String(this.draft.priority || 'medium'));
            fd.append('client_id', String(this.draft.client_id || ''));
            fd.append('assignee_user_id', String(this.draft.assignee_user_id || ''));
            fd.append('marker_icon', String(this.draft.marker_icon || 'map-pin'));
            fd.append('marker_color', String(this.draft.marker_color || '#2563eb'));
            this.pointMetaSavePromise = this.saveMembers({ quiet: true }).then(() => fetch('router.php?view=work_reports_planner&action=update_work_route_point_meta', { method: 'POST', body: fd }))
                .then((response) => response.json())
                .then((data) => {
                    if (data.status !== 'success' || !data.point) throw new Error(data.message || 'No se pudo actualizar la parada.');
                    const index = this.points.findIndex((point) => Number(point.id) === pointId);
                    if (index >= 0) this.points.splice(index, 1, data.point);
                    else this.points.push(data.point);
                    this.points = dedupePoints(this.points);
                    this.syncMap();
                    this.loadDraftFromPoint(data.point);
                    if (!options.quiet) toast('success', 'Parada actualizada.');
                    return true;
                })
                .catch((error) => {
                    if (!options.quiet) toast('error', error.message || 'No se pudo actualizar la parada.');
                    return false;
                }).finally(() => {
                    this.pointMetaSavePromise = null;
                });
            return this.pointMetaSavePromise;
        },
        savePointEditor() {
            const hasPointChanges = Number(this.selectedPointId || 0) > 0;
            if (!hasPointChanges) {
                toast('error', 'Selecciona una parada existente para guardar sus cambios.');
                return;
            }
            return this.updatePoint();
        },
        geocodeAddress() {
            const query = String(this.draft.address || '').trim();
            if (query.length < 4) {
                toast('error', 'Escribe una direccion mas completa.');
                return Promise.resolve(false);
            }
            const url = `https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=1&countrycodes=es&q=${encodeURIComponent(query)}`;
            return fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            }).then((r) => r.json())
              .then((items) => {
                  const first = Array.isArray(items) ? items[0] : null;
                  if (!first || !first.lat || !first.lon) {
                      throw new Error('No se encontro la direccion.');
                  }
                  const lat = Number(first.lat);
                  const lng = Number(first.lon);
                  if (!Number.isFinite(lat) || !Number.isFinite(lng)) throw new Error('Coordenadas invalidas.');
                  this.draft.address = String(first.display_name || query);
                  this.draft.lat = lat.toFixed(6);
                  this.draft.lng = lng.toFixed(6);
                  if (this.mapApi && this.mapApi.map) {
                      try {
                          if (typeof this.mapApi.map.stop === 'function') {
                              this.mapApi.map.stop();
                          }
                          if (typeof this.mapApi.map.closePopup === 'function') {
                              this.mapApi.map.closePopup();
                          }
                          if (typeof this.mapApi.map.invalidateSize === 'function') {
                              this.mapApi.map.invalidateSize({ pan: false, animate: false });
                          }
                      } catch (_mapPrepError) {}
                      window.requestAnimationFrame(() => {
                          try {
                              this.mapApi.map.setView([lat, lng], 15, { animate: false, pan: { animate: false } });
                          } catch (_setViewError) {}
                      });
                  }
                  if (String(this.draft.title || '').trim() === '') {
                      this.draft.title = this.defaultPointTitle();
                  }
                  if (Number(this.selectedPointId || 0) > 0) {
                      return Promise.resolve(this.updatePoint({ quiet: true }))
                          .then((updated) => {
                              if (!updated) return false;
                              toast('success', 'Dirección localizada: se actualizó la parada seleccionada.');
                              return true;
                          });
                  } else {
                      return Promise.resolve(this.addPoint({ selectAfterSave: true, quiet: true }))
                          .then((added) => {
                              if (!added) return false;
                              toast('success', 'Dirección localizada: se añadió una nueva parada.');
                              return true;
                          });
                  }
              })
              .catch((error) => {
                  toast('error', error.message || 'No se pudo geocodificar la direccion.');
                  return false;
              });
        },
        setStatus(point, status) {
            const fd = new FormData();
            fd.append('point_id', String(point.id || 0));
            fd.append('status', status);
            fetch('router.php?view=work_reports_planner&action=set_work_route_point_status', { method: 'POST', body: fd })
                .then((r) => r.json())
                .then((data) => {
                    if (data.status !== 'success') throw new Error(data.message || 'No se pudo actualizar estado.');
                    point.status = status;
                    this.syncMap();
                    toast('success', 'Estado actualizado.');
                })
                .catch((error) => toast('error', error.message || 'Error actualizando estado.'));
        },
        openPart(point) {
            const clientId = parseInt(point.client_id || 0, 10) || 0;
            const url = 'router.php?view=work_reports_create&plan_point_id=' + encodeURIComponent(point.id) + (clientId > 0 ? '&client_id=' + encodeURIComponent(clientId) : '');
            if (window.htmx) {
                htmx.ajax('GET', url, { target: '#main-content', pushUrl: 'admin.php?view=work_reports_create&plan_point_id=' + encodeURIComponent(point.id) });
            } else {
                window.location.href = 'admin.php?view=work_reports_create&plan_point_id=' + encodeURIComponent(point.id);
            }
        }
    });

    const mount = () => {
        window.crmAlpineFactory('workRoutePlanner', plannerFactory);
    };

    if (window.Alpine) mount();
    else document.addEventListener('alpine:init', mount, { once: true });
})();
</script>

<div class="max-w-7xl mx-auto p-4 md:p-8 space-y-6 animate-fade-in" x-data="workRoutePlanner()" x-init="init()">
    <?php $workReportsHeroExtraHtml = ''; ?>
    <?php $workReportsHeroActive = 'planner'; $workReportsHeroTitle = 'Tareas en ruta'; $workReportsHeroDescription = 'Organiza al equipo, los destinos y los formularios de cada jornada.'; include __DIR__ . '/partials/module_hero.php'; ?>

    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-secondary/20 bg-surface p-4">
        <div class="text-sm font-semibold text-primary">Tareas de la fecha</div>
        <div class="flex items-center gap-2">
            <input type="text" x-model="planDate" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= s(ui_field_classes('text', 'md', 'auto')) ?> h-10 w-40">
            <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" @click="window.location.href = 'admin.php?view=work_reports_planner&plan_date=' + encodeURIComponent(planDate) + '&plan_month=' + encodeURIComponent(String(planDate || '').slice(0, 7))">Abrir fecha</button>
        </div>
        <select id="work-route-plan-select" name="plan_id" data-core-select data-core-select-options-count="<?= count($plansForDate) + 1 ?>" data-core-select-placeholder="Sin tarea seleccionada" class="<?= s(ui_field_classes('select', 'md', 'auto')) ?> min-w-56" @change="window.location.href = 'admin.php?view=work_reports_planner&plan_date=' + encodeURIComponent(planDate) + '&plan_month=<?= urlencode($selectedMonth) ?>&plan_id=' + encodeURIComponent($event.target.value)" :value="String(plan.id || '')">
            <option value="">Sin tarea seleccionada</option>
            <?php foreach ($plansForDate as $task): ?>
                <option value="<?= (int) ($task['id'] ?? 0) ?>" <?= (int) ($plan['id'] ?? 0) === (int) ($task['id'] ?? 0) ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) ($task['title'] ?? 'Tarea'), ENT_QUOTES, 'UTF-8') ?><?= !empty($task['client_name']) ? ' · ' . htmlspecialchars((string) $task['client_name'], ENT_QUOTES, 'UTF-8') : '' ?> · <?= htmlspecialchars($planStatusLabels[(string) ($task['status'] ?? '')] ?? 'Borrador', ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="wr-btn wr-btn-primary wr-btn-sm" @click="window.location.href = 'admin.php?view=work_reports_planner&plan_date=' + encodeURIComponent(planDate) + '&plan_month=<?= urlencode($selectedMonth) ?>&new=1'">Nueva tarea</button>
    </div>

    <?php if ($plan !== null && $isReadOnly): ?>
    <section class="wr-step-card p-5 space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-secondary/10 pb-4">
            <div>
                <p class="wr-step-kicker">Consulta de tarea</p>
                <h2 class="mt-1 text-2xl font-bold text-primary"><?= htmlspecialchars((string) ($plan['title'] ?? 'Tarea en ruta'), ENT_QUOTES, 'UTF-8') ?></h2>
                <p class="mt-1 text-sm text-secondary"><?= htmlspecialchars((string) ($plan['client_name'] ?? 'Sin cliente principal'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($planStatusLabels[(string) ($plan['status'] ?? '')] ?? 'Asignada', ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <a class="wr-btn wr-btn-neutral wr-btn-sm" href="admin.php?view=work_reports_planner&amp;plan_date=<?= urlencode($selectedDate) ?>&amp;plan_month=<?= urlencode($selectedMonth) ?>">Volver al listado</a>
        </div>
        <?php if (!empty($plan['notes'])): ?>
            <div class="rounded-lg border border-secondary/15 bg-neutral/15 p-4 text-sm text-secondary whitespace-pre-line"><?= htmlspecialchars((string) $plan['notes'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-lg bg-neutral/40 p-3"><strong class="block text-xl text-primary"><?= count($points) ?></strong><span class="text-sm text-secondary">destinos</span></div>
            <div class="rounded-lg bg-neutral/40 p-3"><strong class="block text-xl text-primary"><?= count($assignedMemberNames) ?></strong><span class="text-sm text-secondary">personas</span></div>
            <div class="rounded-lg bg-neutral/40 p-3"><strong class="block text-xl text-primary"><?= count($formAssignments) ?></strong><span class="text-sm text-secondary">formularios</span></div>
        </div>
        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div>
                <h3 class="text-base font-bold text-primary">Paradas de la ruta</h3>
                <div class="mt-3 space-y-3">
                    <?php foreach ($points as $index => $point): ?>
                        <article class="rounded-xl border border-secondary/15 bg-neutral/10 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="font-bold text-primary">#<?= $index + 1 ?> · <?= htmlspecialchars((string) ($point['title'] ?: 'Visita'), ENT_QUOTES, 'UTF-8') ?></p>
                                    <p class="mt-1 text-sm text-secondary"><?= htmlspecialchars((string) ($point['address'] ?: ((string) $point['lat'] . ', ' . (string) $point['lng'])), ENT_QUOTES, 'UTF-8') ?></p>
                                    <p class="mt-2 text-xs text-secondary">Responsable: <?= htmlspecialchars((string) ($point['assignee_name'] ?: 'Equipo asignado'), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                                <span class="wr-status-badge"><?= htmlspecialchars(ucfirst((string) ($point['status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="mt-3 grid gap-2 md:grid-cols-2">
                                <div class="rounded-lg border border-secondary/15 bg-surface p-3 text-sm">
                                    <p class="text-xs font-bold uppercase tracking-widest text-secondary">Formularios propios</p>
                                    <?php foreach (($pointFormAssignments[(int) $point['id']] ?? []) as $assignment): ?>
                                        <p class="mt-1 text-primary">• <?= htmlspecialchars((string) $assignment['template_name_snapshot'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endforeach; ?>
                                    <?php if (empty($pointFormAssignments[(int) $point['id']])): ?><p class="mt-1 text-secondary">Ninguno</p><?php endif; ?>
                                </div>
                                <div class="rounded-lg border border-secondary/15 bg-surface p-3 text-sm">
                                    <p class="text-xs font-bold uppercase tracking-widest text-secondary">Formularios generales</p>
                                    <?php foreach ($taskFormAssignments as $assignment): ?>
                                        <p class="mt-1 text-primary">• <?= htmlspecialchars((string) $assignment['template_name_snapshot'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endforeach; ?>
                                    <?php if ($taskFormAssignments === []): ?><p class="mt-1 text-secondary">Ninguno</p><?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <?php if ($points === []): ?><p class="text-sm text-secondary">Esta tarea no tiene destinos configurados.</p><?php endif; ?>
                </div>
            </div>
            <aside class="rounded-xl border border-secondary/15 bg-neutral/10 p-4">
                <h3 class="font-bold text-primary">Equipo asignado</h3>
                <div class="mt-3 space-y-2 text-sm text-secondary">
                    <?php foreach ($assignedMemberNames as $memberName): ?><p><?= htmlspecialchars($memberName, ENT_QUOTES, 'UTF-8') ?></p><?php endforeach; ?>
                    <?php if ($assignedMemberNames === []): ?><p>Sin personas asignadas.</p><?php endif; ?>
                </div>
            </aside>
        </div>
    </section>
    <?php elseif ($plan !== null || $createNew): ?>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
    <section class="wr-step-card p-5 space-y-4">
        <div class="wr-step-head">
            <div class="wr-step-meta">
                <span class="wr-step-badge">1</span>
                <div>
                    <div class="wr-step-kicker">Paso 1</div>
                    <div class="wr-step-title">Definir la tarea</div>
                    <p class="wr-step-copy">Guarda el contexto operativo antes de pasar al equipo, mapa y formularios.</p>
                </div>
            </div>
            <div class="wr-step-bar">
            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'sm', true)) ?>" x-text="taskStatusLabel(plan.status)"></span>
            </div>
        </div>
        <div class="wr-step-bar">
            <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" x-show="plan.status === 'assigned'" @click="publishPlan('draft')">Volver a borrador</button>
        </div>
        <input type="text" x-model="plan.title" class="<?= s(ui_field_classes('text')) ?>" placeholder="Nombre de la tarea: entrega, reparación, asistencia…">
        <textarea x-model="plan.notes" class="<?= s(ui_field_classes('textarea')) ?> h-20" placeholder="Indicaciones para el equipo, material, acceso o contacto"></textarea>
        <div class="grid grid-cols-3 gap-2 text-center text-sm">
            <div class="rounded-lg bg-neutral/45 px-3 py-2"><strong class="block text-primary" x-text="visiblePoints().length"></strong><span class="text-secondary">destinos</span></div>
            <div class="rounded-lg bg-neutral/45 px-3 py-2"><strong class="block text-primary" x-text="assignedMembers().length"></strong><span class="text-secondary">personas</span></div>
            <div class="rounded-lg bg-neutral/45 px-3 py-2"><strong class="block text-primary" x-text="uniqueAssignments().length"></strong><span class="text-secondary">formularios</span></div>
        </div>
    </section>

        <section class="wr-step-card p-5 space-y-4">
            <div class="wr-step-head">
                <div class="wr-step-meta">
                    <span class="wr-step-badge">2</span>
                    <div>
                        <div class="wr-step-kicker">Paso 2</div>
                        <div class="wr-step-title">Asignar equipo</div>
                        <p class="wr-step-copy">Define quién verá y ejecutará esta tarea desde la app móvil.</p>
                    </div>
                </div>
                <div class="wr-step-bar">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-44 overflow-y-auto pr-1">
                <?php foreach ($users as $teamUser): ?>
                    <label class="flex items-center gap-3 rounded-lg border border-secondary/15 px-3 py-2 cursor-pointer hover:bg-neutral/30">
                        <input type="checkbox" value="<?= (int) ($teamUser['id'] ?? 0) ?>" x-model="memberIds" class="<?= s(ui_field_classes('choice')) ?>">
                        <span class="text-sm text-primary"><?= htmlspecialchars((string) ($teamUser['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        <div class="xl:col-span-2 space-y-5">
            <section class="wr-step-card p-4 space-y-4">
                <div class="wr-step-head">
                    <div class="wr-step-meta">
                        <span class="wr-step-badge">3</span>
                        <div>
                            <div class="wr-step-kicker">Paso 3</div>
                            <div class="wr-step-title">Asignar formularios generales</div>
                            <p class="wr-step-copy">Estos formularios aplican a toda la tarea y se reflejan en todas las paradas.</p>
                        </div>
                    </div>
                </div>
                <div>
                    <h2 class="font-bold text-primary">Formularios generales de la tarea</h2>
                    <p class="text-sm text-secondary mt-1">Úsalos cuando el mismo formulario deba existir en todas las visitas o al cierre global del parte.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <select id="work-route-task-template" name="task_template_id" x-model="taskFormDraft.template_id" data-core-select data-core-select-options-count="<?= count($templates) + 1 ?>" data-core-select-placeholder="Selecciona un formulario general" class="<?= s(ui_field_classes('select')) ?>">
                        <option value="">Selecciona un formulario general</option>
                        <?php foreach ($templates as $template): ?>
                            <option value="<?= (int) ($template['id'] ?? 0) ?>"><?= htmlspecialchars((string) ($template['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="flex items-center gap-2 text-sm text-primary"><input type="checkbox" x-model="taskFormDraft.required" class="<?= s(ui_field_classes('choice')) ?>"> Obligatorio para completar</label>
                </div>
                <div class="rounded-lg border border-secondary/15 bg-neutral/10 px-3 py-3 text-sm text-secondary">
                    Lo que guardes aquí se mostrará a la derecha como <strong>General</strong> en todas las paradas.
                </div>
                <div x-show="taskAssignments().length === 0" class="text-sm text-secondary">Aún no hay formularios generales asignados.</div>

                <section x-show="taskAssignments().length > 0" class="space-y-2">
                    <div class="text-xs font-bold uppercase tracking-widest text-secondary">Formularios generales de la tarea</div>
                    <template x-for="assignment in taskAssignments()" :key="'task-assignment-list-' + assignment.id">
                        <div class="rounded-lg border border-secondary/15 bg-neutral/20 px-3 py-2 text-sm flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <span class="block truncate font-medium text-primary" x-text="assignment.template_name_snapshot"></span>
                                <span class="text-secondary" x-text="assignmentScopeLabel(assignment) + (Number(assignment.required) === 1 ? ' · obligatorio' : ' · opcional')"></span>
                            </div>
                            <button type="button" class="wr-btn wr-btn-danger wr-btn-sm shrink-0" @click="removeFormAssignment(assignment)" aria-label="Quitar formulario">Quitar</button>
                        </div>
                    </template>
                </section>
                <div class="flex justify-end gap-2">
                    <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" @click="resetTaskFormDraft()">Limpiar</button>
                    <button type="button" class="wr-btn wr-btn-primary wr-btn-sm" @click="addTaskFormAssignment()">Añadir formulario general</button>
                </div>
            </section>

            <section class="wr-step-card p-4 space-y-4">
                <div class="wr-step-head">
                    <div class="wr-step-meta">
                        <span class="wr-step-badge">4</span>
                        <div>
                            <div class="wr-step-kicker">Paso 4</div>
                            <div class="wr-step-title">Diseñar las paradas</div>
                            <p class="wr-step-copy" x-text="selectedPointId ? 'Estás ajustando una parada existente.' : 'Crea una parada desde el mapa y guarda su configuración.'"></p>
                        </div>
                    </div>
                <div class="wr-step-bar">
                    <button type="button" class="wr-btn wr-btn-ghost wr-btn-sm" @click="showAdvanced = !showAdvanced" x-text="showAdvanced ? 'Ocultar avanzado' : 'Mostrar avanzado'"></button>
                    <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" @click="toggleMapFullscreen()" x-text="mapFullscreen ? 'Cerrar pantalla completa' : 'Pantalla completa'"></button>
                </div>
            </div>
            <div class="flex gap-2">
                    <input type="text" x-model="draft.address" @keydown.enter.prevent="geocodeAddress()" class="<?= s(ui_field_classes('text', 'md', 'auto')) ?> flex-1" placeholder="Dirección o ubicación">
                <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" @click="geocodeAddress()">Ubicar</button>
            </div>
            <div x-ref="planMap"
                     class="wr-map-canvas w-full rounded-lg border border-secondary/15 overflow-hidden bg-neutral/10"
                     style="height:420px; min-height:420px;"></div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <input type="text" x-model="draft.title" class="<?= s(ui_field_classes('text', 'md', 'auto')) ?>" placeholder="Nombre de la parada o trabajo">
                    <select id="work-route-client-select" name="client_id" x-model="draft.client_id" data-core-select data-core-select-search="true" data-core-select-options-count="<?= count($clients) + 1 ?>" data-core-select-placeholder="Cliente relacionado" class="<?= s(ui_field_classes('select')) ?>">
                        <option value="">Cliente relacionado</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?= (int) $client['id'] ?>"><?= htmlspecialchars((string) $client['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select x-model="draft.assignee_user_id" class="<?= s(ui_field_classes('select')) ?>">
                        <option value="">Responsable de esta parada</option>
                        <template x-for="member in availableAssignees()" :key="'assignee-' + member.id">
                            <option :value="String(member.id)" x-text="member.name"></option>
                        </template>
                    </select>
                    <select id="work-route-priority-select" name="priority" x-model="draft.priority" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select')) ?>">
                        <option value="low">Prioridad baja</option>
                        <option value="medium">Prioridad media</option>
                        <option value="high">Prioridad alta</option>
                        <option value="critical">Prioridad critica</option>
                    </select>
                    <div class="flex items-center gap-2 bg-neutral border border-secondary/20 rounded px-2 py-2">
                        <select x-model="draft.marker_icon" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> flex-1">
                            <template x-for="ico in markerIcons" :key="ico">
                                <option :value="ico" x-text="ico"></option>
                            </template>
                        </select>
                        <input x-model="draft.marker_color" type="color" class="<?= s(ui_field_classes('color', 'sm', 'auto')) ?> w-8 h-8 border-0 bg-transparent">
                    </div>
                    <div x-show="!selectedPointId" class="rounded-md border border-dashed border-secondary/25 px-3 py-2 text-xs text-secondary">Añade una parada con clic derecho en el mapa.</div>
                </div>
                <div x-show="showAdvanced" class="grid grid-cols-2 gap-2">
                    <input type="number" step="0.000001" x-model="draft.lat" class="<?= s(ui_field_classes('text', 'md', 'auto')) ?>" placeholder="Latitud (avanzado)">
                    <input type="number" step="0.000001" x-model="draft.lng" class="<?= s(ui_field_classes('text', 'md', 'auto')) ?>" placeholder="Longitud (avanzado)">
                </div>
                <div class="rounded-lg border border-dashed border-secondary/20 px-3 py-3 text-xs text-secondary" x-text="selectedPointId ? 'Esta parada se guarda por separado de los formularios.' : 'Primero crea o selecciona una parada del mapa para editar su configuración.'"></div>
                <section x-show="currentPoint()" class="space-y-3 rounded-xl border border-secondary/15 bg-neutral/10 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="text-xs font-bold uppercase tracking-widest text-secondary">Formularios propios de la parada</div>
                            <div class="text-sm text-secondary">Estos formularios se completan solo en la visita seleccionada, además de los generales de la tarea.</div>
                        </div>
                        <div class="rounded-lg border border-tertiary/20 bg-tertiary/5 px-3 py-2 text-sm font-medium text-primary" x-text="pointFormDraftLabel()"></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <select id="work-route-point-template" name="point_template_id" x-model="pointFormDraft.template_id" data-core-select data-core-select-options-count="<?= count($templates) + 1 ?>" data-core-select-placeholder="Selecciona un formulario para esta parada" class="<?= s(ui_field_classes('select')) ?>">
                            <option value="">Selecciona un formulario para esta parada</option>
                            <?php foreach ($templates as $template): ?>
                                <option value="<?= (int) ($template['id'] ?? 0) ?>"><?= htmlspecialchars((string) ($template['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="flex items-center gap-2 text-sm text-primary"><input type="checkbox" x-model="pointFormDraft.required" class="<?= s(ui_field_classes('choice')) ?>"> Obligatorio para completar</label>
                    </div>
                    <div x-show="pointAssignments(selectedPointId).length === 0" class="rounded-lg border border-dashed border-secondary/20 px-3 py-3 text-sm text-secondary">
                        Esta parada no tiene formularios propios todavía.
                    </div>
                    <template x-for="assignment in pointAssignments(selectedPointId)" :key="'point-assignment-list-' + assignment.id">
                        <div class="rounded-lg border border-secondary/15 bg-surface px-3 py-2 text-sm flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <span class="block truncate font-medium text-primary" x-text="assignment.template_name_snapshot"></span>
                                <span class="text-secondary" x-text="assignmentScopeLabel(assignment) + (Number(assignment.required) === 1 ? ' · obligatorio' : ' · opcional')"></span>
                            </div>
                            <button type="button" class="wr-btn wr-btn-danger wr-btn-sm shrink-0" @click="removeFormAssignment(assignment)">Quitar</button>
                        </div>
                    </template>
                    <div x-show="taskAssignments().length > 0" class="rounded-lg border border-secondary/15 bg-surface px-3 py-3 text-sm">
                        <div class="font-semibold text-primary">Además heredará estos formularios generales</div>
                        <template x-for="assignment in taskAssignments()" :key="'task-assignment-effective-' + assignment.id">
                            <div class="mt-1 text-secondary" x-text="assignment.template_name_snapshot + (Number(assignment.required) === 1 ? ' · obligatorio' : ' · opcional')"></div>
                        </template>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" @click="resetPointFormDraft()">Limpiar</button>
                        <button type="button" class="wr-btn wr-btn-primary wr-btn-sm" x-bind:disabled="!currentPoint()" x-bind:class="{ 'opacity-50 pointer-events-none': !currentPoint() }" @click="addPointFormAssignment()">Añadir formulario a esta parada</button>
                    </div>
                </section>
                <div class="flex justify-end">
                    <button type="button" class="wr-btn wr-btn-primary wr-btn-sm" x-show="selectedPointId" @click="savePointEditor()">Actualizar parada</button>
                </div>
            </section>
        </div>

        <div class="wr-step-card p-4 space-y-3">
            <div class="wr-step-head">
                <div class="wr-step-meta">
                    <span class="wr-step-badge">5</span>
                    <div>
                        <div class="wr-step-kicker">Paso 5</div>
                        <div class="wr-step-title">Revisar la ruta</div>
                        <p class="wr-step-copy">Ordena, revisa formularios efectivos y lanza la navegación o el parte.</p>
                    </div>
                </div>
                <div class="wr-step-bar">
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="wr-provider-chip" :class="{ 'is-active': routeProvider === 'google' }" @click="routeProvider='google'">Google</button>
                        <button type="button" class="wr-provider-chip" :class="{ 'is-active': routeProvider === 'apple' }" @click="routeProvider='apple'">Apple</button>
                        <button type="button" class="wr-provider-chip" :class="{ 'is-active': routeProvider === 'osm' }" @click="routeProvider='osm'">OpenStreetMap</button>
                    </div>
                    <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" @click="openMultiPointRoute(routeProvider)">Abrir ruta</button>
                </div>
            </div>
            <template x-if="visiblePoints().length === 0">
                <div class="text-xs text-secondary">Todavía no has añadido ninguna parada.</div>
            </template>
            <template x-for="(point, pointIndex) in visiblePoints()" :key="point.id">
                <div
                    class="rounded-lg border border-secondary/15 p-3 bg-neutral/10 space-y-2 cursor-move"
                    draggable="true"
                    @click="loadDraftFromPoint(point)"
                    @dragstart="onDragStart(pointIndex)"
                    @dragover="onDragOver($event)"
                    @drop="onDrop(pointIndex)"
                >
                    <div x-show="!point._editing" class="text-sm font-bold text-primary cursor-text" @dblclick.stop="beginInlineEdit(point)" x-text="pointDisplayTitle(point)"></div>
                    <div x-show="point._editing" class="space-y-2">
                        <input :data-inline-title="String(point.id)" type="text" x-model="point._editTitle" class="<?= s(ui_field_classes('text', 'sm')) ?> w-full"
                               @keydown.enter.prevent="saveInlineEdit(point)" @keydown.escape.prevent="cancelInlineEdit(point)">
                        <div class="flex items-center gap-2">
                            <select x-model="point._editIcon" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> flex-1">
                                <template x-for="ico in markerIcons" :key="ico + '-' + point.id">
                                    <option :value="ico" x-text="ico"></option>
                                </template>
                            </select>
                            <input x-model="point._editColor" type="color" class="<?= s(ui_field_classes('color', 'sm', 'auto')) ?> w-8 h-8 border-0 bg-transparent">
                            <button type="button" class="wr-btn wr-btn-neutral wr-btn-sm" @click.stop="saveInlineEdit(point)">Guardar</button>
                        </div>
                    </div>
                    <div class="text-xs text-secondary" x-text="point.address || (point.lat + ', ' + point.lng)"></div>
                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-secondary">
                        <span x-text="'#' + (pointIndex + 1)"></span>
                        <span data-ds-component="badge"
                              data-ds-accent-role="badge"
                              :data-ds-accent="pointStatusAccent(point.status)"
                              class="<?= s(ui_badge_classes('neutral', 'soft', 'xs', true)) ?> gap-1"
                              :title="pointStatusLabel(point.status)">
                            <span aria-hidden="true" x-text="pointStatusIcon(point.status)"></span>
                            <span x-text="pointStatusLabel(point.status)"></span>
                        </span>
                        <span x-text="pointAssigneeLabel(point)"></span>
                    </div>
                    <div x-show="!point.assignee_name && assignedMembers().length > 0" class="flex -space-x-2" aria-label="Equipo asignado">
                        <template x-for="member in assignedMembers().slice(0, 5)" :key="'point-member-' + point.id + '-' + member.id">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full border-2 border-surface bg-tertiary text-[9px] font-bold text-on_primary" :title="member.name" x-text="memberInitials(member)"></span>
                        </template>
                    </div>
                    <div x-show="effectiveFormsForPoint(point.id).length > 0" class="space-y-2 rounded-md border border-tertiary/20 bg-tertiary/5 px-2.5 py-2 text-xs text-primary">
                        <div class="flex flex-wrap items-center gap-2">
                            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs', true)) ?>" x-text="formCountersForPoint(point.id).own + ' propio' + (formCountersForPoint(point.id).own === 1 ? '' : 's')"></span>
                            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs', true)) ?>" x-text="formCountersForPoint(point.id).inherited + ' general' + (formCountersForPoint(point.id).inherited === 1 ? '' : 'es')"></span>
                        </div>

                        <div x-show="ownFormsForPoint(point.id).length > 0" class="rounded-md border border-tertiary/15 bg-surface/75 px-2 py-2">
                            <div class="mb-1 text-[10px] font-bold uppercase tracking-widest text-tertiary">Formularios propios</div>
                            <template x-for="assignment in ownFormsForPoint(point.id)" :key="'point-form-own-' + point.id + '-' + assignment.id">
                                <div class="mt-1 flex items-center gap-2">
                                    <span x-text="'• ' + assignment.template_name_snapshot"></span>
                                    <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs', true)) ?>">Propio</span>
                                </div>
                            </template>
                        </div>

                        <div x-show="inheritedFormsForPoint(point.id).length > 0" class="rounded-md border border-secondary/15 bg-surface/75 px-2 py-2">
                            <div class="mb-1 text-[10px] font-bold uppercase tracking-widest text-secondary">Formularios generales heredados</div>
                            <template x-for="assignment in inheritedFormsForPoint(point.id)" :key="'point-form-inherited-' + point.id + '-' + assignment.id">
                                <div class="mt-1 flex items-center gap-2">
                                    <span x-text="'• ' + assignment.template_name_snapshot"></span>
                                    <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs', true)) ?>">General</span>
                                </div>
                            </template>
                        </div>
                    </div>
                    <div class="flex justify-end">
                        <button type="button"
                                class="<?= s(ui_button_classes('danger', 'sm', true)) ?> rounded-full"
                                @click.stop="removePoint(point)"
                                :title="'Eliminar ' + pointDisplayTitle(point)"
                                aria-label="Eliminar parada">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 6h18"></path>
                                <path d="M8 6V4h8v2"></path>
                                <path d="M19 6l-1 14H6L5 6"></path>
                                <path d="M10 11v6"></path>
                                <path d="M14 11v6"></path>
                            </svg>
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>
    <div class="flex justify-end border-t border-secondary/10 pt-5">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="wr-btn wr-btn-neutral" @click="saveRouteConfiguration()">Guardar borrador completo</button>
            <button type="button" class="wr-btn wr-btn-ghost" @click="openPlanPdfPreview()">Vista previa PDF</button>
            <button type="button" class="wr-btn wr-btn-neutral" @click="exportPlanPdf()">Exportar PDF</button>
            <button type="button" class="wr-btn wr-btn-primary" x-show="plan.status !== 'assigned'" @click="publishPlan('publish')">Publicar Parte</button>
        </div>
    </div>
    <?php else: ?>
    <section class="wr-step-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-secondary/15 p-5">
            <div>
                <p class="wr-step-kicker">Planificación mensual</p>
                <h2 class="mt-1 text-xl font-bold text-primary"><?= htmlspecialchars($monthLabel, ENT_QUOTES, 'UTF-8') ?></h2>
                <p class="mt-1 text-sm text-secondary">Usa los días como navegación rápida; el detalle se consulta en la tabla.</p>
            </div>
            <div class="flex items-center gap-2">
                <a class="wr-btn wr-btn-ghost wr-btn-sm" href="admin.php?view=work_reports_planner&amp;plan_month=<?= urlencode($monthStart->modify('-1 month')->format('Y-m')) ?>&amp;plan_date=<?= urlencode($monthStart->modify('-1 month')->format('Y-m-01')) ?>" aria-label="Mes anterior">‹</a>
                <a class="wr-btn wr-btn-neutral wr-btn-sm" href="admin.php?view=work_reports_planner&amp;plan_month=<?= date('Y-m') ?>&amp;plan_date=<?= date('Y-m-d') ?>">Hoy</a>
                <a class="wr-btn wr-btn-ghost wr-btn-sm" href="admin.php?view=work_reports_planner&amp;plan_month=<?= urlencode($monthStart->modify('+1 month')->format('Y-m')) ?>&amp;plan_date=<?= urlencode($monthStart->modify('+1 month')->format('Y-m-01')) ?>" aria-label="Mes siguiente">›</a>
            </div>
        </div>
        <div class="px-5 pt-4">
            <div class="wr-month-strip" aria-label="Días de <?= htmlspecialchars($monthLabel, ENT_QUOTES, 'UTF-8') ?>">
                <?php for ($calendarDay = $monthStart; $calendarDay <= $monthEnd; $calendarDay = $calendarDay->modify('+1 day')):
                    $calendarDate = $calendarDay->format('Y-m-d');
                    $dayPlans = $plansByDate[$calendarDate] ?? [];
                    $weekNumber = (int) floor(((int) $calendarDay->format('j') - 1) / 7) + 1;
                    $calendarClasses = 'wr-month-day is-week-' . $weekNumber . ($weekNumber % 2 === 0 ? ' is-week-even' : '') . (((int) $calendarDay->format('j') - 1) % 7 === 0 ? ' is-week-start' : '') . ($calendarDate === $selectedDate ? ' is-selected' : '') . ($calendarDate === date('Y-m-d') ? ' is-today' : '');
                ?>
                    <a class="<?= $calendarClasses ?>" href="admin.php?view=work_reports_planner&amp;plan_month=<?= urlencode($selectedMonth) ?>&amp;plan_date=<?= urlencode($calendarDate) ?>" aria-label="<?= htmlspecialchars(($weekdayShortNames[(int) $calendarDay->format('N')] ?? '') . ' ' . $calendarDay->format('d/m/Y'), ENT_QUOTES, 'UTF-8') ?>">
                        <span class="wr-month-weekday"><?= $weekdayShortNames[(int) $calendarDay->format('N')] ?? '' ?></span>
                        <span class="wr-month-number"><?= $calendarDay->format('j') ?></span>
                        <span class="wr-month-week"><?= ((int) $calendarDay->format('j') - 1) % 7 === 0 ? 'S' . $weekNumber : '' ?></span>
                        <span class="wr-month-count"><?= $dayPlans === [] ? '' : count($dayPlans) ?></span>
                    </a>
                <?php endfor; ?>
            </div>
        </div>
    </section>

    <section data-core-list="work-route-plans" data-core-list-contract="v1" data-core-list-preferences="crm_work_route_plans_columns_v1" class="wr-step-card p-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="wr-step-kicker">Jornada seleccionada</p>
                <h2 class="mt-1 text-xl font-bold text-primary"><?= (new DateTimeImmutable($selectedDate))->format('d/m/Y') ?></h2>
                <p class="mt-1 text-sm text-secondary"><?= count($plansForDate) === 0 ? 'No hay tareas previstas para este día.' : count($plansForDate) . (count($plansForDate) === 1 ? ' tarea planificada.' : ' tareas planificadas.') ?></p>
            </div>
        </div>
        <?php
            $planGridColumns = ['title' => true, 'status' => true, 'route' => true, 'team' => true, 'forms' => true, 'actions' => true];
            ob_start();
            ?>
                <button type="button" data-core-list-toggle="columns" aria-expanded="false" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Columnas</button>
            <?php
            $tableToolbarContentHtml = trim((string) ob_get_clean());
            $tableToolbarLeadingHtml = '<div><p class="label-mono text-[10px] uppercase text-secondary">Tareas de la fecha</p><p class="mt-1 text-sm text-secondary">Consulta una tarea o edita sus borradores.</p></div>';
            $tableToolbarTrailingHtml = '<a class="h-10 rounded-md bg-tertiary px-4 inline-flex items-center text-white label-mono text-[10px] uppercase" href="admin.php?view=work_reports_planner&amp;plan_date=' . urlencode($selectedDate) . '&amp;plan_month=' . urlencode($selectedMonth) . '&amp;new=1">Nueva tarea</a>';
            $tableToolbarId = 'work-route-plans-toolbar';
            $tableToolbarAttributes = ['data-core-list-toolbar' => 'work-route-plans'];
            include __DIR__ . '/../../../views/partials/core_table_toolbar.php';

            ob_start();
            foreach (['title' => 'Tarea', 'status' => 'Estado', 'route' => 'Ruta', 'team' => 'Equipo', 'forms' => 'Formularios', 'actions' => 'Acciones'] as $columnId => $columnLabel):
            ?>
                <label class="inline-flex items-center gap-1 label-mono text-[9px] text-primary"><input type="checkbox" data-core-list-column-toggle="<?= htmlspecialchars($columnId, ENT_QUOTES, 'UTF-8') ?>" class="<?= s(ui_field_classes('choice', 'sm')) ?>" <?= !empty($planGridColumns[$columnId]) ? 'checked' : '' ?>> <?= htmlspecialchars($columnLabel, ENT_QUOTES, 'UTF-8') ?></label>
            <?php endforeach;
            $tableColumnsContentHtml = trim((string) ob_get_clean());
            $tableColumnsId = 'work-route-plans-columns';
            $tableColumnsAttributes = ['data-core-list-panel' => 'columns'];
            include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';

            ob_start();
            foreach ($plansForTable as $task):
                $isDraftTask = (string) ($task['status'] ?? 'draft') === 'draft';
                $actionLabel = $isDraftTask ? 'Editar borrador' : 'Ver detalle';
                $memberProfiles = [];
                foreach (array_filter(array_map('intval', explode(',', (string) ($task['member_ids'] ?? '')))) as $memberId) {
                    if (isset($usersById[$memberId])) {
                        $memberProfiles[] = $usersById[$memberId];
                    }
                }
            ?>
                <tr data-core-list-row="<?= (int) $task['id'] ?>" class="group transition hover:bg-neutral/20">
                    <td data-core-list-column="title" class="min-w-[210px] px-4 py-3"><p class="font-semibold text-primary"><?= htmlspecialchars((string) ($task['title'] ?? 'Tarea'), ENT_QUOTES, 'UTF-8') ?></p></td>
                    <td data-core-list-column="status" class="px-4 py-3"><span class="wr-status-badge"><?= htmlspecialchars($planStatusLabels[(string) ($task['status'] ?? '')] ?? 'Borrador', ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td data-core-list-column="route" class="whitespace-nowrap px-4 py-3 text-sm text-primary"><?= (int) ($task['point_count'] ?? 0) ?> destinos</td>
                    <td data-core-list-column="team" class="min-w-[130px] px-4 py-3">
                        <?php if ($memberProfiles !== []): ?>
                            <div class="flex -space-x-2" aria-label="Equipo asignado">
                                <?php foreach (array_slice($memberProfiles, 0, 5) as $memberProfile):
                                    $memberName = (string) ($memberProfile['name'] ?? 'Usuario');
                                    $avatarChoice = function_exists('user_avatar_choice')
                                        ? user_avatar_choice((string) ($memberProfile['avatar_style'] ?? ''), (string) ($memberProfile['avatar_seed'] ?? ''), (string) ($memberProfile['email'] ?? $memberName))
                                        : ['style' => 'initials', 'seed' => $memberName];
                                    $avatarUrl = function_exists('user_avatar_url')
                                        ? user_avatar_url((string) ($avatarChoice['style'] ?? 'initials'), (string) ($avatarChoice['seed'] ?? $memberName), 40)
                                        : '';
                                ?>
                                    <span class="h-7 w-7 rounded-xs border-2 border-surface bg-neutral overflow-hidden" title="<?= htmlspecialchars($memberName, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($memberName, ENT_QUOTES, 'UTF-8') ?>">
                                        <?php if ($avatarUrl !== ''): ?><img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($memberName, ENT_QUOTES, 'UTF-8') ?>" class="h-full w-full object-cover"><?php else: ?><span class="flex h-full w-full items-center justify-center bg-tertiary text-[9px] font-bold text-on_primary"><?= htmlspecialchars($memberInitials($memberName), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                                <?php if (count($memberProfiles) > 5): ?><span class="flex h-7 w-7 items-center justify-center rounded-xs border-2 border-surface bg-neutral text-[9px] font-bold text-secondary" title="<?= count($memberProfiles) - 5 ?> personas más">+<?= count($memberProfiles) - 5 ?></span><?php endif; ?>
                            </div>
                        <?php else: ?><span class="text-sm text-secondary">Sin asignar</span><?php endif; ?>
                    </td>
                    <td data-core-list-column="forms" class="px-4 py-3 text-sm text-primary"><?= (int) ($task['form_count'] ?? 0) ?></td>
                    <td data-core-list-column="actions" class="whitespace-nowrap px-4 py-3 text-right"><div data-core-list-actions class="flex justify-end opacity-100 transition-opacity md:opacity-0 md:group-hover:opacity-100"><a class="h-9 rounded-md border border-secondary/20 px-3 inline-flex items-center text-xs font-bold uppercase tracking-wide <?= $isDraftTask ? 'bg-tertiary text-white border-tertiary' : 'bg-surface text-primary' ?>" href="admin.php?view=work_reports_planner&amp;plan_date=<?= urlencode($selectedDate) ?>&amp;plan_month=<?= urlencode($selectedMonth) ?>&amp;plan_id=<?= (int) $task['id'] ?>"><?= $actionLabel ?></a></div></td>
                </tr>
            <?php
            endforeach;
            $tableRowsHtml = (string) ob_get_clean();
            $tableId = 'work-route-plans-table';
            $tableColumns = [
                ['id' => 'title', 'label' => 'Tarea', 'class' => 'px-4 py-3 label-mono text-[10px] uppercase text-secondary'],
                ['id' => 'status', 'label' => 'Estado', 'class' => 'px-4 py-3 label-mono text-[10px] uppercase text-secondary'],
                ['id' => 'route', 'label' => 'Ruta', 'class' => 'px-4 py-3 label-mono text-[10px] uppercase text-secondary'],
                ['id' => 'team', 'label' => 'Equipo', 'class' => 'px-4 py-3 label-mono text-[10px] uppercase text-secondary'],
                ['id' => 'forms', 'label' => 'Formularios', 'class' => 'px-4 py-3 label-mono text-[10px] uppercase text-secondary'],
                ['id' => 'actions', 'label' => 'Acciones', 'align' => 'right', 'class' => 'px-4 py-3 label-mono text-[10px] uppercase text-secondary'],
            ];
            $tableAttributes = ['data-core-list-table' => 'work-route-plans'];
            $tableBodyAttributes = ['data-core-list-body' => 'work-route-plans'];
            $tableWrapperClass = 'mt-4 overflow-hidden rounded-xl border border-secondary/10 bg-surface';
            $tableEmptyMessage = 'No hay tareas previstas para esta fecha.';
            include __DIR__ . '/../../../views/partials/core_table.php';

            $tableFooterId = 'work-route-plans-footer';
            $tableFooterAttributes = ['data-core-list-footer-scope' => 'work-route-plans'];
            $tableFooterSummaryAttributes = ['aria-live' => 'polite'];
            ob_start();
            ?>
            <select data-core-select data-core-select-search="false" data-core-select-engine="native" data-core-select-placeholder="Por página" class="<?= s(ui_field_classes('select', 'sm', 'auto', 'mono')) ?> min-w-[110px]" onchange="window.location.href='admin.php?view=work_reports_planner&plan_date=<?= urlencode($selectedDate) ?>&plan_month=<?= urlencode($selectedMonth) ?>&page=1&per_page=' + encodeURIComponent(this.value)">
                <?php foreach ([10, 25, 50] as $pageSize): ?><option value="<?= $pageSize ?>" <?= $plansPerPage === $pageSize ? 'selected' : '' ?>><?= $pageSize ?></option><?php endforeach; ?>
            </select>
            <?php
            $tableFooterPerPageControl = trim((string) ob_get_clean());
            $fromPlan = $plansForDateTotal === 0 ? 0 : (($plansPage - 1) * $plansPerPage) + 1;
            $toPlan = min($plansPage * $plansPerPage, $plansForDateTotal);
            $tableFooterSummary = 'Mostrando ' . $fromPlan . '-' . $toPlan . ' de ' . $plansForDateTotal . ' tareas';
            $previousPage = max(1, $plansPage - 1);
            $nextPage = min($plansPageCount, $plansPage + 1);
            $paginationBase = 'admin.php?view=work_reports_planner&plan_date=' . urlencode($selectedDate) . '&plan_month=' . urlencode($selectedMonth) . '&per_page=' . $plansPerPage . '&page=';
            $tableFooterNav = '<a class="h-9 rounded-md border border-secondary/20 px-3 inline-flex items-center text-xs font-bold uppercase tracking-wide ' . ($plansPage <= 1 ? 'pointer-events-none opacity-40' : '') . '" href="' . $paginationBase . $previousPage . '">Anterior</a>'
                . '<span class="label-mono text-[10px] text-secondary">Página ' . $plansPage . ' de ' . $plansPageCount . '</span>'
                . '<a class="h-9 rounded-md border border-secondary/20 px-3 inline-flex items-center text-xs font-bold uppercase tracking-wide ' . ($plansPage >= $plansPageCount ? 'pointer-events-none opacity-40' : '') . '" href="' . $paginationBase . $nextPage . '">Siguiente</a>';
            include __DIR__ . '/../../../views/partials/core_table_footer.php';
        ?>
    </section>
    <?php endif; ?>
</div>
