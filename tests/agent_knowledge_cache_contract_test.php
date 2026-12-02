<?php
declare(strict_types=1);

/**
 * /agent/knowledge entra en la cache de descubrimiento de AgentResource.
 *
 * A diferencia de los otros cinco endpoints de descubrimiento, este acepta
 * parametros (`sections`, `include_changes`, `since`) y rinde el nombre del
 * agente, asi que su clave tiene que llevarlos. La prueba exige dos cosas:
 * que la regla de clave siga siendo UNA sola -la del helper que ya existia- y
 * que el aislamiento se demuestre forzando el orden peligroso, es decir con la
 * peticion A calentando una cache compartida y la peticion B pidiendo justo
 * despues.
 */

$root = dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$source = (string) file_get_contents($root . '/api/resources/AgentResource.php');

// --- Contrato estatico -----------------------------------------------------

$assert(
    str_contains($source, "\$this->descubrimientoCacheado(\n                'knowledge',"),
    '/agent/knowledge se sirve a traves del helper de descubrimiento cacheado.'
);

$knowledgeStart = strpos($source, 'public function knowledgeDocument(): never');
$knowledgeEnd = strpos($source, 'public function knowledgeSection(');
$assert(
    $knowledgeStart !== false && $knowledgeEnd !== false && $knowledgeEnd > $knowledgeStart,
    'El cuerpo de knowledgeDocument() es localizable para inspeccionarlo.'
);
$knowledgeBody = ($knowledgeStart !== false && $knowledgeEnd !== false && $knowledgeEnd > $knowledgeStart)
    ? substr($source, $knowledgeStart, $knowledgeEnd - $knowledgeStart)
    : '';
$scopePos = strpos($knowledgeBody, 'Auth::requireScope');
$cachePos = strpos($knowledgeBody, 'descubrimientoCacheado');
$assert(
    $scopePos !== false && $cachePos !== false && $scopePos < $cachePos,
    'Auth::requireScope() corre ANTES de consultar la cache.'
);
$assert(
    str_contains($knowledgeBody, "\$options + ['agent_name' => RequestContext::agentName()]"),
    'La variante de clave lleva los parametros de la peticion y el nombre de agente que la respuesta rinde.'
);
$assert(
    str_contains($knowledgeBody, "'sections' => (string) (\$_GET['sections'] ?? '')")
        && str_contains($knowledgeBody, "'include_changes' =>")
        && str_contains($knowledgeBody, "'since' => (string) (\$_GET['since'] ?? '')"),
    'Los tres parametros que cambian la respuesta son los que entran en la variante.'
);

// Una sola regla de clave en todo el recurso: si aparecen dos, la serie ha
// reintroducido la divergencia que vino a retirar.
$assert(
    substr_count($source, "'agent:' . \$recurso") === 1
        && substr_count($source, 'StaleResponseCache::remember') === 1,
    'Existe una unica regla de clave de cache en AgentResource.'
);

// --- Contrato funcional ----------------------------------------------------

if (!class_exists(\App\Api\Resources\AgentResource::class, false)) {
    require_once $root . '/config.php';
}

final class AgentKnowledgeCacheTestStore
{
    /** @var array<string, mixed> */
    public array $entries = [];
    /** @var array<int, string> */
    public array $reads = [];

    public function get(string $key, mixed $default = null): mixed
    {
        $this->reads[] = $key;
        return $this->entries[$key] ?? $default;
    }

    public function set(string $key, mixed $value, int $ttl = 0): bool
    {
        $this->entries[$key] = $value;
        return true;
    }

    /** @return array<int, string> */
    public function keys(): array
    {
        return array_keys($this->entries);
    }
}

if (!function_exists('app_cache')) {
    function app_cache(): AgentKnowledgeCacheTestStore
    {
        static $store = null;
        if (!$store instanceof AgentKnowledgeCacheTestStore) {
            $store = new AgentKnowledgeCacheTestStore();
        }
        return $store;
    }
}

$store = app_cache();
if (!$store instanceof AgentKnowledgeCacheTestStore) {
    echo '[SKIP] app_cache() ya estaba definido por otro contexto; se omite la parte funcional.' . PHP_EOL;
    echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
    exit($failures > 0 ? 1 : 0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$key1 = ['id' => 7, 'scopes' => ['knowledge:read', 'agent:read']];
$key2 = ['id' => 9, 'scopes' => ['agent:read']];

$resource1 = new \App\Api\Resources\AgentResource($pdo, $key1);
$resource2 = new \App\Api\Resources\AgentResource($pdo, $key2);

$method = new ReflectionMethod(\App\Api\Resources\AgentResource::class, 'descubrimientoCacheado');
$method->setAccessible(true);

$calls = 0;
$ask = static function (object $resource, string $recurso, array $variante, string $marca) use ($method, &$calls): array {
    return (array) $method->invoke(
        $resource,
        $recurso,
        static function () use ($marca, &$calls): array {
            $calls++;
            return ['marca' => $marca];
        },
        $variante
    );
};

// 1. Sin variante la clave es, byte a byte, la que el helper ya producia.
$store->entries = [];
$ask($resource1, 'capabilities', [], 'k1-capabilities');
$scopesOrdenados = $key1['scopes'];
sort($scopesOrdenados);
$claveHistorica = 'agent:capabilities:7:' . hash('sha256', implode('|', $scopesOrdenados));
$assert(
    $store->keys() === [$claveHistorica],
    'Un recurso sin parametros conserva su clave historica byte a byte.'
);

// 2. Dos api keys, orden peligroso: la 1 calienta la cache y la 2 pide justo
//    despues. Cada una recibe su propia respuesta.
$store->entries = [];
$r1 = $ask($resource1, 'knowledge', ['sections' => '', 'include_changes' => false, 'since' => '', 'agent_name' => 'uno'], 'respuesta-de-la-key-1');
$r2 = $ask($resource2, 'knowledge', ['sections' => '', 'include_changes' => false, 'since' => '', 'agent_name' => 'dos'], 'respuesta-de-la-key-2');
$assert($r1['marca'] === 'respuesta-de-la-key-1', 'La primera api key recibe su propia respuesta.');
$assert($r2['marca'] === 'respuesta-de-la-key-2', 'La segunda api key NO recibe la respuesta calentada por la primera.');
$assert(count($store->keys()) === 2, 'Cada api key ocupa su propia entrada de cache.');

// 3. Misma api key, `sections` distinto: tampoco se cruzan.
$store->entries = [];
$a = $ask($resource1, 'knowledge', ['sections' => '', 'include_changes' => false, 'since' => '', 'agent_name' => 'uno'], 'todas-las-secciones');
$b = $ask($resource1, 'knowledge', ['sections' => 'tenant_working_rules', 'include_changes' => false, 'since' => '', 'agent_name' => 'uno'], 'una-seccion');
$assert($a['marca'] === 'todas-las-secciones', 'La peticion sin sections recibe su propia respuesta.');
$assert($b['marca'] === 'una-seccion', 'Una peticion con sections NO recibe la respuesta de otra.');

// 4. Misma api key, `since` / `include_changes` distintos: tampoco se cruzan.
$store->entries = [];
$c = $ask($resource1, 'knowledge', ['sections' => '', 'include_changes' => true, 'since' => '2026-01-01T00:00:00Z', 'agent_name' => 'uno'], 'desde-enero');
$d = $ask($resource1, 'knowledge', ['sections' => '', 'include_changes' => true, 'since' => '2026-06-01T00:00:00Z', 'agent_name' => 'uno'], 'desde-junio');
$e = $ask($resource1, 'knowledge', ['sections' => '', 'include_changes' => false, 'since' => '', 'agent_name' => 'uno'], 'sin-cambios');
$assert($c['marca'] === 'desde-enero', 'La peticion con since=enero recibe su propia respuesta.');
$assert($d['marca'] === 'desde-junio', 'Un since distinto NO recibe la respuesta del anterior.');
$assert($e['marca'] === 'sin-cambios', 'include_changes distinto NO recibe la respuesta del anterior.');
$assert(count($store->keys()) === 3, 'Cada combinacion de parametros ocupa su propia entrada.');

// 5. Mismo agente y mismos parametros: la cache sirve, no se reconstruye.
$store->entries = [];
$calls = 0;
$variante = ['sections' => '', 'include_changes' => false, 'since' => '', 'agent_name' => 'uno'];
$primera = $ask($resource1, 'knowledge', $variante, 'construida-una-vez');
$segunda = $ask($resource1, 'knowledge', $variante, 'no-deberia-reconstruirse');
$assert($calls === 1, 'Una peticion identica repetida se sirve de cache sin reconstruir el documento.');
$assert($segunda['marca'] === 'construida-una-vez', 'La repeticion devuelve el documento ya construido.');

// 6. El orden en que se escribe la variante no puede generar dos entradas del
//    mismo estado.
$store->entries = [];
$ask($resource1, 'knowledge', ['sections' => 'a', 'since' => '', 'include_changes' => false, 'agent_name' => 'uno'], 'x');
$ask($resource1, 'knowledge', ['agent_name' => 'uno', 'include_changes' => false, 'since' => '', 'sections' => 'a'], 'y');
$assert(count($store->keys()) === 1, 'Una variante reordenada produce la misma clave.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
