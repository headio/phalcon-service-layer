<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Unit\Model\Traits;

use Codeception\Attribute\DataProvider;
use DateTimeImmutable;
use Headio\Phalcon\ServiceLayer\Model\Traits\PublishableTrait;
use Module\UnitTest;

/**
 * The publishing window: isPublished() and the from/to setters, on a
 * plain object using the trait.
 */
class PublishableTraitTest extends UnitTest
{
    /**
     * [published, from, to (relative to now, or null), expected]
     */
    public static function windows(): array
    {
        return [
            'inside the window' => [true, '-1 day', '+1 day', true],
            'not published' => [false, '-1 day', '+1 day', false],
            'published flag null' => [null, '-1 day', '+1 day', false],
            'before the window' => [true, '+1 day', '+2 days', false],
            'after the window' => [true, '-2 days', '-1 day', false],
            'no start' => [true, null, '+1 day', false],
            'no end' => [true, '-1 day', null, false],
            'no window' => [true, null, null, false],
        ];
    }

    #[DataProvider('windows')]
    public function testIsPublished(?bool $published, ?string $from, ?string $to, bool $expected): void
    {
        $model = $this->model();
        $model->setPublished((bool) $published);

        if ($published === null) {
            // the column allows null; no setter takes it
            (function (): void {
                $this->published = null;
            })->call($model);
        }

        $model->setPublishFrom($from === null ? null : new DateTimeImmutable($from));
        $model->setPublishTo($to === null ? null : new DateTimeImmutable($to));

        $this->assertSame($expected, $model->isPublished());
    }

    public function testSettersTakeDateTimesStringsAndEmptyValues(): void
    {
        $model = $this->model();
        $date = new DateTimeImmutable('2026-01-02 03:04:05 UTC');

        $model->setPublishFrom($date);
        $this->assertSame($date->getTimestamp(), $model->getPublishFrom()?->getTimestamp());

        $model->setPublishTo('2026-02-03 04:05:06 UTC');
        $this->assertSame(
            (new DateTimeImmutable('2026-02-03 04:05:06 UTC'))->getTimestamp(),
            $model->getPublishTo()?->getTimestamp(),
        );

        foreach ([null, ''] as $empty) {
            $model->setPublishFrom($empty);
            $model->setPublishTo($empty);
            $this->assertNull($model->getPublishFrom());
            $this->assertNull($model->getPublishTo());
        }
    }

    public function testAnInvalidDateStringThrows(): void
    {
        $this->expectException(\Exception::class);
        $this->model()->setPublishFrom('not a date');
    }

    private function model(): object
    {
        return new class () {
            use PublishableTrait;
        };
    }
}
