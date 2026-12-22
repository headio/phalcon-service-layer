<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Unit\Model;

use Headio\Phalcon\ServiceLayer\Exception\OutOfRangeException;
use Headio\Phalcon\ServiceLayer\Filter\Condition;
use Headio\Phalcon\ServiceLayer\Model\Criteria;
use Module\UnitTest;
use Phalcon\Db\Column;
use Codeception\Attribute\DataProvider;
use Stub\Domain\Model\Role;

/**
 * Exercises the real Criteria against the Role model's metadata: how
 * conditions combine, how placeholders are named and how the condition
 * type is read. tests/integration/Model/CriteriaCest.php covers each
 * operator on its own.
 */
class CriteriaTest extends UnitTest
{
    /**
     * Each condition method, appended as the second condition:
     * [method, arguments before the type, expression, bound value, bind type].
     * Its placeholder ends in 1, the first condition's in 0.
     */
    public static function conditionMethods(): array
    {
        return [
            'eq' => ['eq', ['id', 3], 'id = :ID1:', 3, Column::BIND_PARAM_INT],
            'notEq' => ['notEq', ['id', 3], 'id <> :ID1:', 3, Column::BIND_PARAM_INT],
            'gt' => ['gt', ['id', 3], 'id > :ID1:', 3, Column::BIND_PARAM_INT],
            'gte' => ['gte', ['id', 3], 'id >= :ID1:', 3, Column::BIND_PARAM_INT],
            'lt' => ['lt', ['id', 3], 'id < :ID1:', 3, Column::BIND_PARAM_INT],
            'lte' => ['lte', ['id', 3], 'id <= :ID1:', 3, Column::BIND_PARAM_INT],
            'in' => ['in', ['id', [3, 5]], 'id IN ({ID1:array})', [3, 5], Column::BIND_PARAM_INT],
            'notIn' => ['notIn', ['id', [3, 5]], 'id NOT IN ({ID1:array})', [3, 5], Column::BIND_PARAM_INT],
            'isNull' => ['isNull', ['label'], 'label IS NULL', null, Column::BIND_PARAM_STR],
            'isNotNull' => ['isNotNull', ['label'], 'label IS NOT NULL', null, Column::BIND_PARAM_STR],
            'like' => ['like', ['label', 'adm'], 'label LIKE LOWER(:LABEL1:)', '%adm%', Column::BIND_PARAM_STR],
            'notLike' => ['notLike', ['label', 'adm'], 'label NOT LIKE LOWER(:LABEL1:)', '%adm%', Column::BIND_PARAM_STR],
        ];
    }

    #[DataProvider('conditionMethods')]
    public function testAppendsAnOrCondition(
        string $method,
        array $args,
        string $expression,
        mixed $value,
        int $bindType,
    ): void {
        $criteria = $this->createCriteria()->eq('label', 'Admin');
        $placeholder = $args[0] === 'id' ? 'ID1' : 'LABEL1';

        $result = $criteria->$method(...[...$args, Condition::OR]);

        expect($result)->toBe($criteria);
        expect($criteria->getConditions())->toEqual("(label = :LABEL0:) OR ({$expression})");
        expect($criteria->getParams()['bind'])->toEqual(['LABEL0' => 'Admin', $placeholder => $value]);
        expect($criteria->getParams()['bindTypes'])->toEqual([
            'LABEL0' => Column::BIND_PARAM_STR,
            $placeholder => $bindType,
        ]);
    }

    #[DataProvider('conditionMethods')]
    public function testAppendsAnAndConditionByDefault(
        string $method,
        array $args,
        string $expression,
    ): void {
        $criteria = $this->createCriteria()->eq('label', 'Admin');

        $criteria->$method(...$args);

        expect($criteria->getConditions())->toEqual("(label = :LABEL0:) AND ({$expression})");
    }

    /**
     * The type is matched against AND without regard to case; any other
     * value means OR.
     */
    public static function conditionTypes(): array
    {
        return [
            'upper-case AND' => ['AND', 'AND'],
            'lower-case and' => ['and', 'AND'],
            'mixed-case And' => ['And', 'AND'],
            'upper-case OR' => ['OR', 'OR'],
            'lower-case or' => ['or', 'OR'],
            'anything else' => ['XOR', 'OR'],
        ];
    }

    #[DataProvider('conditionTypes')]
    public function testReadsTheConditionType(string $type, string $operator): void
    {
        $criteria = $this->createCriteria()
            ->eq('label', 'Admin')
            ->eq('id', 3, $type);

        expect($criteria->getConditions())->toEqual("(label = :LABEL0:) {$operator} (id = :ID1:)");
    }

    public function testKeepsPlaceholdersUniqueForTheSameColumn(): void
    {
        $criteria = $this->createCriteria()
            ->gte('id', 2)
            ->lte('id', 5)
            ->notEq('id', 4);

        expect($criteria->getConditions())
            ->toEqual('((id >= :ID0:) AND (id <= :ID1:)) AND (id <> :ID2:)');
        expect($criteria->getParams()['bind'])->toEqual(['ID0' => 2, 'ID1' => 5, 'ID2' => 4]);
    }

    public function testRejectsAColumnTheModelDoesNotHave(): void
    {
        $this->expectException(OutOfRangeException::class);
        $this->expectExceptionMessage('Unknown property "foo"');

        $this->createCriteria()->eq('foo', 'bar');
    }

    private function createCriteria(): Criteria
    {
        $criteria = new Criteria();
        $criteria->setDI($this->di);
        $criteria->setModelName(Role::class);

        return $criteria;
    }
}
