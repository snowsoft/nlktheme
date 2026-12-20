<?php

namespace Nlk\Theme\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * CacheTagManager — Redis tag tabanlı granüler cache invalidation.
 *
 * Laravel Cache::tags() üzerine. Fallback olarak tags
 * desteklemeyen sürücülerde prefix tabanlı çalışır.
 *
 * Kullanım:
 *   CacheTagManager::forPage('home', 'tenant_1')->remember('data', fn() => [...]);
 *   CacheTagManager::invalidatePage('home', 'tenant_1');
 *   CacheTagManager::invalidateTenant('tenant_1');
 */
class CacheTagManager
{
    protected bool $tagsSupported;

    public function __construct()
    {
        $driver = config('cache.default', 'file');
        // Redis ve Memcached tag destekler
        $this->tagsSupported = in_array($driver, ['redis', 'memcached'], true);
    }

    // ─── Tag Oluşturma ────────────────────────────────────────────────────

    /**
     * Sayfa + tenant için tag listesi döndürür.
     */
    public function tagsFor(string $type, string ...$parts): array
    {
        $tags = ['theme'];
        foreach ($parts as $part) {
            if ($part !== '') $tags[] = $type . ':' . $part;
        }
        return $tags;
    }

    // ─── Cache İşlemleri ──────────────────────────────────────────────────

    /**
     * Tag'lı cache store.
     *
     * @param  string    $key
     * @param  int       $ttl      Saniye
     * @param  callable  $callback
     * @param  array     $tags
     */
    public function remember(string $key, int $ttl, callable $callback, array $tags = []): mixed
    {
        try {
            if ($this->tagsSupported && !empty($tags)) {
                return Cache::tags($tags)->remember($key, $ttl, $callback);
            }
        } catch (\Throwable $e) {
            Log::debug('CacheTagManager: tags not supported, fallback', ['error' => $e->getMessage()]);
        }

        return Cache::remember($key, $ttl, $callback);
    }

    /**
     * Bir sayfa + tenant için tüm cache'i temizle.
     */
    public function invalidatePage(string $pageKey, string $tenantId = ''): void
    {
        $tags = $this->tagsFor('page', $pageKey, $tenantId);
        $this->flushTags($tags);
        $this->bumpEpoch('page:' . $pageKey . ':' . $tenantId);

        // Fallback: prefix bazlı
        Cache::forget('theme:page:' . $pageKey . ':' . $tenantId);
    }

    /**
     * Bir tenant için tüm theme cache'ini temizle.
     */
    public function invalidateTenant(string $tenantId): void
    {
        $tags = $this->tagsFor('tenant', $tenantId);
        $this->flushTags($tags);
        $this->bumpEpoch('tenant:' . $tenantId);

        Cache::forget('theme_tenant_' . $tenantId);
    }

    /**
     * Belirli bir section tipinin cache'ini temizle.
     */
    public function invalidateSection(string $sectionType, string $tenantId = ''): void
    {
        $tags = $this->tagsFor('section', $sectionType, $tenantId);
        $this->flushTags($tags);
    }

    /**
     * Tüm theme cache'ini temizle.
     */
    public function flushAll(): void
    {
        $this->flushTags(['theme']);
    }

    // ─── Static Factory ───────────────────────────────────────────────────

    /**
     * Sayfa + tenant için tag tabanlı cache store.
     *
     * @return \Illuminate\Cache\TaggedCache
     */
    public static function forPage(string $pageKey, string $tenantId = '')
    {
        try {
            return Cache::tags(['theme', 'page:' . $pageKey, 'tenant:' . $tenantId]);
        } catch (\Throwable $e) {
            return Cache::driver();
        }
    }

    // ─── O(1) Epoch Cache Invalidation (QorKV / Valkey / Redis / File) ────

    /**
     * Returns the current monotonic epoch integer for a namespace (page, category, tenant).
     */
    public function getEpoch(string $namespace): int
    {
        $key = 'theme:epoch:' . $namespace;
        try {
            $val = Cache::get($key);
            if (is_numeric($val) && (int) $val > 0) {
                return (int) $val;
            }
            Cache::forever($key, 1);
            return 1;
        } catch (\Throwable $e) {
            Log::debug('CacheTagManager getEpoch fail-open', ['error' => $e->getMessage()]);
            return 1;
        }
    }

    /**
     * Atomically bumps the epoch for a namespace in O(1), instantly invalidating all versioned keys.
     */
    public function bumpEpoch(string $namespace): int
    {
        $key = 'theme:epoch:' . $namespace;
        try {
            $next = Cache::increment($key);
            if (is_numeric($next) && (int) $next > 0) {
                return (int) $next;
            }
            $next = $this->getEpoch($namespace) + 1;
            Cache::forever($key, $next);
            return $next;
        } catch (\Throwable $e) {
            Log::debug('CacheTagManager bumpEpoch fail-open', ['error' => $e->getMessage()]);
            return 1;
        }
    }

    /**
     * Builds an epoch-versioned cache key so stale entries never need KEYS * scans.
     */
    public function versionedKey(string $namespace, string $key): string
    {
        return sprintf('theme:v%d:%s:%s', $this->getEpoch($namespace), $namespace, $key);
    }

    /**
     * Stores/retrieves a value under an O(1) epoch-versioned key with fail-open resilience.
     */
    public function rememberEpoch(string $namespace, string $key, int $ttl, callable $callback): mixed
    {
        try {
            return Cache::remember($this->versionedKey($namespace, $key), $ttl, $callback);
        } catch (\Throwable $e) {
            Log::debug('CacheTagManager rememberEpoch fail-open', ['error' => $e->getMessage()]);
            return $callback();
        }
    }

    // ─── Internal ─────────────────────────────────────────────────────────

    protected function flushTags(array $tags): void
    {
        try {
            if ($this->tagsSupported) {
                Cache::tags($tags)->flush();
            }
        } catch (\Throwable $e) {
            Log::debug('CacheTagManager flush error', ['tags' => $tags, 'error' => $e->getMessage()]);
        }
    }
}
