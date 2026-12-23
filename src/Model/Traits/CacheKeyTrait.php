<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Traits;

use function method_exists;
use function property_exists;
use function strtolower;

/**
 * Implements Cache\CacheableInterface for a model, like a Rails model's
 * cache_key and cache_version.
 *
 * - The key is the model's source and primary key: "user.5". A record not
 *   yet saved is "user.new".
 * - The version is the `revision` counter that the Revisionable behavior
 *   keeps, which changes on every save. Without one it is the `modified`
 *   time that TimestampableTrait keeps, which counts whole seconds, so two
 *   changes within one second share a version. A model with neither has an
 *   empty version, so only the key's TTL expires it.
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
        if (property_exists($this, 'revision')) {
            // getRevision() (RevisionableTrait) copes with a failed update
            $revision = method_exists($this, 'getRevision')
                ? $this->getRevision()
                : (int) $this->readAttribute('revision');

            return 'r' . $revision;
        }

        return (string) $this->readAttribute('modified');
    }
}
