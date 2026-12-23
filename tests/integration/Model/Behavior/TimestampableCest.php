<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Integration\Model\Behavior;

use Headio\Phalcon\ServiceLayer\Model\Behavior\Timestampable;
use Headio\Phalcon\ServiceLayer\Exception\RuntimeException;
use Stub\Domain\Model\User;
use Stub\Domain\Model\Tag;
use Phalcon\Mvc\Model\BehaviorInterface;
use IntegrationTester;

class TimestampableCest
{
    private User $model;

    private BehaviorInterface $behavior;

    public function _before(IntegrationTester $I)
    {
        $this->model = new User();
        $this->behavior = new Timestampable(
            [
                'foo' => 'bar',
                'beforeValidationOnCreate' => true,
                'beforeValidationOnUpdate' => true,
            ]
        );
    }

    public function behaviorHasOptions(IntegrationTester $I)
    {
        $I->wantToTest('the behavior returns options as an array representation');

        $method = $I->getClassMethod($this->behavior, 'getOptions');
        $result = $method->invoke($this->behavior);

        expect(!empty($result))->toBeTrue();
    }

    public function behaviorHasNoOptions(IntegrationTester $I)
    {
        $I->wantToTest('the behavior returns no options');

        $behavior = new Timestampable();
        $method = $I->getClassMethod($behavior, 'getOptions');
        $result = $method->invoke($behavior);

        expect(empty($result))->toBeTrue();
    }

    public function behaviorHasEventHook(IntegrationTester $I)
    {
        $I->wantToTest('the behavior registers event hooks');

        $method = $I->getClassMethod($this->behavior, 'mustTakeAction');
        $result = $method->invoke($this->behavior, 'beforeEvent');

        expect(is_bool($result))->toBeTrue();
    }

    public function behaviorTakesNoAction(IntegrationTester $I)
    {
        $I->wantToTest('the behavior does not take action on event');

        $method = $I->getClassMethod($this->behavior, 'mustTakeAction');
        $result = $method->invoke($this->behavior, 'afterDelete');

        expect($result)->toEqual(false);
    }

    public function behaviorTakesActionOnBeforeValidationOnCreateEventHook(IntegrationTester $I)
    {
        $I->wantToTest('the behavior takes action on `beforeValidationOnCreate` event hook');

        $this->behavior->notify('beforeValidationOnCreate', $this->model);

        expect($this->model->getCreated())->toBeInstanceOf('DateTimeImmutable');
        expect($this->model->getModified())->toBeInstanceOf('DateTimeImmutable');
    }

    public function behaviorTakesActionOnBeforeValidationOnUpdateEventHook(IntegrationTester $I)
    {
        $I->wantToTest('the behavior takes action on `beforeValidationOnUpdate` event hook');
        $this->behavior->notify('beforeValidationOnUpdate', $this->model);

        expect($this->model->getModified())->toBeInstanceOf('DateTimeImmutable');
    }

    public function behaviorRejectsAModelWithoutItsTrait(IntegrationTester $I)
    {
        $I->wantToTest('the behavior naming the missing trait for a model without TimestampableTrait');

        $I->expectThrowable(
            new RuntimeException('The Timestampable behavior needs TimestampableTrait in Stub\\Domain\\Model\\Tag.'),
            fn () => (new Timestampable())->notify('beforeValidationOnCreate', new Tag()),
        );
    }
}
