# CLAUDE.md

Guidance for Claude Code when working in this repository. [README.md](README.md) explains the library to its users; this file holds the rules for changing it.

## What this is

`headio/phalcon-service-layer` is a small PHP **library** (not an app) that adds a repository/service layer on top of Phalcon 5's active-record ORM. Controllers call **services** (business logic). Services call **repositories** (all queries live there). Models still save themselves, because Phalcon is active record. The goal is testability and keeping logic out of controllers.

- PHP `^8.3`, `ext-phalcon ^5.23`, `ext-mbstring`. The Docker image builds Phalcon 5.24.1; CI uses `setup-php`'s prebuilt Phalcon, which on PHP 8.5 is 5.23, hence the floor.
- PSR-4: `Headio\Phalcon\ServiceLayer\` → `src/`
- License MIT.
- `vendor/`, `composer.lock`, `composer.lock.php*` and `.env` are not committed.

## Layout (`src/`)

| Path | Purpose |
|---|---|
| `Repository/QueryRepository.php` | Abstract base for every repository. Subclasses implement `getModelName(): string`. Provides `createCriteria`, `createBuilder`, `find`, `findFirst`, `findByPk`, `findFirstBy`, `fetchColumn`, `getModel`, `paginateWithCursor`. `__call` handles magic `findFirstBy<Prop>()`, `get<Alias>($model, $criteria)` (related records) and `count<Alias>($model, $criteria)`. Unknown methods throw `BadMethodCallException` (405). `collectionVersion($criteria)` (not on `RepositoryInterface`): one aggregate over the criteria's SQL as a subquery (`COUNT(*)`, `SUM(pk)`, `SUM(revision)` or else `MAX(modified)`), a version for caching the query by its records. |
| `Repository/Factory.php` | `Factory::create(FQCN)` checks that the class exists and implements `RepositoryInterface`, then instantiates it. |
| `Repository/Traits/RelationshipTrait.php` | `synchronize`, `link`, `unlink` for many-to-many relations. |
| `Cache/Store.php` | Rails-style cache with readable, named keys: `fetch($parts, $callback, $ttl, $dependsOn, $raceConditionTtl, $force, $version)` (`version`: a caller's own version appended to the entry's, e.g. `collectionVersion()`), `fetchMulti($keys, $callback, $ttl, $dependsOn)` (one `getMultiple()`, an MGET on Redis; callback per miss with that key's parts; one `setMultiple()`), `key()`, `delete()`, `touch()`. `[$user, 'roles']` is `user.5.roles` (only `A-Za-z0-9._-` survive; parts are joined with `.`). Entries are `[version, data, expires]`; another version is a miss that overwrites the same key. `raceConditionTtl` (per call, or the constructor's third argument) is Rails' race_condition_ttl: the cache keeps an entry that long past `expires`, and the first caller after expiry extends it and recomputes while others get the stale value (never for a changed version). `now()` is protected so tests can set the clock. `force: true` skips the read and overwrites the entry (Rails' `force: true`). The version combines each `CacheableInterface` record's version and each `dependsOn` model's generation (key `generation.<Model.Class.Name>`), which `touch()` and `CacheInvalidateable` move on. |
| `Cache/CacheableInterface.php`, `Model/Traits/CacheKeyTrait.php` | A record's cache key (`user.5`, `user.new`) and version: `revision` if the model has it, else `modified` (whole seconds). |
| `Model/Behavior/Revisionable.php`, `Model/Traits/RevisionableTrait.php` | A `revision` column counting every save (1 when created). Increments in SQL and reads the value back, and writes it into the snapshot too: with dynamic update, the snapshotted `RawValue` otherwise made the next save send no UPDATE. The expression is a `RevisionIncrement` (a `RawValue` remembering the revision it replaced): an UPDATE failing in the database throws without firing `notSaved`, so `getRevision()` falls back to it. |
| `Model/Behavior/Touchable.php` | `['touch' => [aliases], 'save' => bool]`: after a save, delete or `afterTouch`, touches each related record. `save` false (default since 8.0): one UPDATE (`revision + 1`, `modified` in the column's type: int timestamp or date-time), no validation or behaviors, then fires `afterTouch` so its own Touchable cascades. `save` true (before 8.0, an option since 8.1): `update()` through the ORM with `setModified()` (validation and behaviors run; cascades via afterSave). Shares `RecordSqlTrait` (table, primary-key condition, revision read-back) with Revisionable. PHQL statements fire no events, so they don't touch. |
| `Model/AbstractModel.php` | Base class every model must extend. Implements `ModelInterface`: `getPrimaryKey`, `getPropertyBindType`, `getValidationErrors`, and static `query()`, which returns the library's `Criteria`. |
| `Model/Orm.php` | `Orm::setup(array $options = [])`: the ORM options the library's models expect (`castOnHydrate` on, `notNullValidations` off) merged with the app's, which win, through `Model::setup()`. Those settings are process-global, so apps call it once at bootstrap (`tests/_boot/Boot.php` does, with `exceptionOnFailedSave`); no model sets them in `initialize()`. |
| `Model/Criteria.php` | Extends Phalcon Criteria with fluent `eq/notEq/gt/gte/lt/lte/in/notIn/like/notLike/isNull/isNotNull` and `getCacheParams`. Uses the `Filter\Condition` constants (AND/OR). |
| `Model/Behavior/` | `Timestampable`, `Publishable`, `CacheInvalidateable` (on afterSave/afterDelete starts new generations for the listed models through DI `cacheStore->touch()`, and again on `db:commitTransaction` when the save ran in a transaction, via the internal `TouchOnCommit` listener (one per connection, in a WeakMap, detached on commit or rollback); throws a `RuntimeException` without that service), plus matching traits in `Model/Traits/`. |
| `Service/Traits/TransactionalTrait.php` | Protected `transactional($callback)`: runs the callback in a transaction from DI `transactionManager`, commits when it returns, rolls back when it throws (rethrown) or returns `false` (`Transaction\Failed`). A call made while the manager already has a transaction joins it; only the outermost commits or rolls back. `insert`/`update`/`delete` do one record through it. |
| `Paginator/` | Cursor-based pagination: `Adapter\Cursor` (items, next/prev URLs and cursors, `renderLinks` via a Volt partial, JSON) and `Cursor\Query` (cursor + before/after). |
| `Exception/` | SPL-style exceptions plus `NotFoundException` (thrown by `findFirst` when nothing matches) and `HttpException`. |

Services that use the library rely on Phalcon DI services by name: `modelsManager`, `transactionManager`, and `cacheStore` for caching. Repositories and services extend `Phalcon\Di\Injectable`.

## Commands

Everything runs in Docker (`docker-compose.yml`: `php`, `mysql`, `redis`), wrapped by the `makefile`; `make help` lists the targets. Nothing needs PHP, Phalcon, MySQL or Redis on the host.

```bash
make build      # build the php image for PHP_VERSION (default 8.5); again when the Dockerfile changes
make check      # lint (php-cs-fixer dry run), psalm, test: what CI runs
make test       # unit + integration suites; starts mysql and redis
make coverage   # suites with pcov coverage, written to tests/_output; coverage stays local, CI uploads none
make fix        # apply the code style
make shell      # bash in the php container, mysql and redis up
make down       # stop mysql and redis; the next run reloads the dump
```

- `make install` copies `.env.dist` to `.env` if missing, then syncs `vendor/` to `composer.lock.php<version>` (resolving it if missing). `make update` refreshes only the current version's lock.
- Other PHP versions: `PHP_VERSION=8.3 make build check`. Each version has its own image (`phalcon-service-layer:php<version>`) and lock.
- MySQL keeps its data in tmpfs, so `make down` resets it to `tests/_data/dump.sql`.
- A change is done when `make check` passes on PHP 8.3 (the oldest supported) and on the default.

## CI

`.github/workflows/ci.yml` is one job, `checks`, built to spend as few Actions minutes as possible. Keep it that way:

- It runs on pull requests only (and by hand), never on push to `main`: a rebase merge puts the tested tree on `main`.
- One runner tests PHP 8.3 (style, Psalm, tests) and then 8.5 (tests). Don't turn it into a matrix: each job is billed rounded up to a minute.
- Phalcon comes prebuilt from `setup-php` (`phalcon5`), never compiled in CI. MySQL and Redis are service containers of the same job; a step loads `tests/_data/dump.sql` and writes `.env` from `.env.dist` with the hosts set to `127.0.0.1`.
- Docs-only and release-please PRs skip the PHP steps but still report `checks`, which branch protection requires. Skip work in steps, never with a job-level `if:` or a `paths` filter, or the required check never reports.

## Tests

- Codeception 5 with the `Phalcon5` module. Tests are plain PHPUnit methods with Verify 3 (`expect($x)->toEqual(…)`, `->toBeInstanceOf(…)`, `->toBeTrue()`) or PHPUnit asserts. No Specify: it's unmaintained and breaks on PHP 8.4+. Suites: `unit` (`tests/unit`, PHPUnit-style `*Test.php`) and `integration` (`tests/integration`, `*Cest.php`).
- Both suites boot a real Phalcon app through `tests/_boot/Boot.php` and `Config.php`. Config is read from `$_SERVER`, loaded from a **`.env` file at the repo root that is not committed**. It needs `DB_*` (MySQL) and `CACHE_*` (Redis) settings; `.env.dist` has the values for the compose services.
- Schema and fixtures: `tests/_data/dump.sql` (tables `User`, `Role`, `Role_User`, `Tag`).
- Fixture domain code: `tests/_data/_stub/` (namespace `Stub\`). It holds example models, repositories (including `CacheableUser`/`CacheableRole`), a `User` service, DI providers and an Admin module/controller. Check these for real usage patterns, especially the cursor paginator.
- Coverage covers `src/*` except `src/Exception/*`.

## Conventions

- Every file starts with the MIT header docblock and `declare(strict_types=1);`. Global functions are imported with `use function ...;`.
- Interfaces sit next to their implementations (`FooInterface` + `Foo`). Docblocks use `{@inheritDoc}`.
- PHP 8.3 features at most (typed class constants, `json_validate()` and readonly classes are fine; no 8.4+ syntax such as property hooks or asymmetric visibility). Methods that override or implement carry `#[\Override]`, which PHP checks: a method marked so that overrides nothing is a compile error.
- Nullable parameters say so: `?Type $x = null` or `A|B|null $x = null`, never `Type $x = null`.
- Psalm checks `src/` at level 2 (`psalm.xml`), like phalcon-bootstrap. Only two issues are suppressed: `ClassMustBeFinal` (a library's classes are extended) and `InvalidTemplateParam` for `AbstractModel` (Phalcon's stubs declare `Model` as `@template T of static`). Fix new findings rather than suppressing them: narrow Phalcon interfaces with `instanceof` or `method_exists()` (Psalm understands both), or `assert()` where a caller already guarantees the type. Naming `Phalcon\Mvc\Model` in a signature brings back the template defect, so take `ModelInterface` and narrow inside. A new suppression needs a comment saying why, scoped to the file.
- php-cs-fixer checks `src/` and `tests/` with PSR-12 and `@PHP83Migration`.
- A bug fix comes with a test that fails without it.
- Keep queries in repositories and business logic in services. Controllers only talk to services.
- Throw the library's own exceptions (`src/Exception/`, all implementing `ExceptionInterface`), not bare `\Exception` or `\RuntimeException`.
- Keep the README's examples in step with the code: they are the library's documentation. Each PHP block should pass `php -l`, except listings that show signatures only.

## Git and releases

- Branch off `main` with a typed name (`feat/…`, `fix/…`, `chore/…`, …) and commit with Conventional Commits. release-please computes versions from them: `fix` gives a patch, `feat` a minor, `!` or `BREAKING CHANGE:` a major; `docs`, `test`, `ci`, `chore` and `refactor` alone release nothing.
- Changes reach `main` only by PR, merged with rebase (not squash), once `checks` passes. Never push to `main`, and never run `git tag`.
- Each merge to `main` updates the release PR (`chore(main): release x.y.z`), which merges itself once its check reports. That tags `vX.Y.Z`, publishes a GitHub release, and Packagist picks up the tag.
- The repository variable `RELEASE_AUTOMERGE=false` pauses that auto-merge (the release PR stays open, as a draft, and collects merges); it's set while a major release is in progress, as for 7.0 (see [ROADMAP.md](ROADMAP.md)). Never merge the release PR while it's paused unless the user asks for that release: merging it releases, as 6.0.0 was released early (2026-12-22) with only the PHP 8.3 floor. Check it before saying a merge will release: `gh variable get RELEASE_AUTOMERGE`.
- release-please owns `CHANGELOG.md` and the version in `.release-please-manifest.json`. Don't edit them by hand.
- The old version branches (`3.x`, `3.4`, `4.x`, `4.1`, `5.x`, `5.0`) are gone; their tags remain. Releases from v5.0.0 on are tagged from `main`. Keep the README's "Older versions" table in step when a new major ships.
