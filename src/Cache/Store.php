<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Cache;

use Headio\Phalcon\ServiceLayer\Exception\InvalidArgumentException;
use Phalcon\Cache\AbstractCache;
use Phalcon\Cache\CacheInterface;
use Closure;
use DateInterval;
use DateTimeImmutable;

use function array_key_exists;
use function array_keys;
use function implode;
use function is_array;
use function max;
use function microtime;
use function preg_replace;
use function trim;

/**
 * {@inheritDoc}
 *
 * Phalcon's cache accepts only letters, digits, ".", "-" and "_" in a key,
 * so the parts are joined with "." and other characters are dropped.
 */
class Store implements StoreInterface
{
    /**
     * @param DateInterval|int|null $ttl the default TTL of an entry
     * @param int|null $raceConditionTtl the default stampede protection: for
     *     how many seconds an expired entry may still be served while one
     *     caller recomputes it (see fetch())
     */
    public function __construct(
        private CacheInterface $cache,
        private DateInterval|int|null $ttl = null,
        private ?int $raceConditionTtl = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function fetch(
        string|int|CacheableInterface|array $key,
        Closure $callback,
        DateInterval|int|null $ttl = null,
        array $dependsOn = [],
        ?int $raceConditionTtl = null,
        bool $force = false,
        ?string $version = null,
    ): mixed {
        $parts = is_array($key) ? $key : [$key];
        $name = $this->key($parts);
        $own = $version;
        $version = $this->version($parts, $dependsOn);

        if ($own !== null) {
            $version .= ';' . $own;
        }
        $seconds = $this->seconds($ttl ?? $this->ttl);
        $race = max(0, $raceConditionTtl ?? $this->raceConditionTtl ?? 0);
        // forced: recompute and overwrite, whatever is cached
        $entry = $force ? null : $this->cache->get($name);

        // An entry is [version, data, expires]: Phalcon's storage mangles
        // bare falsy values, the version decides whether the entry still
        // describes the data, and `expires` (absent in entries written
        // before it existed) when it stops being fresh.
        if (
            is_array($entry)
            && array_key_exists('version', $entry)
            && array_key_exists('data', $entry)
            && $entry['version'] === $version
        ) {
            $expires = $entry['expires'] ?? null;

            if ($expires === null || $this->now() < $expires) {
                return $entry['data'];
            }

            // Expired, and kept only for the race window: give the entry a
            // little longer, so callers arriving while this one recomputes
            // are served it instead of all recomputing at once. A changed
            // version never gets here; stale data is served, wrong data
            // isn't.
            if ($race > 0) {
                $this->write($name, $version, $entry['data'], $race, 0);
            }
        }

        $data = $callback();
        $this->write($name, $version, $data, $seconds, $race);

        return $data;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function fetchMulti(
        array $keys,
        Closure $callback,
        DateInterval|int|null $ttl = null,
        array $dependsOn = [],
    ): array {
        $seconds = $this->seconds($ttl ?? $this->ttl);
        // shared by every key, so read once
        $dependencies = $this->dependencyVersions($dependsOn);
        $wanted = [];

        foreach ($keys as $key) {
            $parts = is_array($key) ? $key : [$key];
            $version = implode(';', [...$this->recordVersions($parts), ...$dependencies]);
            $wanted[$this->key($parts)] = [$parts, $version];
        }

        $entries = [];

        foreach ($this->cache->getMultiple(array_keys($wanted)) as $name => $entry) {
            $entries[$name] = $entry;
        }

        $values = [];
        $missed = [];

        foreach ($wanted as $name => [$parts, $version]) {
            $entry = $entries[$name] ?? null;

            if (
                is_array($entry)
                && array_key_exists('version', $entry)
                && array_key_exists('data', $entry)
                && $entry['version'] === $version
                && $this->isFresh($entry['expires'] ?? null)
            ) {
                $values[$name] = $entry['data'];

                continue;
            }

            $values[$name] = $callback($parts);
            $missed[$name] = [
                'version' => $version,
                'data' => $values[$name],
                'expires' => $seconds === null ? null : $this->now() + (float) $seconds,
            ];
        }

        if ($missed !== []) {
            $this->cache->setMultiple($missed, $seconds);
        }

        return $values;
    }

    /**
     * Whether an entry expiring at $expires (null: never) is still fresh.
     */
    private function isFresh(mixed $expires): bool
    {
        return $expires === null || $this->now() < (float) $expires;
    }

    /**
     * Return the current time, in seconds; tests replace it.
     */
    protected function now(): float
    {
        return microtime(true);
    }

    /**
     * Store an entry fresh for $seconds (or until evicted, for null), and
     * kept in the cache $race seconds longer for stampede protection.
     */
    private function write(string $name, string $version, mixed $data, ?int $seconds, int $race): void
    {
        $this->cache->set(
            $name,
            [
                'version' => $version,
                'data' => $data,
                'expires' => $seconds === null ? null : $this->now() + (float) $seconds,
            ],
            $seconds === null ? null : $seconds + $race,
        );
    }

    /**
     * Return a TTL in seconds, or null for none.
     */
    private function seconds(DateInterval|int|null $ttl): ?int
    {
        if ($ttl instanceof DateInterval) {
            $now = new DateTimeImmutable('@0');

            return $now->add($ttl)->getTimestamp();
        }

        return $ttl;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function delete(string|int|CacheableInterface|array $key): bool
    {
        return $this->cache->delete($this->key($key));
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidArgumentException when the parts build an empty key
     */
    #[\Override]
    public function key(string|int|CacheableInterface|array $key): string
    {
        $segments = [];

        foreach (is_array($key) ? $key : [$key] as $part) {
            $segment = $part instanceof CacheableInterface
                ? $part->getCacheKey()
                : (string) $part;
            // namespace separators and other punctuation become dots
            $segment = preg_replace('/[\\\\\/:\s]+/', '.', $segment) ?? '';
            $segment = preg_replace('/[^A-Za-z0-9._-]+/', '', $segment) ?? '';
            $segment = trim(preg_replace('/\.{2,}/', '.', $segment) ?? '', '.');

            if ($segment !== '') {
                $segments[] = $segment;
            }
        }

        if ($segments === []) {
            throw new InvalidArgumentException('A cache key needs at least one non-empty part.');
        }

        return implode('.', $segments);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function touch(string ...$models): void
    {
        foreach ($models as $model) {
            $this->setForever($this->generationKey($model), microtime(true));
        }
    }

    /**
     * Return the generation of a model class, starting one if there is
     * none yet.
     */
    private function generation(string $model): string
    {
        $key = $this->generationKey($model);

        if (!$this->cache->has($key)) {
            $this->setForever($key, microtime(true));
        }

        return (string) $this->cache->get($key);
    }

    /**
     * Store a value without a TTL. Phalcon's caches (AbstractCache) can,
     * through their adapter; any other PSR-16 style cache gets its default
     * TTL, after which a new generation starts, which is safe.
     */
    private function setForever(string $key, mixed $value): void
    {
        if ($this->cache instanceof AbstractCache) {
            $this->cache->getAdapter()->setForever($key, $value);

            return;
        }

        $this->cache->set($key, $value);
    }

    /**
     * The key a model's generation is stored under, built like any other
     * key: "generation.Stub.Domain.Model.Role".
     */
    private function generationKey(string $model): string
    {
        return $this->key(['generation', $model]);
    }

    /**
     * Combine the versions of the records in the key and the generations
     * of the models the entry depends on, readably: e.g.
     * "user.5@r3;generation.Stub.Domain.Model.Role=1734567890.1234".
     *
     * @param array<string|int|CacheableInterface> $parts
     * @param list<class-string> $dependsOn
     */
    private function version(array $parts, array $dependsOn): string
    {
        return implode(';', [...$this->recordVersions($parts), ...$this->dependencyVersions($dependsOn)]);
    }

    /**
     * Return the version of each record among the key's parts.
     *
     * @param array<string|int|CacheableInterface> $parts
     * @return list<string>
     */
    private function recordVersions(array $parts): array
    {
        $versions = [];

        foreach ($parts as $part) {
            if ($part instanceof CacheableInterface) {
                $versions[] = $part->getCacheKey() . '@' . $part->getCacheVersion();
            }
        }

        return $versions;
    }

    /**
     * Return the generation of each model an entry depends on.
     *
     * @param list<class-string> $dependsOn
     * @return list<string>
     */
    private function dependencyVersions(array $dependsOn): array
    {
        $versions = [];

        foreach ($dependsOn as $model) {
            $versions[] = $this->generationKey($model) . '=' . $this->generation($model);
        }

        return $versions;
    }
}
