<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Traits;

/**
 * The `revision` column that the Revisionable behavior counts up on every
 * save. The table needs it, e.g.:
 *
 * ```sql
 * ALTER TABLE `User` ADD `revision` int unsigned NOT NULL DEFAULT 0;
 * ```
 */
trait RevisionableTrait
{
    /**
     * An int, but typed mixed: while an update runs it holds the SQL
     * expression that increments it.
     *
     * @Column(type="integer", nullable=false, column="revision")
     */
    protected mixed $revision = null;

    /**
     * Return how many times the record has been saved since it was created
     * (1 when new), or 0 for a row that predates the column.
     */
    public function getRevision(): int
    {
        return (int) $this->revision;
    }
}
