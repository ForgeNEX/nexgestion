<?php
declare(strict_types=1);

function cm_estados(): array
{
    return [
        'programado' => 'Programado',
        'en_proceso' => 'En proceso',
        'completado' => 'Completado',
        'cancelado' => 'Cancelado',
    ];
}

function cm_estado_tonos(): array
{
    return [
        'programado' => 'info',
        'en_proceso' => 'warning',
        'completado' => 'success',
        'cancelado' => 'danger',
    ];
}

function cm_ordenes(): array
{
    return [
        'fecha_desc' => ['label' => 'Fecha más reciente', 'sql' => 'fecha DESC, id DESC'],
        'fecha_asc' => ['label' => 'Fecha más antigua', 'sql' => 'fecha ASC, id ASC'],
        'equipo_asc' => ['label' => 'Equipo', 'sql' => 'equipo ASC, fecha DESC'],
        'coste_desc' => ['label' => 'Coste mayor', 'sql' => 'coste_cents DESC, fecha DESC'],
    ];
}

function cm_orden_opciones(): array
{
    $result = [];
    foreach (cm_ordenes() as $key => $definition) {
        $result[$key] = (string) $definition['label'];
    }
    return $result;
}

function cm_navegacion(): array
{
    return [['view' => 'mantenimientos', 'label' => 'Mantenimientos']];
}

function cm_tamanos_pagina(): array
{
    return [10, 25, 50];
}

function cm_tamano_pagina(string $parameter): int
{
    $allowed = cm_tamanos_pagina();
    $requested = (int) ($_GET[$parameter] ?? 0);
    return in_array($requested, $allowed, true) ? $requested : $allowed[0];
}

function cm_coste(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.') . ' EUR';
}

function cm_preparar_filas(array $rows): array
{
    $states = cm_estados();
    $tones = cm_estado_tonos();
    return array_map(static function (array $row) use ($states, $tones): array {
        $state = (string) ($row['estado'] ?? 'programado');
        $row['estado_label'] = $states[$state] ?? $state;
        $row['estado_tono'] = $tones[$state] ?? 'neutral';
        $row['coste_label'] = cm_coste((int) ($row['coste_cents'] ?? 0));
        $row['fecha_label'] = date('d/m/Y', strtotime((string) ($row['fecha'] ?? '')));
        return $row;
    }, $rows);
}

function cm_listar_mantenimientos(PDO $pdo, string $search, string $estado, string $orden, int $pagina, int $porPagina): array
{
    $orders = cm_ordenes();
    $orderSql = (string) ($orders[$orden]['sql'] ?? $orders['fecha_desc']['sql']);
    $where = ['1=1'];
    $params = [];
    if ($search !== '') {
        $where[] = '(equipo LIKE :q OR tecnico LIKE :q OR notas LIKE :q)';
        $params[':q'] = '%' . $search . '%';
    }
    if (array_key_exists($estado, cm_estados())) {
        $where[] = 'estado = :estado';
        $params[':estado'] = $estado;
    }
    $conditions = implode(' AND ', $where);
    $count = $pdo->prepare("SELECT COUNT(*) FROM cm_mantenimientos WHERE {$conditions}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $porPagina = max(1, $porPagina);
    $lastPage = max(1, (int) ceil($total / $porPagina));
    $pagina = min(max(1, $pagina), $lastPage);
    $offset = ($pagina - 1) * $porPagina;
    $query = $pdo->prepare("SELECT id, equipo, fecha, tecnico, coste_cents, estado, notas FROM cm_mantenimientos WHERE {$conditions} ORDER BY {$orderSql} LIMIT {$porPagina} OFFSET {$offset}");
    $query->execute($params);
    return ['rows' => cm_preparar_filas($query->fetchAll(PDO::FETCH_ASSOC) ?: []), 'total' => $total, 'page' => $pagina];
}

function cm_obtener_mantenimiento(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $query = $pdo->prepare('SELECT * FROM cm_mantenimientos WHERE id = :id LIMIT 1');
    $query->execute([':id' => $id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function cm_validar_mantenimiento(array $input): array
{
    $equipo = trim((string) ($input['equipo'] ?? ''));
    $fecha = trim((string) ($input['fecha'] ?? ''));
    $tecnico = trim((string) ($input['tecnico'] ?? ''));
    $costeText = str_replace(',', '.', trim((string) ($input['coste'] ?? '0')));
    $estado = strtolower(trim((string) ($input['estado'] ?? 'programado')));
    $notas = trim((string) ($input['notas'] ?? ''));
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    $dateErrors = DateTimeImmutable::getLastErrors();
    $dateValid = $date !== false && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)) && $date->format('Y-m-d') === $fecha;
    if ($equipo === '' || mb_strlen($equipo) > 160) {
        return ['ok' => false, 'error' => 'El equipo es obligatorio y no puede superar 160 caracteres.', 'data' => []];
    }
    if (!$dateValid) {
        return ['ok' => false, 'error' => 'La fecha debe tener el formato válido AAAA-MM-DD.', 'data' => []];
    }
    if ($tecnico === '' || mb_strlen($tecnico) > 160) {
        return ['ok' => false, 'error' => 'El técnico responsable es obligatorio.', 'data' => []];
    }
    if (!is_numeric($costeText) || (float) $costeText < 0 || (float) $costeText > 99999999) {
        return ['ok' => false, 'error' => 'El coste debe ser un importe positivo válido.', 'data' => []];
    }
    if (!array_key_exists($estado, cm_estados())) {
        return ['ok' => false, 'error' => 'El estado no pertenece al catálogo del módulo.', 'data' => []];
    }
    return ['ok' => true, 'error' => '', 'data' => [
        'equipo' => $equipo,
        'fecha' => $fecha,
        'tecnico' => $tecnico,
        'coste_cents' => (int) round((float) $costeText * 100),
        'estado' => $estado,
        'notas' => $notas !== '' ? $notas : null,
    ]];
}

function cm_crear(PDO $pdo, array $data): void
{
    $query = $pdo->prepare('INSERT INTO cm_mantenimientos (equipo, fecha, tecnico, coste_cents, estado, notas) VALUES (:equipo, :fecha, :tecnico, :coste_cents, :estado, :notas)');
    $query->execute([':equipo'=>$data['equipo'], ':fecha'=>$data['fecha'], ':tecnico'=>$data['tecnico'], ':coste_cents'=>$data['coste_cents'], ':estado'=>$data['estado'], ':notas'=>$data['notas']]);
}

function cm_actualizar(PDO $pdo, int $id, array $data): bool
{
    $query = $pdo->prepare('UPDATE cm_mantenimientos SET equipo=:equipo, fecha=:fecha, tecnico=:tecnico, coste_cents=:coste_cents, estado=:estado, notas=:notas, updated_at=CURRENT_TIMESTAMP WHERE id=:id');
    $query->execute([':equipo'=>$data['equipo'], ':fecha'=>$data['fecha'], ':tecnico'=>$data['tecnico'], ':coste_cents'=>$data['coste_cents'], ':estado'=>$data['estado'], ':notas'=>$data['notas'], ':id'=>$id]);
    return $query->rowCount() >= 0;
}
