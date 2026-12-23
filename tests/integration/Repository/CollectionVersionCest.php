<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Integration\Repository;

use Headio\Phalcon\ServiceLayer\Cache\Store;
use Headio\Phalcon\ServiceLayer\Exception\InvalidArgumentException;
use Headio\Phalcon\ServiceLayer\Repository\QueryRepository;
use IntegrationTester;
use Stub\Domain\Model\Role;
use Stub\Domain\Model\TimestampedRole;
use Stub\Domain\Model\User;
use Stub\Domain\Repository\Tag as TagRepository;
use Stub\Domain\Repository\User as UserRepository;

class CollectionVersionCest
{
    public function changesWhenASelectedRecordIsSaved(IntegrationTester $I): void
    {
        $I->wantToTest('a collection version changing when a selected record is saved, and only then');

        $repository = new UserRepository();
        $criteria = $repository->createCriteria()->inWhere('id', [4, 5]);
        $before = $repository->collectionVersion($criteria);

        // a record the criteria don't select
        User::findFirst(3)->update();
        $I->assertSame($before, $repository->collectionVersion($criteria));

        User::findFirst(5)->update();
        $I->assertNotSame($before, $repository->collectionVersion($criteria));
    }

    public function changesWhenARecordIsCreatedOrDeleted(IntegrationTester $I): void
    {
        $I->wantToTest('a collection version changing when a selected record is created or deleted');

        $repository = $this->repository(Role::class);
        $criteria = $repository->createCriteria()->like('label', 'Aud');
        $none = $repository->collectionVersion($criteria);

        $role = new Role();
        $role->assign(['label' => 'Auditor']);
        $role->create();
        $one = $repository->collectionVersion($criteria);
        $I->assertNotSame($none, $one);

        $role->delete();
        $I->assertNotSame($one, $repository->collectionVersion($criteria));
    }

    public function countsOnlyTheRecordsWithinTheLimit(IntegrationTester $I): void
    {
        $I->wantToTest('a collection version covering only the records within the criteria limit');

        $repository = new UserRepository();
        $criteria = $repository->createCriteria()->orderBy('id')->limit(2);
        $before = $repository->collectionVersion($criteria);

        User::findFirst(5)->update();
        $I->assertSame($before, $repository->collectionVersion($criteria));

        User::findFirst(1)->update();
        $I->assertNotSame($before, $repository->collectionVersion($criteria));
    }

    public function versionsByModifiedWithoutARevision(IntegrationTester $I): void
    {
        $I->wantToTest('a collection version taken from the modification time for a model without a revision');

        $repository = $this->repository(TimestampedRole::class);
        $criteria = $repository->createCriteria()->inWhere('id', [5, 6]);
        $before = $repository->collectionVersion($criteria);

        $I->assertStringContainsString('-m', $before);

        // the fixtures date from 2018, so a save now is a later time
        TimestampedRole::findFirst(5)->update();
        $I->assertNotSame($before, $repository->collectionVersion($criteria));
    }

    public function rejectsAModelWithNothingToVersionBy(IntegrationTester $I): void
    {
        $I->wantToTest('a collection version refused for a model with neither a revision nor a modified column');

        $repository = new TagRepository();

        $I->expectThrowable(
            InvalidArgumentException::class,
            fn () => $repository->collectionVersion($repository->createCriteria()),
        );
    }

    public function refreshesACachedQueryWhenItsRecordsChange(IntegrationTester $I): void
    {
        $I->wantToTest('a cached query refreshing when its collection version changes');

        $store = new Store($I->getService('modelsCache'), 60);
        $store->delete(['user', 'pair']);
        $repository = new UserRepository();
        $criteria = $repository->createCriteria()->inWhere('id', [4, 5]);
        $fetch = fn (string $value) => $store->fetch(
            ['user', 'pair'],
            fn () => $value,
            version: $repository->collectionVersion($criteria),
        );

        $fetch('before');
        $I->assertSame('before', $fetch('not recomputed'));

        User::findFirst(4)->update();
        $I->assertSame('after', $fetch('after'));

        $store->delete(['user', 'pair']);
    }

    /**
     * A repository for any model.
     *
     * @param class-string $model
     */
    private function repository(string $model): QueryRepository
    {
        return new class ($model) extends QueryRepository {
            public function __construct(private string $model)
            {
            }

            protected function getModelName(): string
            {
                return $this->model;
            }
        };
    }
}
