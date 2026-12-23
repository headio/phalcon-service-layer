<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Integration\Cache;

use Headio\Phalcon\ServiceLayer\Cache\Store;
use Headio\Phalcon\ServiceLayer\Exception\InvalidArgumentException;
use Headio\Phalcon\ServiceLayer\Exception\RuntimeException;
use IntegrationTester;
use Stub\Domain\Model\Membership;
use Stub\Domain\Model\Role;
use Stub\Domain\Model\User;
use Stub\Provider\CacheStore as CacheStoreProvider;

class StoreCest
{
    /**
     * The keys these tests write. Redis isn't rolled back between tests
     * the way the database is, so each test starts without them.
     */
    private const KEYS = [
        'user.5.roles',
        'role.labels',
        'user.admins',
        'probe',
        'probe.a',
        'probe.b',
        'probe.c',
        'user.4.roles',
        'probe.falsy.zero',
        'probe.falsy.false',
        'probe.falsy.null',
        'probe.falsy.empty-array',
        'probe.falsy.empty-string',
    ];

    private Store $store;

    public function _before(IntegrationTester $I): void
    {
        $this->store = new Store($I->getService('modelsCache'), 60);

        foreach (self::KEYS as $key) {
            $this->store->delete($key);
        }
    }

    public function buildsReadableKeysFromParts(IntegrationTester $I): void
    {
        $I->wantToTest('building readable keys from records, strings and numbers');

        $user = User::findFirst(5);

        $I->assertSame('user.5.roles', $this->store->key([$user, 'roles']));
        $I->assertSame('user.admins', $this->store->key(['user', 'admins']));
        $I->assertSame('user.5', $this->store->key($user));
        $I->assertSame('page.2', $this->store->key(['page', 2]));
        $I->assertSame('user.new.roles', $this->store->key([new User(), 'roles']));
        // separators Phalcon rejects become dots
        $I->assertSame('Stub.Domain.Model.User.count', $this->store->key([User::class, 'count']));
        $I->assertSame('a.b.c.d', $this->store->key('a/b:c d'));
    }

    public function rejectsAnEmptyKey(IntegrationTester $I): void
    {
        $I->wantToTest('rejecting parts that build no key');

        $I->expectThrowable(
            InvalidArgumentException::class,
            fn () => $this->store->key(['', '///']),
        );
    }

    public function callsTheCallbackOnlyOnAMiss(IntegrationTester $I): void
    {
        $I->wantToTest('fetching from the callback once, then from the cache');

        $calls = 0;
        $callback = function () use (&$calls) {
            $calls++;

            return ['admin', 'client'];
        };

        $I->assertSame(['admin', 'client'], $this->store->fetch('probe', $callback));
        $I->assertSame(['admin', 'client'], $this->store->fetch('probe', $callback));
        $I->assertSame(1, $calls);
    }

    public function cachesFalsyValuesExactly(IntegrationTester $I): void
    {
        $I->wantToTest('caching falsy values, which read back unchanged');

        $values = [
            'zero' => 0,
            'false' => false,
            'null' => null,
            'empty-array' => [],
            'empty-string' => '',
        ];

        foreach ($values as $label => $value) {
            $calls = 0;
            $callback = function () use (&$calls, $value) {
                $calls++;

                return $value;
            };

            $this->store->fetch(['probe', 'falsy', $label], $callback);

            $I->assertSame($value, $this->store->fetch(['probe', 'falsy', $label], $callback), $label);
            $I->assertSame(1, $calls, "{$label}: the callback runs once");
        }
    }

    public function refreshesWhenTheRecordInTheKeyChanges(IntegrationTester $I): void
    {
        $I->wantToTest('refreshing an entry on every save of the record in its key, under the same key');

        $user = User::findFirst(5);
        $this->store->fetch([$user, 'roles'], fn () => 'revision 0');

        $I->assertSame('revision 0', $this->store->fetch([$user, 'roles'], fn () => $I->fail('Not cached.')));

        // two saves within one second: each is a new revision, so a new version
        foreach (['revision 1', 'revision 2'] as $value) {
            $user->update();

            $I->assertSame($value, $this->store->fetch([$user, 'roles'], fn () => $value));
            $I->assertSame($value, $this->store->fetch([$user, 'roles'], fn () => $I->fail('Not cached.')));
        }

        // the new value replaced the old one: one key, no orphan
        $I->assertTrue($I->getService('modelsCache')->has('user.5.roles'));
    }

    public function refreshesWhenAModelItDependsOnIsTouched(IntegrationTester $I): void
    {
        $I->wantToTest('refreshing an entry when a model it depends on starts a new generation');

        $this->store->fetch(['role', 'labels'], fn () => 'before', dependsOn: [Role::class]);

        $I->assertSame(
            'before',
            $this->store->fetch(['role', 'labels'], fn () => $I->fail('Not cached.'), dependsOn: [Role::class]),
        );

        $this->store->touch(Role::class);

        $I->assertSame('after', $this->store->fetch(['role', 'labels'], fn () => 'after', dependsOn: [Role::class]));
    }

    public function keepsGenerationsUnderReadableKeys(IntegrationTester $I): void
    {
        $I->wantToTest('storing a model generation under a key built like any other');

        // the key the cache manager kept it under until 7.0; a cache that
        // predates 7.0 may still hold one, so start without it
        $cache = $I->getService('modelsCache');
        $cache->delete('StubDomainModelRole');

        $this->store->touch(Role::class);

        $I->assertTrue($cache->has('generation.Stub.Domain.Model.Role'));
        $I->assertFalse($cache->has('StubDomainModelRole'));
    }

    public function refreshesWhenCacheInvalidateableTouchesADependency(IntegrationTester $I): void
    {
        $I->wantToTest('refreshing an entry when CacheInvalidateable starts a new generation for a model it depends on');

        $this->store->fetch(['user', 'admins'], fn () => 'before', dependsOn: [User::class]);

        // Role's CacheInvalidateable behavior invalidates Role and User
        $role = Role::findFirst(5);
        $role->assign(['label' => 'Visitor']);
        $role->update();

        $I->assertSame('after', $this->store->fetch(['user', 'admins'], fn () => 'after', dependsOn: [User::class]));
    }

    public function requiresAStoreServiceForCacheInvalidateable(IntegrationTester $I): void
    {
        $I->wantToTest('CacheInvalidateable failing clearly when no cacheStore service is registered');

        $di = $I->getApplication()->getDI();
        $di->remove('cacheStore');

        try {
            $role = Role::findFirst(5);
            $role->assign(['label' => 'Visitor']);

            $I->expectThrowable(
                new RuntimeException(
                    'The CacheInvalidateable behavior needs a "cacheStore" service (Cache\\Store) in the DI container.'
                ),
                fn () => $role->update(),
            );
        } finally {
            (new CacheStoreProvider())->register($di);
        }
    }

    public function refreshesWhenAChildTouchesTheRecord(IntegrationTester $I): void
    {
        $I->wantToTest('refreshing an entry for a record when a child with Touchable changes');

        $user = User::findFirst(5);
        $version = $user->getCacheVersion();
        $this->store->fetch([$user, 'roles'], fn () => 'before');

        $membership = new Membership();
        $membership->assign(['role_id' => 2, 'user_id' => 5]);
        $membership->create();

        $user = User::findFirst(5);

        $I->assertNotEquals($version, $user->getCacheVersion());
        $I->assertSame('after', $this->store->fetch([$user, 'roles'], fn () => 'after'));
    }

    public function servesTheExpiredValueWhileOneCallerRecomputes(IntegrationTester $I): void
    {
        $I->wantToTest('stampede protection: callers served the expired value while the first recomputes it');

        $store = $this->clockedStore($I, raceConditionTtl: 10);
        $store::$now = 1000.0;
        $store->fetch('probe', fn () => 'old', ttl: 60);

        // fresh until it expires
        $store::$now = 1059.0;
        $I->assertSame('old', $store->fetch('probe', fn () => $I->fail('Recomputed while fresh.'), ttl: 60));

        // expired: the first caller recomputes, and a caller arriving
        // meanwhile is served the expired value instead of recomputing too
        $store::$now = 1061.0;
        $result = $store->fetch(
            'probe',
            function () use ($store, $I) {
                $I->assertSame(
                    'old',
                    $store->fetch('probe', fn () => $I->fail('A second caller recomputed.'), ttl: 60),
                );

                return 'new';
            },
            ttl: 60,
        );

        $I->assertSame('new', $result);
        $I->assertSame('new', $store->fetch('probe', fn () => $I->fail('Not cached.'), ttl: 60));
    }

    public function recomputesInEveryCallerWithoutStampedeProtection(IntegrationTester $I): void
    {
        $I->wantToTest('every caller recomputing an expired entry when stampede protection is off');

        $store = $this->clockedStore($I);
        $store::$now = 1000.0;
        $store->fetch('probe', fn () => 'old', ttl: 60);
        $store::$now = 1061.0;
        $calls = 0;

        $store->fetch(
            'probe',
            function () use ($store, &$calls) {
                $calls++;
                $store->fetch('probe', function () use (&$calls) {
                    $calls++;

                    return 'new';
                }, ttl: 60);

                return 'new';
            },
            ttl: 60,
        );

        $I->assertSame(2, $calls);
    }

    public function neverServesAChangedVersionAsTheExpiredValue(IntegrationTester $I): void
    {
        $I->wantToTest('stampede protection serving an expired value only under its own version');

        $store = $this->clockedStore($I, raceConditionTtl: 10);
        $user = User::findFirst(5);
        $store::$now = 1000.0;
        $store->fetch([$user, 'roles'], fn () => 'old', ttl: 60);

        // the user changes, and the entry expires
        $user->update();
        $store::$now = 1061.0;
        $calls = 0;

        $store->fetch(
            [$user, 'roles'],
            function () use ($store, $user, &$calls) {
                $calls++;
                $store->fetch([$user, 'roles'], function () use (&$calls) {
                    $calls++;

                    return 'new';
                }, ttl: 60);

                return 'new';
            },
            ttl: 60,
        );

        $I->assertSame(2, $calls);
    }

    public function readsEntriesWrittenWithoutAnExpiry(IntegrationTester $I): void
    {
        $I->wantToTest('reading an entry written before entries recorded their expiry');

        $I->getService('modelsCache')->set('probe', ['version' => '', 'data' => 'kept'], 60);

        $I->assertSame('kept', $this->store->fetch('probe', fn () => $I->fail('Not read.')));
    }

    public function recomputesAFreshEntryWhenForced(IntegrationTester $I): void
    {
        $I->wantToTest('a forced fetch recomputing a fresh entry and overwriting it');

        $this->store->fetch('probe', fn () => 'old');

        $I->assertSame('new', $this->store->fetch('probe', fn () => 'new', force: true));
        // the forced value replaced the entry
        $I->assertSame('new', $this->store->fetch('probe', fn () => $I->fail('Not cached.')));
    }

    public function keepsTheEntrysVersionWhenForced(IntegrationTester $I): void
    {
        $I->wantToTest('a forced fetch storing the entry under its current version');

        $user = User::findFirst(5);
        $this->store->fetch([$user, 'roles'], fn () => 'old');
        $this->store->fetch([$user, 'roles'], fn () => 'new', force: true);

        $I->assertSame('new', $this->store->fetch([$user, 'roles'], fn () => $I->fail('Not cached.')));

        // a change to the user still refreshes the forced entry
        $user->update();

        $I->assertSame('newer', $this->store->fetch([$user, 'roles'], fn () => 'newer'));
    }

    public function fetchesSeveralEntriesAtOnce(IntegrationTester $I): void
    {
        $I->wantToTest('fetching several entries at once, calling the callback for the missing ones only');

        $this->store->fetch(['probe', 'b'], fn () => 'cached b');
        $asked = [];

        $values = $this->store->fetchMulti(
            [['probe', 'a'], ['probe', 'b'], ['probe', 'c']],
            function (array $parts) use (&$asked) {
                $asked[] = $parts[1];

                return "fresh {$parts[1]}";
            },
        );

        $I->assertSame(
            ['probe.a' => 'fresh a', 'probe.b' => 'cached b', 'probe.c' => 'fresh c'],
            $values,
        );
        $I->assertSame(['a', 'c'], $asked);

        // the missing entries are cached now
        $I->assertSame(
            ['probe.a' => 'fresh a', 'probe.b' => 'cached b', 'probe.c' => 'fresh c'],
            $this->store->fetchMulti(
                [['probe', 'a'], ['probe', 'b'], ['probe', 'c']],
                fn () => $I->fail('Not cached.'),
            ),
        );
    }

    public function refreshesOnlyTheEntriesWhoseRecordChanged(IntegrationTester $I): void
    {
        $I->wantToTest('fetchMulti refreshing only the entries whose record changed, and all on a dependency');

        $users = [User::findFirst(4), User::findFirst(5)];
        $keys = array_map(fn (User $user) => [$user, 'roles'], $users);
        $this->store->fetchMulti($keys, fn (array $parts) => 'old', dependsOn: [Role::class]);

        $users[1]->update();
        $asked = [];
        $load = function (array $parts) use (&$asked) {
            $asked[] = $parts[0]->getCacheKey();

            return 'new';
        };

        $this->store->fetchMulti($keys, $load, dependsOn: [Role::class]);
        $I->assertSame(['user.5'], $asked);

        // a new Role generation refreshes every entry that depends on it
        $this->store->touch(Role::class);
        $asked = [];
        $this->store->fetchMulti($keys, $load, dependsOn: [Role::class]);
        $I->assertSame(['user.4', 'user.5'], $asked);
    }

    public function cachesFalsyValuesWithFetchMulti(IntegrationTester $I): void
    {
        $I->wantToTest('fetchMulti caching falsy values, which read back unchanged');

        $values = ['probe.a' => 0, 'probe.b' => null, 'probe.c' => []];
        $this->store->fetchMulti(['probe.a', 'probe.b', 'probe.c'], fn (array $parts) => $values[$parts[0]]);

        $I->assertSame(
            $values,
            $this->store->fetchMulti(['probe.a', 'probe.b', 'probe.c'], fn () => $I->fail('Not cached.')),
        );
    }

    public function readsSeveralEntriesInOneRoundTrip(IntegrationTester $I): void
    {
        $I->wantToTest('fetchMulti reading every entry with one MGET on Redis');

        $this->store->fetchMulti(['probe.a', 'probe.b', 'probe.c'], fn () => 'value');
        $redis = $I->getService('modelsCache')->getAdapter()->getAdapter();
        $redis->rawCommand('CONFIG', 'RESETSTAT');

        $this->store->fetchMulti(['probe.a', 'probe.b', 'probe.c'], fn () => $I->fail('Not cached.'));

        $stats = $redis->info('commandstats');
        $I->assertStringStartsWith('calls=1,', $stats['cmdstat_mget'] ?? '');
        $I->assertArrayNotHasKey('cmdstat_get', $stats);
    }

    public function movesGenerationsOnAgainWhenTheTransactionCommits(IntegrationTester $I): void
    {
        $I->wantToTest('CacheInvalidateable starting a new generation again once the transaction commits');

        // every test runs in a transaction, which is rolled back afterwards;
        // the commit is announced by hand, as the connection would
        $db = $I->getService('db');
        $cache = $I->getService('modelsCache');
        $I->assertTrue($db->isUnderTransaction());

        $role = Role::findFirst(5);
        $role->assign(['label' => 'Visitor']);
        $role->update();
        $saved = $cache->get('generation.Stub.Domain.Model.Role');

        $db->getEventsManager()->fire('db:commitTransaction', $db);
        $committed = $cache->get('generation.Stub.Domain.Model.Role');
        $I->assertNotEquals($saved, $committed);

        // once only: the listener is gone after the commit
        $db->getEventsManager()->fire('db:commitTransaction', $db);
        $I->assertEquals($committed, $cache->get('generation.Stub.Domain.Model.Role'));
    }

    public function leavesGenerationsAloneWhenTheTransactionRollsBack(IntegrationTester $I): void
    {
        $I->wantToTest('no second generation when the transaction rolls back');

        $db = $I->getService('db');
        $cache = $I->getService('modelsCache');

        $role = Role::findFirst(5);
        $role->assign(['label' => 'Visitor']);
        $role->update();
        $saved = $cache->get('generation.Stub.Domain.Model.Role');

        $db->getEventsManager()->fire('db:rollbackTransaction', $db);
        $db->getEventsManager()->fire('db:commitTransaction', $db);
        $I->assertEquals($saved, $cache->get('generation.Stub.Domain.Model.Role'));
    }

    public function deletesAnEntry(IntegrationTester $I): void
    {
        $I->wantToTest('deleting an entry by its parts');

        $user = User::findFirst(5);
        $this->store->fetch([$user, 'roles'], fn () => 'cached');

        $I->assertTrue($this->store->delete([$user, 'roles']));
        $I->assertSame('fresh', $this->store->fetch([$user, 'roles'], fn () => 'fresh'));
    }

    /**
     * A store whose clock the test sets.
     */
    private function clockedStore(IntegrationTester $I, ?int $raceConditionTtl = null): Store
    {
        return new class ($I->getService('modelsCache'), 60, $raceConditionTtl) extends Store {
            public static float $now = 0.0;

            protected function now(): float
            {
                return self::$now;
            }
        };
    }
}
