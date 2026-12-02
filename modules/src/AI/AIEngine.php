<?php
namespace App\AI;

class AIEngine {
    private \PDO $pdo;
    private string $apiKey;
    private string $endpoint = 'https://api.deepseek.com/v1/chat/completions';
    private string $model    = 'deepseek-chat';

    public function __construct(\PDO $pdo) {
        $this->pdo    = $pdo;
        $this->apiKey = $this->resolveApiKey();
    }

    private function resolveApiKey(): string {
        $key = (string)(getenv('DEEPSEEK_API_KEY') ?: ($_ENV['DEEPSEEK_API_KEY'] ?? ''));
        if ($key !== '') return $key;

        try {
            $st = $this->pdo->prepare(
                "SELECT setting_value FROM core_settings WHERE setting_key = 'deepseek_api_key' LIMIT 1"
            );
            $st->execute();
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            if ($row && !empty($row['setting_value'])) return (string)$row['setting_value'];
        } catch (\Throwable $e) {}

        return '';
    }

    public function chatTask(array $messages, string $taskType, array $options = []): array {
        if ($this->apiKey === '') {
            return ['ok' => false, 'error' => 'API key de IA no configurada.', 'content' => ''];
        }

        $payload = json_encode([
            'model'       => $this->model,
            'messages'    => $messages,
            'temperature' => (float)($options['temperature'] ?? 0.7),
            'max_tokens'  => (int)($options['max_tokens'] ?? 1024),
        ], JSON_UNESCAPED_UNICODE);

        $timeout = (int)($options['timeout'] ?? 30);

        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $raw       = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $curlError !== '') {
            error_log('AIEngine cURL error: ' . $curlError);
            return ['ok' => false, 'error' => 'Error de conexión con la IA.', 'content' => ''];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'Respuesta inválida de la IA.', 'content' => ''];
        }

        if ($httpCode !== 200) {
            $msg = (string)($data['error']['message'] ?? 'Error HTTP ' . $httpCode);
            return ['ok' => false, 'error' => $msg, 'content' => ''];
        }

        $content = (string)($data['choices'][0]['message']['content'] ?? '');
        return ['ok' => true, 'error' => null, 'content' => $content];
    }
}
