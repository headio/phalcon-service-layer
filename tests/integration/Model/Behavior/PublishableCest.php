<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Integration\Model\Behavior;

use Headio\Phalcon\ServiceLayer\Model\Behavior\Publishable;
use Headio\Phalcon\ServiceLayer\Exception\RuntimeException;
use Stub\Domain\Model\User;
use Stub\Domain\Model\Tag;
use Phalcon\Mvc\Model\BehaviorInterface;
use IntegrationTester;
use DateTimeImmutable;

class PublishableCest
{
    private User $model;

    private BehaviorInterface $behavior;

    public function _before(IntegrationTester $I)
    {
        $this->model = new User();
        $this->behavior = new Publishable(
            [
                'foo' => 'bar',
                'beforeSave' => true,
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

        $behavior = new Publishable();
        $method = $I->getClassMethod($behavior, 'getOptions');
        $result = $method->invoke($behavior);

        expect(empty($result))->toBeTrue();
    }

    public function behaviorHasExpiryOption(IntegrationTester $I)
    {
        $I->wantToTest('the behavior has expiry option');

        $behavior = new Publishable(['expiry' => '+3 months']);
        $method = $I->getClassMethod($behavior, 'getOptions');
        $result = $method->invoke($behavior);
        expect(!empty($result))->toBeTrue();
    }

    public function behaviorGetExpiryOption(IntegrationTester $I)
    {
        $I->wantToTest('the behavior returns expiry option');
        $definition = ['expiry' => '+3 months'];
        $behavior = new Publishable($definition);
        $method = $I->getClassMethod($behavior, 'getOptions');
        $result = $method->invoke($behavior);
        expect($result['expiry'])->toEqual($definition['expiry']);
    }

    public function behaviorHandlesCustomExpiryOption(IntegrationTester $I)
    {
        $I->wantToTest('the behavior handles custom expiry option');
        $now = new DateTimeImmutable('now');
        $behavior = new Publishable(['expiry' => '+3 months']);
        $this->model->setPublished(true);
        $behavior->notify('beforeSave', $this->model);

        expect($this->model->getPublishFrom())->toBeInstanceOf('DateTimeImmutable');
        expect($this->model->getPublishTo())->toBeInstanceOf('DateTimeImmutable');
        expect(
            $now->getTimestamp() < $this->model->getPublishTo()->getTimestamp()
        )->toBeTrue();
        expect(
            $now->modify('+4 months')->getTimestamp() < $this->model->getPublishTo()->getTimestamp()
        )->toBeFalse();
    }

    public function behaviorHandlesDefaultExpiryOption(IntegrationTester $I)
    {
        $I->wantToTest('the behavior handles default expiry option');
        $now = new DateTimeImmutable('now');
        $behavior = new Publishable();
        $this->model->setPublished(true);
        $behavior->notify('beforeSave', $this->model);

        expect($this->model->getPublishFrom())->toBeInstanceOf('DateTimeImmutable');
        expect($this->model->getPublishTo())->toBeInstanceOf('DateTimeImmutable');
        expect(
            $now->getTimestamp() < $this->model->getPublishTo()->getTimestamp()
        )->toBeTrue();
        expect(
            $now->modify('+11 years')->getTimestamp() < $this->model->getPublishTo()->getTimestamp()
        )->toBeFalse();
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

    public function behaviorTakesActionOnBeforeSaveEventHook(IntegrationTester $I)
    {
        $I->wantToTest('the behavior takes action on `beforeSave` event hook');

        $this->model->setPublished(true);
        $this->behavior->notify('beforeSave', $this->model);

        expect($this->model->getPublishFrom())->toBeInstanceOf('DateTimeImmutable');
        expect($this->model->getPublishTo())->toBeInstanceOf('DateTimeImmutable');

        $this->model->setPublished(false);
        $this->behavior->notify('beforeSave', $this->model);

        expect(is_null($this->model->getPublishFrom()))->toBeTrue();
        expect(is_null($this->model->getPublishTo()))->toBeTrue();
    }

    public function behaviorRejectsAModelWithoutItsTrait(IntegrationTester $I)
    {
        $I->wantToTest('the behavior naming the missing trait for a model without PublishableTrait');

        $I->expectThrowable(
            new RuntimeException('The Publishable behavior needs PublishableTrait in Stub\\Domain\\Model\\Tag.'),
            fn () => (new Publishable())->notify('beforeSave', new Tag()),
        );
    }
}
