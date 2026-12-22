# Roadmap: 6.0

6.0 makes the cache store the only way to cache, removes what 5.x
deprecated, and moves the PHP floor to 8.3. The work done for 5.0 (Docker,
GitHub Actions, release-please, one `main` branch) is recorded in
[docs/roadmap-5.0.md](docs/roadmap-5.0.md).

Every step is one pull request into `main`, titled with a Conventional
Commit, as the README's "Contributing" section describes. The phases are in
dependency order.

## Where things stand (2026-12-22)

- **Released:** v5.2.0. It added the cache store (`Cache\Store`, keys like
  `user.5.roles`), the `revision` counter (`Revisionable`), `Touchable`, and
  deprecated query caching for removal in 6.0.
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

## How 6.0 gets released

release-please merges its release PR as soon as its check passes. Merged as
it is, the first `feat!` would release 6.0.0 at once, before the rest of 6.0
landed. So:

- Phase 0 adds a switch that pauses the auto-merge. While 6.0 is in progress
  the release PR stays open and collects the changes. Its version becomes
  6.0.0 with the first breaking change.
- 6.0.0 is released by merging that PR once Phase 5 is done.
- While paused, every merged `fix` also waits for 6.0.0. If a 5.x fix can't
  wait, branch `5.x` from `v5.2.0` for it, with release-please targeting that
  branch, and delete the branch afterwards.

## Phase 0: Prepare, in 5.x

Non-breaking, so these release as 5.x.

- [ ] `ci: add a switch that pauses the release PR's auto-merge`. A repository
      variable (e.g. `RELEASE_AUTOMERGE=false`) skips the auto-merge step.
      release-please still opens and updates the release PR. Add the same
      switch to phalcon-bootstrap's workflow, to keep the two in step.
- [ ] `feat: deprecate CriteriaInterface::getCacheParams()`, for removal in
      6.0. This releases 5.3.0, the last 5.x feature release.
- [ ] Decide the open questions below. Phases 2 to 4 depend on them.
- [ ] Set `RELEASE_AUTOMERGE=false` once 5.3.0 is out.

## Phase 1: PHP 8.3

- [ ] `feat!: require PHP 8.3`:
  - `composer.json`: `php: ^8.3`. The Phalcon floor stays ^5.23, the newest
    prebuilt Phalcon for PHP 8.5 on GitHub's runners.
  - CI tests 8.3 and 8.5, and the makefile's documented oldest version is
    8.3.
  - `psalm.xml` `phpVersion="8.3"`, and php-cs-fixer `@PHP83Migration`.
  - CLAUDE.md: 8.3 syntax is allowed, such as typed class constants.
    `#[\Override]` is then checked by PHP itself.
  - README: requirements, and an "Older versions" row: `^5.0` for PHP 8.2.

## Phase 2: Remove query caching

- [ ] `feat!: remove query caching`. Delete `Cache\Manager`,
      `Cache\ManagerInterface`, `Listener\CacheListener` and
      `Repository\Traits\CacheableTrait`, with the stubs, the provider and the
      tests listed above, and the README's "Query caching" section.
- [ ] `feat!: remove CriteriaInterface::getCacheParams()`.
- [ ] `feat!: require a cacheStore service for CacheInvalidateable`. Drop the
      `cacheManager` fallback.
- [ ] Generation keys, depending on decision 1: keep `Manager`'s format, or
      `feat!: store model generations under readable keys`.

What happens to existing caches:
- Entries the manager wrote are never read again, and expire with their TTL.
- Its model-version keys (`setForever`) stay in use as the store's
  generations, unless decision 1 renames them. Renamed, every store entry
  that depends on a model misses once and is rewritten.

## Phase 3: Cache store

Breaking changes first, as only 6.0 can take them:

- [ ] Depending on decision 2: `feat!: touch related records without saving
      them`. `Touchable` would update `revision` and `modified` with one
      UPDATE, skipping the parent's validation and behaviors, as Rails'
      `touch` does. Touches would then cascade only through `Touchable`
      itself.
- [ ] Depending on decision 3: `feat!: make every model cacheable`.
      `AbstractModel` would implement `CacheableInterface` with
      `CacheKeyTrait`.

Additions, which can also come in 6.x:

- [ ] `feat: protect fetch() from stampedes`. When an entry expires under
      load, one caller recomputes it while the others are served the old
      value, like Rails' `race_condition_ttl`.
- [ ] `feat: fetch several entries at once` (`fetchMulti`), in one round trip
      where the adapter allows it.
- [ ] Collection keys, option C of the cache key discussion: entries
      versioned by `COUNT(*)` and `MAX(revision)`. Only for a query that is
      expensive enough to justify an aggregate query on every read.
- [ ] Test the Revisionable read-back after a failed save (the `notSaved`
      path).

## Phase 4: Package split (only if decision 4 says yes)

- [ ] Create `headio/phalcon-cache` with the store, `CacheableInterface`,
      `CacheKeyTrait`, `Revisionable` and `Touchable`, and set it up like
      this repo (Docker, CI, release-please, Packagist).
- [ ] `feat!: depend on headio/phalcon-cache`. The classes move to its
      namespace. Leave class aliases for a release if the move is to stay
      non-breaking for users.

## Phase 5: Documentation and release

- [ ] `docs: add UPGRADE-6.0.md`. From 5.x: the PHP 8.3 floor, the removed
      classes and their replacements (the "Moving from query caching" steps),
      the `cacheStore` service `CacheInvalidateable` needs, and any changed
      generation keys or `Touchable` behavior.
- [ ] README and CLAUDE.md: describe only what 6.0 has, and link the upgrade
      guide.
- [ ] Set `RELEASE_AUTOMERGE` back to `true` and let the release PR merge:
      v6.0.0, with its breaking changes listed in the release notes.

## Beyond 6.0

- **PHP 8.6.** Install the extensions without `pecl`: PHP's PIE installer,
  or building from source. Then find out whether Phalcon builds on 8.6, and
  test it in CI once `setup-php` ships a prebuilt Phalcon for it. The
  `php:8.6-cli` image also reports itself as ZTS, worth checking against
  Phalcon then.

## Open decisions

1. **Generation keys.** Keep `Manager`'s format (`StubDomainModelRole`) or
   move to readable keys (`generation.Stub.Domain.Model.Role`)?
   Recommendation: **readable keys**. They match the store's other keys, and
   a major release is the time to change them. The cost is one miss per
   dependent entry after upgrading.
2. **Touchable.** Keep saving the parent through the ORM, which runs its
   validation and behaviors, or touch it with one UPDATE, as Rails does?
   Recommendation: **one UPDATE**. A touch shouldn't fail on a parent's
   unrelated validation rule, and it's cheaper.
3. **Cacheable by default.** Should `AbstractModel` implement
   `CacheableInterface`? Recommendation: **no**. A model may already have
   `getCacheKey()`, and the `revision` column a version needs is a schema
   change each application should choose.
4. **Package split.** Move the store into `headio/phalcon-cache`?
   Recommendation: **not in 6.0**, unless a second project needs it by then.
   It still has one user, and a split with class aliases stays possible in a
   6.x minor.
