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

class Timestampable extends Behavior implements BehaviorInterface
{
    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function notify(string $type, ModelInterface $model): void
    {
        if ($type !== 'beforeValidationOnCreate' && $type !== 'beforeValidationOnUpdate') {
            return;
        }

        if (!method_exists($model, 'setCreated') || !method_exists($model, 'setModified')) {
            throw new RuntimeException(
                sprintf('The Timestampable behavior needs TimestampableTrait in %s.', $model::class)
            );
        }

        $dt = new DateTimeImmutable('now');

        if ($type === 'beforeValidationOnCreate') {
            $model->setCreated($dt);
            $model->setModified($dt);
        }

        if ($type === 'beforeValidationOnUpdate') {
            $model->setModified($dt);
        }
    }
}
