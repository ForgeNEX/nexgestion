<?php
/**
 * Capa común del módulo tecnicos: vocabulario, ajustes, utilidades de fecha/dinero,
 * cifrado de credenciales, resolución del técnico actual y registro de actividad.
 *
 * REGLAS (ver BUILD_SPEC.md):
 *  - Todo símbolo lleva prefijo `tec_`. Las vistas no escriben SQL de dominio complejo:
 *    lo piden a includes/*.php.
 *  - Placeholders PDO con nombre ÚNICO por aparición (MySQL nativo rechaza :q repetido).
 *  - Fechas en PHP (nada de NOW()/DATE_SUB en SQL): portable SQLite/MySQL.
 */

declare(strict_types=1);

if (defined('TEC_LIB_LOADED')) {
    return;
}
define('TEC_LIB_LOADED', 1);

const TEC_SLUG = 'huerta_erp';

if (!function_exists('s')) {
    function s(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

/* ───────────────────────── Fechas y formato ───────────────────────── */

function tec_tz(): DateTimeZone
{
    static $tz = null;
    return $tz ??= new DateTimeZone('Europe/Madrid');
}

function tec_now(): string
{
    return (new DateTimeImmutable('now', tec_tz()))->format('Y-m-d H:i:s');
}

function tec_today(): string
{
    return (new DateTimeImmutable('now', tec_tz()))->format('Y-m-d');
}

/** Normaliza una fecha Y-m-d (acepta d/m/Y). Devuelve '' si no es válida. */
function tec_date(?string $v): string
{
    $v = trim((string) $v);
    if ($v === '') {
        return '';
    }
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $f) {
        $d = DateTimeImmutable::createFromFormat('!' . $f, $v, tec_tz());
        if ($d && $d->format($f) === $v) {
            return $d->format('Y-m-d');
        }
    }
    return '';
}

/** Normaliza una hora a H:i. '' si no es válida. */
function tec_time(?string $v): string
{
    $v = trim((string) $v);
    if (preg_match('/^(\d{1,2}):(\d{2})/', $v, $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }
    return '';
}

/** Periodo YYYY-MM válido o el actual. */
function tec_periodo(?string $v): string
{
    $v = trim((string) $v);
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : substr(tec_today(), 0, 7);
}

/** [primer día, último día] de un periodo YYYY-MM. */
function tec_periodo_rango(string $periodo): array
{
    $ini = DateTimeImmutable::createFromFormat('!Y-m-d', tec_periodo($periodo) . '-01', tec_tz());
    return [$ini->format('Y-m-d'), $ini->modify('last day of this month')->format('Y-m-d')];
}

function tec_fecha_humana(?string $ymd): string
{
    $ymd = (string) $ymd;
    if (strlen($ymd) < 10) {
        return $ymd;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10), tec_tz());
    return $d ? $d->format('d/m/Y') . (strlen($ymd) > 10 ? ' ' . substr($ymd, 11, 5) : '') : $ymd;
}

function tec_dia_semana(string $ymd): string
{
    $n = (int) (new DateTimeImmutable($ymd, tec_tz()))->format('N');
    return ['', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'][$n];
}

function tec_money(int|float|null $cents): string
{
    return number_format(((float) $cents) / 100, 2, ',', '.') . ' €';
}

/** "12,50" / "12.50" / "1.234,56" → céntimos. */
function tec_cents(mixed $v): int
{
    $v = trim((string) $v);
    if ($v === '') {
        return 0;
    }
    if (str_contains($v, ',')) {
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    }
    return (int) round(((float) preg_replace('/[^0-9.\-]/', '', $v)) * 100);
}

/** Decimal desde texto con coma o punto. */
function tec_num(mixed $v): float
{
    $v = trim((string) $v);
    if ($v === '') {
        return 0.0;
    }
    if (str_contains($v, ',')) {
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    }
    return (float) preg_replace('/[^0-9.\-]/', '', $v);
}

function tec_fmt_num(float|int|null $n, int $dec = 2): string
{
    $n = (float) $n;
    $txt = number_format($n, $dec, ',', '.');
    return $dec > 0 ? rtrim(rtrim($txt, '0'), ',') : $txt;
}

function tec_json(mixed $v): string
{
    return (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function tec_is_sqlite(PDO $pdo): bool
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

/* ───────────────────────── Vocabulario ───────────────────────── */

function tec_lineas(): array
{
    return ['fibra' => 'Fibra', 'reformas' => 'Reformas / averías', 'ambas' => 'Fibra y reformas'];
}

/** Estados de orden (comunes a fibra y reformas). label, tono (ui_badge), cerrada?, color mapa */
function tec_estados_orden(): array
{
    return [
        'pendiente' => ['label' => 'Pendiente', 'tone' => 'neutral', 'cerrada' => false, 'color' => '#64748b'],
        'citada' => ['label' => 'Citada', 'tone' => 'info', 'cerrada' => false, 'color' => '#0ea5e9'],
        'en_curso' => ['label' => 'En curso', 'tone' => 'info', 'cerrada' => false, 'color' => '#2563eb'],
        'en_espera' => ['label' => 'En espera', 'tone' => 'warning', 'cerrada' => false, 'color' => '#f59e0b'],
        'realizado' => ['label' => 'Realizada', 'tone' => 'success', 'cerrada' => true, 'color' => '#16a34a'],
        'ausente' => ['label' => 'Cliente ausente', 'tone' => 'warning', 'cerrada' => true, 'color' => '#d97706'],
        'reprogramada' => ['label' => 'Reprogramada', 'tone' => 'special', 'cerrada' => false, 'color' => '#9333ea'],
        'cancelada' => ['label' => 'Cancelada', 'tone' => 'danger', 'cerrada' => true, 'color' => '#dc2626'],
        'certificada' => ['label' => 'Certificada', 'tone' => 'success', 'cerrada' => true, 'color' => '#15803d'],
    ];
}

function tec_estado_orden_valido(string $e): bool
{
    return array_key_exists($e, tec_estados_orden());
}

/** Traduce textos de estado de operadora/Excel ("Realizado", "Finalizada", "Anulada"...) a estado interno. */
function tec_estado_desde_texto(string $txt): string
{
    $t = mb_strtolower(trim($txt));
    $map = [
        'realiz' => 'realizado', 'finaliz' => 'realizado', 'cerrad' => 'realizado', 'complet' => 'realizado', 'ok' => 'realizado', 'hecha' => 'realizado',
        'anulad' => 'cancelada', 'cancel' => 'cancelada', 'ausen' => 'ausente', 'no localiz' => 'ausente',
        'curso' => 'en_curso', 'iniciad' => 'en_curso', 'citad' => 'citada', 'reprogram' => 'reprogramada', 'aplaz' => 'reprogramada',
        'espera' => 'en_espera', 'pendiente material' => 'en_espera',
    ];
    foreach ($map as $k => $v) {
        if ($t !== '' && str_contains($t, $k)) {
            return $v;
        }
    }
    return 'pendiente';
}

function tec_prioridades(): array
{
    return [
        'normal' => ['label' => 'Normal', 'tone' => 'neutral'],
        'urgente' => ['label' => 'Urgente', 'tone' => 'warning'],
        'emergencia' => ['label' => 'Emergencia', 'tone' => 'danger'],
    ];
}

function tec_gremios(): array
{
    return [
        'electricidad' => 'Electricidad', 'fontaneria' => 'Fontanería', 'albanileria' => 'Albañilería', 'pintura' => 'Pintura',
        'carpinteria' => 'Carpintería', 'cerrajeria' => 'Cerrajería', 'climatizacion' => 'Climatización', 'gas' => 'Gas',
        'telecomunicaciones' => 'Telecomunicaciones', 'obra_civil' => 'Obra civil', 'otros' => 'Otros',
    ];
}

function tec_coberturas(): array
{
    return ['cubierto' => 'Cubierto por operadora', 'parcial' => 'Cobertura parcial', 'no_cubierto' => 'No cubierto (presupuesto)'];
}

function tec_presupuesto_estados(): array
{
    return [
        'no_requiere' => ['label' => 'No requiere', 'tone' => 'neutral'],
        'pendiente' => ['label' => 'Por preparar', 'tone' => 'warning'],
        'enviado' => ['label' => 'Enviado', 'tone' => 'info'],
        'aceptado' => ['label' => 'Aceptado', 'tone' => 'success'],
        'rechazado' => ['label' => 'Rechazado', 'tone' => 'danger'],
    ];
}

function tec_visita_resultados(): array
{
    return [
        'reparado' => 'Reparado', 'pendiente_material' => 'Pendiente de material', 'pendiente_presupuesto' => 'Pendiente de presupuesto',
        'cliente_ausente' => 'Cliente ausente', 'otro_gremio' => 'Requiere otro gremio', 'diagnostico' => 'Solo diagnóstico',
    ];
}

function tec_partida_tipos(): array
{
    return ['mano_obra' => 'Mano de obra', 'material' => 'Material', 'desplazamiento' => 'Desplazamiento', 'otro' => 'Otro'];
}

function tec_adjunto_tipos(): array
{
    return ['foto_antes' => 'Foto antes', 'foto_despues' => 'Foto después', 'parte' => 'Parte firmado', 'firma' => 'Firma cliente', 'presupuesto' => 'Presupuesto', 'otro' => 'Otro'];
}

function tec_produccion_estados(): array
{
    return [
        'pendiente' => ['label' => 'Pendiente', 'tone' => 'warning'],
        'validado' => ['label' => 'Validada', 'tone' => 'success'],
        'rechazado' => ['label' => 'Rechazada', 'tone' => 'danger'],
    ];
}

function tec_origenes(): array
{
    return ['app' => 'App técnico', 'manual' => 'Manual', 'api' => 'API operadora', 'excel' => 'Excel', 'webhook' => 'Webhook', 'orden' => 'Cierre de orden'];
}

function tec_turno_tipos(): array
{
    return [
        'manana' => ['label' => 'Mañana', 'tone' => 'info', 'ini' => '08:00', 'fin' => '15:00'],
        'tarde' => ['label' => 'Tarde', 'tone' => 'info', 'ini' => '15:00', 'fin' => '22:00'],
        'partido' => ['label' => 'Partido', 'tone' => 'info', 'ini' => '08:00', 'fin' => '18:00'],
        'guardia_sab' => ['label' => 'Guardia sábado', 'tone' => 'special', 'ini' => '09:00', 'fin' => '20:00'],
        'guardia_dom' => ['label' => 'Guardia domingo', 'tone' => 'special', 'ini' => '09:00', 'fin' => '20:00'],
        'libre' => ['label' => 'Libre', 'tone' => 'neutral', 'ini' => '', 'fin' => ''],
        'vacaciones' => ['label' => 'Vacaciones', 'tone' => 'success', 'ini' => '', 'fin' => ''],
        'baja' => ['label' => 'Baja', 'tone' => 'danger', 'ini' => '', 'fin' => ''],
        'festivo' => ['label' => 'Festivo', 'tone' => 'neutral', 'ini' => '', 'fin' => ''],
    ];
}

function tec_tipos_contrato(): array
{
    return ['plantilla' => 'Plantilla', 'autonomo' => 'Autónomo', 'subcontrata' => 'Subcontrata'];
}

function tec_modalidades_pago(): array
{
    return ['fijo' => 'Salario fijo', 'destajo' => 'Destajo (por producción)', 'mixto' => 'Fijo + variable'];
}

function tec_estados_tecnico(): array
{
    return ['activo' => ['label' => 'Activo', 'tone' => 'success'], 'vacaciones' => ['label' => 'Vacaciones', 'tone' => 'info'], 'baja' => ['label' => 'Baja', 'tone' => 'danger']];
}

function tec_articulo_categorias(): array
{
    return ['equipo' => 'Equipo (ONT, router, deco…)', 'material' => 'Material fungible', 'herramienta' => 'Herramienta', 'epi' => 'EPI'];
}

/** Estados de un equipo serializado: dónde está. */
function tec_equipo_estados(): array
{
    return [
        'en_almacen' => ['label' => 'En almacén', 'tone' => 'neutral'],
        'en_furgoneta' => ['label' => 'En furgoneta', 'tone' => 'info'],
        'transito' => ['label' => 'En traspaso', 'tone' => 'warning'],
        'instalado' => ['label' => 'Instalado en cliente', 'tone' => 'success'],
        'averiado' => ['label' => 'Averiado', 'tone' => 'danger'],
        'devuelto_operadora' => ['label' => 'Devuelto a operadora', 'tone' => 'special'],
        'baja' => ['label' => 'Baja', 'tone' => 'neutral'],
    ];
}

function tec_movimiento_tipos(): array
{
    return [
        'entrada' => 'Entrada en almacén', 'carga_furgoneta' => 'Carga a furgoneta', 'devolucion_almacen' => 'Devolución a almacén',
        'traspaso_tecnico' => 'Traspaso entre técnicos', 'instalacion' => 'Instalación en cliente', 'retirada' => 'Retirada de cliente',
        'averia' => 'Marcado averiado', 'devolucion_operadora' => 'Devolución a operadora', 'consumo' => 'Consumo en orden',
        'ajuste' => 'Ajuste de inventario', 'baja' => 'Baja',
    ];
}

function tec_bloqueo_motivos(): array
{
    return ['taller' => 'Taller', 'itv' => 'ITV', 'revision' => 'Revisión', 'averia' => 'Avería', 'siniestro' => 'Siniestro', 'otro' => 'Otro'];
}

function tec_combustibles(): array
{
    return ['diesel' => 'Diésel', 'gasolina' => 'Gasolina', 'electrico' => 'Eléctrico', 'hibrido' => 'Híbrido', 'glp' => 'GLP'];
}

function tec_gasto_conceptos(): array
{
    return ['dieta' => 'Dieta', 'peaje' => 'Peaje', 'parking' => 'Parking', 'reparacion' => 'Reparación vehículo', 'lavado' => 'Lavado', 'multa' => 'Multa', 'otro' => 'Otro'];
}

function tec_conectores(): array
{
    return [
        'manual' => 'Manual (alta a mano)',
        'excel' => 'Excel / CSV (plan B: volcado del fichero de la operadora)',
        'api_rest' => 'API REST de la operadora',
        'webhook' => 'Webhook (la operadora empuja las órdenes)',
    ];
}

/* ───────────────────────── Ajustes ───────────────────────── */

function tec_ajustes_defecto(): array
{
    return [
        'empresa_nombre' => 'INSTALACIONES Y MANTENIMIENTOS HUERTA SLU',
        'centro_defecto' => 'Tarragona',
        'mapa_lat' => '41.1189',
        'mapa_lng' => '1.2445',
        'mapa_zoom' => '11',
        'refresco_segundos' => '60',
        'posicion_caduca_min' => '90',
        'geocodificar' => '0',
        'produccion_autovalidar_api' => '1',
        'produccion_desde_cierre' => '1',
        'traspaso_requiere_aceptacion' => '1',
        'sla_contacto_horas' => '4',
        'sla_resolucion_horas' => '48',
        'sla_urgente_horas' => '3',
        'cron_token' => '',
        'webhook_token' => '',
        'fichador_vista' => 'fichador_panel',
        'hora_corte_cerradas' => '18:00',
        'puntos_objetivo_dia' => '0',
    ];
}

function tec_ajustes(PDO $pdo, bool $recargar = false): array
{
    static $cache = null;
    if ($cache !== null && !$recargar) {
        return $cache;
    }
    $val = tec_ajustes_defecto();
    try {
        foreach ($pdo->query('SELECT clave, valor FROM tec_ajustes')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $val[(string) $r['clave']] = (string) ($r['valor'] ?? '');
        }
    } catch (Throwable $e) {
        // tabla aún no instalada
    }
    return $cache = $val;
}

function tec_ajuste(PDO $pdo, string $clave, string $defecto = ''): string
{
    $a = tec_ajustes($pdo);
    return array_key_exists($clave, $a) ? (string) $a[$clave] : $defecto;
}

function tec_ajuste_set(PDO $pdo, string $clave, string $valor): void
{
    $up = $pdo->prepare('UPDATE tec_ajustes SET valor = :v, updated_at = :u WHERE clave = :c');
    $up->execute([':v' => $valor, ':u' => tec_now(), ':c' => $clave]);
    if ($up->rowCount() === 0) {
        $chk = $pdo->prepare('SELECT COUNT(*) FROM tec_ajustes WHERE clave = :c');
        $chk->execute([':c' => $clave]);
        if ((int) $chk->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO tec_ajustes (clave, valor, updated_at) VALUES (:c, :v, :u)')
                ->execute([':c' => $clave, ':v' => $valor, ':u' => tec_now()]);
        }
    }
    // Refresca la caché: sin esto tec_token() regeneraba la clave de cifrado en cada
    // llamada dentro de la misma petición y las credenciales cifradas antes quedaban ilegibles.
    tec_ajustes($pdo, true);
}

/** Token aleatorio persistido en ajustes (se crea la primera vez). */
function tec_token(PDO $pdo, string $clave): string
{
    $t = tec_ajuste($pdo, $clave);
    if ($t === '') {
        $t = bin2hex(random_bytes(20));
        tec_ajuste_set($pdo, $clave, $t);
    }
    return $t;
}

/* ───────────────────────── Cifrado de credenciales ─────────────────────────
 * AES-256-GCM. La clave sale de la variable de entorno TEC_SECRET_KEY si existe;
 * si no, de una clave aleatoria guardada en tec_ajustes.clave_cifrado (se genera
 * sola). Documentado en README: para máxima seguridad definir TEC_SECRET_KEY. */

function tec_crypto_key(PDO $pdo): string
{
    $env = (string) (getenv('TEC_SECRET_KEY') ?: '');
    if ($env !== '') {
        return hash('sha256', $env, true);
    }
    return hash('sha256', tec_token($pdo, 'clave_cifrado'), true);
}

function tec_encrypt(PDO $pdo, string $plano): string
{
    if ($plano === '') {
        return '';
    }
    if (!function_exists('openssl_encrypt')) {
        return 'b64:' . base64_encode($plano);
    }
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plano, 'aes-256-gcm', tec_crypto_key($pdo), OPENSSL_RAW_DATA, $iv, $tag);
    return 'v1:' . base64_encode($iv . $tag . (string) $ct);
}

function tec_decrypt(PDO $pdo, ?string $cifrado): string
{
    $cifrado = (string) $cifrado;
    if ($cifrado === '') {
        return '';
    }
    if (str_starts_with($cifrado, 'b64:')) {
        return (string) base64_decode(substr($cifrado, 4));
    }
    if (!str_starts_with($cifrado, 'v1:') || !function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = (string) base64_decode(substr($cifrado, 3));
    if (strlen($raw) < 29) {
        return '';
    }
    $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', tec_crypto_key($pdo), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $pt === false ? '' : $pt;
}

/* ───────────────────────── Usuario / permisos ───────────────────────── */

function tec_user_id(): int
{
    $id = (int) ($GLOBALS['current_user_id'] ?? 0);
    if ($id <= 0 && isset($GLOBALS['current_user']['id'])) {
        $id = (int) $GLOBALS['current_user']['id'];
    }
    if ($id <= 0 && isset($_SESSION['user_id'])) {
        $id = (int) $_SESSION['user_id'];
    }
    return $id;
}

/**
 * ¿Tiene el usuario actual el permiso `vista.permiso`? Para condicionar UI dentro de
 * vistas (el router ya comprobó el permiso de entrada a la vista). Fuera del core
 * (harness) devuelve true.
 */
function tec_puede(string $clave): bool
{
    $gestor = $GLOBALS['gestor_modulos'] ?? null;
    $grupo = $GLOBALS['current_group_id'] ?? ($GLOBALS['current_user']['group_id'] ?? null);
    if (!is_object($gestor)) {
        if (class_exists('\\App\\Modulos\\GestorModulos') && method_exists('\\App\\Modulos\\GestorModulos', 'compartido') && isset($GLOBALS['pdo'])) {
            try {
                $gestor = \App\Modulos\GestorModulos::compartido($GLOBALS['pdo'], realpath(__DIR__ . '/../../../') ?: '');
            } catch (Throwable $e) {
                $gestor = null;
            }
        }
    }
    if (!is_object($gestor) || !method_exists($gestor, 'tienePermiso')) {
        return true;
    }
    try {
        return (bool) $gestor->tienePermiso(TEC_SLUG, strtolower($clave), $grupo !== null ? (int) $grupo : null);
    } catch (Throwable $e) {
        return false;
    }
}

/** Nombres de usuarios del CRM (tabla core `users`, columna `name`). */
function tec_usuarios(PDO $pdo): array
{
    try {
        $rows = $pdo->query("SELECT id, name FROM users ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['id']] = (string) $r['name'];
    }
    return $out;
}

/* ───────────────────────── Catálogos del módulo ───────────────────────── */

function tec_tecnico_nombre(array $t): string
{
    return trim((string) ($t['nombre'] ?? '') . ' ' . (string) ($t['apellidos'] ?? ''));
}

/** @return array<int, array> técnicos indexados por id. $soloActivos excluye bajas. */
function tec_tecnicos(PDO $pdo, bool $soloActivos = true, string $linea = ''): array
{
    $sql = 'SELECT * FROM tec_tecnicos WHERE 1=1';
    $p = [];
    if ($soloActivos) {
        $sql .= " AND estado <> 'baja'";
    }
    if ($linea === 'fibra' || $linea === 'reformas') {
        $sql .= " AND (linea = :lin OR linea = 'ambas')";
        $p[':lin'] = $linea;
    }
    $sql .= ' ORDER BY nombre, apellidos';
    $st = $pdo->prepare($sql);
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

function tec_tecnico(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_tecnicos WHERE id = :id');
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** Técnico vinculado al usuario del CRM actual (para Mi jornada). */
function tec_tecnico_actual(PDO $pdo): ?array
{
    $uid = tec_user_id();
    if ($uid <= 0) {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM tec_tecnicos WHERE user_id = :u AND estado <> 'baja' ORDER BY id LIMIT 1");
    $st->execute([':u' => $uid]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/**
 * Técnico sobre el que actúa Mi jornada: el vinculado al usuario; un gestor
 * (tec_tecnicos.gestionar) puede suplantar con ?tecnico_id= / POST tecnico_id.
 */
function tec_tecnico_contexto(PDO $pdo): ?array
{
    $pedido = (int) ($_POST['tecnico_id'] ?? ($_GET['tecnico_id'] ?? 0));
    if ($pedido > 0 && tec_puede('tec_tecnicos.gestionar')) {
        return tec_tecnico($pdo, $pedido);
    }
    return tec_tecnico_actual($pdo);
}

function tec_operadoras(PDO $pdo, bool $soloActivas = true, string $linea = ''): array
{
    $sql = 'SELECT * FROM tec_operadoras WHERE 1=1';
    $p = [];
    if ($soloActivas) {
        $sql .= ' AND activo = 1';
    }
    if ($linea === 'fibra' || $linea === 'reformas') {
        $sql .= " AND (linea = :lin OR linea = 'ambas')";
        $p[':lin'] = $linea;
    }
    $st = $pdo->prepare($sql . ' ORDER BY nombre');
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

/** Comercializadoras finales (Pepephone, Yoigo, Marblanca…) indexadas por id. */
function tec_comercializadoras(PDO $pdo, bool $soloActivas = true): array
{
    $out = [];
    try {
        foreach ($pdo->query('SELECT * FROM tec_comercializadoras' . ($soloActivas ? ' WHERE activo = 1' : '') . ' ORDER BY orden, nombre')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = $r;
        }
    } catch (Throwable $e) {
    }
    return $out;
}

/**
 * Detecta la comercializadora de una orden: primero por el texto de marca
 * ("PEPEPHONE", "Yoigo", "MARBLANCA"), después por el prefijo del ID de orden
 * (PP80062623231 → Pepephone, ATC-9270053 → Yoigo, WD_13427243 → Marblanca).
 */
function tec_comercializadora_detectar(PDO $pdo, string $codigoOrden, string $marca = ''): ?array
{
    $coms = tec_comercializadoras($pdo, false);
    $m = mb_strtoupper(trim($marca));
    if ($m !== '') {
        foreach ($coms as $c) {
            $cod = mb_strtoupper((string) $c['codigo']);
            $nom = mb_strtoupper((string) $c['nombre']);
            if ($m === $cod || $m === $nom || str_starts_with($nom, $m) || str_contains($m, $cod)) {
                return $c;
            }
        }
    }
    $codigoOrden = mb_strtoupper(trim($codigoOrden));
    $mejor = null;
    $largo = 0;
    foreach ($coms as $c) {
        foreach (preg_split('/[\s,;]+/', mb_strtoupper((string) $c['prefijos'])) ?: [] as $pref) {
            if ($pref !== '' && str_starts_with($codigoOrden, $pref) && strlen($pref) > $largo) {
                $mejor = $c;
                $largo = strlen($pref);
            }
        }
    }
    return $mejor;
}

function tec_zonas(PDO $pdo, bool $soloActivas = true): array
{
    $out = [];
    foreach ($pdo->query('SELECT * FROM tec_zonas' . ($soloActivas ? ' WHERE activo = 1' : '') . ' ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

/** Zona que contiene un código postal (lista "43001,43002,431*"). */
function tec_zona_por_cp(PDO $pdo, string $cp): ?int
{
    $cp = trim($cp);
    if ($cp === '') {
        return null;
    }
    foreach (tec_zonas($pdo) as $id => $z) {
        foreach (preg_split('/[\s,;]+/', (string) $z['codigos_postales']) ?: [] as $pat) {
            $pat = trim($pat);
            if ($pat === '') {
                continue;
            }
            if ($pat === $cp || (str_ends_with($pat, '*') && str_starts_with($cp, rtrim($pat, '*')))) {
                return $id;
            }
        }
    }
    return null;
}

function tec_actividades(PDO $pdo, string $linea = '', bool $soloActivas = true): array
{
    $sql = 'SELECT * FROM tec_actividades WHERE 1=1';
    $p = [];
    if ($soloActivas) {
        $sql .= ' AND activo = 1';
    }
    if ($linea === 'fibra' || $linea === 'reformas') {
        $sql .= ' AND linea = :lin';
        $p[':lin'] = $linea;
    }
    $st = $pdo->prepare($sql . ' ORDER BY orden, codigo');
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

/** Actividad por código (prefiere la específica de la operadora sobre la global). */
function tec_actividad_por_codigo(PDO $pdo, string $codigo, ?int $operadoraId = null): ?array
{
    $st = $pdo->prepare('SELECT * FROM tec_actividades WHERE codigo = :c ORDER BY (operadora_id IS NULL) ASC, id ASC');
    $st->execute([':c' => trim($codigo)]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['operadora_id'] === null || (int) $r['operadora_id'] === (int) $operadoraId) {
            return $r;
        }
    }
    return null;
}

/** Resuelve la actividad de un texto de tipo de trabajo (mapeo explícito o código/descr. exacto). */
function tec_actividad_por_texto(PDO $pdo, string $texto, ?int $operadoraId = null): ?int
{
    $texto = trim($texto);
    if ($texto === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT actividad_id, operadora_id FROM tec_mapeo_tipos WHERE LOWER(texto_origen) = :t');
    $st->execute([':t' => mb_strtolower($texto)]);
    $generic = null;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ((int) $r['operadora_id'] === (int) $operadoraId) {
            return (int) $r['actividad_id'];
        }
        if ($r['operadora_id'] === null) {
            $generic = (int) $r['actividad_id'];
        }
    }
    if ($generic) {
        return $generic;
    }
    $a = tec_actividad_por_codigo($pdo, $texto, $operadoraId);
    if ($a) {
        return (int) $a['id'];
    }
    $st2 = $pdo->prepare('SELECT id FROM tec_actividades WHERE LOWER(descripcion) = :d LIMIT 1');
    $st2->execute([':d' => mb_strtolower($texto)]);
    $id = $st2->fetchColumn();
    return $id ? (int) $id : null;
}

/* ───────────────────────── Producción ───────────────────────── */

/**
 * Inserta una línea de producción con snapshot de puntos/importe/pago del baremo.
 * $d: tecnico_id, fecha, actividad_id, [operadora_id, orden_id, codigo_orden, cantidad, festivo, origen, estado, notas]
 * Devuelve id o lanza InvalidArgumentException.
 */
function tec_produccion_insertar(PDO $pdo, array $d): int
{
    $tec = (int) ($d['tecnico_id'] ?? 0);
    $act = (int) ($d['actividad_id'] ?? 0);
    $fecha = tec_date((string) ($d['fecha'] ?? '')) ?: tec_today();
    if ($tec <= 0 || $act <= 0) {
        throw new InvalidArgumentException('Técnico y tipo de trabajo son obligatorios.');
    }
    $st = $pdo->prepare('SELECT * FROM tec_actividades WHERE id = :id');
    $st->execute([':id' => $act]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) {
        throw new InvalidArgumentException('El tipo de trabajo no existe en el baremo.');
    }
    $cant = (float) ($d['cantidad'] ?? 1) ?: 1.0;
    $fest = !empty($d['festivo']) ? 1 : 0;
    $precio = $fest && (int) $a['precio_festivo_cents'] > 0 ? (int) $a['precio_festivo_cents'] : (int) $a['precio_cents'];
    $codigo = trim((string) ($d['codigo_orden'] ?? ''));
    $ins = $pdo->prepare('INSERT INTO tec_produccion (tecnico_id, fecha, operadora_id, orden_id, codigo_orden, actividad_id, cantidad, festivo, puntos, importe_cents, pago_tecnico_cents, origen, estado, notas, created_by, created_at, updated_at)
        VALUES (:tec, :fecha, :op, :orden, :cod, :act, :cant, :fest, :pts, :imp, :pago, :origen, :estado, :notas, :by, :c, :u)');
    $ins->execute([
        ':tec' => $tec, ':fecha' => $fecha,
        ':op' => !empty($d['operadora_id']) ? (int) $d['operadora_id'] : ($a['operadora_id'] !== null ? (int) $a['operadora_id'] : null),
        ':orden' => !empty($d['orden_id']) ? (int) $d['orden_id'] : null,
        ':cod' => $codigo !== '' ? mb_substr($codigo, 0, 80) : null,
        ':act' => $act, ':cant' => $cant, ':fest' => $fest,
        ':pts' => round((float) $a['puntos'] * $cant, 2),
        ':imp' => (int) round($precio * $cant),
        ':pago' => (int) round((int) $a['pago_tecnico_cents'] * $cant),
        ':origen' => (string) ($d['origen'] ?? 'manual'),
        ':estado' => (string) ($d['estado'] ?? 'pendiente'),
        ':notas' => ($d['notas'] ?? '') !== '' ? mb_substr((string) $d['notas'], 0, 1000) : null,
        ':by' => tec_user_id() ?: null, ':c' => tec_now(), ':u' => tec_now(),
    ]);
    return (int) $pdo->lastInsertId();
}

/**
 * Al cerrar una orden (realizado) genera su producción automática si el ajuste
 * produccion_desde_cierre está activo, la orden tiene técnico y actividad y no se
 * generó antes. Idempotente. Devuelve el id de producción o null.
 */
function tec_orden_generar_produccion(PDO $pdo, int $ordenId, string $origen = 'orden'): ?int
{
    if (tec_ajuste($pdo, 'produccion_desde_cierre', '1') !== '1') {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_ordenes WHERE id = :id');
    $st->execute([':id' => $ordenId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o || (int) $o['produccion_generada'] === 1 || !in_array((string) $o['estado'], ['realizado', 'certificada'], true)) {
        return null;
    }
    if ((string) $o['linea'] !== 'fibra' || (int) $o['tecnico_id'] <= 0 || (int) $o['actividad_id'] <= 0) {
        return null;
    }
    // ¿El técnico ya la registró a mano desde la app con el mismo ID de orden? Enlazar en vez de duplicar.
    $dup = $pdo->prepare('SELECT id FROM tec_produccion WHERE codigo_orden = :cod AND tecnico_id = :tec LIMIT 1');
    $dup->execute([':cod' => (string) $o['codigo_externo'], ':tec' => (int) $o['tecnico_id']]);
    $existente = $dup->fetchColumn();
    $autovalida = in_array($origen, ['api', 'webhook', 'excel'], true) && tec_ajuste($pdo, 'produccion_autovalidar_api', '1') === '1';
    if ($existente) {
        $pdo->prepare('UPDATE tec_produccion SET orden_id = :o, estado = CASE WHEN estado = :pend AND :val = 1 THEN :ok ELSE estado END, updated_at = :u WHERE id = :id')
            ->execute([':o' => $ordenId, ':pend' => 'pendiente', ':val' => $autovalida ? 1 : 0, ':ok' => 'validado', ':u' => tec_now(), ':id' => (int) $existente]);
        $id = (int) $existente;
    } else {
        $id = tec_produccion_insertar($pdo, [
            'tecnico_id' => (int) $o['tecnico_id'], 'fecha' => substr((string) ($o['cerrada_at'] ?: $o['fecha']), 0, 10),
            'actividad_id' => (int) $o['actividad_id'], 'operadora_id' => (int) $o['operadora_id'], 'orden_id' => $ordenId,
            'codigo_orden' => (string) $o['codigo_externo'], 'festivo' => tec_es_festivo((string) $o['fecha']) ? 1 : 0,
            'origen' => $origen, 'estado' => $autovalida ? 'validado' : 'pendiente',
        ]);
    }
    $pdo->prepare('UPDATE tec_ordenes SET produccion_generada = 1, updated_at = :u WHERE id = :id')->execute([':u' => tec_now(), ':id' => $ordenId]);
    return $id;
}

/** Sábado o domingo (los festivos nacionales/locales se marcan a mano en la línea). */
function tec_es_festivo(string $ymd): bool
{
    $ymd = tec_date(substr($ymd, 0, 10));
    return $ymd !== '' && (int) (new DateTimeImmutable($ymd, tec_tz()))->format('N') >= 6;
}

/* ───────────────────────── Órdenes ───────────────────────── */

/**
 * Alta/actualización idempotente de una orden por (operadora_id, codigo_externo).
 * Usado por el alta manual, el importador Excel, la API y el webhook.
 * $o admite cualquier columna de tec_ordenes. Devuelve ['id'=>int,'accion'=>'nueva'|'actualizada'|'sin_cambios','cerrada'=>bool]
 */
function tec_orden_upsert(PDO $pdo, array $o, string $origen = 'manual'): array
{
    $op = (int) ($o['operadora_id'] ?? 0);
    $cod = trim((string) ($o['codigo_externo'] ?? ''));
    if ($op <= 0 || $cod === '') {
        throw new InvalidArgumentException('Operadora e identificador de la orden son obligatorios.');
    }
    $permitidas = ['linea', 'tecnico_id', 'comercializadora_id', 'marca', 'tipo_trabajo', 'actividad_id', 'fecha', 'franja_inicio', 'franja_fin', 'cliente_nombre',
        'direccion', 'codigo_postal', 'poblacion', 'provincia', 'telefono', 'email', 'lat', 'lng', 'zona_id', 'estado', 'estado_origen',
        'cerrada_at', 'gremio', 'prioridad', 'sla_contacto_at', 'sla_resolucion_at', 'cita_at', 'cobertura', 'observaciones',
        'importacion_id', 'payload_json'];
    $datos = [];
    foreach ($permitidas as $c) {
        if (array_key_exists($c, $o)) {
            $v = $o[$c];
            $datos[$c] = ($v === '' ? null : $v);
        }
    }
    if (isset($datos['estado']) && !tec_estado_orden_valido((string) $datos['estado'])) {
        $datos['estado'] = tec_estado_desde_texto((string) $datos['estado']);
    }
    if (empty($datos['comercializadora_id'])) {
        $com = tec_comercializadora_detectar($pdo, $cod, (string) ($datos['marca'] ?? ''));
        if ($com) {
            $datos['comercializadora_id'] = (int) $com['id'];
            if (empty($datos['marca'])) {
                $datos['marca'] = mb_strtoupper((string) $com['nombre']);
            }
        }
    }
    if (empty($datos['zona_id']) && !empty($datos['codigo_postal'])) {
        $datos['zona_id'] = tec_zona_por_cp($pdo, (string) $datos['codigo_postal']);
    }
    if (empty($datos['actividad_id']) && !empty($datos['tipo_trabajo'])) {
        $datos['actividad_id'] = tec_actividad_por_texto($pdo, (string) $datos['tipo_trabajo'], $op);
    }
    $sel = $pdo->prepare('SELECT * FROM tec_ordenes WHERE operadora_id = :op AND codigo_externo = :cod');
    $sel->execute([':op' => $op, ':cod' => $cod]);
    $prev = $sel->fetch(PDO::FETCH_ASSOC);
    $estados = tec_estados_orden();
    if ($prev) {
        $cambios = [];
        foreach ($datos as $c => $v) {
            if ((string) ($prev[$c] ?? '') !== (string) ($v ?? '')) {
                $cambios[$c] = $v;
            }
        }
        // Reformas: si cambia la prioridad y no llegan plazos explícitos, se recalculan los SLA desde el alta.
        if (isset($cambios['prioridad']) && (string) ($prev['linea'] ?? '') === 'reformas'
            && !array_key_exists('sla_contacto_at', $o) && !array_key_exists('sla_resolucion_at', $o)) {
            $sla = tec_orden_sla_defecto($pdo, ['created_at' => (string) $prev['created_at'], 'prioridad' => (string) $cambios['prioridad']]);
            $cambios['sla_contacto_at'] = $sla['sla_contacto_at'];
            $cambios['sla_resolucion_at'] = $sla['sla_resolucion_at'];
        }
        // Una orden certificada no se reabre por una sincronización.
        if ((string) $prev['estado'] === 'certificada') {
            unset($cambios['estado']);
        }
        if (isset($cambios['estado']) && ($estados[$cambios['estado']]['cerrada'] ?? false) && empty($prev['cerrada_at']) && !isset($cambios['cerrada_at'])) {
            $cambios['cerrada_at'] = tec_now();
        }
        if ($cambios === []) {
            return ['id' => (int) $prev['id'], 'accion' => 'sin_cambios', 'cerrada' => false];
        }
        $sets = [];
        $p = [':id' => (int) $prev['id'], ':upd' => tec_now()];
        $i = 0;
        foreach ($cambios as $c => $v) {
            $sets[] = "$c = :v$i";
            $p[":v$i"] = $v;
            $i++;
        }
        $pdo->prepare('UPDATE tec_ordenes SET ' . implode(', ', $sets) . ', updated_at = :upd WHERE id = :id')->execute($p);
        $cerrada = isset($cambios['estado']) && in_array($cambios['estado'], ['realizado'], true);
        if ($cerrada) {
            tec_orden_generar_produccion($pdo, (int) $prev['id'], $origen);
        }
        return ['id' => (int) $prev['id'], 'accion' => 'actualizada', 'cerrada' => $cerrada];
    }
    $datos['operadora_id'] = $op;
    $datos['codigo_externo'] = mb_substr($cod, 0, 80);
    $datos['origen'] = $origen;
    $datos['linea'] = $datos['linea'] ?? 'fibra';
    $datos['fecha'] = tec_date((string) ($datos['fecha'] ?? '')) ?: tec_today();
    $datos['estado'] = $datos['estado'] ?? 'pendiente';
    if (($estados[$datos['estado']]['cerrada'] ?? false) && empty($datos['cerrada_at'])) {
        $datos['cerrada_at'] = tec_now();
    }
    if ($datos['linea'] === 'reformas') {
        $datos = tec_orden_sla_defecto($pdo, $datos);
    }
    $datos['created_at'] = tec_now();
    $datos['updated_at'] = tec_now();
    $cols = array_keys($datos);
    $ph = [];
    $p = [];
    foreach ($cols as $i => $c) {
        $ph[] = ":c$i";
        $p[":c$i"] = $datos[$c];
    }
    $pdo->prepare('INSERT INTO tec_ordenes (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $ph) . ')')->execute($p);
    $id = (int) $pdo->lastInsertId();
    if ($datos['estado'] === 'realizado') {
        tec_orden_generar_produccion($pdo, $id, $origen);
    }
    return ['id' => $id, 'accion' => 'nueva', 'cerrada' => $datos['estado'] === 'realizado'];
}

/** Plazos SLA por defecto de una orden de reformas (desde ajustes) si no vienen dados. */
function tec_orden_sla_defecto(PDO $pdo, array $o): array
{
    $base = new DateTimeImmutable((string) ($o['created_at'] ?? tec_now()), tec_tz());
    $urg = in_array((string) ($o['prioridad'] ?? 'normal'), ['urgente', 'emergencia'], true);
    if (empty($o['sla_contacto_at'])) {
        $h = (int) tec_ajuste($pdo, $urg ? 'sla_urgente_horas' : 'sla_contacto_horas', $urg ? '3' : '4');
        $o['sla_contacto_at'] = $base->modify('+' . max(1, $h) . ' hours')->format('Y-m-d H:i:s');
    }
    if (empty($o['sla_resolucion_at'])) {
        $h = (int) tec_ajuste($pdo, 'sla_resolucion_horas', '48');
        $o['sla_resolucion_at'] = $base->modify('+' . max(1, $urg ? (int) ceil($h / 4) : $h) . ' hours')->format('Y-m-d H:i:s');
    }
    return $o;
}

/** Semáforo SLA: ['tone'=>..., 'label'=>...] para una orden de reformas. */
function tec_orden_sla(array $o): array
{
    $estados = tec_estados_orden();
    if ($estados[(string) ($o['estado'] ?? '')]['cerrada'] ?? false) {
        return ['tone' => 'neutral', 'label' => 'Cerrada'];
    }
    $now = new DateTimeImmutable('now', tec_tz());
    $limite = empty($o['contactado_at']) ? (string) ($o['sla_contacto_at'] ?? '') : (string) ($o['sla_resolucion_at'] ?? '');
    $que = empty($o['contactado_at']) ? 'contacto' : 'resolución';
    if ($limite === '') {
        return ['tone' => 'neutral', 'label' => 'Sin plazo'];
    }
    $l = new DateTimeImmutable($limite, tec_tz());
    $min = (int) floor(($l->getTimestamp() - $now->getTimestamp()) / 60);
    if ($min < 0) {
        return ['tone' => 'danger', 'label' => 'Fuera de plazo de ' . $que];
    }
    $txt = $min >= 1440 ? floor($min / 1440) . ' d' : ($min >= 60 ? floor($min / 60) . ' h' : $min . ' min');
    return ['tone' => $min < 120 ? 'warning' : 'success', 'label' => 'Quedan ' . $txt . ' (' . $que . ')'];
}

/** Recalcula horas, importe y coste de una orden de reformas desde visitas y partidas. */
function tec_orden_recalcular(PDO $pdo, int $ordenId): void
{
    $h = $pdo->prepare('SELECT COALESCE(SUM(horas),0) FROM tec_orden_visitas WHERE orden_id = :id');
    $h->execute([':id' => $ordenId]);
    $p = $pdo->prepare('SELECT COALESCE(SUM(CASE WHEN facturable = 1 THEN precio_cents * cantidad ELSE 0 END),0) AS imp, COALESCE(SUM(coste_cents * cantidad),0) AS cos FROM tec_orden_partidas WHERE orden_id = :id');
    $p->execute([':id' => $ordenId]);
    $r = $p->fetch(PDO::FETCH_ASSOC) ?: ['imp' => 0, 'cos' => 0];
    $pdo->prepare('UPDATE tec_ordenes SET horas_total = :h, importe_total_cents = :i, coste_total_cents = :c, updated_at = :u WHERE id = :id')
        ->execute([':h' => (float) $h->fetchColumn(), ':i' => (int) round((float) $r['imp']), ':c' => (int) round((float) $r['cos']), ':u' => tec_now(), ':id' => $ordenId]);
}

/* ───────────────────────── Posiciones ───────────────────────── */

/** Registra una posición del técnico y actualiza su última posición conocida. */
function tec_posicion_registrar(PDO $pdo, int $tecnicoId, float $lat, float $lng, ?int $precision = null, string $fuente = 'app', ?string $ts = null): void
{
    if ($tecnicoId <= 0 || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
        return;
    }
    $ts = $ts ?: tec_now();
    $pdo->prepare('INSERT INTO tec_posiciones (tecnico_id, ts, lat, lng, precision_m, fuente) VALUES (:t, :ts, :la, :ln, :p, :f)')
        ->execute([':t' => $tecnicoId, ':ts' => $ts, ':la' => $lat, ':ln' => $lng, ':p' => $precision, ':f' => $fuente]);
    $pdo->prepare('UPDATE tec_tecnicos SET last_lat = :la, last_lng = :ln, last_pos_at = :ts, last_pos_fuente = :f WHERE id = :t AND (last_pos_at IS NULL OR last_pos_at <= :ts2)')
        ->execute([':la' => $lat, ':ln' => $lng, ':ts' => $ts, ':f' => $fuente, ':t' => $tecnicoId, ':ts2' => $ts]);
}

/* ───────────────────────── Log ───────────────────────── */

function tec_log(PDO $pdo, string $entidad, ?int $entidadId, string $accion, string $detalle = '', ?int $tecnicoId = null): void
{
    try {
        $pdo->prepare('INSERT INTO tec_log (ts, usuario_id, tecnico_id, entidad, entidad_id, accion, detalle) VALUES (:ts, :u, :t, :e, :eid, :a, :d)')
            ->execute([':ts' => tec_now(), ':u' => tec_user_id() ?: null, ':t' => $tecnicoId, ':e' => $entidad, ':eid' => $entidadId, ':a' => $accion, ':d' => mb_substr($detalle, 0, 2000)]);
    } catch (Throwable $e) {
        error_log('[tecnicos] log: ' . $e->getMessage());
    }
}

/* ───────────────────────── Ficheros ───────────────────────── */

/** Carpeta persistente de subidas del módulo (fuera del paquete). */
function tec_upload_dir(string $area): string
{
    if (function_exists('app_module_upload_dir')) {
        $d = (string) app_module_upload_dir(TEC_SLUG, $area);
    } else {
        $d = sys_get_temp_dir() . '/huerta_erp_uploads/' . $area;
    }
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return rtrim($d, '/');
}

/**
 * Guarda un fichero subido ($_FILES[campo]) validando tamaño y tipo.
 * Devuelve ['ruta'=>relativa al área, 'nombre'=>, 'mime'=>] o lanza RuntimeException.
 * $tipos: lista de mimes admitidos.
 */
function tec_guardar_subida(array $file, string $area, array $tipos, int $maxBytes = 10485760): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? '')) && !is_file((string) ($file['tmp_name'] ?? ''))) {
        throw new RuntimeException('No se recibió el fichero.');
    }
    if ((int) $file['size'] > $maxBytes) {
        throw new RuntimeException('El fichero supera el tamaño máximo (' . round($maxBytes / 1048576) . ' MB).');
    }
    $mime = function_exists('mime_content_type') ? (string) mime_content_type((string) $file['tmp_name']) : (string) ($file['type'] ?? '');
    if (!in_array($mime, $tipos, true)) {
        throw new RuntimeException('Tipo de fichero no admitido (' . $mime . ').');
    }
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $ext = preg_match('/^[a-z0-9]{1,5}$/', $ext) ? $ext : 'bin';
    $sub = date('Y/m');
    $dir = tec_upload_dir($area) . '/' . $sub;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $nombre = bin2hex(random_bytes(12)) . '.' . $ext;
    $dest = $dir . '/' . $nombre;
    if (!@move_uploaded_file((string) $file['tmp_name'], $dest) && !@rename((string) $file['tmp_name'], $dest)) {
        throw new RuntimeException('No se pudo guardar el fichero.');
    }
    return ['ruta' => $sub . '/' . $nombre, 'nombre' => mb_substr((string) $file['name'], 0, 190), 'mime' => $mime];
}

/** Ruta absoluta segura de un fichero del área (evita traversal). */
function tec_ruta_subida(string $area, string $rel): ?string
{
    if (!preg_match('#^\d{4}/\d{2}/[a-f0-9]{24}\.[a-z0-9]{1,5}$#', $rel)) {
        return null;
    }
    $p = tec_upload_dir($area) . '/' . $rel;
    return is_file($p) ? $p : null;
}

/** Guarda una imagen en base64 (data URL de canvas: firma). */
function tec_guardar_dataurl(string $dataUrl, string $area): array
{
    if (!preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
        throw new RuntimeException('Imagen no válida.');
    }
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) > 3145728) {
        throw new RuntimeException('Imagen no válida o demasiado grande.');
    }
    $ext = $m[1] === 'png' ? 'png' : 'jpg';
    $sub = date('Y/m');
    $dir = tec_upload_dir($area) . '/' . $sub;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $nombre = bin2hex(random_bytes(12)) . '.' . $ext;
    file_put_contents($dir . '/' . $nombre, $bin);
    return ['ruta' => $sub . '/' . $nombre, 'nombre' => 'firma.' . $ext, 'mime' => 'image/' . ($ext === 'png' ? 'png' : 'jpeg')];
}

/** ¿Está el esquema instalado? Las vistas muestran aviso en vez de fatal si no. */
function tec_schema_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT 1 FROM tec_orden_partidas LIMIT 1');
        $pdo->query('SELECT 1 FROM tec_vehiculo_jornadas LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}
