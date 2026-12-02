<?php
/**
 * Nóminas · Alta/edición de una nómina mensual (importes en euros con coma o punto → céntimos).
 * POST multipart: id?, trabajador_id, periodo (AAAA-MM), tipo (mensual|extra|finiquito|atrasos), bruto,
 * ss_trabajador, irpf, neto? (si vacío = bruto − SS trabajador − IRPF), ss_empresa, otros_costes,
 * horas_extra, horas_extra_importe, dietas, notas, fichero `pdf` (PDF de la gestoría), quitar_pdf=1.
 * COSTE EMPRESA = bruto (total devengado) + SS empresa + otros costes (hue_nomina_calcular_coste).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_nominas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}

$id = (int) ($_POST['id'] ?? 0);
$tid = (int) ($_POST['trabajador_id'] ?? 0);
$periodo = hue_admin_periodo($_POST['periodo'] ?? '');
$tipo = (string) ($_POST['tipo'] ?? 'mensual');
$errors = [];
$trab = hue_admin_trabajador($pdo, $tid);
if (!$trab) {
    $errors['trabajador_id'] = 'Selecciona un trabajador.';
}
if ($periodo === null) {
    $errors['periodo'] = 'Periodo no válido (AAAA-MM).';
}
if (!isset(hue_admin_tipos_nomina()[$tipo])) {
    $tipo = 'mensual';
}
$c = static fn(string $k): int => tec_cents($_POST[$k] ?? '');
$bruto = $c('bruto');
$ssT = $c('ss_trabajador');
$irpf = $c('irpf');
$netoTxt = trim((string) ($_POST['neto'] ?? ''));
$neto = $netoTxt === '' ? $bruto - $ssT - $irpf : tec_cents($netoTxt);
$ssE = $c('ss_empresa');
$otros = $c('otros_costes');
$hx = round(tec_num($_POST['horas_extra'] ?? ''), 2);
$hxImp = $c('horas_extra_importe');
$dietas = $c('dietas');
if ($bruto <= 0 && $ssE <= 0 && $otros <= 0) {
    $errors['bruto'] = 'Indica al menos el bruto de la nómina.';
}
foreach (['bruto' => $bruto, 'ss_trabajador' => $ssT, 'irpf' => $irpf, 'ss_empresa' => $ssE, 'otros_costes' => $otros, 'dietas' => $dietas] as $k => $v) {
    if ($v < 0) {
        $errors[$k] = 'No puede ser negativo.';
    }
}
$actual = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM hue_nominas WHERE id = :id');
    $st->execute([':id' => $id]);
    $actual = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$actual) {
        return hue_admin_err('Nómina no encontrada.');
    }
}
if (!$errors) {
    $st = $pdo->prepare('SELECT id FROM hue_nominas WHERE trabajador_id = :t AND periodo = :p AND tipo = :ti');
    $st->execute([':t' => $tid, ':p' => $periodo, ':ti' => $tipo]);
    $dup = (int) $st->fetchColumn();
    if ($dup > 0 && $dup !== $id) {
        $errors['periodo'] = 'Ya existe una nómina ' . strtolower(hue_admin_tipos_nomina()[$tipo]['label']) . ' de ' . $trab['nombre'] . ' en ' . hue_admin_mes_label($periodo) . '.';
    }
}
if ($errors) {
    return hue_admin_err('Revisa los campos marcados.', $errors);
}

// PDF de la gestoría (opcional)
$pdfRuta = $actual['pdf_ruta'] ?? null;
$pdfNombre = $actual['pdf_nombre'] ?? null;
$borrarViejo = null;
if (!empty($_FILES['pdf']) && (int) ($_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    try {
        $up = tec_guardar_subida($_FILES['pdf'], 'nominas', ['application/pdf']);
    } catch (Throwable $e) {
        return hue_admin_err($e->getMessage(), ['pdf' => $e->getMessage()]);
    }
    $borrarViejo = $pdfRuta;
    $pdfRuta = $up['ruta'];
    $pdfNombre = $up['nombre'];
} elseif (!empty($_POST['quitar_pdf'])) {
    $borrarViejo = $pdfRuta;
    $pdfRuta = null;
    $pdfNombre = null;
}

$coste = hue_nomina_calcular_coste($bruto, $ssE, $otros);
$now = tec_now();
$p = [':t' => $tid, ':p' => $periodo, ':ti' => $tipo, ':b' => $bruto, ':st' => $ssT, ':ir' => $irpf, ':ne' => $neto, ':se' => $ssE, ':ot' => $otros,
    ':co' => $coste, ':hx' => $hx, ':hi' => $hxImp, ':di' => $dietas, ':pr' => $pdfRuta, ':pn' => $pdfNombre,
    ':no' => trim((string) ($_POST['notas'] ?? '')) ?: null, ':ua' => $now];
try {
    if ($actual) {
        $p[':id'] = $id;
        $pdo->prepare('UPDATE hue_nominas SET trabajador_id = :t, periodo = :p, tipo = :ti, bruto_cents = :b, ss_trabajador_cents = :st, irpf_cents = :ir, neto_cents = :ne,
            ss_empresa_cents = :se, otros_costes_cents = :ot, coste_empresa_cents = :co, horas_extra = :hx, horas_extra_cents = :hi, dietas_cents = :di,
            pdf_ruta = :pr, pdf_nombre = :pn, notas = :no, updated_at = :ua WHERE id = :id')->execute($p);
        $msg = 'Nómina de ' . $trab['nombre'] . ' (' . hue_admin_mes_label($periodo) . ') actualizada.';
    } else {
        $p[':cb'] = tec_user_id() ?: null;
        $p[':ca'] = $now;
        $pdo->prepare("INSERT INTO hue_nominas (trabajador_id, periodo, tipo, bruto_cents, ss_trabajador_cents, irpf_cents, neto_cents, ss_empresa_cents, otros_costes_cents,
            coste_empresa_cents, horas_extra, horas_extra_cents, dietas_cents, pdf_ruta, pdf_nombre, origen, notas, created_by, created_at, updated_at)
            VALUES (:t, :p, :ti, :b, :st, :ir, :ne, :se, :ot, :co, :hx, :hi, :di, :pr, :pn, 'manual', :no, :cb, :ca, :ua)")->execute($p);
        $id = (int) $pdo->lastInsertId();
        $msg = 'Nómina de ' . $trab['nombre'] . ' (' . hue_admin_mes_label($periodo) . ') registrada.';
    }
} catch (Throwable $e) {
    return hue_admin_err('No se pudo guardar la nómina: ' . $e->getMessage());
}
if ($borrarViejo && $borrarViejo !== $pdfRuta) {
    $abs = tec_ruta_subida('nominas', (string) $borrarViejo);
    if ($abs) {
        @unlink($abs);
    }
}
return hue_admin_ok($msg . ' Coste empresa: ' . tec_money($coste) . '.', ['id' => $id, 'coste_empresa_cents' => $coste]);
