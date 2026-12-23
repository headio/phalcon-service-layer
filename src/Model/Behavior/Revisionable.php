<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use Phalcon\Db\RawValue;
use Phalcon\Mvc\Model;
use Phalcon\Mvc\ModelInterface;
use Phalcon\Mvc\Model\Behavior;
use Phalcon\Mvc\Model\BehaviorInterface;

/**
 * Counts every save in the record's `revision` column (RevisionableTrait),
 * a version that CacheKeyTrait prefers to the modification time: it
 * changes on every save, even several within one second.
 *
 * The update increments the column in SQL (`revision = revision + 1`)
 * rather than writing a value computed in PHP, then reads the result
 * back. Two processes saving the same record at once therefore get two
 * different revisions, so an entry cached after the first save can't be
 * mistaken for the second.
 *
 * Every save counts, including one that changes no other column: the
 * increment is itself a change, as with Rails' `touch`.
 */
class Revisionable extends Behavior implements BehaviorInterface
{
    use RecordSqlTrait;

    private const string COLUMN = 'revision';

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function notify(string $type, ModelInterface $model): void
    {
        // read and write attributes belong to Phalcon\Mvc\Model, which every
        // model a behavior is attached to extends
        if (!$model instanceof Model) {
            return;
        }

        switch ($type) {
            case 'beforeCreate':
                $model->writeAttribute(self::COLUMN, 1);

                break;
            case 'beforeUpdate':
                $current = $model->readAttribute(self::COLUMN);
                // after a failed update, the attribute still holds the
                // expression, and the revision it replaced
                $previous = $current instanceof RevisionIncrement ? $current->previous : (int) $current;
                $model->writeAttribute(self::COLUMN, new RevisionIncrement(self::COLUMN, $previous));

                break;
            case 'afterUpdate':
            case 'notSaved':
                // the column holds the expression until it is read back
                if ($model->readAttribute(self::COLUMN) instanceof RawValue) {
                    $this->storeRevision($model, $this->readRevision($model));
                }

                break;
        }
    }

    /**
     * Put the revision read back into the record and, when the model keeps
     * snapshots, into its snapshot. Phalcon records the saved values, here
     * the expression, as the snapshot; with dynamic update a later
     * expression would compare equal to it, and a save that changes nothing
     * else would then send no UPDATE and count no revision.
     */
    private function storeRevision(ModelInterface $model, int $revision): void
    {
        // the behaviors only pass Phalcon models (see their notify())
        assert($model instanceof Model);

        $model->writeAttribute(self::COLUMN, $revision);

        if ($model->hasSnapshotData()) {
            // Phalcon's stubs type the snapshot with MvcTypes aliases that
            // Psalm can't resolve; it is an array of attribute values
            /** @var array<string, mixed> $snapshot */
            $snapshot = $model->getSnapshotData();
            $snapshot[self::COLUMN] = $revision;
            /** @psalm-suppress InvalidArgument */
            $model->setSnapshotData($snapshot);
        }
    }
}
