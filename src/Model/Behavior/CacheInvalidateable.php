<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use Headio\Phalcon\ServiceLayer\Exception\RuntimeException;
use Phalcon\Mvc\Model;
use Phalcon\Mvc\ModelInterface;
use Phalcon\Mvc\Model\Behavior;
use Phalcon\Mvc\Model\BehaviorInterface;

/**
 * After a record is saved or deleted, starts a new generation for each
 * model listed under `invalidate`, refreshing the cache store's entries
 * that depend on them. It needs a `cacheStore` service (Cache\Store).
 *
 * Inside a transaction it starts them again once the transaction commits
 * (TouchOnCommit): a reader between the save and the commit could
 * otherwise cache the data being replaced under the new generation.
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

        if (($type !== 'afterDelete' && $type !== 'afterSave') || !$model instanceof Model) {
            return;
        }

        // start a new generation for each model, refreshing every cache
        // store entry that depends on it
        $di = $model->getDI();

        if (!$di->has('cacheStore')) {
            throw new RuntimeException(
                'The CacheInvalidateable behavior needs a "cacheStore" service (Cache\\Store) in the DI container.'
            );
        }

        $store = $di->get('cacheStore');
        $store->touch(...$collection);

        // inside a transaction, again once it commits: a reader between the
        // save and the commit can cache the data being replaced under the
        // generation just started
        $connection = $model->getWriteConnection();

        if ($connection->isUnderTransaction()) {
            TouchOnCommit::add($connection, $store, $collection);
        }
    }
}
