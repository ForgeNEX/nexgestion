<?php
/**
 * FLOTA · Seed de demo SOLO para el preview de /workspace.
 * Lo dispara db.php (require tras instalar el esquema). Autocontenido: no usa
 * helpers del módulo (db.php no los carga). Guard de idempotencia por la
 * matrícula '1234 LKD' (NO por COUNT: conviven vehículos de prueba de otros
 * agentes). Todas las fechas se calculan con PHP date() — nada de SQL de fechas.
 * Siembra: 5 clientes core, 14 vehículos, operaciones (2 reservas activas,
 * 2 ventas, 1 reserva cancelada histórica), historial, fotos SVG generadas a
 * disco y 2 documentos PDF mínimos.
 */

/** @var PDO $pdo */
if (!isset($pdo) || !$pdo instanceof PDO) return;

// ── Guard de idempotencia ────────────────────────────────────────────────────
// Comparación normalizada (sin espacios/guiones): vehiculo_save normaliza las
// matrículas al guardar y una edición del vehículo semilla rompería el guard.
$st = $pdo->prepare("SELECT id FROM fl_vehiculos WHERE UPPER(REPLACE(REPLACE(matricula, ' ', ''), '-', '')) = ?");
$st->execute(['1234LKD']);
if ($st->fetchColumn()) return;

try {
    $ahora = date('Y-m-d H:i:s'); // seed autocontenido: sin helpers del módulo

    // ── 5 clientes demo en la tabla core `clients` (solo los que falten) ─────
    $clientCols = [];
    foreach ($pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $clientCols[] = $c['name'];
    }
    $clientesDemo = [
        ['name' => 'Antonio Ruiz Molina',  'email' => 'antonio.ruiz@example.es',  'phone' => '600 214 587', 'nif' => '28456712K'],
        ['name' => 'Carmen Delgado Vega',  'email' => 'carmen.delgado@example.es', 'phone' => '611 903 244', 'nif' => '30125478T'],
        ['name' => 'Javier Torres Pardo',  'email' => 'javier.torres@example.es',  'phone' => '622 480 195', 'nif' => '45890321F'],
        ['name' => 'Lucía Fernández Gil',  'email' => 'lucia.fernandez@example.es', 'phone' => '633 771 462', 'nif' => '52314890M'],
        ['name' => 'Manuel Ortega Sanz',   'email' => 'manuel.ortega@example.es',  'phone' => '644 052 318', 'nif' => '27908145B'],
    ];
    $cliIds = []; // índice 0..4 → id real
    $stCli = $pdo->prepare('SELECT id FROM clients WHERE name = ?');
    foreach ($clientesDemo as $i => $c) {
        $stCli->execute([$c['name']]);
        $cid = $stCli->fetchColumn();
        if (!$cid) {
            $cols = []; $vals = [];
            foreach (['name', 'email', 'phone', 'nif'] as $k) {
                if (in_array($k, $clientCols, true)) { $cols[] = $k; $vals[] = $c[$k]; }
            }
            if (in_array('created_at', $clientCols, true)) { $cols[] = 'created_at'; $vals[] = $ahora; }
            $pdo->prepare('INSERT INTO clients (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                ->execute($vals);
            $cid = $pdo->lastInsertId();
        }
        $cliIds[$i] = (int)$cid;
    }

    // ── Mapas de estados (por clave) y fuentes (por nombre) del install ─────
    $estId = [];
    foreach ($pdo->query('SELECT id, clave FROM fl_estados')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $estId[$r['clave']] = (int)$r['id'];
    }
    $fteId = [];
    foreach ($pdo->query('SELECT id, nombre FROM fl_fuentes')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $fteId[$r['nombre']] = (int)$r['id'];
    }
    $fteParticular = $fteId['Compra a particular'] ?? null;
    $fteCambio     = $fteId['Vehículo a cambio'] ?? null;
    $fteMayorista  = $fteId['Compra a mayorista'] ?? null;
    $fteSubasta    = $fteId['Subasta'] ?? null;

    // ── Directorios de storage ───────────────────────────────────────────────
    // Fuera del paquete del módulo (contrato del core): almacén del core si existe, si no un tmp del sistema.
    $dirFotos = function_exists('app_module_upload_dir') ? app_module_upload_dir('flota', 'fotos') : sys_get_temp_dir() . '/nex_preview/flota/fotos';
    $dirDocs  = function_exists('app_module_upload_dir') ? app_module_upload_dir('flota', 'docs')  : sys_get_temp_dir() . '/nex_preview/flota/docs';
    if (!is_dir($dirFotos)) @mkdir($dirFotos, 0775, true);
    if (!is_dir($dirDocs))  @mkdir($dirDocs, 0775, true);

    // Generador de SVG de coche estilizado (800x450, carrocería de color propio).
    $svgCoche = function (string $marca, string $modelo, string $body, string $fondo, int $variante): string {
        $sombra = 'rgba(15,23,42,0.18)';
        $offset = ($variante - 1) * 14; // pequeña variación por foto
        $texto  = htmlspecialchars($marca . ' ' . $modelo, ENT_QUOTES);
        return '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="450" viewBox="0 0 800 450">'
             . '<rect width="800" height="450" fill="' . $fondo . '"/>'
             . '<rect y="330" width="800" height="120" fill="rgba(15,23,42,0.06)"/>'
             . '<ellipse cx="400" cy="352" rx="300" ry="16" fill="' . $sombra . '"/>'
             // carrocería inferior
             . '<rect x="' . (150 + $offset) . '" y="240" width="500" height="90" rx="34" fill="' . $body . '"/>'
             // cabina
             . '<rect x="' . (250 + $offset) . '" y="165" width="300" height="120" rx="42" fill="' . $body . '"/>'
             // luna (parabrisas + ventanilla)
             . '<rect x="' . (275 + $offset) . '" y="182" width="120" height="62" rx="14" fill="#bfdbfe" opacity="0.9"/>'
             . '<rect x="' . (410 + $offset) . '" y="182" width="115" height="62" rx="14" fill="#bfdbfe" opacity="0.75"/>'
             // faros y maneta
             . '<rect x="' . (152 + $offset) . '" y="258" width="26" height="14" rx="7" fill="#fef9c3"/>'
             . '<rect x="' . (622 + $offset) . '" y="258" width="26" height="14" rx="7" fill="#fecaca"/>'
             . '<rect x="' . (395 + $offset) . '" y="256" width="46" height="8" rx="4" fill="rgba(255,255,255,0.55)"/>'
             // ruedas
             . '<circle cx="' . (265 + $offset) . '" cy="330" r="46" fill="#1e293b"/>'
             . '<circle cx="' . (265 + $offset) . '" cy="330" r="22" fill="#94a3b8"/>'
             . '<circle cx="' . (535 + $offset) . '" cy="330" r="46" fill="#1e293b"/>'
             . '<circle cx="' . (535 + $offset) . '" cy="330" r="22" fill="#94a3b8"/>'
             // texto discreto marca/modelo
             . '<text x="400" y="425" text-anchor="middle" font-family="Arial, sans-serif" font-size="20" fill="rgba(15,23,42,0.45)" font-weight="600">' . $texto . '</text>'
             . '</svg>';
    };

    // PDF-1.4 mínimo válido en texto plano.
    $pdfMinimo = function (string $titulo): string {
        return "%PDF-1.4\n"
             . "1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
             . "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
             . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Resources<</Font<</F1 4 0 R>>>>/Contents 5 0 R>>endobj\n"
             . "4 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\n"
             . "5 0 obj<</Length 60>>stream\nBT /F1 18 Tf 72 770 Td (" . $titulo . ") Tj ET\nendstream\nendobj\n"
             . "trailer<</Root 1 0 R/Size 6>>\n%%EOF\n";
    };

    // ── 14 vehículos demo ────────────────────────────────────────────────────
    // dias = antigüedad de fecha_alta en días (repartida en los últimos 8 meses).
    // op: null | ['tipo','cliente'(índice 0..4),'senal'|'final','fecha' dias atrás]
    $hoy = date('Y-m-d'); // seed autocontenido: sin helpers del módulo
    $fecha = fn(int $diasAtras) => date('Y-m-d', strtotime("-$diasAtras days"));
    // Venta «este mes»: día 3 del mes en curso (siempre dentro del mes actual).
    $ventaEsteMes = date('Y-m-d', strtotime(date('Y-m-01') . ' +2 days'));
    $ventaHace2Meses = date('Y-m-d', strtotime('-2 months'));

    $vehiculos = [
        // — 6 disponibles —
        ['1234 LKD', 'Seat', 'León', '1.5 TSI 130 FR', 2020, 61500, 'gasolina', 'manual', 'Rojo Deseo', 5, 130, 14200, 17900, 'disponible', 'Exposición', 'Fila 1 · Plaza 2', $fteCambio, 75, '#dc2626', '#f1f5f9', 3],
        ['5678 MNC', 'Volkswagen', 'Golf', '2.0 TDI 150 DSG', 2018, 118000, 'diesel', 'automatico', 'Gris Índico', 5, 150, 13100, 16500, 'disponible', 'Exposición', 'Fila 1 · Plaza 4', $fteParticular, 110, '#64748b', '#eef2ff', 3],
        ['9012 KTF', 'Toyota', 'Corolla', '125H Active Tech', 2021, 47200, 'hibrido', 'automatico', 'Blanco Perla', 5, 122, 17400, 21300, 'disponible', 'Exposición', 'Fila 2 · Plaza 1', $fteCambio, 48, '#e2e8f0', '#ecfeff', 3],
        ['3456 LWP', 'Peugeot', '208', 'PureTech 100 Allure', 2022, 29800, 'gasolina', 'manual', 'Amarillo Faro', 5, 100, 12900, 15900, 'disponible', 'Exposición', 'Fila 2 · Plaza 5', $fteMayorista, 32, '#eab308', '#fefce8', 3],
        ['7890 JZS', 'Renault', 'Clio', 'TCe 90 Techno', 2019, 84600, 'gasolina', 'manual', 'Azul Rayo', 5, 90, 8300, 10900, 'disponible', 'Campa exterior', 'Fila 3 · Plaza 8', $fteParticular, 145, '#2563eb', '#f0f9ff', 3],
        ['2345 MHB', 'BMW', 'Serie 3', '320d 190 Sport', 2019, 96400, 'diesel', 'automatico', 'Negro Zafiro', 4, 190, 21800, 26900, 'disponible', 'Exposición', 'Fila 1 · Plaza 1', $fteSubasta, 92, '#0f172a', '#f8fafc', 3],
        // — 2 reservados —
        ['6789 NDR', 'Audi', 'A3 Sportback', '30 TFSI S line', 2021, 52300, 'gasolina', 'automatico', 'Gris Daytona', 5, 110, 19200, 23400, 'reservado', 'Exposición', 'Fila 2 · Plaza 3', $fteCambio, 60, '#475569', '#f1f5f9', 2],
        ['0123 KPL', 'Kia', 'Sportage', '1.6 CRDi 136 Drive', 2020, 88900, 'diesel', 'manual', 'Blanco Casablanca', 5, 136, 15600, 19500, 'reservado', 'Campa exterior', 'Fila 1 · Plaza 12', $fteParticular, 125, '#f1f5f9', '#f0fdf4', 2],
        // — 2 vendidos —
        ['4567 LGT', 'Hyundai', 'Tucson', '1.6 TGDI 150 48V Maxx', 2022, 41700, 'hibrido', 'automatico', 'Verde Amazon', 5, 150, 20700, 24900, 'vendido', 'Campa exterior', 'Fila 2 · Plaza 4', $fteMayorista, 190, '#166534', '#f0fdf4', 1],
        ['8901 JMV', 'Ford', 'Focus', '1.0 EcoBoost 125 Trend+', 2017, 132500, 'gasolina', 'manual', 'Azul Metálico', 5, 125, 7400, 9800, 'vendido', 'Nave 2', 'Fila 4 · Plaza 2', $fteSubasta, 230, '#1d4ed8', '#eff6ff', 1],
        // — 2 en preparación —
        ['2109 MKX', 'Mercedes-Benz', 'Clase A', 'A 180d AMG Line', 2018, 104300, 'diesel', 'automatico', 'Plata Iridio', 5, 116, 16800, 20800, 'preparacion', 'Nave 2', 'Fila 1 · Plaza 3', $fteParticular, 20, '#94a3b8', '#f8fafc', 2],
        ['6543 KYW', 'Seat', 'Ibiza', '1.0 MPI 80 Reference', 2016, 141200, 'gasolina', 'manual', 'Blanco Nevada', 5, 80, 5200, 7400, 'preparacion', 'Nave 2', 'Fila 1 · Plaza 5', $fteCambio, 12, '#e2e8f0', '#fff7ed', 1],
        // — 2 en tránsito —
        ['8765 NBF', 'Volkswagen', 'T-Roc', '1.5 TSI 150 Life DSG', 2023, 24600, 'gasolina', 'automatico', 'Naranja Energetic', 5, 150, 21500, 25900, 'transito', 'Campa exterior', 'Pendiente de asignar', $fteMayorista, 8, '#ea580c', '#fff7ed', 1],
        ['3210 NCJ', 'Toyota', 'Yaris Cross', '120H Active Plus', 2024, 15900, 'hibrido', 'automatico', 'Rojo Tokio', 5, 116, 19800, 23700, 'transito', 'Campa exterior', 'Pendiente de asignar', $fteSubasta, 4, '#b91c1c', '#fef2f2', 1],
    ];

    $insVeh = $pdo->prepare(
        'INSERT INTO fl_vehiculos (matricula, vin, marca, modelo, version, anio, km, combustible, cambio, color,
            puertas, potencia_cv, precio_compra, precio_venta, estado_id, ubicacion_zona, ubicacion_posicion,
            fuente_id, fecha_adquisicion, fecha_alta, fecha_venta, created_at, updated_at, created_by)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $insHist = $pdo->prepare(
        'INSERT INTO fl_historial (vehiculo_id, tipo, campo, valor_anterior, valor_nuevo, usuario, created_at) VALUES (?,?,?,?,?,?,?)'
    );
    $insFoto = $pdo->prepare(
        'INSERT INTO fl_fotos (vehiculo_id, filename, path, es_principal, orden, size, mime, created_at, created_by) VALUES (?,?,?,?,?,?,?,?,?)'
    );
    $insDoc = $pdo->prepare(
        'INSERT INTO fl_documentos (vehiculo_id, tipo, filename, path, size, mime, created_at, created_by) VALUES (?,?,?,?,?,?,?,?)'
    );
    $insOp = $pdo->prepare(
        'INSERT INTO fl_operaciones (vehiculo_id, cliente_id, tipo, estado, importe_senal, precio_final, fecha, notas, motivo_cancelacion, created_at, created_by, cancelada_at, convertida_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $updVehOp = $pdo->prepare('UPDATE fl_vehiculos SET cliente_id = ?, operacion_id = ?, updated_at = ? WHERE id = ?');
    $touchFte = $pdo->prepare('UPDATE fl_fuentes SET veces_usada = veces_usada + 1 WHERE id = ?');

    $nombreEstado = [];
    foreach ($pdo->query('SELECT clave, nombre FROM fl_estados')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $nombreEstado[$r['clave']] = $r['nombre'];
    }
    $nombreCliente = fn(int $idx) => $clientesDemo[$idx]['name'];

    $vehIds = [];
    foreach ($vehiculos as $i => $v) {
        [$matricula, $marca, $modelo, $version, $anio, $km, $comb, $cambio, $color, $puertas, $cv,
         $pCompra, $pVenta, $claveEstado, $zona, $posicion, $fuenteId, $dias, $bodyColor, $fondoColor, $nFotos] = $v;

        $fechaAlta = $fecha($dias);
        $fechaAdq  = $fecha($dias + 3); // se compró unos días antes del alta
        $fechaVenta = null;
        if ($matricula === '4567 LGT') $fechaVenta = $ventaHace2Meses;   // vendido hace 2 meses
        if ($matricula === '8901 JMV') $fechaVenta = $ventaEsteMes;      // vendido este mes

        $vin = strtoupper(substr(md5($matricula), 0, 13));
        $insVeh->execute([
            $matricula, 'VSS' . $vin, $marca, $modelo, $version, $anio, $km, $comb, $cambio, $color,
            $puertas, $cv, $pCompra, $pVenta, $estId[$claveEstado], $zona, $posicion,
            $fuenteId, $fechaAdq, $fechaAlta, $fechaVenta,
            $fechaAlta . ' 09:30:00', $ahora, 'Seed',
        ]);
        $vid = (int)$pdo->lastInsertId();
        $vehIds[$matricula] = $vid;
        if ($fuenteId) $touchFte->execute([$fuenteId]);

        // Historial: alta + trayectoria de estados coherente hasta el actual.
        $insHist->execute([$vid, 'sistema', 'Alta', null, 'Vehículo dado de alta en el inventario', 'Seed', $fechaAlta . ' 09:30:00']);
        $trayectoria = [
            'transito'    => ['transito'],
            'preparacion' => ['transito', 'preparacion'],
            'disponible'  => ['transito', 'preparacion', 'disponible'],
            'reservado'   => ['transito', 'preparacion', 'disponible', 'reservado'],
            'vendido'     => ['transito', 'preparacion', 'disponible', 'vendido'],
        ][$claveEstado];
        $paso = max(1, (int)floor($dias / (count($trayectoria) + 1)));
        for ($t = 1; $t < count($trayectoria); $t++) {
            $insHist->execute([
                $vid, 'estado', 'Estado',
                $nombreEstado[$trayectoria[$t - 1]], $nombreEstado[$trayectoria[$t]],
                'Seed', $fecha($dias - $paso * $t) . ' 10:15:00',
            ]);
        }

        // Fotos SVG: todas las del vehículo (1-3), la primera es_principal.
        $matSlug = str_replace(' ', '', $matricula);
        for ($n = 1; $n <= $nFotos; $n++) {
            $fname = 'seed_' . $matSlug . '_' . $n . '.svg';
            $abs   = $dirFotos . '/' . $fname;
            file_put_contents($abs, $svgCoche($marca, $modelo, $bodyColor, $fondoColor, $n));
            $insFoto->execute([
                $vid, $marca . ' ' . $modelo . ' — foto ' . $n . '.svg', 'storage/fotos/' . $fname,
                $n === 1 ? 1 : 0, $n, (int)filesize($abs), 'image/svg+xml',
                $fechaAlta . ' 11:0' . $n . ':00', 'Seed',
            ]);
        }
    }

    // ── Operaciones + vínculos + historial de cliente ────────────────────────
    // Reserva activa 1: Audi A3 → Antonio Ruiz (señal 800 €)
    $vid = $vehIds['6789 NDR'];
    $fOp = $fecha(9);
    $insOp->execute([$vid, $cliIds[0], 'reserva', 'activa', 800.00, null, $fOp, 'Reserva con señal a cuenta; pendiente de financiación.', null, $fOp . ' 12:20:00', 'Seed', null, null]);
    $opId = (int)$pdo->lastInsertId();
    $updVehOp->execute([$cliIds[0], $opId, $ahora, $vid]);
    $insHist->execute([$vid, 'cliente', 'Cliente', null, $nombreCliente(0) . ' (reserva)', 'Seed', $fOp . ' 12:20:00']);

    // Reserva activa 2: Kia Sportage → Carmen Delgado (señal 1.000 €)
    $vid = $vehIds['0123 KPL'];
    $fOp = $fecha(4);
    $insOp->execute([$vid, $cliIds[1], 'reserva', 'activa', 1000.00, null, $fOp, 'Entrega prevista tras revisión pre-entrega.', null, $fOp . ' 17:05:00', 'Seed', null, null]);
    $opId = (int)$pdo->lastInsertId();
    $updVehOp->execute([$cliIds[1], $opId, $ahora, $vid]);
    $insHist->execute([$vid, 'cliente', 'Cliente', null, $nombreCliente(1) . ' (reserva)', 'Seed', $fOp . ' 17:05:00']);

    // Venta 1 (hace 2 meses): Hyundai Tucson → Javier Torres, precio negociado.
    $vid = $vehIds['4567 LGT'];
    $insOp->execute([$vid, $cliIds[2], 'venta', 'activa', null, 24400.00, $ventaHace2Meses, 'Venta directa; incluye 2.º juego de llantas.', null, $ventaHace2Meses . ' 13:40:00', 'Seed', null, null]);
    $opId = (int)$pdo->lastInsertId();
    $updVehOp->execute([$cliIds[2], $opId, $ahora, $vid]);
    $insHist->execute([$vid, 'cliente', 'Cliente', null, $nombreCliente(2) . ' (venta)', 'Seed', $ventaHace2Meses . ' 13:40:00']);
    $insHist->execute([$vid, 'operacion', 'Venta', null, 'Venta cerrada por 24.400,00 €', 'Seed', $ventaHace2Meses . ' 13:40:00']);

    // Venta 2 (este mes): Ford Focus → Lucía Fernández, precio negociado.
    $vid = $vehIds['8901 JMV'];
    $insOp->execute([$vid, $cliIds[3], 'venta', 'activa', null, 9500.00, $ventaEsteMes, 'Cliente de taller; descuento por fidelidad.', null, $ventaEsteMes . ' 10:55:00', 'Seed', null, null]);
    $opId = (int)$pdo->lastInsertId();
    $updVehOp->execute([$cliIds[3], $opId, $ahora, $vid]);
    $insHist->execute([$vid, 'cliente', 'Cliente', null, $nombreCliente(3) . ' (venta)', 'Seed', $ventaEsteMes . ' 10:55:00']);
    $insHist->execute([$vid, 'operacion', 'Venta', null, 'Venta cerrada por 9.500,00 €', 'Seed', $ventaEsteMes . ' 10:55:00']);

    // Reserva CANCELADA histórica sobre un disponible (BMW Serie 3 → Manuel Ortega):
    // demuestra que fl_operaciones conserva el histórico completo de vínculos.
    $vid = $vehIds['2345 MHB'];
    $fRes = $fecha(40);
    $fCan = $fecha(31);
    $insOp->execute([$vid, $cliIds[4], 'reserva', 'cancelada', 600.00, null, $fRes,
        'Reserva con señal de 600 €.', 'El cliente no consiguió la financiación; señal devuelta.',
        $fRes . ' 18:10:00', 'Seed', $fCan . ' 09:45:00', null]);
    $insHist->execute([$vid, 'cliente', 'Cliente', null, $nombreCliente(4) . ' (reserva)', 'Seed', $fRes . ' 18:10:00']);
    $insHist->execute([$vid, 'estado', 'Estado', $nombreEstado['disponible'], $nombreEstado['reservado'], 'Seed', $fRes . ' 18:10:00']);
    $insHist->execute([$vid, 'operacion', 'Reserva cancelada', $nombreCliente(4), 'El cliente no consiguió la financiación; señal devuelta.', 'Seed', $fCan . ' 09:45:00']);
    $insHist->execute([$vid, 'estado', 'Estado', $nombreEstado['reservado'], $nombreEstado['disponible'], 'Seed', $fCan . ' 09:45:00']);
    $insHist->execute([$vid, 'cliente', 'Cliente', $nombreCliente(4), null, 'Seed', $fCan . ' 09:45:00']);

    // ── 2 documentos demo (PDF mínimos válidos) ──────────────────────────────
    $docs = [
        ['1234 LKD', 'ficha_tecnica', 'Ficha técnica Seat León', 'seed_ficha_tecnica_1234LKD.pdf'],
        ['5678 MNC', 'itv',           'Informe ITV VW Golf',     'seed_itv_5678MNC.pdf'],
    ];
    foreach ($docs as [$mat, $tipo, $titulo, $fname]) {
        $abs = $dirDocs . '/' . $fname;
        file_put_contents($abs, $pdfMinimo($titulo));
        $insDoc->execute([
            $vehIds[$mat], $tipo, $fname, 'storage/docs/' . $fname,
            (int)filesize($abs), 'application/pdf', $ahora, 'Seed',
        ]);
    }

    error_log('[flota seed] demo sembrada');
} catch (Throwable $e) {
    error_log('[flota seed] error: ' . $e->getMessage());
}
