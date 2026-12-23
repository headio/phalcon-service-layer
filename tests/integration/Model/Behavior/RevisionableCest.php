<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Integration\Model\Behavior;

use IntegrationTester;
use Phalcon\Db\RawValue;
use Phalcon\Mvc\Model\ValidationFailed;
use PDOException;
use Stub\Domain\Model\RevisionedRole;
use Stub\Domain\Model\Role;

class RevisionableCest
{
    public function startsANewRecordAtRevisionOne(IntegrationTester $I): void
    {
        $I->wantToTest('a new record starting at revision 1');

        $role = new Role();
        $role->assign(['label' => 'Auditor']);
        $role->create();

        $I->assertSame(1, $role->getRevision());
        $I->assertSame(1, Role::findFirst($role->getId())->getRevision());
    }

    public function countsEverySaveWithinOneSecond(IntegrationTester $I): void
    {
        $I->wantToTest('counting every update, however close together');

        $role = Role::findFirst(5);

        $I->assertSame(0, $role->getRevision());

        foreach ([1, 2, 3] as $expected) {
            $role->update();

            $I->assertSame($expected, $role->getRevision());
        }

        $I->assertSame(3, Role::findFirst(5)->getRevision());
    }

    public function givesConcurrentSavesDistinctRevisions(IntegrationTester $I): void
    {
        $I->wantToTest('two copies of a record, saved one after the other, getting different revisions');

        // both copies load revision 0; a value computed in PHP would give
        // both revision 1
        $first = Role::findFirst(5);
        $second = Role::findFirst(5);

        $first->update();
        $second->update();

        $I->assertSame(1, $first->getRevision());
        $I->assertSame(2, $second->getRevision());
        $I->assertNotEquals($first->getCacheVersion(), $second->getCacheVersion());
    }

    public function leavesAnIntAfterTheUpdate(IntegrationTester $I): void
    {
        $I->wantToTest('the revision attribute holding an int, not the SQL expression, after an update');

        $role = Role::findFirst(5);
        $role->update();

        $I->assertNotInstanceOf(RawValue::class, $role->readAttribute('revision'));
        $I->assertSame(1, $role->readAttribute('revision'));
    }

    public function keepsTheRevisionWhenTheUpdateFailsInTheDatabase(IntegrationTester $I): void
    {
        $I->wantToTest('the revision and cache version staying usable when the UPDATE fails in the database');

        // NULL in a NOT NULL column: the database rejects it, past validation
        $role = RevisionedRole::findFirst(5);
        $role->label = null;

        $I->expectThrowable(PDOException::class, fn () => $role->update());
        $I->assertSame(0, $role->getRevision());
        $I->assertSame('r0', $role->getCacheVersion());

        // the next update that succeeds counts from the stored revision
        $role->label = 'Guest';
        $role->update();

        $I->assertSame(1, $role->getRevision());
        $I->assertSame(1, Role::findFirst(5)->getRevision());
    }

    public function readsTheRevisionBackWhenTheUpdateIsCancelled(IntegrationTester $I): void
    {
        $I->wantToTest('the revision read back when an update is cancelled after Revisionable acted');

        $role = RevisionedRole::findFirst(5);
        $role->cancelUpdate = true;

        // a cancelled save returns false, or throws once a model has turned
        // on exceptionOnFailedSave, a global ORM setting (the User stub does)
        try {
            $I->assertFalse($role->update());
        } catch (ValidationFailed) {
        }

        $I->assertNotInstanceOf(RawValue::class, $role->readAttribute('revision'));
        $I->assertSame(0, $role->readAttribute('revision'));
    }
}
