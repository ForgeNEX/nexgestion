<?php
/**
 * Widget KPI para el dashboard
 */
return function($context) {
    global $pdo;
    $total = 0;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM peluqueria_canina_perros WHERE en_peluqueria = 1");
        $total = (int) ($stmt ? $stmt->fetchColumn() : 0);
    } catch (Throwable $e) {
        $total = 0;
    }

    return "
    <a href='router.php?view=peluqueria_recepcion' hx-get='router.php?view=peluqueria_recepcion' hx-target='#main-content' class='pc-kpi-card block'>
        <h3>En Peluquería</h3>
        <div class='value'>{$total}</div>
        <p>Perros siendo atendidos</p>
    </a>
    <style>
        .pc-kpi-card { text-align: center; padding: 10px; border-radius: 8px; background: #e3f2fd; color: #0d47a1; }
        .pc-kpi-card .value { font-size: 2.5rem; font-weight: bold; }
    </style>
    ";
};
