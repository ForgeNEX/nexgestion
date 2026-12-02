<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Integration;

class ExternalApiClient
{
    /**
     * @param array{
     *   method?:string,
     *   url:string,
     *   query?:array<string, scalar|null>,
     *   headers?:array<string, string>,
     *   json?:array<mixed>|scalar|null,
     *   body?:string|null,
     *   timeout_sec?:int,
     *   connect_timeout_sec?:int,
     *   retries?:int,
     *   retry_on_status?:int[],
     *   verify_ssl?:bool
     * } $request
     * @return array{
     *   ok:bool,
     *   status:int,
     *   body:string,
     *   error:string,
     *   duration_ms:int,
     *   attempts:int,
     *   response_headers:array<string,string>
     * }
     */
    public function request(array $request): array
    {
        $prepared = $this->prepareRequest($request);
        if (isset($prepared['error'])) {
            return $this->errorResult((string) $prepared['error']);
        }

        $attempt = 0;
        $last = $this->errorResult('No ejecutado.');
        do {
            $attempt++;
            $last = $this->performPrepared($prepared);
            $last['attempts'] = $attempt;
            if ($last['ok']) {
                return $last;
            }

            $canRetry = $attempt <= (int) $prepared['retries'];
            $statusRetry = in_array((int) $last['status'], (array) $prepared['retry_on_status'], true);
            if (!$canRetry || (!$statusRetry && $last['error'] === '')) {
                return $last;
            }

            $sleepMs = 250 * (2 ** ($attempt - 1));
            if ($sleepMs > 3000) {
                $sleepMs = 3000;
            }
            usleep($sleepMs * 1000);
        } while (true);
    }

    /**
     * @param array<int, array<string,mixed>> $requests
     * @return array<int, array{
     *   ok:bool,status:int,body:string,error:string,duration_ms:int,attempts:int,response_headers:array<string,string>
     * }>
     */
    public function requestMany(array $requests, int $concurrency = 5): array
    {
        $concurrency = max(1, min(20, $concurrency));
        $preparedList = [];
        $results = [];

        foreach ($requests as $idx => $request) {
            $prepared = $this->prepareRequest($request);
            if (isset($prepared['error'])) {
                $results[$idx] = $this->errorResult((string) $prepared['error']);
                continue;
            }
            $preparedList[$idx] = $prepared;
        }

        if ($preparedList === []) {
            ksort($results);
            return array_values($results);
        }

        $chunks = array_chunk($preparedList, $concurrency, true);
        foreach ($chunks as $chunk) {
            $chunkResults = $this->performMultiChunk($chunk);
            foreach ($chunkResults as $idx => $result) {
                $results[$idx] = $result;
            }
        }

        ksort($results);
        return array_values($results);
    }

    /**
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    private function prepareRequest(array $request): array
    {
        $method = strtoupper(trim((string) ($request['method'] ?? 'GET')));
        $url = trim((string) ($request['url'] ?? ''));
        if ($url === '') {
            return ['error' => 'URL vacia.'];
        }

        $query = is_array($request['query'] ?? null) ? $request['query'] : [];
        if ($query !== []) {
            $qs = http_build_query($query);
            if ($qs !== '') {
                $url .= (str_contains($url, '?') ? '&' : '?') . $qs;
            }
        }

        $headers = is_array($request['headers'] ?? null) ? $request['headers'] : [];
        $body = null;
        if (array_key_exists('json', $request)) {
            $jsonBody = json_encode($request['json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($jsonBody)) {
                return ['error' => 'No se pudo serializar JSON.'];
            }
            $body = $jsonBody;
            if (!isset($headers['Content-Type'])) {
                $headers['Content-Type'] = 'application/json';
            }
        } elseif (array_key_exists('body', $request) && is_string($request['body'])) {
            $body = $request['body'];
        }

        return [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'timeout_sec' => max(1, (int) ($request['timeout_sec'] ?? 30)),
            'connect_timeout_sec' => max(1, (int) ($request['connect_timeout_sec'] ?? 10)),
            'verify_ssl' => !isset($request['verify_ssl']) || (bool) $request['verify_ssl'],
            'retries' => max(0, min(5, (int) ($request['retries'] ?? 1))),
            'retry_on_status' => is_array($request['retry_on_status'] ?? null) ? $request['retry_on_status'] : [408, 425, 429, 500, 502, 503, 504],
        ];
    }

    /**
     * @param array<string,mixed> $prepared
     */
    private function performPrepared(array $prepared): array
    {
        return $this->perform(
            (string) $prepared['method'],
            (string) $prepared['url'],
            (array) $prepared['headers'],
            isset($prepared['body']) && is_string($prepared['body']) ? $prepared['body'] : null,
            (int) $prepared['timeout_sec'],
            (int) $prepared['connect_timeout_sec'],
            (bool) $prepared['verify_ssl']
        );
    }

    /**
     * @param array<int|string, array<string,mixed>> $preparedRequests
     * @return array<int|string, array{
     *   ok:bool,status:int,body:string,error:string,duration_ms:int,attempts:int,response_headers:array<string,string>
     * }>
     */
    private function performMultiChunk(array $preparedRequests): array
    {
        $mh = curl_multi_init();
        $handles = [];
        $meta = [];
        $results = [];

        foreach ($preparedRequests as $idx => $prepared) {
            $responseHeaders = [];
            $start = microtime(true);
            $ch = $this->buildHandle(
                (string) $prepared['method'],
                (string) $prepared['url'],
                (array) $prepared['headers'],
                isset($prepared['body']) && is_string($prepared['body']) ? $prepared['body'] : null,
                (int) $prepared['timeout_sec'],
                (int) $prepared['connect_timeout_sec'],
                (bool) $prepared['verify_ssl'],
                $responseHeaders
            );
            curl_multi_add_handle($mh, $ch);
            $key = (int) $ch;
            $handles[$key] = $ch;
            $meta[$key] = [
                'idx' => $idx,
                'start' => $start,
                'headers_ref' => &$responseHeaders,
            ];
        }

        do {
            $status = curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.5);
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($handles as $key => $ch) {
            $body = curl_multi_getcontent($ch);
            $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = (string) curl_error($ch);
            $duration = (int) ((microtime(true) - (float) $meta[$key]['start']) * 1000);
            $body = is_string($body) ? $body : '';
            $ok = $err === '' && $statusCode >= 200 && $statusCode < 300;

            $results[$meta[$key]['idx']] = [
                'ok' => $ok,
                'status' => $statusCode,
                'body' => $body,
                'error' => $err,
                'duration_ms' => $duration,
                'attempts' => 1,
                'response_headers' => (array) $meta[$key]['headers_ref'],
            ];

            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        return $results;
    }

    private function buildHandle(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $timeout,
        int $connectTimeout,
        bool $verifySsl,
        array &$responseHeaders
    ) {
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $k = strtolower(trim($parts[0]));
                    $v = trim($parts[1]);
                    if ($k !== '') {
                        $responseHeaders[$k] = $v;
                    }
                }
                return strlen($line);
            },
        ]);
        if ($body !== null && $method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        return $ch;
    }

    private function perform(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $timeout,
        int $connectTimeout,
        bool $verifySsl
    ): array {
        $start = microtime(true);
        $responseHeaders = [];
        $ch = $this->buildHandle($method, $url, $headers, $body, $timeout, $connectTimeout, $verifySsl, $responseHeaders);

        $respBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = (string) curl_error($ch);
        curl_close($ch);

        $duration = (int) ((microtime(true) - $start) * 1000);
        $respBody = is_string($respBody) ? $respBody : '';
        $ok = $err === '' && $status >= 200 && $status < 300;

        return [
            'ok' => $ok,
            'status' => $status,
            'body' => $respBody,
            'error' => $err,
            'duration_ms' => $duration,
            'attempts' => 1,
            'response_headers' => $responseHeaders,
        ];
    }

    private function errorResult(string $error): array
    {
        return [
            'ok' => false,
            'status' => 0,
            'body' => '',
            'error' => $error,
            'duration_ms' => 0,
            'attempts' => 0,
            'response_headers' => [],
        ];
    }
}
