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

#### Query caching

> **Deprecated since 5.2, removed in 7.0.** Query caching (**CacheableTrait**, **CacheListener** and the cache manager) hashes each query's SQL into its key. Use the [cache store](#cache-store) instead, which names its keys. Until 6.0 the two share their model generations, so **CacheInvalidateable** refreshes both, and you can move one query at a time.

Query caching is handled utilizing Phalcon's event manager.
To get started first include the **CacheableTrait** in your repository; the **EventsAwareInterface** is implemented inside the cacheable trait.

```php
declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\User as Model;
use Headio\Phalcon\ServiceLayer\Model\ModelInterface;
use Headio\Phalcon\ServiceLayer\Repository\QueryRepository;
use Headio\Phalcon\ServiceLayer\Repository\Traits\CacheableTrait;
use Phalcon\Events\EventsAwareInterface;

class User extends QueryRepository implements UserInterface, EventsAwareInterface
{
    use CacheableTrait;

    /**
     * Return the model name managed by this repository.
     */
    protected function getModelName(): string
    {
        return Model::class;
    }
}
```

Then create a service provider for your service layer, or a repository if you want to omit the service layer and work with repositories directly. The example below utilizes Phalcon's service provider interface.

```php
declare(strict_types=1);

namespace App\Provider;

use App\Domain\Repository\Foo as Repository;
use App\Domain\Service\Foo as Service;
use Headio\Phalcon\ServiceLayer\Listener\CacheListener;
use Headio\Phalcon\ServiceLayer\Repository\Factory;
use Phalcon\Di\ServiceProviderInterface;
use Phalcon\Di\DiInterface;
use Phalcon\Events\Manager as EventsManager;

class Foo implements ServiceProviderInterface
{
    public function register(DiInterface $di): void
    {
        $di->setShared(
            'fooService',
            function () {
                $eventsManager = new EventsManager();
                // factory instantiation
                $repository = Factory::create(Repository::class);
                $repository->setEventsManager($eventsManager);
                $cacheManager = $this->get('cacheManager');
                // attach the cache event listener and inject the
                // cache manager dependency
                $eventsManager->attach(
                    'cache',
                    new CacheListener(
                        $cacheManager
                    )
                );
                $service = new Service($repository);

                return $service;
            }
        );
    }
}
```

##### Cache event listener

The event listener provides two methods to handle caching, see below.

```php
/**
 * This event listener provides caching functionality for repositories.
 */
class CacheListener
{
    public function __construct(private ManagerInterface $manager)
    {
    }

    /**
     * Appends a cache declaration to a Phalcon query instance.
     */
    public function append(
        EventInterface $event,
        RepositoryInterface $repository,
        QueryInterface $query,
    ): QueryInterface;

    /**
     * Fetches data from cache or storage using the cache-aside
     * strategy.
     */
    public function fetch(
        EventInterface $event,
        RepositoryInterface $repository,
        array $context,
    ): ModelInterface|ResultsetInterface;
}
```

To trigger a cache event, see the following concrete examples from the cacheable trait.

```php
trait CacheableTrait
{
    /**
     * Fetch first record by query criteria from cache or storage.
     *
     * @throws NotFoundException
     */
    public function findFirst(CriteriaInterface $criteria): ModelInterface
    {
        $query = $criteria
            ->createBuilder()
            ->getQuery()
            ->setUniqueRow(true)
        ;
        $this->eventsManager->fire('cache:append', $this, $query);
        $model = $query->execute();

        if (!$model instanceof ModelInterface) {
            throw new NotFoundException('404 Not Found');
        }

        return $model;
    }

    /**
     * Fetch data from cache or storage.
     */
    public function fromCache(
        QueryInterface|array $query,
        Closure $callable,
        DateInterval|int|null $lifetime = null,
    ): ResultsetInterface|ModelInterface|null {
        $key = $this->cacheManager->generateKey(
            $this->getModel(),
            $query,
        );

        return $this->eventsManager->fire(
            'cache:fetch',
            $this,
            [$key, $callable],
        );
    }

    // ...
}
```

### Cache store

The cache store is a second way to cache, after Rails' `Rails.cache.fetch`: you name what you cache, and each entry carries a version that decides whether it's still fresh. Keys are readable, such as `user.5.roles`, so you can find, inspect and delete them, where query caching hashes the SQL.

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
                // the cache the cache manager uses, and a default TTL in seconds
                return new Store($di->get('modelsCache'), 3600);
            }
        );
    }
}
```

Give the store the cache that the cache manager uses: the two then share their model versions (see below). With a `cacheStore` service registered, the **CacheInvalidateable** behavior uses it, so once nothing uses query caching, the `cacheManager` service can go.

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

The store also has:

- `key($parts)`: the key the parts build, to inspect an entry;
- `delete($parts)`: remove an entry;
- `touch(Role::class, ...)`: start a new generation for models (see below).

#### When an entry refreshes

Each entry is stored with a version. Reading it under a different version is a miss: the callback runs, and its value replaces the old one under the same key, so stale entries don't pile up. The version combines:

- **the version of each record in the key.** `[$user, 'roles']` refreshes whenever the user changes;
- **the generation of each model in `dependsOn`.** A model starts a new generation when `touch()` is called for it, or when the **CacheInvalidateable** behavior or `invalidateCache()` of the cache manager invalidates it: the store and the cache manager keep their model versions under the same keys.

A TTL still applies: the store's default, or the `ttl` given to `fetch()`.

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

After a membership is saved or deleted, its user is updated: a new revision, so entries keyed on the user refresh. The user's own behaviors run too, so touches cascade upwards. Two things to know:

- the parent is saved through the ORM, so its validation runs;
- statements in PHQL, such as `unlink()` of the **RelationshipTrait**, fire no model events, so they don't touch.

#### Moving from query caching

With query caching, the repository caches every query it runs, under a key hashed from the SQL:

```php
// repository: class User extends QueryRepository implements EventsAwareInterface { use CacheableTrait; ... }
$admins = $repository->remember(600)->find($criteria);  // cached for 10 minutes
$fresh = $repository->nocache()->find($criteria);       // not cached
```

With the cache store, the repository just queries, and the service decides what to cache, under which name and for how long:

```php
// repository: class User extends QueryRepository { ... }, no CacheableTrait or events manager
$admins = $this->cacheStore->fetch(
    ['user', 'admins'],
    fn () => $this->repository->find($criteria),
    ttl: 600,
    dependsOn: [UserModel::class],
);
$fresh = $this->repository->find($criteria);             // not cached
```

To move a repository across:

1. Register the `cacheStore` service, on the cache the cache manager uses.
2. Wrap each query you want cached in `fetch()`, with a name and the models it reads in `dependsOn`. Models listed in **CacheInvalidateable** refresh both kinds of entry meanwhile, so this can go one query at a time.
3. Remove **CacheableTrait** from the repository, and the **CacheListener** and events manager from its service definition.
4. Once no repository uses query caching, remove the `cacheManager` service.

### Pagination

This library provides a cursor-based paginator adapter; see **_stub** directory inside the test directory for usage.

### The model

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
