<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Model;

use Phalcon\Mvc\Model;

/**
 * The ORM options the library's models expect, set once at bootstrap.
 *
 * Phalcon's `Model::setup()` writes process-global settings: they apply to
 * every model at once, not to the model that sets them. Call this once,
 * where the application boots, with any options of its own; they win over
 * the library's defaults:
 *
 *     Orm::setup(['exceptionOnFailedSave' => true]);
 */
final class Orm
{
    /**
     * The library's defaults: typed properties are hydrated as their
     * types (castOnHydrate), and models validate themselves, so Phalcon's
     * automatic NOT NULL check is off (notNullValidations).
     *
     * @var array<string, bool>
     */
    public const array DEFAULTS = [
        'castOnHydrate' => true,
        'notNullValidations' => false,
    ];

    /**
     * Set the ORM's options: the library's defaults, then the given ones.
     *
     * @param array<string, mixed> $options any option Model::setup() takes
     */
    public static function setup(array $options = []): void
    {
        Model::setup([...self::DEFAULTS, ...$options]);
    }
}
