<?php
declare(strict_types=1);

use App\Cache\FileCache;
use App\Cache\RedisCache;
use Predis\Client;

require_once dirname(__DIR__) . '/vendor/autoload.php';

final class CacheDeserializationProbe
{
    public static int $wakeupCount = 0;

    public function __wakeup(): void
    {
        self::$wakeupCount++;
    }
}

final class CacheDeserializationFakeRedis extends Client
{
    /** @var array<string, string|null> */
    public array $values = [];

    public function __construct()
    {
    }

    public function get($key)
    {
        return $this->values[(string) $key] ?? null;
    }

    public function mget($keys)
    {
        $result = [];
        foreach ($keys as $key) {
            $result[] = $this->get($key);
        }
        return $result;
    }
}

$assertions = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$assertions, &$failures): void {
    $assertions++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$directory = sys_get_temp_dir() . '/nexgestion-cache-deserialization-' . bin2hex(random_bytes(8));
$warnings = [];
$previousErrorHandler = set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
    $warnings[] = $level . ':' . $message;
    return true;
});

try {
    $fileCache = new FileCache($directory);
    $arrayValue = ['scope' => ['read', 'write'], 'active' => true];
    $assert(
        $fileCache->set('scalar', false)
            && $fileCache->set('array', $arrayValue)
            && $fileCache->get('scalar', 'fallback') === false
            && $fileCache->get('array', null) === $arrayValue,
        'FileCache conserva escalares false y arrays válidos.'
    );

    file_put_contents($directory . '/corrupt.cache', 'a:1:{i:0;s:4:"bad"');
    file_put_contents($directory . '/trailing.cache', 'i:7;trailing');
    file_put_contents($directory . '/incomplete-envelope.cache', serialize(['value' => 'missing expiry']));
    $assert(
        $fileCache->get('corrupt', 'fallback') === 'fallback'
            && $fileCache->get('trailing', 'fallback') === 'fallback'
            && $fileCache->get('incomplete-envelope', 'fallback') === 'fallback',
        'FileCache trata payloads corruptos o sobres incompletos como cache miss.'
    );

    CacheDeserializationProbe::$wakeupCount = 0;
    file_put_contents($directory . '/object.cache', serialize([
        'expiry' => null,
        'value' => new CacheDeserializationProbe(),
    ]));
    $assert(
        $fileCache->get('object', 'fallback') === 'fallback'
            && CacheDeserializationProbe::$wakeupCount === 0,
        'FileCache rechaza objetos serializados sin ejecutar __wakeup().'
    );

    $redisClient = new CacheDeserializationFakeRedis();
    $redisClient->values = [
        'test:scalar' => serialize(false),
        'test:array' => serialize($arrayValue),
        'test:corrupt' => 'a:1:{i:0;s:4:"bad"',
        'test:object' => serialize(new CacheDeserializationProbe()),
    ];
    $redisCache = new RedisCache($redisClient, 'test:');
    CacheDeserializationProbe::$wakeupCount = 0;
    $multiple = $redisCache->getMultiple(['scalar', 'array', 'corrupt', 'object'], 'fallback');
    $assert(
        $redisCache->get('scalar', 'fallback') === false
            && $redisCache->get('array', null) === $arrayValue
            && $redisCache->get('corrupt', 'fallback') === 'fallback'
            && $redisCache->get('object', 'fallback') === 'fallback'
            && $multiple['scalar'] === false
            && $multiple['array'] === $arrayValue
            && $multiple['corrupt'] === 'fallback'
            && $multiple['object'] === 'fallback'
            && CacheDeserializationProbe::$wakeupCount === 0,
        'RedisCache conserva escalares/arrays y rechaza datos corruptos u objetos en get y getMultiple.'
    );
} finally {
    restore_error_handler();
    foreach (glob($directory . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($directory);
}

$assert($warnings === [], 'Los payloads inválidos no emiten warnings durante la lectura de caché.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo 'Cache deserialization security OK (' . $assertions . " assertions).\n";
