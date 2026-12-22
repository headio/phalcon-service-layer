# Upgrading to 8.0

8.0 changes one thing: how the **Touchable** behavior touches a related
record.

## Touchable touches with one UPDATE

Up to 7.x, a touch saved the related record through the ORM, with its
`modified` time set: its validation and behaviors ran, and could make the
touch fail.

From 8.0, a touch is one UPDATE, as with Rails' `touch`: it adds 1 to the
related record's `revision` and sets its `modified` time, whichever of the
two columns it has, and the record then receives an `afterTouch` event. Its
validation and behaviors, such as **Revisionable**, **CacheInvalidateable**
or **Timestampable**, no longer run on a touch. A **Touchable** behavior of
the related record still cascades the touch, on `afterTouch`.

To keep the behavior of 7.x, which 8.1 makes an option:

```php
$this->addBehavior(new Touchable(['touch' => ['user'], 'save' => true]));
```

On 8.0.0 itself, which lacks the option, react to a touch in an
`afterTouch` handler instead.
