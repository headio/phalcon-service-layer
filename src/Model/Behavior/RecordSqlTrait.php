<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use Phalcon\Db\Adapter\AdapterInterface;
use Phalcon\Db\Enum;
use Phalcon\Mvc\Model;
use Phalcon\Mvc\ModelInterface;

use function implode;
use function sprintf;

/**
 * SQL for one record, on its write connection, which sees the record's
 * changes even inside an uncommitted transaction. Used by the Revisionable
 * and Touchable behaviors.
 *
 * @internal
 */
trait RecordSqlTrait
{
    /**
     * Return the record's table, escaped, with its schema if it has one.
     */
    private function recordTable(ModelInterface $model, AdapterInterface $connection): string
    {
        $schema = $model->getSchema();
        $source = $schema !== null && $schema !== ''
            ? [$schema, $model->getSource()]
            : $model->getSource();

        return $connection->escapeIdentifier($source);
    }

    /**
     * Return a WHERE condition matching the record by its primary key, with
     * the values to bind to it.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function recordCondition(ModelInterface $model, AdapterInterface $connection): array
    {
        // the behaviors only pass Phalcon models (see their notify())
        assert($model instanceof Model);

        $conditions = [];
        $values = [];

        foreach ($model->getModelsMetaData()->getPrimaryKeyAttributes($model) as $attribute) {
            $conditions[] = $connection->escapeIdentifier($attribute) . ' = ?';
            $values[] = $model->readAttribute($attribute);
        }

        return [implode(' AND ', $conditions), $values];
    }

    /**
     * Read the record's `revision` column from storage.
     */
    private function readRevision(ModelInterface $model): int
    {
        $connection = $model->getWriteConnection();
        [$condition, $values] = $this->recordCondition($model, $connection);
        $sql = sprintf(
            'SELECT %s FROM %s WHERE %s',
            $connection->escapeIdentifier('revision'),
            $this->recordTable($model, $connection),
            $condition,
        );
        $row = $connection->fetchOne($sql, Enum::FETCH_NUM, $values);

        return (int) ($row[0] ?? 0);
    }
}
