<?php
/**
 * Lectura de ficheros tabulares subidos (XLSX, CSV con ; o , y BOM) para los importadores:
 * liquidación mensual de la operadora, hoja "PRODUCCION ORANGE", planificación de órdenes,
 * nóminas de la gestoría… Devuelve filas como listas de celdas (strings).
 *
 *   $filas = tec_tabla_leer($_FILES['file']['tmp_name'], $_FILES['file']['name']);
 *   [$cab, $datos] = tec_tabla_con_cabecera($filas, ['id servicio', 'cantidad']);  // localiza la fila de cabecera
 *   $idx = tec_tabla_indices($cab, ['codigo' => ['id servicio', 'codigo'], 'cant' => ['cantidad']]);
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

/** @return list<list<string>> */
function tec_tabla_leer(string $ruta, string $nombreOriginal = ''): array
{
    $ext = strtolower(pathinfo($nombreOriginal !== '' ? $nombreOriginal : $ruta, PATHINFO_EXTENSION));
    $cabecera = (string) @file_get_contents($ruta, false, null, 0, 4);
    if ($ext === 'xlsx' || str_starts_with($cabecera, "PK\x03\x04")) {
        return tec_xlsx_leer($ruta);
    }
    if ($ext === 'xls') {
        throw new RuntimeException('El formato .xls antiguo no se admite: guárdalo como .xlsx o .csv desde Excel.');
    }
    return tec_csv_leer((string) file_get_contents($ruta));
}

/** @return list<list<string>> */
function tec_csv_leer(string $contenido): array
{
    $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
    if (!mb_check_encoding($contenido, 'UTF-8')) {
        $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
    }
    // Separador: se decide con la línea más "ancha" de las 10 primeras (el Excel de la operadora
    // puede traer un título de una sola celda antes de la cabecera).
    $primera = '';
    foreach (array_slice(preg_split('/\r\n|\n|\r/', $contenido) ?: [], 0, 10) as $l) {
        if (max(substr_count($l, ';'), substr_count($l, ','), substr_count($l, "\t")) > max(substr_count($primera, ';'), substr_count($primera, ','), substr_count($primera, "\t"))) {
            $primera = $l;
        }
    }
    $sep = substr_count($primera, ';') >= substr_count($primera, ',') ? ';' : ',';
    if (substr_count($primera, "\t") > substr_count($primera, $sep)) {
        $sep = "\t";
    }
    $filas = [];
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $contenido);
    rewind($fh);
    while (($r = fgetcsv($fh, 0, $sep, '"', '\\')) !== false) {
        if ($r === [null]) {
            continue;
        }
        $filas[] = array_map(static fn($c) => trim((string) $c), $r);
    }
    fclose($fh);
    return $filas;
}

/** Lee la PRIMERA hoja de un .xlsx (strings compartidos, inlineStr, números y fechas serie). */
function tec_xlsx_leer(string $ruta): array
{
    $archivos = tec_zip_extraer($ruta, ['xl/sharedStrings.xml', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml']);
    $shared = [];
    if (isset($archivos['xl/sharedStrings.xml'])) {
        $sx = @simplexml_load_string($archivos['xl/sharedStrings.xml']);
        if ($sx) {
            foreach ($sx->si as $si) {
                if (isset($si->t)) {
                    $shared[] = (string) $si->t;
                } else {
                    $t = '';
                    foreach ($si->r as $r) {
                        $t .= (string) $r->t;
                    }
                    $shared[] = $t;
                }
            }
        }
    }
    // Hoja 1 según workbook + rels (por defecto sheet1.xml)
    $hoja = 'xl/worksheets/sheet1.xml';
    if (isset($archivos['xl/workbook.xml'], $archivos['xl/_rels/workbook.xml.rels'])) {
        $wb = @simplexml_load_string($archivos['xl/workbook.xml']);
        $rels = @simplexml_load_string($archivos['xl/_rels/workbook.xml.rels']);
        if ($wb && $rels && isset($wb->sheets->sheet[0])) {
            $rid = (string) $wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($rels->Relationship as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = ltrim((string) $rel['Target'], '/');
                    $hoja = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
        }
    }
    // Estilos con formato de fecha (numFmtId 14-22, 45-47 o personalizados con d/m/y)
    $fechaStyles = [];
    if (isset($archivos['xl/styles.xml'])) {
        $st = @simplexml_load_string($archivos['xl/styles.xml']);
        if ($st) {
            $custom = [];
            if (isset($st->numFmts)) {
                foreach ($st->numFmts->numFmt as $nf) {
                    $custom[(int) $nf['numFmtId']] = (string) $nf['formatCode'];
                }
            }
            $i = 0;
            if (isset($st->cellXfs)) {
                foreach ($st->cellXfs->xf as $xf) {
                    $id = (int) $xf['numFmtId'];
                    $fmt = $custom[$id] ?? '';
                    if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($fmt !== '' && preg_match('/[dy]/i', preg_replace('/\[[^\]]*\]|"[^"]*"/', '', $fmt)))) {
                        $fechaStyles[$i] = true;
                    }
                    $i++;
                }
            }
        }
    }
    $xml = tec_zip_extraer($ruta, [$hoja])[$hoja] ?? null;
    if ($xml === null) {
        throw new RuntimeException('El Excel no contiene hojas legibles.');
    }
    $sx = @simplexml_load_string($xml);
    if (!$sx) {
        throw new RuntimeException('No se pudo leer la hoja del Excel.');
    }
    $filas = [];
    foreach ($sx->sheetData->row as $row) {
        $fila = [];
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            $col = tec_xlsx_col_indice(preg_replace('/\d+/', '', $ref) ?: 'A');
            $t = (string) $c['t'];
            $v = isset($c->v) ? (string) $c->v : '';
            if ($t === 's') {
                $v = $shared[(int) $v] ?? '';
            } elseif ($t === 'inlineStr') {
                $v = isset($c->is->t) ? (string) $c->is->t : '';
            } elseif ($t === '' && $v !== '' && is_numeric($v) && isset($fechaStyles[(int) $c['s']])) {
                $base = new DateTimeImmutable('1899-12-30');
                $dias = (float) $v;
                $v = $base->modify('+' . (int) floor($dias) . ' days')->format('Y-m-d');
                $frac = $dias - floor($dias);
                if ($frac > 0) {
                    $seg = (int) round($frac * 86400);
                    $v .= sprintf(' %02d:%02d', intdiv($seg, 3600), intdiv($seg % 3600, 60));
                }
            }
            while (count($fila) < $col) {
                $fila[] = '';
            }
            $fila[$col] = trim($v);
        }
        if (array_filter($fila, static fn($x) => $x !== '') !== []) {
            $filas[] = $fila;
        }
    }
    return $filas;
}

function tec_xlsx_col_indice(string $letras): int
{
    $n = 0;
    foreach (str_split(strtoupper($letras)) as $ch) {
        $n = $n * 26 + (ord($ch) - 64);
    }
    return $n - 1;
}

/** Extrae entradas de un ZIP (ZipArchive si existe; si no, lector propio con gzinflate). */
function tec_zip_extraer(string $ruta, array $nombres): array
{
    $out = [];
    if (class_exists('ZipArchive')) {
        $z = new ZipArchive();
        if ($z->open($ruta) === true) {
            foreach ($nombres as $n) {
                $c = $z->getFromName($n);
                if ($c !== false) {
                    $out[$n] = $c;
                }
            }
            $z->close();
            return $out;
        }
    }
    $bin = (string) file_get_contents($ruta);
    $eocd = strrpos($bin, "PK\x05\x06");
    if ($eocd === false) {
        throw new RuntimeException('El fichero no es un Excel (.xlsx) válido.');
    }
    $cd = unpack('Vsize/Voffset', substr($bin, $eocd + 12, 8));
    $p = $cd['offset'];
    $fin = $p + $cd['size'];
    while ($p < $fin && substr($bin, $p, 4) === "PK\x01\x02") {
        $h = unpack('vmethod/x4/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/x8/Vlocal', substr($bin, $p + 10, 36));
        $nombre = substr($bin, $p + 46, $h['nlen']);
        if (in_array($nombre, $nombres, true)) {
            $lh = unpack('vnlen/velen', substr($bin, $h['local'] + 26, 4));
            $datos = substr($bin, $h['local'] + 30 + $lh['nlen'] + $lh['elen'], $h['csize']);
            $out[$nombre] = $h['method'] === 8 ? (string) @gzinflate($datos) : $datos;
        }
        $p += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
    }
    return $out;
}

/** Normaliza un texto de cabecera: minúsculas, sin acentos, espacios simples. */
function tec_norm(string $t): string
{
    $t = mb_strtolower(trim($t));
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'º' => '', 'ª' => '']);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t) ?? $t;
    return trim($t);
}

/**
 * Busca la fila de cabecera (la primera que contenga todas las claves requeridas, normalizadas)
 * y devuelve [cabecera, filas_de_datos]. Lanza si no la encuentra en las 15 primeras filas.
 */
function tec_tabla_con_cabecera(array $filas, array $requeridas): array
{
    $req = array_map('tec_norm', $requeridas);
    foreach (array_slice($filas, 0, 15, true) as $i => $f) {
        $norm = array_map(static fn($c) => tec_norm((string) $c), $f);
        $ok = true;
        foreach ($req as $r) {
            if (!in_array($r, $norm, true)) {
                $ok = false;
                break;
            }
        }
        if ($ok) {
            return [$f, array_values(array_slice($filas, $i + 1))];
        }
    }
    throw new RuntimeException('No se encontró la fila de cabecera (se esperaban columnas: ' . implode(', ', $requeridas) . ').');
}

/**
 * Índices de columnas por alias: ['clave' => ['alias1','alias2']] → ['clave' => int|null]
 */
function tec_tabla_indices(array $cabecera, array $alias): array
{
    $norm = array_map(static fn($c) => tec_norm((string) $c), $cabecera);
    $out = [];
    foreach ($alias as $k => $lista) {
        $out[$k] = null;
        foreach ((array) $lista as $a) {
            $pos = array_search(tec_norm($a), $norm, true);
            if ($pos !== false) {
                $out[$k] = (int) $pos;
                break;
            }
        }
    }
    return $out;
}

function tec_celda(array $fila, ?int $idx): string
{
    return $idx === null ? '' : trim((string) ($fila[$idx] ?? ''));
}
