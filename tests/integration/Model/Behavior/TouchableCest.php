<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Integration\Model\Behavior;

use Headio\Phalcon\ServiceLayer\Model\Behavior\Touchable;
use IntegrationTester;
use Phalcon\Db\Column;
use Phalcon\Events\Manager as EventsManager;
use Phalcon\Mvc\ModelInterface;
use Phalcon\Mvc\Model\Behavior;
use Phalcon\Mvc\Model\ValidationFailed;
use Stub\Domain\Model\Membership;
use Stub\Domain\Model\Tag;
use Stub\Domain\Model\User;

use function array_filter;
use function array_values;
use function str_starts_with;

class TouchableCest
{
    public function savesTheRelatedRecordWhenAsked(IntegrationTester $I): void
    {
        $I->wantToTest('a touch with save true saving the related record through the ORM');

        $membership = Membership::findFirst(['user_id = 2']);
        $behavior = new Touchable(['touch' => ['user'], 'save' => true]);

        $statements = $this->recordStatements($I, fn () => $behavior->notify('afterSave', $membership));
        $updates = array_values(array_filter(
            $statements,
            fn (string $sql) => str_starts_with($sql, 'UPDATE `User`'),
        ));

        // a save through the ORM: User's validation queries for a duplicate
        // email first, and the UPDATE is its Revisionable's increment (an
        // unescaped expression), not the one-UPDATE touch's
        $I->assertNotEmpty(array_filter(
            $statements,
            fn (string $sql) => str_starts_with($sql, 'SELECT COUNT(*) AS `rowcount` FROM `User`'),
        ));
        $I->assertCount(1, $updates);
        $I->assertStringContainsString('`revision` = revision + 1', $updates[0]);
        $I->assertSame(1, User::findFirst(2)->getRevision());
    }

    public function runsTheRelatedRecordsValidationWhenSaving(IntegrationTester $I): void
    {
        $I->wantToTest('a touch with save true failing on the validation of the related record');

        $I->getService('db')->execute('UPDATE `User` SET `email` = ? WHERE `id` = ?', ['not-an-email', 2]);
        $membership = Membership::findFirst(['user_id = 2']);
        $behavior = new Touchable(['touch' => ['user'], 'save' => true]);

        $I->expectThrowable(
            ValidationFailed::class,
            fn () => $behavior->notify('afterSave', $membership),
        );
    }

    public function touchesTheRelatedRecordWithOneUpdate(IntegrationTester $I): void
    {
        $I->wantToTest('a touch, by default, being one UPDATE of the revision and modification time of the related record');

        $statements = $this->recordStatements($I, function () {
            $membership = new Membership();
            $membership->assign(['role_id' => 2, 'user_id' => 5]);
            $membership->create();
        });
        $updates = array_values(array_filter(
            $statements,
            fn (string $sql) => str_starts_with($sql, 'UPDATE `User`'),
        ));

        $I->assertCount(1, $updates);
        $I->assertStringContainsString('`revision` = `revision` + 1', $updates[0]);
        $I->assertStringContainsString('`modified` = ?', $updates[0]);
        // not a save through the ORM, which writes every column
        $I->assertStringNotContainsString('`email`', $updates[0]);

        $user = User::findFirst(5);

        $I->assertSame(1, $user->getRevision());
        $I->assertGreaterThan(1551814083, $user->getModified()->getTimestamp());
    }

    public function touchesARecordThatFailsItsValidation(IntegrationTester $I): void
    {
        $I->wantToTest('a touch, by default, skipping the validation of the related record, which would reject it');

        // an address User's validation rejects, written past the ORM
        $I->getService('db')->execute('UPDATE `User` SET `email` = ? WHERE `id` = ?', ['not-an-email', 5]);

        $membership = new Membership();
        $membership->assign(['role_id' => 2, 'user_id' => 5]);
        $membership->create();

        $I->assertSame(1, User::findFirst(5)->getRevision());
    }

    public function firesAfterTouchOnTheRelatedRecord(IntegrationTester $I): void
    {
        $I->wantToTest('the touched record receiving afterTouch, so a Touchable of its own cascades');

        // a behavior on User recording the events the user receives
        $spy = new class () extends Behavior {
            /** @var list<string> */
            public static array $events = [];

            public function notify(string $type, ModelInterface $model): void
            {
                self::$events[] = $type;
            }
        };
        $spy::$events = [];
        $I->getService('modelsManager')->addBehavior(new User(), $spy);

        $membership = new Membership();
        $membership->assign(['role_id' => 2, 'user_id' => 5]);
        $membership->create();

        $I->assertContains('afterTouch', $spy::$events);
        // a touch, not a save: the user's save events don't fire
        $I->assertNotContains('beforeUpdate', $spy::$events);
    }

    public function touchesOnAfterTouch(IntegrationTester $I): void
    {
        $I->wantToTest('a Touchable record touching its related records when it is touched itself');

        $membership = Membership::findFirst(['user_id = 1']);
        $membership->fireEvent('afterTouch');

        $I->assertSame(1, User::findFirst(1)->getRevision());
    }

    public function writesTheTimeInTheColumnsType(IntegrationTester $I): void
    {
        $I->wantToTest('the modification time written as a timestamp or a date and time, by column type');

        $method = $I->getClassMethod(Touchable::class, 'modifiedValue');
        $behavior = new Touchable();

        $I->assertIsInt($method->invoke($behavior, Column::TYPE_INTEGER));
        $I->assertIsInt($method->invoke($behavior, Column::TYPE_BIGINTEGER));
        $I->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $method->invoke($behavior, Column::TYPE_DATETIME),
        );
        $I->assertNull($method->invoke($behavior, Column::TYPE_TEXT));
    }

    public function leavesARecordWithNeitherColumnAlone(IntegrationTester $I): void
    {
        $I->wantToTest('no UPDATE for a related record with neither a revision nor a modified column');

        $method = $I->getClassMethod(Touchable::class, 'touch');
        $tag = Tag::findFirst();

        $statements = $this->recordStatements(
            $I,
            fn () => $I->assertFalse($method->invoke(new Touchable(), $tag)),
        );

        $I->assertSame([], array_values(array_filter(
            $statements,
            fn (string $sql) => str_starts_with($sql, 'UPDATE'),
        )));
    }

    /**
     * Run the callback and return the SQL statements it sent.
     *
     * @return list<string>
     */
    private function recordStatements(IntegrationTester $I, callable $callback): array
    {
        $db = $I->getService('db');
        $previous = $db->getEventsManager();
        $eventsManager = new EventsManager();
        $statements = [];
        $eventsManager->attach(
            'db:beforeQuery',
            function ($event, $connection) use (&$statements) {
                $statements[] = $connection->getSQLStatement();
            },
        );
        $db->setEventsManager($eventsManager);

        try {
            $callback();
        } finally {
            $db->setEventsManager($previous ?? new EventsManager());
        }

        return $statements;
    }
}
