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
use Phalcon\Cache\CacheInterface;
use Closure;
use DateInterval;

use function array_key_exists;
use function implode;
use function is_array;
use function microtime;
use function preg_replace;
use function sprintf;
use function trim;

/**
 * {@inheritDoc}
 *
 * Phalcon's cache accepts only letters, digits, ".", "-" and "_" in a key,
 * so the parts are joined with "." and other characters are dropped.
 */
class Store implements StoreInterface
{
    public function __construct(
        private CacheInterface $cache,
        private DateInterval|int|null $ttl = null,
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
    ): mixed {
        $parts = is_array($key) ? $key : [$key];
        $name = $this->key($parts);
        $version = $this->version($parts, $dependsOn);
        $entry = $this->cache->get($name);

        // An entry is [version, data]: Phalcon's storage mangles bare falsy
        // values, and the version decides whether the entry is still fresh.
        if (
            is_array($entry)
            && array_key_exists('version', $entry)
            && array_key_exists('data', $entry)
            && $entry['version'] === $version
        ) {
            return $entry['data'];
        }

        $data = $callback();
        $this->cache->set(
            $name,
            ['version' => $version, 'data' => $data],
            $ttl ?? $this->ttl,
        );

        return $data;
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
            $this->cache->getAdapter()->setForever(
                $this->generationKey($model),
                microtime(true),
            );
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
            $this->cache->getAdapter()->setForever($key, microtime(true));
        }

        return (string) $this->cache->get($key);
    }

    /**
     * The key a model's generation is stored under. It is the key
     * Manager keeps its model versions under, so Manager::invalidateCache()
     * and the CacheInvalidateable behavior start new generations here too.
     */
    private function generationKey(string $model): string
    {
        return preg_replace('/[^a-zA-Z0-9-_.=\s—–-]+/u', '', $model)
            ?? throw new InvalidArgumentException(
                sprintf('Invalid model name "%s" for a cache key.', $model)
            );
    }

    /**
     * Combine the versions of the records in the key and the generations
     * of the models the entry depends on, readably: e.g.
     * "user.5@1734567890;StubDomainModelRole=1734567890.1234".
     *
     * @param array<string|int|CacheableInterface> $parts
     * @param list<class-string> $dependsOn
     */
    private function version(array $parts, array $dependsOn): string
    {
        $versions = [];

        foreach ($parts as $part) {
            if ($part instanceof CacheableInterface) {
                $versions[] = $part->getCacheKey() . '@' . $part->getCacheVersion();
            }
        }

        foreach ($dependsOn as $model) {
            $versions[] = $this->generationKey($model) . '=' . $this->generation($model);
        }

        return implode(';', $versions);
    }
}
