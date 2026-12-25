<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Integration\Service;

use Headio\Phalcon\ServiceLayer\Model\Orm;
use Headio\Phalcon\ServiceLayer\Service\Traits\TransactionalTrait;
use IntegrationTester;
use LogicException;
use Phalcon\Di\Injectable;
use Phalcon\Mvc\Model\Transaction\Failed;
use Phalcon\Mvc\Model\TransactionInterface;
use Phalcon\Mvc\Model\ValidationFailed;
use Stub\Domain\Model\Role;
use Stub\Domain\Model\User;

/**
 * Every test runs in a transaction of the test module, with savepoints:
 * the service's transactions are nested in it, and really roll back.
 */
class TransactionalTraitCest
{
    private object $service;

    public function _before(IntegrationTester $I): void
    {
        $this->service = new class () extends Injectable {
            use TransactionalTrait {
                transactional as public;
                insert as public;
                update as public;
                delete as public;
            }
        };
    }

    public function commitsSeveralModelsTogether(IntegrationTester $I): void
    {
        $I->wantToTest('writing several models in one transaction');

        $level = $this->level($I);
        $user = $this->user('one@headcrumbs.io');
        $role = $this->role('Transactional');

        $result = $this->service->transactional(
            function (TransactionInterface $transaction) use ($I, $level, $user, $role): User {
                $user->setTransaction($transaction);
                $role->setTransaction($transaction);
                $I->assertTrue($user->create());
                $I->assertTrue($role->create());
                $I->assertSame($level + 1, $this->level($I));

                return $user;
            }
        );

        $I->assertSame($user, $result);
        $I->assertSame($level, $this->level($I));
        $I->assertSame(1, $this->countUsers('one@headcrumbs.io'));
        $I->assertSame(1, $this->countRoles('Transactional'));
        $this->assertNoTransactionLeft($I);
    }

    public function rollsEveryModelBackWhenTheCallbackThrows(IntegrationTester $I): void
    {
        $I->wantToTest('rolling back all models and rethrowing the exception');

        $level = $this->level($I);
        $exception = new LogicException('Something else failed.');

        $I->expectThrowable($exception, fn () => $this->service->transactional(
            function (TransactionInterface $transaction) use ($I, $exception): void {
                $user = $this->user('one@headcrumbs.io')->setTransaction($transaction);
                $role = $this->role('Transactional')->setTransaction($transaction);
                $I->assertTrue($user->create());
                $I->assertTrue($role->create());

                throw $exception;
            }
        ));

        $this->assertNothingWritten($I, $level);
    }

    public function rollsBackWhenTheCallbackReturnsFalse(IntegrationTester $I): void
    {
        $I->wantToTest('rolling back when the callback returns false');

        $level = $this->level($I);

        $I->expectThrowable(
            new Failed('Transaction aborted'),
            fn () => $this->service->transactional(function (): bool {
                $this->service->insert($this->user('one@headcrumbs.io'));

                return false;
            })
        );

        $this->assertNothingWritten($I, $level);
    }

    public function returnsOtherFalsyResults(IntegrationTester $I): void
    {
        $I->wantToTest('committing when the callback returns null, zero or an empty array');

        foreach ([null, 0, []] as $result) {
            $I->assertSame($result, $this->service->transactional(fn () => $result));
        }

        $this->assertNoTransactionLeft($I);
    }

    public function innerCallsJoinTheOuterTransaction(IntegrationTester $I): void
    {
        $I->wantToTest('inner calls committing nothing themselves');

        $level = $this->level($I);

        $this->service->transactional(
            function (TransactionInterface $outer) use ($I, $level): void {
                $this->service->insert($this->user('one@headcrumbs.io'));
                $I->assertSame($level + 1, $this->level($I));

                $this->service->transactional(
                    function (TransactionInterface $inner) use ($I, $outer): void {
                        $I->assertSame($outer, $inner);
                        $this->service->insert($this->role('Transactional'));
                    }
                );
                $I->assertSame($level + 1, $this->level($I));
            }
        );

        $I->assertSame($level, $this->level($I));
        $I->assertSame(1, $this->countUsers('one@headcrumbs.io'));
        $I->assertSame(1, $this->countRoles('Transactional'));
        $this->assertNoTransactionLeft($I);
    }

    public function outerFailureRollsBackInnerCalls(IntegrationTester $I): void
    {
        $I->wantToTest('a later failure undoing inner calls that succeeded');

        $level = $this->level($I);
        $exception = new LogicException('Too late.');

        $I->expectThrowable($exception, fn () => $this->service->transactional(
            function () use ($exception): void {
                $this->service->insert($this->user('one@headcrumbs.io'));
                $this->service->transactional(
                    fn () => $this->service->insert($this->role('Transactional'))
                );
                $this->service->delete(Role::findFirst(5));

                throw $exception;
            }
        ));

        $this->assertNothingWritten($I, $level);
        $I->assertNotNull(Role::findFirst(5));
    }

    public function innerFailureRollsBackTheOuterTransaction(IntegrationTester $I): void
    {
        $I->wantToTest('an inner failure undoing what the outer callback wrote');

        $level = $this->level($I);

        // no label: fails validation, which throws on exceptionOnFailedSave
        $I->expectThrowable(
            ValidationFailed::class,
            fn () => $this->service->transactional(function (): void {
                $this->service->insert($this->user('one@headcrumbs.io'));
                $this->service->insert(new Role());
            })
        );

        $this->assertNothingWritten($I, $level);
    }

    public function joinsATransactionStartedByHand(IntegrationTester $I): void
    {
        $I->wantToTest('leaving a transaction the caller started open');

        $level = $this->level($I);
        $transaction = $this->service->transactionManager->get();

        $this->service->insert($this->user('one@headcrumbs.io'));
        $I->assertSame($level + 1, $this->level($I));

        $transaction->rollback();
        $this->assertNothingWritten($I, $level);
    }

    public function callbackCanRollBackItself(IntegrationTester $I): void
    {
        $I->wantToTest('rolling back once when the callback calls rollback()');

        $level = $this->level($I);

        $I->expectThrowable(
            new Failed('Changed my mind.'),
            fn () => $this->service->transactional(
                function (TransactionInterface $transaction): void {
                    $this->service->insert($this->user('one@headcrumbs.io'));
                    $transaction->rollback('Changed my mind.');
                }
            )
        );

        $this->assertNothingWritten($I, $level);
    }

    public function failedSaveNamesTheRecord(IntegrationTester $I): void
    {
        $I->wantToTest('a failed insert giving its message and record');

        $level = $this->level($I);
        $role = new Role();
        // process-global: restored below
        Orm::setup(['exceptionOnFailedSave' => false]);

        try {
            $this->service->insert($role);
            $I->fail('No exception thrown.');
        } catch (Failed $exception) {
            $I->assertSame('Unable to create new record.', $exception->getMessage());
            $I->assertSame($role, $exception->getRecord());
        } finally {
            Orm::setup(['exceptionOnFailedSave' => true]);
        }

        $this->assertNothingWritten($I, $level);
    }

    private function assertNothingWritten(IntegrationTester $I, int $level): void
    {
        $I->assertSame($level, $this->level($I));
        $I->assertSame(0, $this->countUsers('one@headcrumbs.io'));
        $I->assertSame(0, $this->countRoles('Transactional'));
        $this->assertNoTransactionLeft($I);
    }

    private function assertNoTransactionLeft(IntegrationTester $I): void
    {
        $I->assertFalse($this->service->transactionManager->has());
    }

    private function level(IntegrationTester $I): int
    {
        return $I->grabServiceFromContainer('db')->getTransactionLevel();
    }

    private function countUsers(string $email): int
    {
        return User::count(['email = ?0', 'bind' => [$email]]);
    }

    private function countRoles(string $label): int
    {
        return Role::count(['label = ?0', 'bind' => [$label]]);
    }

    private function user(string $email): User
    {
        $user = new User();
        $user->assign(['name' => 'Baby Doe', 'email' => $email, 'published' => true]);

        return $user;
    }

    private function role(string $label): Role
    {
        $role = new Role();
        $role->setLabel($label);

        return $role;
    }
}
