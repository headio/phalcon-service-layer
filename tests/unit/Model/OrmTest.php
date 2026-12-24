<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Unit\Model;

use Headio\Phalcon\ServiceLayer\Model\Orm;
use Module\UnitTest;
use Phalcon\Mvc\Model\Manager;
use Phalcon\Support\Settings;
use Stub\Domain\Model\Role;

class OrmTest extends UnitTest
{
    protected function _after(): void
    {
        // The suite's options again (tests/_boot/Boot.php): they're process-global
        Orm::setup(['exceptionOnFailedSave' => true]);

        parent::_after();
    }

    public function testSetsTheLibrarysDefaults(): void
    {
        Orm::setup();

        expect(Settings::get('orm.cast_on_hydrate'))->toBeTrue();
        expect(Settings::get('orm.not_null_validations'))->toBeFalse();
    }

    public function testTheApplicationsOptionsWin(): void
    {
        Orm::setup(['notNullValidations' => true, 'castLastInsertIdToInt' => true]);

        expect(Settings::get('orm.not_null_validations'))->toBeTrue();
        expect(Settings::get('orm.cast_last_insert_id_to_int'))->toBeTrue();
        expect(Settings::get('orm.cast_on_hydrate'))->toBeTrue();
    }

    public function testAModelDoesntResetTheOptions(): void
    {
        Orm::setup(['notNullValidations' => true]);

        // A models manager of its own, so Role initializes here
        $di = $this->di;
        assert($di !== null);
        $manager = new Manager();
        $manager->setDI($di);
        $manager->initialize(new Role(null, $di, $manager));

        expect(Settings::get('orm.not_null_validations'))->toBeTrue();
    }
}
