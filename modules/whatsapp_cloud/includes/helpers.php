<?php
/**
 * whatsapp · Helpers de negocio compartidos por vistas y acciones.
 * Requiere que $pdo (PDO) ya exista en el ámbito que incluye este fichero
 * (lo aporta el core real vía _guard.php, o el propio public/webhook.php).
 * Todas las funciones son idempotentes/defensivas: no asumen que el core
 * expone helpers que no están documentados (ver whatsapp/README.md, sección
 * "Límites de integración conocidos").
 */

if (!function_exists('wa_current_user_id')) {
    function wa_current_user_id(): int {
        return (int) ($GLOBALS['current_user_id'] ?? 0);
    }
}

if (!function_exists('wa_settings')) {
    /** @return array<string,string> */
    function wa_settings(PDO $pdo): array {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cache = [];
        try {
            $stmt = $pdo->query('SELECT clave, valor FROM wa_ajustes');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cache[$row['clave']] = (string) $row['valor'];
            }
        } catch (Throwable $e) { $cache = []; }
        return $cache;
    }
}

if (!function_exists('wa_setting')) {
    function wa_setting(PDO $pdo, string $key, string $default = ''): string {
        $s = wa_settings($pdo);
        return array_key_exists($key, $s) ? $s[$key] : $default;
    }
}

if (!function_exists('wa_set_setting')) {
    function wa_set_setting(PDO $pdo, string $key, string $value): void {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare('INSERT INTO wa_ajustes (clave, valor) VALUES (:k, :v)
                ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor');
        } else {
            $stmt = $pdo->prepare('INSERT INTO wa_ajustes (clave, valor) VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
        }
        $stmt->execute(['k' => $key, 'v' => $value]);
    }
}

if (!function_exists('wa_normalize_phone')) {
    /** A formato E.164 sin espacios para guardar/buscar: +34600000000 */
    function wa_normalize_phone(string $raw): string {
        $raw = trim($raw);
        $plus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '') return '';
        if (!$plus) {
            // Sin prefijo internacional: asumir España si son 9 dígitos.
            if (strlen($digits) === 9) { $digits = '34' . $digits; }
        }
        return '+' . ltrim($digits, '+');
    }
}

if (!function_exists('wa_format_phone')) {
    /** A formato legible: +34 600 00 00 00 */
    function wa_format_phone(string $e164): string {
        $e164 = wa_normalize_phone($e164);
        if ($e164 === '') return '';
        $digits = ltrim($e164, '+');
        // Prefijo de país: 1-3 dígitos heurístico (34, 1, 351, 44, 52...).
        $cc = substr($digits, 0, 2);
        $rest = substr($digits, 2);
        if (strlen($rest) < 6) { $cc = substr($digits, 0, 1); $rest = substr($digits, 1); }
        $chunks = [];
        if (strlen($rest) % 2 === 1) {
            // Longitud impar (p.ej. 9 dígitos de móvil español): primer grupo de 3, resto en pares.
            $chunks[] = substr($rest, 0, 3);
            $rest = substr($rest, 3);
        }
        $chunks = array_merge($chunks, str_split($rest, 2));
        return '+' . $cc . ' ' . implode(' ', $chunks);
    }
}

if (!function_exists('wa_iniciales')) {
    function wa_iniciales(string $nombre): string {
        $nombre = trim($nombre);
        if ($nombre === '') return '?';
        $parts = preg_split('/\s+/', $nombre);
        $ini = mb_strtoupper(mb_substr($parts[0], 0, 1));
        if (count($parts) > 1) { $ini .= mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)); }
        return $ini;
    }
}

if (!function_exists('wa_fecha_relativa')) {
    function wa_fecha_relativa(?string $ts): string {
        if (!$ts) return '';
        $t = strtotime($ts);
        if (!$t) return '';
        $hoy = date('Y-m-d');
        $dia = date('Y-m-d', $t);
        if ($dia === $hoy) return date('H:i', $t);
        if ($dia === date('Y-m-d', strtotime('-1 day'))) return 'Ayer';
        if ($t > strtotime('-6 days')) {
            $dias = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
            return $dias[(int) date('w', $t)];
        }
        return date('d/m/Y', $t);
    }
}

if (!function_exists('wa_current_agent')) {
    /** @return array{rol:string,ve_todas:bool,activo:bool,registrado:bool} */
    function wa_current_agent(PDO $pdo, int $userId): array {
        if ($userId <= 0) return ['rol' => 'lectura', 've_todas' => false, 'activo' => false, 'registrado' => false];
        $stmt = $pdo->prepare('SELECT rol, ve_todas, activo FROM wa_agentes WHERE usuario_id = :u');
        $stmt->execute(['u' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            // No registrado explícitamente en Ajustes > Agentes: acceso de solo lectura por defecto.
            return ['rol' => 'lectura', 've_todas' => false, 'activo' => true, 'registrado' => false];
        }
        return [
            'rol' => (string) $row['rol'],
            've_todas' => (bool) (int) $row['ve_todas'],
            'activo' => (bool) (int) $row['activo'],
            'registrado' => true,
        ];
    }
}

if (!function_exists('wa_visibility_sql')) {
    /**
     * Fragmento SQL + params para restringir conversaciones visibles al agente actual.
     * @return array{sql:string,params:array<string,mixed>}
     */
    function wa_visibility_sql(PDO $pdo, int $userId, string $alias = 'c'): array {
        $agent = wa_current_agent($pdo, $userId);
        if ($agent['rol'] === 'admin' || $agent['ve_todas']) {
            return ['sql' => '1=1', 'params' => []];
        }
        return ['sql' => "({$alias}.agente_id = :vis_user OR {$alias}.agente_id IS NULL)", 'params' => ['vis_user' => $userId]];
    }
}

if (!function_exists('wa_notify')) {
    function wa_notify(PDO $pdo, ?int $userId, string $message, string $type = 'info', ?string $href = null, array $meta = []): void {
        if (function_exists('core_notify')) {
            try { core_notify($userId, $message, $type, $href, $meta); return; } catch (Throwable $e) {}
        }
        // Sin sistema de notificaciones disponible (preview/entorno sin core real): no-op silencioso.
    }
}

if (!function_exists('wa_notify_admins')) {
    function wa_notify_admins(PDO $pdo, string $message, string $type = 'warning', ?string $href = null, array $meta = []): void {
        try {
            $stmt = $pdo->query("SELECT usuario_id FROM wa_agentes WHERE rol = 'admin' AND activo = 1");
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                wa_notify($pdo, (int) $uid, $message, $type, $href, $meta);
            }
        } catch (Throwable $e) {}
    }
}

if (!function_exists('wa_ensure_contacto')) {
    function wa_ensure_contacto(PDO $pdo, string $telefonoRaw, ?string $nombrePerfil = null, ?string $nombre = null): int {
        $tel = wa_normalize_phone($telefonoRaw);
        $stmt = $pdo->prepare('SELECT id FROM wa_contactos WHERE telefono = :t');
        $stmt->execute(['t' => $tel]);
        $id = (int) $stmt->fetchColumn();
        $now = date('Y-m-d H:i:s');
        if ($id > 0) {
            $sets = ['ultima_vez = :now'];
            $params = ['now' => $now, 'id' => $id];
            if ($nombrePerfil) { $sets[] = 'nombre_perfil_wa = :np'; $params['np'] = $nombrePerfil; }
            $pdo->prepare('UPDATE wa_contactos SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
            return $id;
        }
        $stmt = $pdo->prepare('INSERT INTO wa_contactos (telefono, nombre, nombre_perfil_wa, primera_vez, ultima_vez, num_conversaciones, creado_en)
            VALUES (:t, :n, :np, :now1, :now2, 0, :now3)');
        $stmt->execute(['t' => $tel, 'n' => $nombre ?: $nombrePerfil, 'np' => $nombrePerfil, 'now1' => $now, 'now2' => $now, 'now3' => $now]);
        return (int) $pdo->lastInsertId();
    }
}

if (!function_exists('wa_ensure_conversacion')) {
    /** Devuelve la conversación abierta/pendiente del contacto, o crea una (reabre si estaba resuelta y llega mensaje nuevo). */
    function wa_ensure_conversacion(PDO $pdo, int $contactoId, bool $reabrirSiResuelta = true): int {
        $stmt = $pdo->prepare("SELECT id, estado FROM wa_conversaciones WHERE contacto_id = :c AND archivada = 0
            ORDER BY (estado <> 'resuelta') DESC, ultimo_mensaje_en DESC LIMIT 1");
        $stmt->execute(['c' => $contactoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $now = date('Y-m-d H:i:s');
        if ($row && $row['estado'] !== 'resuelta') {
            return (int) $row['id'];
        }
        if ($row && $row['estado'] === 'resuelta' && $reabrirSiResuelta) {
            $id = (int) $row['id'];
            $pdo->prepare("UPDATE wa_conversaciones SET estado = 'abierta', reabierta_veces = reabierta_veces + 1 WHERE id = :id")->execute(['id' => $id]);
            wa_system_message($pdo, $id, 'Conversación reabierta');
            $agenteRow = $pdo->prepare('SELECT agente_id FROM wa_conversaciones WHERE id = :id');
            $agenteRow->execute(['id' => $id]);
            $agenteId = (int) $agenteRow->fetchColumn();
            if ($agenteId > 0) { wa_notify($pdo, $agenteId, 'Un contacto reabrió su conversación de WhatsApp.', 'info'); }
            return $id;
        }
        $stmt = $pdo->prepare('INSERT INTO wa_conversaciones (contacto_id, estado, no_leidos, primer_mensaje_en, creado_en)
            VALUES (:c, :estado, 0, :now1, :now2)');
        $stmt->execute(['c' => $contactoId, 'estado' => 'abierta', 'now1' => $now, 'now2' => $now]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE wa_contactos SET num_conversaciones = num_conversaciones + 1 WHERE id = :c')->execute(['c' => $contactoId]);
        return $id;
    }
}
if (!function_exists('wa_system_message')) {
    function wa_system_message(PDO $pdo, int $conversacionId, string $texto): void {
        $stmt = $pdo->prepare("INSERT INTO wa_mensajes (conversacion_id, direccion, tipo, contenido, estado, creado_en)
            VALUES (:c, 'out', 'system', :txt, 'sent', :now)");
        $stmt->execute(['c' => $conversacionId, 'txt' => $texto, 'now' => date('Y-m-d H:i:s')]);
    }
}

if (!function_exists('wa_touch_conversacion')) {
    /** Actualiza los campos "último mensaje" de la conversación tras insertar un mensaje real (no system). */
    function wa_touch_conversacion(PDO $pdo, int $conversacionId, string $direccion, string $tipo, string $preview): void {
        $now = date('Y-m-d H:i:s');
        $sets = ['ultimo_mensaje_en = :now', 'ultimo_mensaje_preview = :prev', 'ultimo_mensaje_tipo = :tipo', 'ultimo_mensaje_direccion = :dir'];
        $params = ['now' => $now, 'prev' => mb_substr($preview, 0, 180), 'tipo' => $tipo, 'dir' => $direccion, 'id' => $conversacionId];
        if ($direccion === 'in') {
            $sets[] = 'no_leidos = no_leidos + 1';
            $sets[] = 'ventana_24h_expira = :vexp';
            $params['vexp'] = date('Y-m-d H:i:s', strtotime('+24 hours'));
            // Primera respuesta: solo se calcula al enviar un 'out', no aquí.
        } else {
            $stmt = $pdo->prepare('SELECT primera_respuesta_en, primer_mensaje_en FROM wa_conversaciones WHERE id = :id');
            $stmt->execute(['id' => $conversacionId]);
            $c = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if (empty($c['primera_respuesta_en']) && !empty($c['primer_mensaje_en'])) {
                $sets[] = 'primera_respuesta_en = :fr';
                $params['fr'] = $now;
            }
        }
        $pdo->prepare('UPDATE wa_conversaciones SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }
}

if (!function_exists('wa_ventana_24h_abierta')) {
    function wa_ventana_24h_abierta(?string $expira): bool {
        if (!$expira) return false;
        return strtotime($expira) > time();
    }
}

if (!function_exists('wa_puede_enviar_ahora')) {
    function wa_puede_enviar_ahora(PDO $pdo, int $conversacionId): bool {
        $stmt = $pdo->prepare('SELECT ventana_24h_expira FROM wa_conversaciones WHERE id = :id');
        $stmt->execute(['id' => $conversacionId]);
        return wa_ventana_24h_abierta((string) $stmt->fetchColumn());
    }
}

if (!function_exists('wa_dentro_horario')) {
    function wa_dentro_horario(PDO $pdo): bool {
        if (wa_setting($pdo, 'horario_activo', '0') !== '1') return true;
        $dias = array_filter(array_map('trim', explode(',', wa_setting($pdo, 'horario_dias', '1,2,3,4,5'))));
        $hoyIso = (int) date('N'); // 1=lunes .. 7=domingo
        if (!in_array((string) $hoyIso, $dias, true)) return false;
        $ahora = date('H:i');
        return $ahora >= wa_setting($pdo, 'horario_inicio', '09:00') && $ahora <= wa_setting($pdo, 'horario_fin', '19:00');
    }
}
