<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model\Traits;

use DateTimeImmutable;

trait PublishableTrait
{
    /**
     * @Column(type="boolean", nullable=true, column="published")
     */
    protected ?bool $published = false;

    /**
     * @Column(type="integer", nullable=true, column="publish_from")
     */
    protected ?int $publish_from = null;

    /**
     * @Column(type="integer", nullable=true, column="publish_to")
     */
    protected ?int $publish_to = null;

    public function getPublished(): ?bool
    {
        return $this->published;
    }

    public function getPublishFrom(): ?DateTimeImmutable
    {
        if (!empty($this->publish_from)) {
            return new DateTimeImmutable("@{$this->publish_from}");
        }

        return null;
    }

    public function getPublishTo(): ?DateTimeImmutable
    {
        if (!empty($this->publish_to)) {
            return new DateTimeImmutable("@{$this->publish_to}");
        }

        return null;
    }

    /**
     * Check whether the model is published; the model
     * is considered published if the date time lies
     * between the "from" and "to" date definitions.
     */
    public function isPublished(): bool
    {
        $from = $this->getPublishFrom();
        $to = $this->getPublishTo();

        if (!$this->getPublished() || $from === null || $to === null) {
            return false;
        }

        $now = (new DateTimeImmutable('now'))->getTimestamp();

        return $now >= $from->getTimestamp() && $now < $to->getTimestamp();
    }

    public function setPublished(bool $input): void
    {
        $this->published = $input;
    }

    public function setPublishFrom(DateTimeImmutable|string|null $input): void
    {
        $this->publish_from = self::toTimestamp($input);
    }

    public function setPublishTo(DateTimeImmutable|string|null $input): void
    {
        $this->publish_to = self::toTimestamp($input);
    }

    /**
     * A date time, or a string DateTimeImmutable understands, as a
     * timestamp; null for an empty value. An invalid string throws.
     */
    private static function toTimestamp(DateTimeImmutable|string|null $input): ?int
    {
        if ($input instanceof DateTimeImmutable) {
            return $input->getTimestamp();
        }

        if (empty($input)) {
            return null;
        }

        return (new DateTimeImmutable($input))->getTimestamp();
    }
}
