# Roadmap

This roadmap brings `headio/phalcon-service-layer` in line with
[`headio/phalcon-bootstrap`](https://github.com/headio/phalcon-bootstrap):
checks that run in Docker, GitHub Actions in place of Travis, releases cut by
release-please, and a single `main` branch in place of the version branches.

Every step is one pull request into `main`, titled with a Conventional Commit.
The phases are in dependency order.

## Where things stand (2026-12-22)

- **Branches on GitHub:** `3.x`, `3.4`, `4.x`, `4.1`, `5.x` (the default) and
  `5.0`. The last commit was on 2023-02-11, on `5.x`.
- **Tags:** `v1.0` to `v3.7.0`. The tags follow the library's own semver, not
  Phalcon's version: `v3.7.0` is the Phalcon 5 release. Packagist serves
  `v3.7.0` and one `*-dev` version per branch.
- **Tooling:** PHP pinned to 8.0, Phalcon >=5.1.4, Codeception 4 with Specify,
  Psalm 4. Builds run on Travis (`.travis.yml`, `.ci/`) with Coveralls, and
  both are now dead.
- **Test dependencies:** the tests need a live MySQL and Redis, configured
  through `.env` (template: `.env.dist`).
- **A broken dependency:** `require-dev` pins `headio/phalcon-bootstrap: 5.x`.
  That branch has been deleted, so `composer update` can no longer resolve it.

## Phase 0: Prepare the repository

- [x] Turn the local folder into a checkout of `origin/5.x`. Every tracked
      file already matched the remote; the missing dotfiles were restored.
- [ ] Add `CLAUDE.md` and `ROADMAP.md` to `main` by PR.
- [x] Create `main` from the head of `5.x` (`0562494`) and push it.
- [x] Make `main` the default branch on GitHub.
- [ ] Set up the repository the way phalcon-bootstrap is set up:
  - [x] allow rebase merges only (no squash or merge commits), and delete
        branches once merged
  - [x] enable auto-merge
  - [x] protect `main`: changes only by PR (no approvals needed), linear
        history, no force pushes or deletions, admins exempt
  - [ ] require the `checks` status. This waits for Phase 3, once `checks`
        exists.
  - [ ] add the `RELEASE_PLEASE_TOKEN` secret, a PAT with `contents` and
        `pull-requests` write access
- [x] Confirm that the Packagist GitHub webhook is active, so new tags are
      picked up.

## Phase 1: Dockerize the environment

`chore: run the checks in Docker`

- [ ] `Dockerfile`: copy it from phalcon-bootstrap (PHP CLI, Phalcon compiled
      with `-O1 -g0`, APCu, pcov, Composer) and add the extensions this
      library needs:
  - `pdo_mysql`
  - `redis`, plus `memcached` if the memcached adapter stays tested
  - the MySQL client, for Codeception's populator
- [ ] `docker-compose.yml` with three services:
  - `php`: the repo bind-mounted at `/app`, as in phalcon-bootstrap
  - `mysql`: loads `tests/_data/dump.sql` through
    `/docker-entrypoint-initdb.d`
  - `redis`
- [ ] `docker/php.ini` and `.dockerignore`.
- [ ] `makefile` with the same targets as phalcon-bootstrap: `help`, `build`,
      `install`, `update`, `shell`, `test`, `coverage`, `lint`, `fix`,
      `psalm`, `check`. `PHP_VERSION` selects the PHP version.
- [ ] One Composer lock per PHP version (`composer.lock.php<version>`), not
      committed. Add `composer.lock*` to `.gitignore`.
- [ ] `.env.dist`: point it at the compose hostnames (`mysql`, `redis`) and
      replace the Travis password and populator placeholders.
      `make install` copies it to `.env` if `.env` is missing.

## Phase 2: Modernize the toolchain

This phase is a breaking change, so its first commit is a `feat!`.

- [ ] `feat!: require PHP 8.2 and Phalcon 5.23`
  - `php: ^8.2`, `ext-phalcon: ^5.23`, and drop the `platform.php` pin
  - `headio/phalcon-bootstrap: ^5.0`. This fixes the dead `5.x` pin.
    phalcon-bootstrap 5 itself needs PHP 8.2, so the floor has to move anyway.
  - bump the dev tools to phalcon-bootstrap's versions: Codeception ^5.4,
    module-asserts ^3.3, module-phalcon5 ^2.0.1, verify ^3.4,
    php-cs-fixer ^3, Psalm ^6, Mockery ^1.6, ide-stubs ^5.24, Monolog ^3
- [ ] `test: migrate the suites to Codeception 5 and drop Specify`. Specify
      is used in `tests/unit/{Repository,Model}/*Test.php` and
      `tests/_support/Module/UnitTest.php`.
- [ ] `fix: declare nullable parameters explicitly`. Parameters with an
      implicit nullable default (`Type $x = null`) are deprecated in PHP 8.4,
      and there are about 20 of them in `QueryRepository`, `RepositoryInterface`,
      `CacheableTrait`, `RelationshipTrait`, `Cache\Manager(Interface)`,
      `AbstractModel`, `ModelInterface` and the HTTP and not-found exceptions.
- [ ] `fix: add the return type to Cursor::jsonSerialize()`. It has been
      deprecated without one since PHP 8.1.
- [ ] `refactor: declare strict types in the exception classes`. Eight files
      in `src/Exception/` lack it.
- [ ] `fix: type and style issues found by Psalm 6`
- [ ] `chore: stop committing generated test files`. Remove
      `tests/_support/_generated/`, `tests/coverage.xml` and the Volt cache,
      and add them to `.gitignore`.
- [ ] `make check` passes on PHP 8.2 and 8.5.

## Phase 3: Move CI to GitHub Actions

`ci: replace Travis with GitHub Actions`

- [ ] `.github/workflows/ci.yml`: start from phalcon-bootstrap's workflow and
      keep its cost rules:
  - run on PRs and `workflow_dispatch` only
  - one job named `checks`, no matrix
  - PHP 8.2 runs style, Psalm and tests; PHP 8.5 then runs the tests again
  - Phalcon comes prebuilt from `setup-php` (`phalcon5`), plus the `redis`
    and `pdo_mysql` extensions
  - docs-only and release-please PRs skip the PHP steps, using step-level
    `if:` conditions, but still report `checks`
- [ ] Add what this library needs on top: `services:` containers for `mysql`
      and `redis` on the same job (no extra billed job), a step that loads
      `dump.sql`, and a step that writes `.env` from `.env.dist`.
- [ ] Delete `.travis.yml`, `.ci/` and `tests/.coveralls.yml`.
- [ ] Replace the Travis and Coveralls badges with the Actions badge.
- [ ] Turn on the required `checks` status in the protection for `main`
      (Phase 0).

## Phase 4: Automate releases with release-please

`ci: release with release-please`

- [ ] `release-please-config.json`: copy phalcon-bootstrap's config.
  - `release-type: php`, `include-component-in-tag: false`
  - `bootstrap-sha` = the head of `5.x`
  - the same changelog sections, with `chore`, `docs`, `test`, `ci` and
    `refactor` hidden
- [ ] `.release-please-manifest.json`: `{ ".": "3.7.0" }`.
- [ ] `.github/workflows/release-please.yml`: copy phalcon-bootstrap's
      workflow, which runs on push to `main`, uses the PAT, and auto-merges
      the release PR found by its `autorelease: pending` label.
- [ ] Set `release-as: 5.0.0` for the first release from `main` (decided
      2026-12-22), and remove it once 5.0.0 is tagged, as phalcon-bootstrap
      did.
- [ ] Let release-please create `CHANGELOG.md`. Nobody edits it or the
      manifest by hand.

## Phase 5: Retire the old branches

- [ ] Once `main` is the default and the first release from `main` is tagged,
      delete `3.x`, `3.4`, `4.x`, `4.1`, `5.x` and `5.0` on GitHub. All tags
      stay.
- [ ] Update Packagist. The `5.x-dev`, `4.x-dev` and other branch versions
      disappear, and `dev-main` replaces them.
- [ ] Note in the README and in the first release's notes that the branches
      are gone. Users should require a tagged version: `^3.7` for PHP 8.0 and
      Phalcon 5, or the new major.

## Phase 6: Documentation

- [ ] `docs: fix the CacheListener namespace in the README`. The README says
      `Headio\Phalcon\ServiceLayer\Cache\Listener\CacheListener`. The real
      class is `Headio\Phalcon\ServiceLayer\Listener\CacheListener`.
- [ ] `docs: fix the README examples`. Each of these is wrong today:
  - the `RepositoryInterface` listing declares
    `namespace Headio\Phalcon\Repository\Repository`; it should be
    `Headio\Phalcon\ServiceLayer\Repository`
  - the first provider example is missing the semicolon after
    `Factory::create(...)`
  - the caching provider uses `new EventsManager()` without importing it
  - the service example calls `$this->delete()` without
    `use TransactionalTrait`, and returns nothing when the delete fails
  - Dependencies says "PHP <=8.0.99, Phalcon 5.0.0+"; update it to the new
    requirements
- [ ] `docs: add a contributing section`. Copy phalcon-bootstrap's: make
      targets, branches and commits, PR rules, releases, and working with
      Claude Code.
- [ ] `docs: describe Docker, CI and the release workflow in CLAUDE.md`.
      Bring it in line with phalcon-bootstrap's CLAUDE.md, adding the MySQL
      and Redis test dependencies.

## Open decisions

1. **Memcached.** Keep testing the libmemcached cache adapter (an extra
   service and extension in Docker and CI), or test Redis only and keep
   memcached as a `suggest`.
2. **Coverage reporting.** Coveralls is gone. Keep coverage local
   (`make coverage`) as phalcon-bootstrap does, or add an upload. An upload
   costs Actions minutes.
