# Changelog

## [9.1.0](https://github.com/headio/phalcon-service-layer/compare/v9.0.0...v9.1.0) (2026-12-25)


### Features

* write several models in one transaction with transactional() ([e9fcaa2](https://github.com/headio/phalcon-service-layer/commit/e9fcaa2c940302a7977fc4638f51a0747d64e699))


### Bug Fixes

* roll back when a save throws in TransactionalTrait's insert(), update() or delete(), as a failed validation does with `exceptionOnFailedSave` on; the transaction was left open ([e9fcaa2](https://github.com/headio/phalcon-service-layer/commit/e9fcaa2c940302a7977fc4638f51a0747d64e699))
* insert(), update() and delete() called inside a transaction join it; they committed the outer transaction early ([e9fcaa2](https://github.com/headio/phalcon-service-layer/commit/e9fcaa2c940302a7977fc4638f51a0747d64e699))

## [9.0.0](https://github.com/headio/phalcon-service-layer/compare/v8.4.1...v9.0.0) (2026-12-24)


### ⚠ BREAKING CHANGES

* AbstractModel no longer sets castOnHydrate and notNullValidations. Call Orm::setup() where the application boots, or Phalcon's defaults apply. See UPGRADE-9.0.md.

### Features

* set the ORM's options once, with Orm::setup() ([964c0f0](https://github.com/headio/phalcon-service-layer/commit/964c0f0e1194f7e91c56e685d60da18fd4b8a3ad))

## [8.4.1](https://github.com/headio/phalcon-service-layer/compare/v8.4.0...v8.4.1) (2026-12-23)


### Bug Fixes

* report models and resultsets that don't fit, clearly ([ae6b963](https://github.com/headio/phalcon-service-layer/commit/ae6b963a4c62497c6fa586ac5149bc4262831ecf))
* return a namespace-less model name whole from getModel(true) ([283b90d](https://github.com/headio/phalcon-service-layer/commit/283b90da4d870714e1afd6bf3e4687199a80f5a7))

## [8.4.0](https://github.com/headio/phalcon-service-layer/compare/v8.3.0...v8.4.0) (2026-12-23)


### Features

* version a cached query by the records it selects ([ef05370](https://github.com/headio/phalcon-service-layer/commit/ef053700adc16309f7506b3f61f154a92eea8362))


### Bug Fixes

* move model generations on again when the transaction commits ([9d94e65](https://github.com/headio/phalcon-service-layer/commit/9d94e6513735a2b53f437fb4f84153c989114144))

## [8.3.0](https://github.com/headio/phalcon-service-layer/compare/v8.2.0...v8.3.0) (2026-12-23)


### Features

* fetch several cache entries at once ([4a947dc](https://github.com/headio/phalcon-service-layer/commit/4a947dc7dafa4624ac3d310a622c539de7fcbfd4))

## [8.2.0](https://github.com/headio/phalcon-service-layer/compare/v8.1.1...v8.2.0) (2026-12-23)


### Features

* add a force option to Store::fetch() ([35b25e4](https://github.com/headio/phalcon-service-layer/commit/35b25e45f5ededc66ddd819432ac88b54a07860f))

## [8.1.1](https://github.com/headio/phalcon-service-layer/compare/v8.1.0...v8.1.1) (2026-12-23)


### Bug Fixes

* keep the revision usable after an update fails in the database ([86c0b04](https://github.com/headio/phalcon-service-layer/commit/86c0b04cc8b15b5b40c58ec0099598873da3ead5))

## [8.1.0](https://github.com/headio/phalcon-service-layer/compare/v8.0.0...v8.1.0) (2026-12-23)


### Features

* add Touchable's save option, to save related records through the ORM as before 8.0 ([80a2081](https://github.com/headio/phalcon-service-layer/commit/80a208198ea76d3ab025321703139baed89ba005), [b973eb0](https://github.com/headio/phalcon-service-layer/commit/b973eb0eb2e3546fa0e2f24313ab03cc35a06a6e))
* protect Store::fetch() from stampedes ([25bc135](https://github.com/headio/phalcon-service-layer/commit/25bc1350e063f94a0f54425936277be861daaf34))

## [8.0.0](https://github.com/headio/phalcon-service-layer/compare/v7.0.0...v8.0.0) (2026-12-22)


### ⚠ BREAKING CHANGES

* Touchable no longer saves the related record, so its validation and behaviors (CacheInvalidateable, Timestampable, ...) don't run on a touch; handle `afterTouch` to react to one.

### Features

* touch related records without saving them ([4a3191b](https://github.com/headio/phalcon-service-layer/commit/4a3191bd3377999b757847ade39ece7d309f4f7a))

## [7.0.0](https://github.com/headio/phalcon-service-layer/compare/v6.0.0...v7.0.0) (2026-12-22)


### ⚠ BREAKING CHANGES

* model generations move to `generation.<Model.Class>` keys; entries that depend on a model are recomputed once.
* CriteriaInterface::getCacheParams() and its Criteria implementation are removed.
* Cache\Manager, Cache\ManagerInterface, Listener\CacheListener and Repository\Traits\CacheableTrait are removed; use Cache\Store (see UPGRADE-7.0.md).
* CacheInvalidateable needs a `cacheStore` service (Cache\Store); it no longer uses `cacheManager`.

### Features

* remove CriteriaInterface::getCacheParams() ([622a442](https://github.com/headio/phalcon-service-layer/commit/622a4429965477f8c3d2a92c75d5e4f4b918bb52))
* remove query caching ([04ac7fb](https://github.com/headio/phalcon-service-layer/commit/04ac7fb5851f7a9296d4076b97efe595f41bf260))
* require a cacheStore service for CacheInvalidateable ([00f5b42](https://github.com/headio/phalcon-service-layer/commit/00f5b4213b6d7552cd0d2ef5c987665044e385be))
* store model generations under readable keys ([d52d494](https://github.com/headio/phalcon-service-layer/commit/d52d49455a8d2e1949dd51645cdf1172b3d7d324))

## [6.0.0](https://github.com/headio/phalcon-service-layer/compare/v5.3.0...v6.0.0) (2026-12-22)


### ⚠ BREAKING CHANGES

* PHP 8.3 is the minimum version.

### Features

* require PHP 8.3 ([82a0e13](https://github.com/headio/phalcon-service-layer/commit/82a0e137317f067dfc22f84521a2024a1450ec1d))

## [5.3.0](https://github.com/headio/phalcon-service-layer/compare/v5.2.0...v5.3.0) (2026-12-22)


### Features

* deprecate CriteriaInterface::getCacheParams() ([3fa021e](https://github.com/headio/phalcon-service-layer/commit/3fa021ee41370cd76d5acfa59f87a7342e5cedd1))

## [5.2.0](https://github.com/headio/phalcon-service-layer/compare/v5.1.0...v5.2.0) (2026-12-22)


### Features

* deprecate query caching in favour of the cache store ([67879dd](https://github.com/headio/phalcon-service-layer/commit/67879dd9158c14e25f577f65b934d3bc1b935569))
* let CacheInvalidateable start generations through the cache store ([c35a8e0](https://github.com/headio/phalcon-service-layer/commit/c35a8e047aa8c6ec9297af841a3b9c97ff0d15f2))

## [5.1.0](https://github.com/headio/phalcon-service-layer/compare/v5.0.1...v5.1.0) (2026-12-22)


### Features

* add a cache store with named, versioned keys ([4aa1554](https://github.com/headio/phalcon-service-layer/commit/4aa15544d1f2e8bda8b0fdd89efe71a80d99af75))
* count every save in a revision column for cache versions ([f2e190d](https://github.com/headio/phalcon-service-layer/commit/f2e190d3d1295f46c6178cebb4ead7fac1998f92))

## [5.0.1](https://github.com/headio/phalcon-service-layer/compare/v5.0.0...v5.0.1) (2026-12-22)


### Bug Fixes

* cache falsy values in Manager::fromCache() ([1b27c0c](https://github.com/headio/phalcon-service-layer/commit/1b27c0ca89bc36da88e9f7af297ad990865a073d))
* generate cache keys for model names without a namespace ([edc3bcc](https://github.com/headio/phalcon-service-layer/commit/edc3bccc47115c08da80ee4213f927a3f5c668e0))

## [5.0.0](https://github.com/headio/phalcon-service-layer/compare/v3.7.0...v5.0.0) (2026-12-22)


### ⚠ BREAKING CHANGES

* PHP 8.2 and Phalcon 5.23 are the minimum versions.

### Features

* require PHP 8.2 and Phalcon 5.23 ([8d7a67c](https://github.com/headio/phalcon-service-layer/commit/8d7a67ccb7e0e5afe5e6f0760fc459c826715464))


### Bug Fixes

* add the return type to Cursor::jsonSerialize() ([28c5821](https://github.com/headio/phalcon-service-layer/commit/28c5821d6ed4e1375742525eb698957424ff55e1))
* declare nullable parameters explicitly ([97833b5](https://github.com/headio/phalcon-service-layer/commit/97833b58e6be7f877d2290d5288ef1da88d76c12))
* type and style issues found by Psalm 6 ([2797523](https://github.com/headio/phalcon-service-layer/commit/279752321ce8c2d6eacb80d1720efeafcadf48a1))
