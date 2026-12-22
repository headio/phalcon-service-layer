<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use Phalcon\Mvc\ModelInterface;
use Phalcon\Mvc\Model\Behavior;
use Phalcon\Mvc\Model\BehaviorInterface;

/**
 * After a record is saved or deleted, starts a new generation for each
 * model listed under `invalidate`, refreshing the cache store's entries
 * that depend on them (and the cache manager's queries for them). It uses
 * the `cacheStore` service when one is registered, else `cacheManager`.
 *
 * ```php
 * $this->addBehavior(new CacheInvalidateable(['invalidate' => [Role::class, User::class]]));
 * ```
 */
class CacheInvalidateable extends Behavior implements BehaviorInterface
{
    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function notify(string $type, ModelInterface $model): void
    {
        $collection = $this->getOptions($type)['invalidate'] ?? $this->getOptions()['invalidate'] ?? [];

        if ($type !== 'afterDelete' && $type !== 'afterSave') {
            return;
        }

        // Start a new generation for each model, refreshing every entry that
        // depends on it. The cache store and the cache manager keep model
        // generations under the same keys, so either service will do; the
        // store is preferred, as the cache manager is deprecated.
        $di = $model->getDI();

        if ($di->has('cacheStore')) {
            $di->get('cacheStore')->touch(...$collection);

            return;
        }

        $di->get('cacheManager')->invalidateCache($collection);
    }
}
