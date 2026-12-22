# Roadmap

This roadmap brings `headio/phalcon-service-layer` in line with
[`headio/phalcon-bootstrap`](https://github.com/headio/phalcon-bootstrap):
checks that run in Docker, GitHub Actions in place of Travis, releases cut by
release-please, and a single `main` branch in place of the version branches.

Every step is one pull request into `main`, titled with a Conventional Commit.
The phases are in dependency order.

## Status: complete (2026-12-22)

Every phase, the follow-up and the open decision are done. The outcome:

- `main` is the only branch: protected, rebase-merged, with the `checks`
  status required.
- `make check` runs code style, Psalm and the suites in Docker against MySQL
  and Redis, on PHP 8.2 (the floor) and 8.5. GitHub Actions runs the same
  checks on every pull request, in one job.
- release-please cuts each release from the commits merged to `main`.
  v5.0.0 (PHP 8.2+, Phalcon 5.23+) was the first.
- The README's examples match the code, and it has a contributing section.
  CLAUDE.md holds the same rules for Claude Code.

From here, changes follow the workflow in the README's "Contributing" section
and in CLAUDE.md, and this file stays as a record of how the move was made.

## Where things stood (2026-12-22, before the roadmap)

- **Branches on GitHub:** `3.x`, `3.4`, `4.x`, `4.1`, `5.x` (the default) and
  `5.0`. The last commit was on 2023-02-11, on `5.x`. (All retired in
  Phase 5; `main` is the only branch.)
- **Tags:** `v1.0` to `v3.7.0`. The tags follow the library's own semver, not
  Phalcon's version: `v3.7.0` is the Phalcon 5 release. Packagist serves
  `v3.7.0` and one `*-dev` version per branch.
- **Tooling:** PHP pinned to 8.0, Phalcon >=5.1.4, Codeception 4 with Specify,
  Psalm 4. Builds run on Travis (`.travis.yml`, `.ci/`) with Coveralls, and
  both are now dead.
- **Test dependencies:** the tests need a live MySQL and Redis, configured
  through `.env` (template: `.env.dist`).
- **Dependencies don't install:** `require-dev` asks for
  `headio/phalcon-bootstrap: 5.x`, which resolves to v5.0.x, and those
  versions need PHP 8.2. The PHP 8.0 platform pin rules them out, so
  `composer update` fails until Phase 2.

## Phase 0: Prepare the repository

- [x] Turn the local folder into a checkout of `origin/5.x`. Every tracked
      file already matched the remote; the missing dotfiles were restored.
- [x] Add `CLAUDE.md` and `ROADMAP.md` to `main` by PR (#5).
- [x] Create `main` from the head of `5.x` (`0562494`) and push it.
- [x] Make `main` the default branch on GitHub.
- [x] Set up the repository the way phalcon-bootstrap is set up:
  - [x] allow rebase merges only (no squash or merge commits), and delete
        branches once merged
  - [x] enable auto-merge
  - [x] protect `main`: changes only by PR (no approvals needed), linear
        history, no force pushes or deletions, admins exempt
  - [x] require the `checks` status (done in Phase 3)
  - [x] add the `RELEASE_PLEASE_TOKEN` secret, a PAT with `contents` and
        `pull-requests` write access
- [x] Confirm that the Packagist GitHub webhook is active, so new tags are
      picked up.

## Phase 1: Dockerize the environment

`chore: run the checks in Docker`

- [x] `Dockerfile`: phalcon-bootstrap's (PHP CLI, Phalcon 5.24.1 compiled
      with `-O1 -g0`, pcov, Composer), plus `pdo_mysql` and `redis` 6.3.0.
      APCu is dropped (the annotation and metadata caches use files), and so
      is the MySQL client (nothing runs Codeception's populator).
- [x] `docker-compose.yml` with three services:
  - `php`: the repo bind-mounted at `/app`, as in phalcon-bootstrap; waits
    for the other two to be healthy
  - `mysql` 8.4: loads `tests/_data/dump.sql` through
    `/docker-entrypoint-initdb.d`, with its data in tmpfs
  - `redis` 7
- [x] `docker/php.ini` and `.dockerignore`.
- [x] `makefile` with phalcon-bootstrap's targets (`help`, `build`, `install`,
      `update`, `shell`, `test`, `coverage`, `lint`, `fix`, `psalm`, `check`)
      plus `down`, which stops mysql and redis. `PHP_VERSION` selects the PHP
      version (default 8.5). Targets that need no database skip starting it.
- [x] One Composer lock per PHP version (`composer.lock.php<version>`), not
      committed.
- [x] `.env.dist`: points at the compose services and drops the Travis
      password and the unused Codeception settings. `make install` copies it
      to `.env` if `.env` is missing.
- [x] Checked on PHP 8.5: the image builds, the extensions load, the dump
      loads (four tables), and PHP reaches MySQL and Redis with the `.env`
      settings. `make install` and `make check` can only pass after Phase 2,
      because of the PHP 8.0 pin.

## Phase 2: Modernize the toolchain

One PR, one commit per item, so release-please sees the `feat!` and each
`fix`.

- [x] `feat!: require PHP 8.2 and Phalcon 5.23`: `php: ^8.2`,
      `ext-phalcon: ^5.23`, no platform pin or minimum-stability dev,
      `headio/phalcon-bootstrap: ^5.0`, and phalcon-bootstrap's tool versions
      (Codeception 5, Verify 3, Psalm 6, php-cs-fixer 3.95, Mockery 1.6,
      Monolog 3, ide-stubs 5.24). The README's requirements now point PHP 8.0
      users to `^3.7`.
- [x] `test: migrate the suites to Codeception 5 and drop Specify`. Each
      specify block is unwrapped, with its description as a comment, and the
      Verify 1 expectations become Verify 3 ones.
- [x] `chore: stop committing generated test files`: `tests/_support/_generated/`
      and `tests/coverage.xml`. The Volt cache was already ignored.
- [x] `fix: declare nullable parameters explicitly` (18 in `src/`, 1 in the
      stubs, 4 in the README).
- [x] `fix: add the return type to Cursor::jsonSerialize()`.
- [x] `refactor: declare strict types in the exception classes`.
- [x] `test: fix the PHP 8.5 deprecations in the test setup`
      (`PDO::MYSQL_ATTR_INIT_COMMAND`, `setAccessible()`).
- [x] `fix: type and style issues found by Psalm 6`: dead `?? false`
      branches, Phalcon's template parameters, `#[\Override]`. psalm.xml
      follows phalcon-bootstrap's (src/ only, PHP 8.2, no unused-code or
      final-class checks).
- [x] `chore: lint the tests too, with the PHP 8.2 migration rules`.
- [x] `make check` passes on PHP 8.2 and 8.5: no style or Psalm issues, 120
      tests, no deprecations.

## Phase 3: Move CI to GitHub Actions

`ci: replace Travis with GitHub Actions`

- [x] `.github/workflows/ci.yml`: phalcon-bootstrap's workflow with its cost
      rules:
  - runs on PRs and `workflow_dispatch` only
  - one job named `checks`, no matrix
  - PHP 8.2 runs style, Psalm and tests; PHP 8.5 then runs the tests again
  - Phalcon comes prebuilt from `setup-php` (`phalcon5`), plus `redis` and
    `pdo_mysql`
  - docs-only and release-please PRs skip the PHP steps, using step-level
    `if:` conditions, but still report `checks`
- [x] What this library needs on top: `mysql` 8.4 and `redis` 7 service
      containers on the same job (no extra billed job), a step that loads
      `dump.sql`, and a step that writes `.env` from `.env.dist` with the hosts
      set to `127.0.0.1`.
- [x] Delete `.travis.yml`, `.ci/` and `tests/.coveralls.yml`.
- [x] Replace the Travis and Coveralls badges with the CI and Packagist
      badges.
- [x] Require the `checks` status in the protection for `main`. It passed on
      #8 in about a minute, with every step run.

## Phase 4: Automate releases with release-please

`ci: release with release-please`

- [x] `release-please-config.json`: phalcon-bootstrap's config.
  - `release-type: php`, `include-component-in-tag: false`
  - `bootstrap-sha` = the head of `5.x` (`0562494`), so the first changelog
    covers every commit since `v3.7.0`
  - the same changelog sections, with `chore`, `docs`, `test`, `ci` and
    `refactor` hidden
- [x] `.release-please-manifest.json`: `{ ".": "3.7.0" }`, matching the last
      tag, so the 5.0.0 entry compares `v3.7.0...v5.0.0`.
- [x] `.github/workflows/release-please.yml`: phalcon-bootstrap's workflow,
      which runs on push to `main`, uses `RELEASE_PLEASE_TOKEN`, and
      auto-merges the release PR found by its `autorelease: pending` label.
- [x] `release-as: 5.0.0` for the first release from `main`.
- [x] 5.0.0 released on 2026-12-22 (#10). The release PR wasn't
      auto-merged: the label lookup ran 0.4s after the label was added and
      missed it, so it was merged by hand. The workflow now takes the PR from
      the action's output first.
- [x] `chore: stop pinning the release version to 5.0.0`, which removes
      `release-as`.
- [x] release-please creates and owns `CHANGELOG.md`. Nobody edits it or the
      manifest by hand.

## Phase 5: Retire the old branches

- [x] Delete `3.x`, `3.4`, `4.x`, `4.1`, `5.x` and `5.0` on GitHub
      (2026-12-22), after checking that every commit on them is in a tag or
      `main`. `3.x`/`3.4` sit at `v1.0.5`, `4.x`/`4.1` at `v2.3.1` and `5.x`
      in `main`; `5.0`'s one untagged commit, the merge of release 3.7.0, has
      the same tree as `v3.7.0`. All tags stay.
- [x] Packagist now lists `dev-main` only; the webhook dropped the branch
      versions.
- [x] Note the retired branches in the README ("Older versions") and in the
      v5.0.0 release notes, with the version to require for each PHP and
      Phalcon.

## Phase 6: Documentation

- [x] `docs: fix the CacheListener namespace in the README`: it is
      `Headio\Phalcon\ServiceLayer\Listener\CacheListener`, not
      `...\Cache\Listener\CacheListener`.
- [x] `docs: fix the README examples`: provider namespace (`App\Provider`),
      the missing semicolon, the `EventsManager` import, the controller's
      namespace and import, the service's `TransactionalTrait` and its
      `delete()` (which throws rather than returning false), the
      `RepositoryInterface` namespace and its missing `paginateWithCursor()`,
      the `ModelInterface` listing, and the unclosed trait excerpt. Every PHP
      block passes `php -l` but the signatures-only CacheListener listing.
- [x] `docs: add a contributing section`: phalcon-bootstrap's, with the MySQL
      and Redis services, `make down` and `.env`.
- [x] `docs: bring CLAUDE.md in line with phalcon-bootstrap's`.

## Follow-ups

- [x] **Unit tests that mocked their subject.** The `CriteriaTest` cases
  stubbed the method they tested on a partial mock, so they passed whatever
  `Criteria` did. They now run a real `Criteria` against the `Role` model and
  cover what `CriteriaCest` doesn't: OR conditions for all 12 methods, the
  case-insensitive condition type, unique placeholders and unknown columns.
  Breaking `Criteria` three ways (a method ignoring its type, a case-sensitive
  type, a stalled placeholder counter) fails 1, 2 and 29 of the 32 tests.

## Decisions

- [x] **Coverage reporting stays local** (decided 2026-12-22), as in
  phalcon-bootstrap. `make coverage` runs the suites with pcov and writes
  `tests/_output/coverage.xml` (not committed). CI uploads nothing, which
  keeps its Actions minutes low. The baseline when this was decided: 81.22%
  of lines (463/570) and 74.73% of methods (71/95); 8 of 16 classes fully
  covered.
