<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Filter;

interface Condition
{
    public const string AND = 'AND';

    public const string OR = 'OR';

    public const string EQUAL = '=';

    public const string GREATER_THAN = '>';

    public const string GREATER_THAN_OR_EQUAL = '>=';

    public const string IN = 'IN';

    public const string NOT_IN = 'NOT IN';

    public const string LESS_THAN = '<';

    public const string LESS_THAN_OR_EQUAL = '<=';

    public const string LIKE = 'LIKE';

    public const string NOT_LIKE = 'NOT LIKE';

    public const string NOT_EQUAL = '<>';

    public const string IS_NULL = 'IS NULL';

    public const string IS_NOT_NULL = 'IS NOT NULL';
}
