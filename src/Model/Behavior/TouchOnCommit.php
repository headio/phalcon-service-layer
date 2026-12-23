<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use Headio\Phalcon\ServiceLayer\Cache\StoreInterface;
use Phalcon\Db\Adapter\AdapterInterface;
use Phalcon\Events\EventInterface;
use Phalcon\Events\EventsAwareInterface;
use Phalcon\Events\Manager as EventsManager;
use Phalcon\Events\ManagerInterface;
use WeakMap;

use function array_keys;

/**
 * Starts new generations for models once the transaction they were saved
 * in commits. CacheInvalidateable moves them on right after the save too,
 * before the commit: a reader in between can cache the data the
 * transaction is replacing, under the new generation, and the second move
 * on commit invalidates that entry.
 *
 * One listener per connection collects the models of every save in the
 * transaction. It answers the connection's `db:commitTransaction`, fired
 * for the outermost commit only, and `db:rollbackTransaction`, and then
 * detaches itself.
 *
 * @internal
 */
final class TouchOnCommit
{
    /**
     * @var WeakMap<AdapterInterface, self>|null
     */
    private static ?WeakMap $pending = null;

    /**
     * @return WeakMap<AdapterInterface, self>
     */
    private static function pending(): WeakMap
    {
        if (self::$pending === null) {
            /** @var WeakMap<AdapterInterface, self> $pending */
            $pending = new WeakMap();
            self::$pending = $pending;
        }

        return self::$pending;
    }

    /**
     * @var array<class-string, true>
     */
    private array $models = [];

    /**
     * The connection isn't kept here: a WeakMap value referring to its own
     * key would keep the key alive. The events pass it in instead.
     */
    private function __construct(
        private ManagerInterface $eventsManager,
        private StoreInterface $store,
    ) {
    }

    /**
     * Start new generations for the models when the connection's
     * transaction commits. Return false if the connection can't announce
     * its commit (it isn't events aware).
     *
     * @param list<class-string> $models
     */
    public static function add(AdapterInterface $connection, StoreInterface $store, array $models): bool
    {
        $pending = self::pending();
        $listener = $pending[$connection] ?? null;

        if ($listener === null) {
            if (!$connection instanceof EventsAwareInterface) {
                return false;
            }

            $eventsManager = $connection->getEventsManager();

            if ($eventsManager === null) {
                $eventsManager = new EventsManager();
                $connection->setEventsManager($eventsManager);
            }

            $listener = new self($eventsManager, $store);
            $eventsManager->attach('db', $listener);
            $pending[$connection] = $listener;
        }

        foreach ($models as $model) {
            $listener->models[$model] = true;
        }

        return true;
    }

    /**
     * The transaction committed: start the new generations.
     */
    public function commitTransaction(EventInterface $event, AdapterInterface $connection): void
    {
        $this->detach($connection);
        $this->store->touch(...array_keys($this->models));
    }

    /**
     * The transaction rolled back: nothing changed.
     */
    public function rollbackTransaction(EventInterface $event, AdapterInterface $connection): void
    {
        $this->detach($connection);
    }

    private function detach(AdapterInterface $connection): void
    {
        $this->eventsManager->detach('db', $this);
        unset(self::pending()[$connection]);
    }
}
