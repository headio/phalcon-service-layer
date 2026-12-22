<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Cache;

/**
 * A record that can be part of a cache key, like a Rails model's
 * cache_key and cache_version: the key names the record, the version
 * changes whenever the record does.
 */
interface CacheableInterface
{
    /**
     * Return the record's part of a cache key, e.g. "user.5".
     */
    public function getCacheKey(): string;

    /**
     * Return a value that changes whenever the record changes, e.g. its
     * modification time.
     */
    public function getCacheVersion(): string;
}
