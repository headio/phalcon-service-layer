<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Behavior;

use Headio\Phalcon\ServiceLayer\Exception\RuntimeException;
use Phalcon\Mvc\ModelInterface;
use Phalcon\Mvc\Model\Behavior;
use Phalcon\Mvc\Model\BehaviorInterface;
use DateTimeImmutable;

use function method_exists;
use function sprintf;

class Publishable extends Behavior implements BehaviorInterface
{
    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function notify(string $type, ModelInterface $model): void
    {
        if ($type !== 'beforeSave') {
            return;
        }

        if (
            !method_exists($model, 'getPublished')
            || !method_exists($model, 'getPublishFrom')
            || !method_exists($model, 'getPublishTo')
            || !method_exists($model, 'setPublishFrom')
            || !method_exists($model, 'setPublishTo')
        ) {
            throw new RuntimeException(
                sprintf('The Publishable behavior needs PublishableTrait in %s.', $model::class)
            );
        }

        $dt = new DateTimeImmutable('now');
        $expiry = $this->getOptions()['expiry'] ?? '+10 years';

        if (!$model->getPublished()) {
            $model->setPublishFrom(null);
            $model->setPublishTo(null);

            return;
        }

        if (!$model->getPublishFrom() instanceof DateTimeImmutable) {
            $model->setPublishFrom($dt);
        }

        if (!$model->getPublishTo() instanceof DateTimeImmutable) {
            $model->setPublishTo($dt->modify($expiry));
        }
    }
}
