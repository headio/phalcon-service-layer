<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use DateTimeImmutable;
use Phalcon\Db\Column;
use Phalcon\Mvc\ModelInterface;
use Phalcon\Mvc\Model\Behavior;
use Phalcon\Mvc\Model\BehaviorInterface;

use function array_merge;
use function implode;
use function in_array;
use function sprintf;

/**
 * Touches related records after this one is saved, deleted or touched,
 * like Rails' `belongs_to :user, touch: true`: data cached under a
 * parent's key and version (CacheKeyTrait) then refreshes when one of its
 * children changes.
 *
 * ```php
 * $this->addBehavior(new Touchable(['touch' => ['user']]));
 * ```
 *
 * The options name relation aliases, usually belongs-to relations. A touch
 * is one UPDATE of the related record, as in Rails: it adds 1 to its
 * `revision` and sets its `modified` time, whichever of the two columns it
 * has, without saving it through the ORM, so its validation and behaviors
 * don't run and can't make the touch fail. It then fires `afterTouch` on
 * the record, which a Touchable behavior of its own answers by touching its
 * related records in turn, so touches cascade upwards.
 *
 * Only changes made through the model touch: PHQL statements, such as
 * RelationshipTrait::unlink(), fire no model events.
 */
class Touchable extends Behavior implements BehaviorInterface
{
    use RecordSqlTrait;

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function notify(string $type, ModelInterface $model): void
    {
        if (!in_array($type, ['afterSave', 'afterDelete', 'afterTouch'], true)) {
            return;
        }

        /** @var list<string> $aliases */
        $aliases = $this->getOptions()['touch'] ?? [];

        foreach ($aliases as $alias) {
            // Phalcon's stubs type getRelated() as a resultset; for a
            // belongs-to alias it is a model (or false)
            /** @var mixed $related */
            $related = $model->getRelated($alias);

            if (!$related instanceof ModelInterface) {
                continue;
            }

            if ($this->touch($related)) {
                $related->fireEvent('afterTouch');
            }
        }
    }

    /**
     * Update the record's `revision` and `modified` columns in one
     * statement, and the record in memory to match. Return false when it
     * has neither column.
     */
    private function touch(ModelInterface $record): bool
    {
        $metaData = $record->getModelsMetaData();
        $connection = $record->getWriteConnection();
        $hasRevision = $metaData->hasAttribute($record, 'revision');
        $sets = [];
        $values = [];

        if ($hasRevision) {
            $column = $connection->escapeIdentifier('revision');
            $sets[] = "{$column} = {$column} + 1";
        }

        $modified = $metaData->hasAttribute($record, 'modified')
            ? $this->modifiedValue($metaData->getDataTypes($record)['modified'] ?? null)
            : null;

        if ($modified !== null) {
            $sets[] = $connection->escapeIdentifier('modified') . ' = ?';
            $values[] = $modified;
        }

        if ($sets === []) {
            return false;
        }

        [$condition, $keys] = $this->recordCondition($record, $connection);
        $connection->execute(
            sprintf(
                'UPDATE %s SET %s WHERE %s',
                $this->recordTable($record, $connection),
                implode(', ', $sets),
                $condition,
            ),
            array_merge($values, $keys),
        );

        if ($modified !== null) {
            $record->writeAttribute('modified', $modified);
        }

        if ($hasRevision) {
            $record->writeAttribute('revision', $this->readRevision($record));
        }

        return true;
    }

    /**
     * Return the current time in the form the `modified` column stores:
     * a Unix timestamp in an integer column (as TimestampableTrait keeps
     * it), a date and time in a date-time column, or null for any other
     * type, which the touch then leaves alone.
     */
    private function modifiedValue(mixed $type): int|string|null
    {
        $now = new DateTimeImmutable('now');

        return match ($type) {
            Column::TYPE_INTEGER, Column::TYPE_BIGINTEGER, Column::TYPE_MEDIUMINTEGER,
            Column::TYPE_SMALLINTEGER, Column::TYPE_TINYINTEGER => $now->getTimestamp(),
            Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP => $now->format('Y-m-d H:i:s'),
            default => null,
        };
    }
}
