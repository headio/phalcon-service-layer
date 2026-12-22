<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Stub\Provider;

use Headio\Phalcon\ServiceLayer\Cache\Store;
use Phalcon\Di\DiInterface;
use Phalcon\Di\ServiceProviderInterface;

class CacheStore implements ServiceProviderInterface
{
    /**
     * {@inheritDoc}
     */
    public function register(DiInterface $di): void
    {
        $di->setShared(
            'cacheStore',
            function () use ($di) {
                return new Store($di->get('modelsCache'), 3600);
            }
        );
    }
}
