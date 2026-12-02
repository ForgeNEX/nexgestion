<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\PortalSession;
use App\Api\Response;
use App\Api\StaffSession;
use App\Auth\GoogleIdentity;
use App\Auth\MobileGoogleLogin;
use PDO;

final class MobileGoogleAuthResource
{
    public function __construct(private PDO $pdo, private array $apiKey) {}

    public function start(string $audience): never
    {
        $body = $this->body();
        try {
            $result = MobileGoogleLogin::start($this->pdo, $audience, (string) ($body['intent'] ?? ''), (string) ($body['code_challenge'] ?? ''));
        } catch (\InvalidArgumentException $error) {
            Response::validation($error->getMessage());
        }
        if (!($result['ok'] ?? false)) Response::error((string) ($result['error'] ?? 'No se pudo iniciar Google.'), 503);
        Response::ok(['authorize_url' => (string) $result['authorize_url']], 'Redirigiendo a Google');
    }

    public function complete(string $audience): never
    {
        $body = $this->body();
        $intent = (string) ($body['intent'] ?? '');
        $record = MobileGoogleLogin::consume($audience, $intent, (string) ($body['code_verifier'] ?? ''));
        if ($record === null) Response::unauthorized('El acceso Google ha caducado o no corresponde a este dispositivo.');
        $identity = is_array($record['identity'] ?? null) ? $record['identity'] : [];
        if ($audience === 'staff') {
            $userId = $this->resolveStaff($identity, $record);
            $session = StaffSession::loginGoogle($this->pdo, $this->apiKey, $userId, (string) ($body['otp'] ?? ''));
        } else {
            $clientId = $this->resolveClient($identity);
            $session = PortalSession::loginGoogle($this->pdo, $clientId, (string) ($body['otp'] ?? ''));
        }
        MobileGoogleLogin::finish($intent);
        Response::ok($session, 'Sesión Google iniciada');
    }

    /** @return array<string,mixed> */
    private function body(): array { $raw = json_decode((string) file_get_contents('php://input'), true); return is_array($raw) ? $raw : []; }

    /** @param array<string,mixed> $identity @param array<string,mixed> $record */
    private function resolveStaff(array $identity, array $record): int
    {
        $link = GoogleIdentity::find($this->pdo, 'staff', (string) ($identity['sub'] ?? ''));
        if (!$link && !empty($record['bootstrap_staff']) && hash_equals((string) ($record['bootstrap_email'] ?? ''), strtolower(trim((string) ($identity['email'] ?? ''))))) {
            $stmt = $this->pdo->prepare('SELECT id FROM users WHERE LOWER(email)=LOWER(:email) LIMIT 1'); $stmt->execute([':email' => $record['bootstrap_email']]);
            $userId = (int) ($stmt->fetchColumn() ?: 0);
            if ($userId > 0 && (GoogleIdentity::link($this->pdo, 'staff', $userId, $identity)['ok'] ?? false)) $link = ['local_id' => $userId];
        }
        if (!$link) Response::forbidden('Esta cuenta Google no está vinculada a un usuario interno de este CRM. Entra primero con contraseña y vincúlala desde Mi perfil.');
        return (int) $link['local_id'];
    }

    /** @param array<string,mixed> $identity */
    private function resolveClient(array $identity): int
    {
        $link = GoogleIdentity::find($this->pdo, 'client', (string) ($identity['sub'] ?? ''));
        if ($link) return (int) $link['local_id'];
        $email = strtolower(trim((string) ($identity['email'] ?? '')));
        $stmt = $this->pdo->prepare("SELECT a.client_id FROM client_portal_accounts a INNER JOIN clients c ON c.id=a.client_id WHERE LOWER(a.login_email)=LOWER(:email) AND a.is_active=1 AND c.client_type='persona' AND c.lifecycle_stage='cliente'"); $stmt->execute([':email' => $email]); $matches = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($matches) > 1) Response::forbidden('Hay varias cuentas de portal para este correo. Contacta con soporte.');
        if (count($matches) === 0) {
            if (!GoogleIdentity::clientSignupEnabled($this->pdo)) Response::forbidden('No existe una cuenta de portal habilitada para este correo.');
            $name = trim((string) ($identity['name'] ?? '')) ?: $email;
            $this->pdo->beginTransaction();
            try {
                $this->pdo->prepare("INSERT INTO clients (name,first_name,client_type,lifecycle_stage,email,country) VALUES (:name,:first_name,'persona','cliente',:email,'España')")->execute([':name' => $name, ':first_name' => $name, ':email' => $email]);
                $clientId = (int) $this->pdo->lastInsertId();
                $this->pdo->prepare('INSERT INTO client_portal_accounts (client_id,login_email,password_hash,is_active,created_at,updated_at) VALUES (:id,:email,:hash,1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([':id' => $clientId, ':email' => $email, ':hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
                $this->pdo->commit();
            } catch (\Throwable) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); Response::error('No se pudo crear la cuenta de cliente.', 409); }
        } else $clientId = (int) $matches[0]['client_id'];
        if (!(GoogleIdentity::link($this->pdo, 'client', $clientId, $identity)['ok'] ?? false)) Response::error('No se pudo vincular la identidad Google.', 409);
        return $clientId;
    }
}
