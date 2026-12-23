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
     */
    public function fetch(
        string|int|CacheableInterface|array $key,
        Closure $callback,
        DateInterval|int|null $ttl = null,
        array $dependsOn = [],
        ?int $raceConditionTtl = null,
        bool $force = false,
    ): mixed;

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
