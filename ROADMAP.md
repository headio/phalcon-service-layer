# Roadmap: 6.0 to 8.x

## Status: complete (2026-12-23)

- **6.0.0**: the PHP 8.3 floor (Phase 1).
- **7.0.0**: query caching and `getCacheParams()` removed, CacheInvalidateable
  requiring the `cacheStore` service, readable generation keys (Phase 2),
  and UPGRADE-7.0.md (Phase 5). Its release PR was merged before the
  Touchable change landed.
- **8.0.0**: Touchable touching with one UPDATE by default (#33, decision 2).
  Its release PR was merged before #35, which meant to make that an option
  for a 7.1.0 instead, so 8.0.0 stands and UPGRADE-8.0.md covers it.
- **8.1.0** (#35, #36, and the fix keeping 8.0's default): `'save' => true`
  as the option for the ORM save of before 8.0, and stampede protection.
- **8.1.1** (#41): Revisionable keeping the revision usable after an UPDATE
  fails in the database, found by the test for the failed-save path.
- **8.2.0** (#44): `force` on fetch(), like Rails' `force: true`.
- **8.3.0** (#47): fetchMulti(), one MGET on Redis.
- **8.4.0** (#48, #49): collection versions (`collectionVersion()` and
  fetch()'s `version`), and model generations moved on again when the
  transaction commits.
- **8.4.1** (#52, #53): getModel(true) for a model without a namespace, and
  clear errors for a model or resultset a behavior or the paginator can't
  use, both found by tightening Psalm to level 2 (#53).

Alongside: CONTRIBUTING.md and a pull request template in both headio
repos (#46, headio/phalcon-bootstrap#12), and a README table of which
tables need a column for the cache store (#42).

Two items remain open: the package split (Phase 4, deferred by decision 4)
and PHP 8.6 ("Beyond 8.x"). This file stays as a record of how 6.0 to 8.x
were made.

This roadmap was written for 6.0. **6.0.0 was released on 2026-12-22 with
only Phase 1, the PHP 8.3 floor:** its release PR was merged by hand while
the auto-merge was paused, before Phase 2 began. 6.0.0 stays as published,
and the rest becomes **7.0**: it makes the cache store the only way to
cache and removes what 5.x deprecated. The work done for 5.0 (Docker,
GitHub Actions, release-please, one `main` branch) is recorded in
[docs/roadmap-5.0.md](docs/roadmap-5.0.md).

Every step is one pull request into `main`, titled with a Conventional
Commit, as the README's "Contributing" section describes. The phases are in
dependency order.

## Where things stand (2026-12-22)

- **Released:** v5.2.0. It added the cache store (`Cache\Store`, keys like
  `user.5.roles`), the `revision` counter (`Revisionable`), `Touchable`, and
  deprecated query caching, then for removal in 6.0, now in 7.0.
- **Deprecated in 5.2, to remove:** `Cache\Manager`, `Cache\ManagerInterface`,
  `Listener\CacheListener` and `Repository\Traits\CacheableTrait`. In the
  tests, they account for the `CacheableRole` and `CacheableUser` stubs, the
  `CacheManager` provider, and `ManagerCest`, `CacheCest`,
  `CacheableRepositoryCest` and `CacheableTraitCest`.
- **Not deprecated yet, though only query caching needed it:**
  `CriteriaInterface::getCacheParams()`. Nothing in `src/` calls it.
- **Model generations** live under `Manager`'s key format
  (`StubDomainModelRole`), so the store and the manager share them during the
  deprecation window. `CacheInvalidateable` falls back to `cacheManager` when
  no `cacheStore` service is registered.
- **PHP:** the floor is 8.2, and CI tests 8.2 and 8.5. **PHP 8.2's security
  support ends on 2026-12-31**; 8.3 is supported until 2027-12-31 (php.net).
  PHP 8.6 was released on 2026-11-19, but the official `php:8.6-cli` image
  ships without `pecl`, which the Dockerfile installs Phalcon, redis and pcov
  with (tried 2026-12-22), so 8.6 isn't tested yet.

## How 7.0 gets released

release-please merges its release PR as soon as its check passes. Merged as
it is, the first `feat!` would release a major version at once, before the
rest landed. So:

- Phase 0 added a switch that pauses the auto-merge. While 7.0 is in
  progress the release PR stays open and collects the changes. Its version
  becomes 7.0.0 with the first breaking change.
- Paused, the release PR can still be merged by hand, which is how 6.0.0
  went out early. The workflow is to keep it a draft while paused, which
  GitHub won't merge (see Phase 0).
- 7.0.0 is released by merging that PR once Phase 5 is done.
- While paused, every merged `fix` also waits for 7.0.0. If a 6.x fix can't
  wait, branch `6.x` from `v6.0.0` for it, with release-please targeting
  that branch, and delete the branch afterwards.

## Phase 0: Prepare, in 5.x

Non-breaking, so these release as 5.x.

- [x] `ci: add a switch that pauses the release PR's auto-merge` (#24, and
      headio/phalcon-bootstrap#10). A repository
      variable (e.g. `RELEASE_AUTOMERGE=false`) skips the auto-merge step.
      release-please still opens and updates the release PR. Add the same
      switch to phalcon-bootstrap's workflow, to keep the two in step.
- [x] `feat: deprecate CriteriaInterface::getCacheParams()`, for removal in
      6.0, now 7.0 (#25), released as 5.3.0 on 2026-12-22, the last 5.x feature
      release.
- [x] Decide the open questions (2026-12-22): see "Decisions" below.
- [x] Set `RELEASE_AUTOMERGE=false` once 5.3.0 is out (2026-12-22). From
      here, the release PR collects the next major until it's merged by
      hand.
- [x] `ci: keep the release PR a draft while the auto-merge is paused` (#30,
      headio/phalcon-bootstrap#11), so
      it can't be merged by accident, and use the action's `pr` output in the
      paused step too (its notice said "none yet" for the PR the run had just
      opened). In both repos.

## Phase 1: PHP 8.3, released as 6.0.0

- [x] `feat!: require PHP 8.3`:
  - `composer.json`: `php: ^8.3`. The Phalcon floor stays ^5.23, the newest
    prebuilt Phalcon for PHP 8.5 on GitHub's runners.
  - CI tests 8.3 and 8.5, and the makefile's documented oldest version is
    8.3.
  - `psalm.xml` `phpVersion="8.3"`, and php-cs-fixer `@PHP83Migration`.
  - CLAUDE.md: 8.3 syntax is allowed, such as typed class constants.
    `#[\Override]` is then checked by PHP itself.
  - README: requirements, and an "Older versions" row: `^5.0` for PHP 8.2.

## Phase 2: Remove query caching

- [x] `feat!: remove query caching`. Delete `Cache\Manager`,
      `Cache\ManagerInterface`, `Listener\CacheListener` and
      `Repository\Traits\CacheableTrait`, with the stubs, the provider and the
      tests listed above, and the README's "Query caching" section.
- [x] `feat!: remove CriteriaInterface::getCacheParams()`.
- [x] `feat!: require a cacheStore service for CacheInvalidateable`. Drop the
      `cacheManager` fallback.
- [x] `feat!: store model generations under readable keys`
      (`generation.Stub.Domain.Model.Role`), per decision 1.

What happens to existing caches:
- Entries the manager wrote are never read again, and expire with their TTL.
- Its model-version keys (`setForever`) stay in use as the store's
  generations only until they're renamed (decision 1); after that, every
  store entry that depends on a model misses once and is rewritten, and the
  old keys are left over: they're `setForever`, so delete them by hand if
  that matters (`StubDomainModelRole` and the like).

## Phase 3: Cache store

Breaking changes first, as only a major release can take them:

- [x] `feat!: touch related records without saving them`, per decision 2
      (#33). It merged after 7.0.0 was released, so instead of changing the
      default it became an option for 7.1.0: `'save' => false` touches with
      one UPDATE and fires `afterTouch`; the default still saves through the
      ORM (#35). But the 8.0.0 release PR was merged first, releasing #33 as
      the default after all; so the default stays the one UPDATE, and 8.1.0
      adds `'save' => true` for the ORM save.

Additions:

- [x] `feat: protect fetch() from stampedes` (#36): `raceConditionTtl`,
      like Rails' `race_condition_ttl`.

## Phase 4: Package split: not in 7.0 (decision 4)

Kept for when a second project needs the store:

- [ ] Create `headio/phalcon-cache` with the store, `CacheableInterface`,
      `CacheKeyTrait`, `Revisionable` and `Touchable`, and set it up like
      this repo (Docker, CI, release-please, Packagist).
- [ ] `feat!: depend on headio/phalcon-cache`. The classes move to its
      namespace. Leave class aliases for a release if the move is to stay
      non-breaking for users.

## Phase 5: Documentation and release

- [x] `docs: add UPGRADE-7.0.md`: the removed classes and their
      replacements, the steps for moving off query caching on 6.x first,
      the `cacheStore` service CacheInvalidateable needs, the readable
      generation keys, and the PHP 8.3 floor from 6.0.
- [x] README and CLAUDE.md describe 7.0, and the README's version table has
      a `^7.0` row.
- [x] v7.0.0 released on 2026-12-22.

## To do

- [x] After 8.1.0 is released (2026-12-23): `chore: stop pinning the
      release version`, removing `release-as: 8.1.0` from
      release-please-config.json, and remove `RELEASE_AUTOMERGE` (the pause)
      for good. The commit overrides in #33, #35 and #39 had no effect on
      the notes (they were rebase-merged), so the `save` option was added
      to the v8.1.0 release notes and CHANGELOG.md by hand.
- [x] `feat: fetch several entries at once` (`fetchMulti`): one
      `getMultiple()`, which Phalcon's Redis adapter sends as one MGET.
- [x] Collection keys, option C of the cache key discussion:
      `QueryRepository::collectionVersion()`, passed as fetch()'s `version`.
      `MAX(revision)` would miss a save of any row but the newest, so it
      uses `COUNT(*)`, `SUM(revision)` (or `MAX(modified)`) and `SUM(pk)`,
      over the criteria's SQL as a subquery so a limit applies.
- [x] `test: cover the Revisionable read-back after a failed save` (the
      `notSaved` path). Testing it found a bug: an UPDATE failing in the
      database throws without firing `notSaved`, leaving the SQL expression
      in `revision`, so `getRevision()` and the cache version failed. Fixed
      with `RevisionIncrement`, which remembers the revision it replaced.
- [ ] The package split (Phase 4), when a second project needs the store.
- [x] Model generations moved on before the transaction committed, so a
      concurrent reader could cache the replaced data under the new
      generation. CacheInvalidateable now moves them on again on the
      connection's `db:commitTransaction` (TouchOnCommit).

## 9.0

- [x] `feat!: set the ORM's options once, with Orm::setup()`:
      `AbstractModel::initialize()` called `Model::setup()`, which writes
      process-global settings, so every model class reset
      `castOnHydrate` and `notNullValidations` for all of them, and an
      application couldn't change those. Apps now call `Orm::setup()` at
      bootstrap, with options of their own that win. UPGRADE-9.0.md.

## Beyond 8.x

- **PHP 8.6.** Install the extensions without `pecl`: PHP's PIE installer,
  or building from source. Then find out whether Phalcon builds on 8.6, and
  test it in CI once `setup-php` ships a prebuilt Phalcon for it. The
  `php:8.6-cli` image also reports itself as ZTS, worth checking against
  Phalcon then.

## Decisions

Taken on 2026-12-22, following the recommendations.

1. **Generation keys: readable.** Model generations move to keys like
   `generation.Stub.Domain.Model.Role`, matching the store's other keys. The
   cost is one miss per dependent entry after upgrading.
2. **Touchable: one UPDATE.** A touch updates the parent's `revision` and
   `modified` directly, without saving it through the ORM, so it can't fail
   on the parent's unrelated validation, as with Rails' `touch`.
3. **Cacheable by default: no.** `AbstractModel` stays as it is. A model may
   already have `getCacheKey()`, and the `revision` column a version needs is
   a schema change each application chooses.
4. **Package split: not in 7.0.** The store stays in this package, under
   `Headio\Phalcon\ServiceLayer\Cache`, until a second project needs it; a
   split with class aliases stays possible in a 7.x minor.
