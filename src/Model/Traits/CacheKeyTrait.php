<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Traits;

use function strtolower;

/**
 * Implements Cache\CacheableInterface for a model, like a Rails model's
 * cache_key and cache_version.
 *
 * - The key is the model's source and primary key: "user.5". A record not
 *   yet saved is "user.new".
 * - The version is the `modified` attribute that TimestampableTrait keeps.
 *   It counts whole seconds, so two changes within one second share a
 *   version; a model that needs finer changes can override
 *   getCacheVersion() with a column of its own. A model without
 *   `modified` has an empty version, so only the key's TTL expires it.
 */
trait CacheKeyTrait
{
    public function getCacheKey(): string
    {
        $id = $this->readAttribute($this->getPrimaryKey());

        return strtolower($this->getSource()) . '.' . ($id ?? 'new');
    }

    public function getCacheVersion(): string
    {
        return (string) $this->readAttribute('modified');
    }
}
