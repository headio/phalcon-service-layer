<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Stub\Domain\Model;

use Headio\Phalcon\ServiceLayer\Cache\CacheableInterface;
use Headio\Phalcon\ServiceLayer\Model\AbstractModel as Model;
use Headio\Phalcon\ServiceLayer\Model\Behavior\Revisionable;
use Headio\Phalcon\ServiceLayer\Model\Traits\CacheKeyTrait;
use Headio\Phalcon\ServiceLayer\Model\Traits\RevisionableTrait;
use Headio\Phalcon\ServiceLayer\Model\Traits\TimestampableTrait;

/**
 * The Role table again, with Revisionable but without Role's validation,
 * so a test can make an UPDATE fail in the database rather than in
 * validation, after Revisionable has put its SQL expression in place; or
 * cancel the update at that point, with $cancelUpdate.
 *
 * @Source("Role")
 */
class RevisionedRole extends Model implements CacheableInterface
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

    use CacheKeyTrait;

    use RevisionableTrait;

    use TimestampableTrait;

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function initialize(): void
    {
        parent::initialize();
        $this->addBehavior(new Revisionable());
    }

    /**
     * Cancels the update when set: Phalcon runs this after the behaviors.
     */
    public bool $cancelUpdate = false;

    public function beforeUpdate(): ?bool
    {
        return $this->cancelUpdate ? false : null;
    }
}
