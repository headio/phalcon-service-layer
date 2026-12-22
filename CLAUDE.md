# CLAUDE.md

## What this is

`headio/phalcon-service-layer` is a small PHP **library** (not an app) that adds a repository/service layer on top of Phalcon 5's active-record ORM. Controllers call **services** (business logic). Services call **repositories** (all queries live there). Models still save themselves, because Phalcon is active record. The goal is testability and keeping logic out of controllers.

- PHP `>=8.0 <8.0.99` (composer platform is pinned to 8.0), `ext-phalcon >=5.1.4`, `ext-mbstring`
- PSR-4: `Headio\Phalcon\ServiceLayer\` → `src/`
- License MIT. Work happens on `main`, the default branch. Changes reach it only by pull request, merged with a rebase (squash and merge commits are disabled). The old version branches are still on GitHub until Phase 5 of [ROADMAP.md](ROADMAP.md) removes them.
- Run `composer install` first; `vendor/` and `composer.lock` are not committed.

## Layout (`src/`)

| Path | Purpose |
|---|---|
| `Repository/QueryRepository.php` | Abstract base for every repository. Subclasses implement `getModelName(): string`. Provides `createCriteria`, `createBuilder`, `find`, `findFirst`, `findByPk`, `findFirstBy`, `fetchColumn`, `getModel`, `paginateWithCursor`. `__call` handles magic `findFirstBy<Prop>()`, `get<Alias>($model, $criteria)` (related records) and `count<Alias>($model, $criteria)`. Unknown methods throw `BadMethodCallException` (405). |
| `Repository/Factory.php` | `Factory::create(FQCN)` checks that the class exists and implements `RepositoryInterface`, then instantiates it. |
| `Repository/Traits/RelationshipTrait.php` | `synchronize`, `link`, `unlink` for many-to-many relations. |
| `Repository/Traits/CacheableTrait.php` | Overrides the find methods to fire `cache:append` / `cache:fetch` events. The repository must implement `EventsAwareInterface` and have an events manager. |
| `Listener/CacheListener.php` | Handles the `cache:*` events (`append`, `fetch`), using `Cache\Manager`. Namespace is `...\ServiceLayer\Listener`. The README wrongly says `...\Cache\Listener`. |
| `Cache/Manager.php` | Builds versioned cache keys per model (the version is bumped to invalidate), `appendCache`, `fromCache` (cache-aside), `invalidateCache`. |
| `Model/AbstractModel.php` | Base class every model must extend. Implements `ModelInterface`: `getPrimaryKey`, `getPropertyBindType`, `getValidationErrors`, and static `query()`, which returns the library's `Criteria`. |
| `Model/Criteria.php` | Extends Phalcon Criteria with fluent `eq/notEq/gt/gte/lt/lte/in/notIn/like/notLike/isNull/isNotNull` and `getCacheParams`. Uses the `Filter\Condition` constants (AND/OR). |
| `Model/Behavior/` | `Timestampable`, `Publishable`, `CacheInvalidateable` (calls DI `cacheManager->invalidateCache` on afterSave/afterDelete), plus matching traits in `Model/Traits/`. |
| `Service/Traits/TransactionalTrait.php` | Protected `insert`/`update`/`delete` helpers. Each runs in its own transaction from DI `transactionManager` and rolls back by throwing. |
| `Paginator/` | Cursor-based pagination: `Adapter\Cursor` (items, next/prev URLs and cursors, `renderLinks` via a Volt partial, JSON) and `Cursor\Query` (cursor + before/after). |
| `Exception/` | SPL-style exceptions plus `NotFoundException` (thrown by `findFirst` when nothing matches) and `HttpException`. |

Services that use the library rely on Phalcon DI services by name: `modelsManager`, `transactionManager`, `cacheManager`. Repositories and services extend `Phalcon\Di\Injectable`.

## Commands

```bash
composer install
composer test     # codecept clean; build; run -f
composer lint     # php-cs-fixer dry-run with diff
composer fix      # php-cs-fixer apply
composer psalm    # static analysis on src/
```

## Tests

- Codeception 4 with the `Phalcon5` module. Suites: `unit` (`tests/unit`, PHPUnit-style `*Test.php`) and `integration` (`tests/integration`, `*Cest.php`).
- Both suites boot a real Phalcon app through `tests/_boot/Boot.php` and `Config.php`. Config is read from `$_SERVER`, loaded from a **`.env` file at the repo root that is not committed**. It needs `DB_*` (MySQL) and `CACHE_*` (e.g. redis/memcached) settings, so integration tests need a live DB and cache server.
- Schema and fixtures: `tests/_data/dump.sql` (tables `User`, `Role`, `Role_User`, `Tag`).
- Fixture domain code: `tests/_data/_stub/` (namespace `Stub\`). It holds example models, repositories (including `CacheableUser`/`CacheableRole`), a `User` service, DI providers and an Admin module/controller. Check these for real usage patterns, especially the cursor paginator.
- Coverage covers `src/*` except `src/Exception/*`.

## Conventions

- Every file starts with the MIT header docblock and `declare(strict_types=1);`. Global functions are imported with `use function ...;`.
- Interfaces sit next to their implementations (`FooInterface` + `Foo`). Docblocks use `{@inheritDoc}`.
- PHP 8.0 features only (constructor promotion, union types, `mixed`, `str_starts_with`). No enums, readonly or other 8.1+ features, since the platform is pinned to 8.0.
- Keep queries in repositories and business logic in services. Controllers only talk to services.
