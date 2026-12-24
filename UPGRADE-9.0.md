# Upgrading to 9.0

9.0 changes one thing: where the ORM's options are set.

## Set the ORM's options at bootstrap, with `Orm::setup()`

Up to 8.x, `AbstractModel::initialize()` called Phalcon's `Model::setup()`
with `castOnHydrate` on and `notNullValidations` off. `setup()` writes
process-global settings, so this ran each time another model class
initialized, and reset those two options for every model. An application
couldn't change them: its own `setup()` call was undone by the next model
to initialize.

From 9.0, `AbstractModel::initialize()` sets no options. Call
`Orm::setup()` once, where the application boots, before models are used:

```php
use Headio\Phalcon\ServiceLayer\Model\Orm;

Orm::setup();                                   // the library's defaults
Orm::setup(['exceptionOnFailedSave' => true]);  // with options of your own, which win
```

Without that call, Phalcon's own defaults apply: properties aren't cast to
their types when records are read, and Phalcon checks NOT NULL columns
itself before a save.

A model of yours that calls `self::setup()` in its `initialize()` sets the
options for every model, whenever it happens to initialize. Move those
options into the `Orm::setup()` call.

`parent::initialize()` still works: the method is there, and empty.
