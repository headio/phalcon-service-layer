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

/**
 * The `revision + 1` expression Revisionable puts in a record's `revision`
 * attribute for an UPDATE, remembering the revision it replaced. If the
 * UPDATE fails in the database, Phalcon throws without firing any event
 * that could put the revision back, and the expression stays in the
 * record; the stored revision hasn't changed, so `previous` is still the
 * record's revision.
 *
 * @internal
 */
final class RevisionIncrement extends RawValue
{
    public function __construct(string $column, public readonly int $previous)
    {
        parent::__construct($column . ' + 1');
    }
}
