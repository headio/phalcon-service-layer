<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Stub\Domain\Model;

use Headio\Phalcon\ServiceLayer\Model\AbstractModel as Model;
use Headio\Phalcon\ServiceLayer\Model\Behavior\Timestampable;
use Headio\Phalcon\ServiceLayer\Model\Traits\TimestampableTrait;

/**
 * The Role table again, with a modification time but no revision, for
 * versioning by `modified`.
 *
 * @Source("Role")
 */
class TimestampedRole extends Model
{
    /**
     * @Primary
     * @Identity
     * @Column(type="integer", nullable=false, column="id", length="10")
     */
    public ?int $id = null;

    /**
     * @Column(type="string", nullable=false, column="label", length="64")
     */
    public ?string $label = null;

    use TimestampableTrait;

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function initialize(): void
    {
        parent::initialize();
        $this->addBehavior(new Timestampable());
    }
}
