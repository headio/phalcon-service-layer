<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Cache;

use Closure;
use DateInterval;

/**
 * A cache with readable, named keys and versioned entries, after Rails'
 * Rails.cache.fetch.
 *
 * A key is built from parts: strings, numbers and CacheableInterface
 * records, e.g. [$user, 'roles'] is "user.5.roles". An entry is stored
 * with a version; reading it under a different version is a miss, and
 * the new value overwrites the same key. The version combines:
 *
 * - the cache version of each record in the key, so data derived from a
 *   record refreshes when the record changes;
 * - the generation of each model class in $dependsOn, so query results
 *   refresh when any record of those models changes.
 */
interface StoreInterface
{
    /**
     * Return the cached value for the key, or call $callback, cache what
     * it returns and return that.
     *
     * @param string|int|CacheableInterface|array<string|int|CacheableInterface> $key
     * @param list<class-string> $dependsOn model classes whose changes invalidate the entry
     * @param int|null $raceConditionTtl stampede protection, like Rails'
     *     race_condition_ttl: once the entry expires, the first caller
     *     extends it by this many seconds and recomputes it, while other
     *     callers are served the expired value meanwhile. Null uses the
     *     store's default; 0 turns it off.
     * @param bool $force recompute the value and overwrite the entry even if
     *     it's fresh, like Rails' `force: true`
     * @param string|null $version a version of your own, added to the entry's,
     *     e.g. QueryRepository::collectionVersion() for a query's records
     */
    public function fetch(
        string|int|CacheableInterface|array $key,
        Closure $callback,
        DateInterval|int|null $ttl = null,
        array $dependsOn = [],
        ?int $raceConditionTtl = null,
        bool $force = false,
        ?string $version = null,
    ): mixed;

    /**
     * Fetch several entries at once, like Rails' fetch_multi: return each
     * key's cached value, calling $callback with the parts of each key that
     * isn't cached (or no longer fresh) and caching what it returns.
     *
     * The entries are read with one getMultiple() call, which Phalcon's
     * Redis adapter sends as one MGET, and the missing ones written with
     * one setMultiple() call. $ttl and $dependsOn apply to every entry;
     * each entry's version also covers the records in its own key.
     *
     * @param list<string|int|CacheableInterface|array<string|int|CacheableInterface>> $keys
     * @param Closure(array<string|int|CacheableInterface>): mixed $callback
     * @param list<class-string> $dependsOn model classes whose changes invalidate the entries
     * @return array<string, mixed> each value by its key, e.g. "user.5.roles", in the order of $keys
     */
    public function fetchMulti(
        array $keys,
        Closure $callback,
        DateInterval|int|null $ttl = null,
        array $dependsOn = [],
    ): array;

    /**
     * Remove the entry for the key.
     *
     * @param string|int|CacheableInterface|array<string|int|CacheableInterface> $key
     */
    public function delete(string|int|CacheableInterface|array $key): bool;

    /**
     * Return the key that the parts build, e.g. "user.5.roles".
     *
     * @param string|int|CacheableInterface|array<string|int|CacheableInterface> $key
     */
    public function key(string|int|CacheableInterface|array $key): string;

    /**
     * Start a new generation for each model class, invalidating every
     * entry that depends on it.
     *
     * @param class-string ...$models
     */
    public function touch(string ...$models): void;
}
