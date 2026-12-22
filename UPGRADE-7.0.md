# Upgrading to 7.0

7.0 removes query caching, which 5.2 deprecated: the cache store is now
the only way to cache. This guide covers upgrading from 6.x, or from 5.x
(see also "PHP 8.3" below).

## Before you upgrade: move off query caching on 6.x

On 5.2 and later, query caching and the cache store work side by side and
share their model generations, so you can move one query at a time while
your application keeps running. Do that first, on 6.x (or 5.x), and upgrade
to 7.0 once nothing uses query caching.

With query caching, the repository caches every query it runs, under a key
hashed from the SQL:

```php
// repository: class User extends QueryRepository implements EventsAwareInterface { use CacheableTrait; ... }
$admins = $repository->remember(600)->find($criteria);  // cached for 10 minutes
$fresh = $repository->nocache()->find($criteria);       // not cached
```

With the cache store, the repository just queries, and the service decides
what to cache, under which name and for how long:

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

1. Register the `cacheStore` service (see "Cache store" in the README), on
   the cache the cache manager uses.
2. Wrap each query you want cached in `fetch()`, with a name and the models
   it reads in `dependsOn`. Models listed in **CacheInvalidateable** refresh
   both kinds of entry meanwhile.
3. Remove **CacheableTrait** from the repository, and the **CacheListener**
   and events manager from its service definition.
4. Once no repository uses query caching, remove the `cacheManager` service.

## What 7.0 removes

| Removed | Use instead |
|---|---|
| `Cache\Manager`, `Cache\ManagerInterface` and the `cacheManager` service | `Cache\Store`, as the `cacheStore` service |
| `Listener\CacheListener` | nothing: the store needs no events |
| `Repository\Traits\CacheableTrait`, with `remember()`, `nocache()`, `fromCache()` and `appendCache()` | `$cacheStore->fetch()` in the service |
| `Model\CriteriaInterface::getCacheParams()` | a key you name, e.g. `['user', 'admins']` |

## What 7.0 changes

- **CacheInvalidateable needs a `cacheStore` service.** It no longer falls
  back to `cacheManager`, and throws a `RuntimeException` naming the service
  when there is none.
- **Model generations move to readable keys.** A model's generation, which
  versions the store's entries that depend on it, was stored under the key
  the cache manager used (`AppDomainModelRole` for `App\Domain\Model\Role`);
  it is now `generation.App.Domain.Model.Role`. After upgrading, each entry that
  depends on a model misses once and is rewritten. The old keys were written
  without a TTL, so they stay until deleted: remove them from the cache if
  that matters, e.g. with `redis-cli --scan --pattern '<prefix>*Model*'`
  to find them.

- **Touchable touches without saving.** A touch was a save of the related
  record through the ORM, which ran its validation and behaviors (and could
  fail on them). It is now one UPDATE of its `revision` and `modified`
  columns, as with Rails' `touch`. Behaviors of the related record, such as
  **CacheInvalidateable** or **Timestampable**, no longer run on a touch; a
  **Touchable** behavior of its own still cascades, through the new
  `afterTouch` event. If you relied on the related record's behaviors
  running, call them from an `afterTouch` handler.

## PHP 8.3

6.0 raised the minimum to PHP 8.3, so coming from 5.x, upgrade PHP first.
