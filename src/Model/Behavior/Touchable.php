<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use DateTimeImmutable;
use Phalcon\Mvc\ModelInterface;
use Phalcon\Mvc\Model\Behavior;
use Phalcon\Mvc\Model\BehaviorInterface;

use function method_exists;

/**
 * Updates the modification time of related records after this one is
 * saved or deleted, like Rails' `belongs_to :user, touch: true`. Data
 * cached under a parent's key and version (CacheKeyTrait) then refreshes
 * when one of its children changes, and touches cascade upwards.
 *
 * ```php
 * $this->addBehavior(new Touchable(['touch' => ['user']]));
 * ```
 *
 * The options name relation aliases, usually belongs-to relations. Only
 * changes made through the model touch: PHQL statements, such as
 * RelationshipTrait::unlink(), don't fire model events.
 */
class Touchable extends Behavior implements BehaviorInterface
{
    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function notify(string $type, ModelInterface $model): void
    {
        if ($type !== 'afterSave' && $type !== 'afterDelete') {
            return;
        }

        /** @var list<string> $aliases */
        $aliases = $this->getOptions()['touch'] ?? [];

        foreach ($aliases as $alias) {
            // Phalcon's stubs type getRelated() as a resultset; for a
            // belongs-to alias it is a model (or false)
            /** @var mixed $parent */
            $parent = $model->getRelated($alias);

            if (!$parent instanceof ModelInterface) {
                continue;
            }

            if (method_exists($parent, 'setModified')) {
                $parent->setModified(new DateTimeImmutable('now'));
            }

            $parent->update();
        }
    }
}
