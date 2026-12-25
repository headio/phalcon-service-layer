# Phalcon service layer

A simple repository service implementation for Phalcon 5 projects

[![CI](https://github.com/headio/phalcon-service-layer/actions/workflows/ci.yml/badge.svg)](https://github.com/headio/phalcon-service-layer/actions/workflows/ci.yml) [![Packagist](https://img.shields.io/packagist/v/headio/phalcon-service-layer)](https://packagist.org/packages/headio/phalcon-service-layer)

## Introduction

This library provides a layered architecture promising easier unit and integration testing.

The service layer handles business logic, mediating between the application layer (controller or handler) and the domain, interacting with a single repository or multiple repositories. All repositories extend an abstract **query repository**, providing a collection-like interface, with well-defined query methods. Hence all queries are isolated in the repository layer.

Phalcon ORM implements the active record pattern, therefore the responsiblity of persistence remains with the active record, in contrast to the repository service pattern / data mapper (Doctrine), where repositories manage the entity lifecycle.

If you have been reading between the lines, you have probably gathered this is a hybrid solution offering: testability, reuseability and prevention of logic leaking into the application layer. The trade-off is you need to write, test and maintain some extra boiler-plate code.

Naturally, you can avoid this paradigm by integrating a data mapper (Doctrine, Atlas ORM etc.) with Phalcon. Nevertheless, for those enjoying the performance of Phalcon ORM, this library may be of interest.

## Dependencies

* PHP 8.3+
* Phalcon 5.23+

### Older versions

Releases are tagged from `main`. The old version branches (`3.x`, `4.x`, `5.x` and their minor branches) and their `*-dev` versions are gone, but every tag remains, so require a tagged version:

| Version | PHP | Phalcon |
|---|---|---|
| `^9.0` | 8.3+ | 5.23+ |
| `^8.0` | 8.3+ | 5.23+ |
| `^7.0` | 8.3+ | 5.23+ |
| `^6.0` | 8.3+ | 5.23+ |
| `^5.0` | 8.2+ | 5.23+ |
| `^3.7` | 8.0 | 5 |
| `^2.3` | 7.4 | 4.1 |
| `^1.0` | 7.2+ | 3.4 |

## Installation

### Composer

Open a terminal window and run:

```bash
composer require headio/phalcon-service-layer
```

## Usage

Assuming the following project structure, let's create the layers to handle removing a record from storage as a simple usage example.

```bash
├── src
│   │── Module
│   │    │── Admin
│   │    │    │── Controller
│   │    │    │    │── Foo
│   │    │    │── Module.php
│   │── Domain
│   │    │── Model
│   │    │    │── Foo
│   │    │── Repository
│   │    │    │── Foo
│   │    │── Service
│   │    │    │── Foo
│   │── Provider
│   │    │── FooService
└──
```

### Registering a service provider

Create a new **Foo** service dependency inside the service provider directory **/src/Provider/**.

```php
declare(strict_types=1);

namespace App\Provider;

use App\Domain\Repository\Foo as Repository;
use App\Domain\Service\Foo as Service;
use Headio\Phalcon\ServiceLayer\Repository\Factory;
use Phalcon\Di\ServiceProviderInterface;
use Phalcon\Di\DiInterface;

class Foo implements ServiceProviderInterface
{
    public function register(DiInterface $di): void
    {
        $di->setShared(
            'fooService',
            function () {
                $repository = Factory::create(Repository::class);
                $service = new Service($repository);

                return $service;
            }
        );
    }
}
```

Alternatively, create the dependency on a per-module basis.

```php
declare(strict_types=1);

namespace App\Module\Admin;

use App\Domain\Repository\Foo as Repository;
use App\Domain\Service\Foo as Service;
use Headio\Phalcon\ServiceLayer\Repository\Factory;
use Phalcon\Di\DiInterface;
use Phalcon\Loader;
use Phalcon\Mvc\ModuleDefinitionInterface;

class Module implements ModuleDefinitionInterface
{
    /**
     * {@inheritDoc}
     */
    public function registerAutoloaders(?DiInterface $container = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function registerServices(DiInterface $container)
    {
        $container->setShared(
            'fooService',
            function () use ($container) {
                $repository = Factory::create(Repository::class);
                $service = new Service($repository);

                return $service;
            }
        );
    }
}
```

### Controller/Handler

Now the service is in place, the controller can interact with the service layer by injecting the service into the controller via the **OnConstruct** method.

```php
namespace App\Module\Admin\Controller;

use App\Domain\Service\FooInterface;
use Phalcon\Mvc\Controller;

class Foo extends Controller
{
    private FooInterface $service;

    /**
     * Inject service layer dependencies
     */
    public function onConstruct(): void
    {
        $this->service = $this->getDI()->get('fooService');
    }
}
```

### Service layer

The service layer interacts with one repository (or multiple repositories) to process the business logic. In the example below, the service removes a model instance by primary key and returns to the list view. `delete()` comes from the library's **TransactionalTrait**: it deletes the record in a transaction of its own and throws `Phalcon\Mvc\Model\Transaction\Failed` if the delete fails, so the service only handles success.

```php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Repository\FooInterface;
use App\Domain\Service\FooInterface as ServiceInterface;
use Headio\Phalcon\ServiceLayer\Service\Traits\TransactionalTrait;
use Phalcon\Di\Injectable;
use Phalcon\Http\ResponseInterface;

class Foo extends Injectable implements ServiceInterface
{
    use TransactionalTrait;

    public function __construct(private FooInterface $repository)
    {
    }

    /**
     * Delete a model instance and return to the list view.
     *
     * @throws \Phalcon\Mvc\Model\Transaction\Failed
     */
    public function deleteModel(int $id): ResponseInterface
    {
        $model = $this->repository->findByPk($id);
        $this->delete($model);
        $this->flashSession->notice('Task completed');

        return $this->response->redirect(['for' => 'adminFoos']);
    }
}
```

To write several models together, see [Transactions](#transactions).

### Transactions

**TransactionalTrait** runs a service's writes in transactions of the `transactionManager` service. Phalcon's `FactoryDefault` container registers it; with another container, register `Phalcon\Mvc\Model\Transaction\Manager` yourself. Register `db` as a shared service, so that the transaction and the models use the same connection.

| Method | Purpose |
|---|---|
| `insert($model)`, `update($model)`, `delete($model)` | Write one record; return `true`, or throw if it fails. |
| `transactional($callback)` | Run a callback that writes several models, and return its result. |

All four are protected: the service decides what belongs in one transaction, and controllers call the service. Here an order and its invoice are stored together, or not at all:

```php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\Invoice;
use App\Domain\Model\Order;
use Headio\Phalcon\ServiceLayer\Service\Traits\TransactionalTrait;
use Phalcon\Di\Injectable;

class Checkout extends Injectable
{
    use TransactionalTrait;

    /**
     * Store an order and its invoice, or neither.
     *
     * @throws \Phalcon\Mvc\Model\Transaction\Failed
     */
    public function placeOrder(Order $order, Invoice $invoice): Order
    {
        return $this->transactional(function () use ($order, $invoice): Order {
            $this->insert($order);
            $invoice->setOrderId($order->getId());
            $this->insert($invoice);

            return $order;
        });
    }
}
```

#### Commit and rollback

| The callback | The transaction | The caller gets |
|---|---|---|
| returns anything but `false` | commits | the callback's result |
| returns `false` | rolls back | `Phalcon\Mvc\Model\Transaction\Failed` |
| throws | rolls back | the same exception |

A failed `insert()`, `update()` or `delete()` throws `Transaction\Failed`, whose `getRecord()` is the model that failed. With the ORM's `exceptionOnFailedSave` option on, it throws Phalcon's `ValidationFailed` instead.

#### Nested calls

A call made inside a transaction joins it, including calls made by other services: only the outermost call commits or rolls back. In the example above, `insert()` commits nothing itself, so a failing invoice undoes the order too.

Let the exception of an inner call through. If the outer callback catches it and carries on, whatever the inner call had already written is committed.

#### Saving models yourself

The callback receives the transaction. Attach it to the models you save without the trait's methods, and pass it to a repository's `unlink()`:

```php
$this->transactional(function (TransactionInterface $transaction) use ($user, $roleIds): bool {
    $user->setTransaction($transaction);

    return $user->update()
        && $this->roleRepository->unlink('roles', $user, $roleIds, $transaction);
});
```

### Repository

All repositories must extend the abstract query repository and implement one abstract method.

```php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\Foo as Model;
use App\Domain\Repository\FooInterface;
use Headio\Phalcon\ServiceLayer\Repository\QueryRepository;

class Foo extends QueryRepository implements FooInterface
{
    /**
     * Return the model name managed by this repository.
     */
    protected function getModelName(): string
    {
        return Model::class;
    }
}
```

The **Foo** repository can implement additional interfaces, e.g. **FooInterface**, providing further concrete methods for the service layer.

The abstract query repository implements the following repository interface:

```php
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Repository;

use Headio\Phalcon\ServiceLayer\Model\CriteriaInterface;
use Headio\Phalcon\ServiceLayer\Model\ModelInterface;
use Headio\Phalcon\ServiceLayer\Paginator\Adapter\CursorInterface;
use Headio\Phalcon\ServiceLayer\Paginator\Cursor\QueryableInterface;
use Phalcon\Mvc\Model\ResultsetInterface;
use Phalcon\Mvc\Model\Query\BuilderInterface;

interface RepositoryInterface
{
    /**
     * Return an instance of the query criteria pre-populated
     * with the model managed by this repository.
     */
    public function createCriteria(): CriteriaInterface;

    /**
     * Return an instance of the query builder.
     */
    public function createBuilder(?array $params = null): BuilderInterface;

    /**
     * Fetch a column value by query criteria from storage.
     */
    public function fetchColumn(CriteriaInterface $criteria): mixed;

    /**
     * Fetch records by query criteria from storage.
     */
    public function find(CriteriaInterface $criteria): ResultsetInterface;

    /**
     * Fetch record by primary key from storage.
     */
    public function findByPk(int $id): ModelInterface;

    /**
     * Fetch first record by query criteria from storage.
     */
    public function findFirst(CriteriaInterface $criteria): ModelInterface;

    /**
     * Fetch first record by property name from storage.
     */
    public function findFirstBy(string $property, mixed $value): ModelInterface;

    /**
     * Return the fully qualified (or unqualified) class name
     * for the model managed by this repository.
     */
    public function getModel(bool $unqualified = false): string;

    /**
     * Return a collection of records using a cursor-based
     * pagination strategy.
     */
    public function paginateWithCursor(
        QueryableInterface $query,
        CriteriaInterface $criteria,
        int $limit,
    ): CursorInterface;
}
```

In addition, a relationship trait is provided to simplify handling model relationships.

```php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\Foo as Model;
use App\Domain\Repository\FooInterface;
use Headio\Phalcon\ServiceLayer\Repository\QueryRepository;
use Headio\Phalcon\ServiceLayer\Repository\Traits\RelationshipTrait;

class Foo extends QueryRepository implements FooInterface
{
    use RelationshipTrait;

    /**
     * Return the model name managed by this repository.
     */
    protected function getModelName(): string
    {
        return Model::class;
    }
}
```

### Cache store

The cache store caches the way Rails' `Rails.cache.fetch` does: you name what you cache, and each entry carries a version that decides whether it's still fresh. Keys are readable, such as `user.5.roles`, so you can find, inspect and delete them. (Query caching, which hashed each query's SQL into its key, was removed in 7.0: see [UPGRADE-7.0.md](UPGRADE-7.0.md).)

#### Registering the store

```php
declare(strict_types=1);

namespace App\Provider;

use Headio\Phalcon\ServiceLayer\Cache\Store;
use Phalcon\Di\DiInterface;
use Phalcon\Di\ServiceProviderInterface;

class CacheStore implements ServiceProviderInterface
{
    public function register(DiInterface $di): void
    {
        $di->setShared(
            'cacheStore',
            function () use ($di) {
                // any Phalcon cache, and a default TTL in seconds
                return new Store($di->get('modelsCache'), 3600);
            }
        );
    }
}
```

The **CacheInvalidateable** behavior uses this `cacheStore` service, and needs it.

#### Fetching

`fetch()` returns the cached value for a key, or calls the callback, caches what it returns and returns that. Falsy values (`0`, `false`, `null`, `''`, `[]`) are cached too.

```php
declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\Role;
use App\Domain\Model\User as UserModel;
use App\Domain\Repository\UserInterface as Repository;
use Headio\Phalcon\ServiceLayer\Model\CriteriaInterface;
use Phalcon\Di\Injectable;
use Phalcon\Mvc\Model\ResultsetInterface;

class User extends Injectable
{
    public function __construct(private Repository $repository)
    {
    }

    /**
     * Cached under "user.5.roles"; refreshed whenever the user is saved.
     */
    public function getRoles(UserModel $user): ResultsetInterface
    {
        return $this->cacheStore->fetch(
            [$user, 'roles'],
            fn () => $this->repository->getRoles($user),
        );
    }

    /**
     * Cached under "user.admins" for 10 minutes; refreshed whenever a user
     * or a role changes.
     */
    public function getAdmins(CriteriaInterface $criteria): ResultsetInterface
    {
        return $this->cacheStore->fetch(
            ['user', 'admins'],
            fn () => $this->repository->find($criteria),
            ttl: 600,
            dependsOn: [UserModel::class, Role::class],
        );
    }
}
```

A key is built from parts: strings, numbers and cacheable records. Phalcon's cache accepts only letters, digits, `.`, `-` and `_` in a key, so the parts are joined with `.`, and `\`, `/`, `:` and spaces become dots:

| Parts | Key |
|---|---|
| `[$user, 'roles']` | `user.5.roles` |
| `[new User(), 'roles']` | `user.new.roles` |
| `['user', 'admins']` | `user.admins` |
| `['page', 2]` | `page.2` |
| `[User::class, 'count']` | `App.Domain.Model.User.count` |

How long, whether, and when to recompute are decided per call:

- **TTL:** `ttl: 600` (seconds, or a `DateInterval`) caches that entry for that long; without it, the store's default applies.
- **No cache:** call the repository without `fetch()`, e.g. `$this->repository->find($criteria)`. To decide at run time: `$useCache ? $this->cacheStore->fetch($key, $load) : $load()`.
- **Recompute:** `force: true` runs the callback and overwrites the entry even when it's fresh, like Rails' `force: true`.

```php
$admins = $this->cacheStore->fetch(['user', 'admins'], $load, ttl: 600, force: true);
```

The store also has:

- `key($parts)`: the key the parts build, to inspect an entry;
- `delete($parts)`: remove an entry;
- `touch(Role::class, ...)`: start a new generation for models (see below).

#### Fetching several entries

`fetchMulti()` fetches several entries at once, like Rails' `fetch_multi`. The callback runs once for each key that isn't cached, with that key's parts, and the values come back keyed by their keys, in order:

```php
$rolesByUser = $this->cacheStore->fetchMulti(
    array_map(fn (UserModel $user) => [$user, 'roles'], $users),
    fn (array $parts) => $this->repository->getRoles($parts[0]),
    ttl: 600,
);
// ['user.4.roles' => ..., 'user.5.roles' => ...]
```

The entries are read in one go: Phalcon's Redis adapter sends a single `MGET`. The missing ones are written together, though the Redis adapter still sends one command for each. `ttl` and `dependsOn` apply to every entry, and each entry's version also covers the records in its own key, so a change to one user refreshes only that user's entry.

#### When an entry refreshes

Each entry is stored with a version. Reading it under a different version is a miss: the callback runs, and its value replaces the old one under the same key, so stale entries don't pile up. The version combines:

- **the version of each record in the key.** `[$user, 'roles']` refreshes whenever the user changes;
- **the generation of each model in `dependsOn`.** A model starts a new generation when `touch()` is called for it, or when the **CacheInvalidateable** behavior of a model that lists it runs (after a save or delete). A generation is stored under a readable key too: `generation.App.Domain.Model.Role`.

A TTL still applies: the store's default, or the `ttl` given to `fetch()`.

#### Versioning a query by its records

`dependsOn` refreshes a cached query whenever any record of a model changes. For a query over a busy table, that's often. `collectionVersion()` of the repository versions the query by the records it selects instead, like a Rails collection's cache version: pass it as `version`, and the entry refreshes only when one of those records is created, saved or deleted.

```php
$admins = $this->cacheStore->fetch(
    ['user', 'admins'],
    fn () => $this->repository->find($criteria),
    version: $this->repository->collectionVersion($criteria),
);
```

It runs one aggregate query over the criteria's own SQL, so their conditions, order and limit apply: the row count, the sum of the primary key, and the sum of the `revision` column (every save adds 1), or without one the latest `modified` time (whole seconds). That's a query on every read, though a cheap one: use it for queries that are expensive enough to cache, on tables too busy for `dependsOn`. A model with neither column can't be versioned this way.

#### Stampede protection

When a popular entry expires, every request that reads it before the first one has recomputed it recomputes it too. `raceConditionTtl` prevents that, like Rails' `race_condition_ttl`: once the entry expires, the first caller extends it by that many seconds and recomputes it, while the callers arriving meanwhile are served the expired value.

```php
$admins = $this->cacheStore->fetch(
    ['user', 'admins'],
    fn () => $this->repository->find($criteria),
    ttl: 600,
    raceConditionTtl: 10,
);
```

Give the store a default as its third argument: `new Store($cache, 3600, 10)`. An entry whose version has changed is never served this way: stale data is, wrong data isn't. This is best effort, not a lock: callers arriving within the moment before the first one has extended the entry still recompute.

#### Making a model cacheable

A record in a key implements **CacheableInterface**. The **CacheKeyTrait** implements it: the key is the model's source and primary key (`user.5`, or `user.new` before it's saved), and the version is the record's `revision`.

```php
declare(strict_types=1);

namespace App\Domain\Model;

use Headio\Phalcon\ServiceLayer\Cache\CacheableInterface;
use Headio\Phalcon\ServiceLayer\Model\AbstractModel;
use Headio\Phalcon\ServiceLayer\Model\Behavior\Revisionable;
use Headio\Phalcon\ServiceLayer\Model\Traits\CacheKeyTrait;
use Headio\Phalcon\ServiceLayer\Model\Traits\RevisionableTrait;

class User extends AbstractModel implements CacheableInterface
{
    use CacheKeyTrait;

    use RevisionableTrait;

    public function initialize(): void
    {
        parent::initialize();
        $this->addBehavior(new Revisionable());
    }
}
```

The **Revisionable** behavior counts every save in a `revision` column, which the table needs:

```sql
ALTER TABLE `User` ADD `revision` int unsigned NOT NULL DEFAULT 0;
```

A new record starts at revision 1, and every save adds 1, including several within one second. The update increments the column in SQL (`revision = revision + 1`) and reads the result back, so two processes saving the same record at once get different revisions. Every save counts, even one that changes no other column.

Without a `revision` column, CacheKeyTrait falls back to the `modified` time that **TimestampableTrait** keeps. It counts whole seconds, so a second change within the same second keeps the version, and the entry stays stale until the next change or its TTL.

#### Which tables need a column

None, unless a record is part of a key. What versions an entry depends on how it's keyed:

| What you cache | What versions it | Column needed |
|---|---|---|
| A named query, e.g. `['user', 'admins']` with `dependsOn: [User::class]` | the generation of each model in `dependsOn`, kept in the cache and moved on by **CacheInvalidateable** | none |
| Data keyed on a record, e.g. `[$user, 'roles']`, that must refresh on every save | the record's `revision` | `revision` (**Revisionable**) |
| The same, where refreshing within a second is enough | the record's `modified` time | `modified` (**TimestampableTrait**) |
| The same, with neither column | nothing: only the TTL expires the entry | none |

Only a model used as part of a key implements **CacheableInterface**. A model generation moves on when its **CacheInvalidateable** runs, right after the save; inside a transaction, it moves on again once the transaction commits (and not if it rolls back). A reader between the save and the commit could cache the data being replaced under the first new generation; the second one makes that entry miss.

#### Touching related records

To refresh what's cached for a record when one of its children changes, add the **Touchable** behavior to the child, naming the relations to touch, like Rails' `belongs_to :user, touch: true`:

```php
declare(strict_types=1);

namespace App\Domain\Model;

use Headio\Phalcon\ServiceLayer\Model\AbstractModel;
use Headio\Phalcon\ServiceLayer\Model\Behavior\Touchable;

/**
 * @BelongsTo("user_id", "App\Domain\Model\User", "id", {"alias" : "user"})
 */
class Membership extends AbstractModel
{
    public function initialize(): void
    {
        parent::initialize();
        $this->addBehavior(new Touchable(['touch' => ['user']]));
    }
}
```

After a membership is saved or deleted, its user is touched, so entries keyed on the user refresh. A touch is one UPDATE, as with Rails' `touch`: it adds 1 to the user's `revision` and sets its `modified` time, whichever of the two columns it has, without the user's validation or behaviors, so a touch can't fail on them. `modified` is written in the column's type: a Unix timestamp in an integer column, as **TimestampableTrait** keeps it, or a date and time in a date-time column. The user then receives an `afterTouch` event.

With `'save' => true`, the user is saved through the ORM instead, with its `modified` time set, as touches were before 8.0: its validation and behaviors run (so its **Revisionable** counts a new revision), and a touch can fail on them.

```php
$this->addBehavior(new Touchable(['touch' => ['user'], 'save' => true]));
```

Either way, a **Touchable** behavior of the user's own cascades the touch upwards: after the user's save, or on `afterTouch`.

Statements in PHQL, such as `unlink()` of the **RelationshipTrait**, fire no model events, so they don't touch.

### Pagination

This library provides a cursor-based paginator adapter; see **_stub** directory inside the test directory for usage.

### The model

**The ORM's options.** Set them once, where the application boots, with `Orm::setup()`. It applies the options the library's models expect (`castOnHydrate` on, `notNullValidations` off), then any you pass, which win:

```php
use Headio\Phalcon\ServiceLayer\Model\Orm;

Orm::setup(['exceptionOnFailedSave' => true]);
```

Phalcon's `Model::setup()` writes process-global settings, so they apply to every model at once. Don't set them in a model's `initialize()`: the last model to initialize would decide them for all the others.

All models must extend the abstract **Model** class, which implements the following model interface:

```php
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model;

use Phalcon\Di\DiInterface;

interface ModelInterface extends \Phalcon\Mvc\ModelInterface
{
    /**
     * Return the model primary key attribute.
     */
    public function getPrimaryKey(): string;

    /**
     * Return the property binding type for a given property.
     */
    public function getPropertyBindType(string $property): int;

    /**
     * Return the model validation errors as an array representation.
     */
    public function getValidationErrors(): array;

    /**
     * Return an instance of the query criteria pre-populated
     * with the model.
     */
    public static function query(?DiInterface $container = null): CriteriaInterface;
}
```

### Validation

Validation can be implemented in the service layer or the model classes.

## Testing

The test suites run in Docker against MySQL and Redis containers:

```bash
make build   # once
make test    # the unit and integration suites
```

See [Contributing](#contributing) for the other checks.

## Contributing

Bug reports and pull requests are welcome. Here's how changes get from a branch to a release.

### Set up and run the checks

The checks run in Docker, so you need neither PHP, Phalcon, MySQL nor Redis on your machine.
`docker-compose.yml` defines three services: `php`, plus `mysql` and `redis`, which the tests use. The `makefile` wraps them; `make help` lists the targets.

```bash
make build      # build the php image (PHP 8.5 with Phalcon, pdo_mysql, redis and pcov)
make check      # code style, static analysis and the test suites
make coverage   # the test suites with a coverage report
make fix        # apply the code style
make shell      # a shell in the php container, with mysql and redis up
make down       # stop mysql and redis
```

`make install` (run by the other targets) copies `.env.dist` to `.env` when there is none; the values in it match the compose services.
MySQL loads `tests/_data/dump.sql` when it starts and keeps its data in memory, so `make down` resets the database.

To use another PHP version, set `PHP_VERSION`, e.g. `PHP_VERSION=8.3 make build check`.
Each version has its own image and its own Composer lock (`composer.lock.php<version>`, not committed), so switching versions needs no other step.

A change is ready when `make check` passes on PHP 8.3, the oldest version supported, and on the default. A bug fix comes with a test that fails without it.

### Branches, commits and pull requests

- **One branch, `main`.** Branch off it with a typed name: `feat/…`, `fix/…`, `docs/…`, `test/…`, `refactor/…`, `ci/…` or `chore/…`, e.g. `fix/cursor-next-url`.
- **[Conventional Commits](https://www.conventionalcommits.org).** For example `fix: keep the cursor when paging back`. Keep the subject under 72 characters, in the imperative, lowercase, with no trailing period. The type decides the next version (see below), so pick it carefully.
- **Changes reach `main` only by pull request.** PRs are merged with a rebase, never squashed, so every commit lands on `main` as written. Nobody pushes to `main` directly or creates tags by hand.
- **The `checks` status must pass.** It's the GitHub Actions job that runs code style and Psalm on PHP 8.3, and the tests on PHP 8.3 and 8.5, against MySQL and Redis service containers. It runs on pull requests only, in a single job, to keep Actions minutes low. A PR that changes only Markdown skips the PHP steps but still reports `checks`.

### Releases

Releases are automated with [release-please](https://github.com/googleapis/release-please):

1. Each merge to `main` updates an open release PR, `chore(main): release x.y.z`. It holds the next version and its `CHANGELOG.md` entry.
2. The version comes from the commit types merged since the last release:
   - `fix:` gives a patch release;
   - `feat:` gives a minor release;
   - a `!` after the type, or a `BREAKING CHANGE:` footer, gives a major release;
   - `docs`, `test`, `ci`, `chore` and `refactor` on their own don't create a release.
3. The release PR is merged automatically once its `checks` pass. That tags the version (`vX.Y.Z`) and publishes a GitHub release. Packagist picks up the tag through its webhook.

To land several breaking changes as one major release, the maintainer sets the repository variable `RELEASE_AUTOMERGE` to `false`: the release PR then stays open, as a draft so it can't be merged by accident, and collects every merge until it's marked ready and merged by hand, or the variable is removed.

So don't edit `CHANGELOG.md` or `.release-please-manifest.json` by hand. Release-please owns them, and a release is just the next merged `feat` or `fix`.

### Working with Claude Code

The repository has a [`CLAUDE.md`](CLAUDE.md) for [Claude Code](https://claude.com/claude-code). It holds the rules above in the form Claude Code follows: how to run the checks, the code and test conventions, how CI is kept cheap, and the git and release workflow. Claude Code reads it automatically when it works in this repository.

- If you use Claude Code, it should follow `CLAUDE.md`. Review its branches, commits and pull requests against the rules above like any other contribution.
- If you change the workflow, the checks or a convention, update `CLAUDE.md` in the same pull request so the two don't drift apart.

## License

Phalcon service layer is open-source and licensed under [MIT License](http://opensource.org/licenses/MIT).
