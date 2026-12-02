<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_calendario.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CALENDARIO · feed de eventos (GET from/to, formato Y-m-d) para consumo JS.
 * Devuelve array → el router lo emite como JSON:
 *   {ok:true, from, to, events:[{id,title,date,time,kind:'task|poliza|renovacion',
 *                                type,priority,status,url}]}
 */
require_once __DIR__ . '/../includes/mod_tareas.php';

cs_require('ver');

$valid = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)
                   && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4));

$from = $valid($_GET['from'] ?? null) ? (string)$_GET['from'] : date('Y-m-01');
$to   = $valid($_GET['to'] ?? null)   ? (string)$_GET['to']   : date('Y-m-t');
if ($from > $to) [$from, $to] = [$to, $from];

$events = [];
foreach (cs_cal_events($from, $to) as $ev) {
    unset($ev['_row']); // fila interna para el modal: no forma parte del feed
    $events[] = $ev;
}

return ['ok' => true, 'from' => $from, 'to' => $to, 'events' => $events];
