<?php

namespace BO\Zmsentities\Tests;

/**
 *
 * @SuppressWarnings(Public)
 *
 */
class UseraccountTest extends EntityCommonTests
{
    const string DEFAULT_TIME = '2016-04-01 11:55:00';

    public $entityclass = '\BO\Zmsentities\Useraccount';

    public function testBasic()
    {
        $entity = (new $this->entityclass())->getExample();
        $this->assertTrue($entity->hasDepartment('72'), 'add department id failed');
        $entity->testDepartmentById(72);
        $entity->addDepartment((new \BO\Zmsentities\Department())->getExample());
        $this->assertTrue($entity->hasDepartment('123'), 'add department failed');
        $this->assertFalse($entity->hasDepartment('55'), 'department 55 should not exists');

        $this->assertTrue($entity->hasProperties('id', 'password', 'permissions'));
        unset($entity['id']);
        try {
            $entity->hasProperties('id', 'password', 'permissions');
            $this->fail("Expected exception UserAccountMissingProperties not thrown");
        } catch (\BO\Zmsentities\Exception\UserAccountMissingProperties $exception) {
            $this->assertEquals(500, $exception->getCode());
        }
    }

    public function testCollectionSortByCustomStringKey()
    {
        $entity = (new $this->entityclass())->getExample();
        $entity->id = 'z-id-test';
        $superuser = (new $this->entityclass())->getExample();
        $superuser->id = 'a-id-test';
        $collection = new \BO\Zmsentities\Collection\UseraccountList();
        $collection[] = $entity;
        $collection[] = $superuser;
        $this->assertEquals('a-id-test', $collection->sortByCustomStringKey('id')->getFirst()->id);
        $this->assertEquals('z-id-test', $collection->sortByCustomStringKey('id')->getLast()->id);
    }

    public function testDepartment()
    {
        $this->expectException('\BO\Zmsentities\Exception\UserAccountMissingDepartment');
        $entity = (new $this->entityclass())->getExample();
        $entity->testDepartmentById(55);
    }

    public function testGetDepartmentList()
    {
        $entity = $this->getExample();
        $entity->departments = $entity->getDepartmentList()->getArrayCopy();
        $this->assertEquals(1, $entity->getDepartmentList()->count());
        $this->assertEntityList('\BO\Zmsentities\Department', $entity->getDepartmentList());
    }

    public function testIsOveraged()
    {
        $now = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = $this->getExample();
        $this->assertTrue($entity->isOveraged($now));

        unset($entity->lastLogin);
        $this->assertFalse($entity->isOveraged($now));
    }

    public function testWithDepartmentList()
    {
        $entity = $this->getExample();
        $this->assertEquals(1, $entity->withDepartmentList()->getDepartmentList()->count());
        $this->assertEntityList('\BO\Zmsentities\Department', $entity->getDepartmentList());
    }

    public function testWithDepartmentListIds()
    {
        $entity = $this->getExample();
        unset($entity->departments);
        $entity->departments = array(
            '141',
            '143'
        );
        $entity = $entity->withDepartmentList();
        $this->assertEquals(2, $entity->getDepartmentList()->count());
        $this->assertEntityList('\BO\Zmsentities\Department', $entity->getDepartmentList());
    }

    public function testHasScopes()
    {
        $entity = (new $this->entityclass())->getExample();
        $department = (new \BO\Zmsentities\Department())->getExample();
        $entity->addDepartment($department);
        $this->assertTrue($entity->hasScope(123), "Department should have scope 123");
        $this->assertFalse($entity->hasScope(456), "Department should not have scope 456");
    }

    public function testPermissionChecks()
    {
        $entity = (new $this->entityclass())->getExample();
        $department = (new \BO\Zmsentities\Department())->getExample();
        $scope = new \BO\Zmsentities\Scope(['id' => 123]);
        $this->assertFalse($entity->hasPermissions([
            new \BO\Zmsentities\Useraccount\EntityAccess($department)
        ]), "User permissions should not validate for department");
        $this->assertFalse($entity->hasPermissions([
            new \BO\Zmsentities\Useraccount\EntityAccess($scope)
        ]), "User permissions should not validate for scope");
        $entity->addDepartment($department);
        $this->assertTrue($entity->hasPermissions([
            new \BO\Zmsentities\Useraccount\EntityAccess($department),
            new \BO\Zmsentities\Useraccount\EntityAccess($scope)
        ]), "User permissions should validate");
        $this->assertStringContainsString(
            "EntityAccess(department#123)",
            (string)(new \BO\Zmsentities\Useraccount\EntityAccess($department))
        );
    }

    public function testHasPermissions()
    {
        $entity = (new $this->entityclass())->getExample();
        $this->assertTrue($entity->hasPermissions(['appointment']), "User has appointment permission");
        $this->assertFalse($entity->hasPermissions(['counter']), "User doesn't have counter permission");
    }

    public function testSetPermissions()
    {
        $entity = (new $this->entityclass())->getExample();
        $entity->permissions['counter'] = false;
        $entity->permissions['logs'] = false;

        $returned = $entity->setPermissions('counter', '__unknown_permission__', 'logs');
        $this->assertSame($entity, $returned);
        $this->assertTrue($entity->permissions['counter']);
        $this->assertTrue($entity->permissions['logs']);
        $this->assertFalse($entity->permissions['openqueue']);
    }

    public function testHasPermissionsAllRequiredAndSuperuserBypass()
    {
        $entity = (new $this->entityclass())->getExample();
        $this->assertTrue($entity->hasPermissions(['appointment']));
        $this->assertTrue($entity->hasPermissions(['appointment', 'availability']));
        $this->assertFalse($entity->hasPermissions(['appointment', 'counter']));

        $entity->permissions['superuser'] = true;
        $this->assertTrue($entity->isSuperUser());
        $this->assertTrue($entity->hasPermissions(['counter', 'logs']), 'Superuser bypasses permission checks');
    }

    public function testHasPermissionsWithRightsInterface()
    {
        $entity = (new $this->entityclass())->getExample();
        $department = (new \BO\Zmsentities\Department())->getExample();
        $access = new \BO\Zmsentities\Useraccount\EntityAccess($department);

        $this->assertFalse($entity->hasPermissions([$access]));
        $entity->addDepartment($department);
        $this->assertTrue($entity->hasPermissions([$access]));
        $this->assertTrue($entity->hasPermissions([$access, 'appointment']));
    }

    public function testHasAnyPermissionAndSuperuserBypass()
    {
        $entity = (new $this->entityclass())->getExample();
        $this->assertTrue($entity->hasAnyPermission(['counter', 'appointment']));
        $this->assertFalse($entity->hasAnyPermission(['counter', 'logs']));

        $entity->permissions['superuser'] = true;
        $this->assertTrue($entity->hasAnyPermission(['counter', 'logs']));
    }

    public function testHasExclusivePermission()
    {
        $statisticOnly = new $this->entityclass(['permissions' => ['statistic' => true]]);
        $this->assertTrue($statisticOnly->hasExclusivePermission('statistic'));
        $this->assertFalse($statisticOnly->hasExclusivePermission('appointment'));

        $withAdmin = new $this->entityclass([
            'permissions' => ['statistic' => true, 'appointment' => true],
        ]);
        $this->assertFalse($withAdmin->hasExclusivePermission('statistic'));

        $withoutStatistic = new $this->entityclass(['permissions' => ['appointment' => true]]);
        $this->assertFalse($withoutStatistic->hasExclusivePermission('statistic'));

        $statisticOnly->permissions['superuser'] = true;
        $this->assertFalse($statisticOnly->hasExclusivePermission('statistic'), 'Superuser is never exclusive');
    }

    public function testHasAnyPermissionWithRightsInterface()
    {
        $entity = (new $this->entityclass())->getExample();
        $department = (new \BO\Zmsentities\Department())->getExample();
        $access = new \BO\Zmsentities\Useraccount\EntityAccess($department);

        $this->assertFalse($entity->hasAnyPermission([$access]));
        $entity->addDepartment($department);
        $this->assertTrue($entity->hasAnyPermission([$access]));
    }

    public function testTestPermissionsMethodMissingLogin()
    {
        $this->expectException('\BO\Zmsentities\Exception\UserAccountMissingLogin');
        $entity = (new $this->entityclass())->getExample();
        unset($entity['id']);
        $entity->testPermissions(['appointment']);
    }

    public function testTestPermissionsMethodMissingRights()
    {
        $this->expectException('\BO\Zmsentities\Exception\UserAccountMissingRights');
        $entity = (new $this->entityclass())->getExample();
        $entity->testPermissions(['counter']);
    }

    public function testTestPermissionsMethodSuccessReturnsSelf()
    {
        $entity = (new $this->entityclass())->getExample();
        $this->assertSame($entity, $entity->testPermissions(['appointment']));
    }

    public function testTestAnyPermissionMethodMissingLogin()
    {
        $this->expectException('\BO\Zmsentities\Exception\UserAccountMissingLogin');
        $entity = (new $this->entityclass())->getExample();
        unset($entity['id']);
        $entity->testAnyPermission(['appointment']);
    }

    public function testTestAnyPermissionMethodMissingRights()
    {
        $this->expectException('\BO\Zmsentities\Exception\UserAccountMissingRights');
        $entity = (new $this->entityclass())->getExample();
        $entity->testAnyPermission(['counter', 'logs']);
    }

    public function testTestAnyPermissionMethodSuccessReturnsSelf()
    {
        $entity = (new $this->entityclass())->getExample();
        $this->assertSame($entity, $entity->testAnyPermission(['counter', 'appointment']));
    }

    public function testIsSuperUserViaPermissionsOnly()
    {
        $entity = (new $this->entityclass())->getExample();
        $entity->permissions['superuser'] = true;
        $this->assertTrue($entity->isSuperUser());
    }

    public function testWithCleanedUpFormData()
    {
        $entity = $this->getExample();
        $entity->save = 'submit';
        $entity->password = '';
        $entity->changePassword = array();
        $this->assertArrayNotHasKey('save', (array) $entity->withCleanedUpFormData());
    }

    public function testSetPassword()
    {
        $entity = (new $this->entityclass())->getExample();
        $input = [
            'password' => 'unittest',
            'changePassword' => [
                'unittest2', 'unittest2'
            ]
        ];
        $entity->setPassword($input);
        $this->assertEquals('unittest', $entity->password);
        $this->assertEquals(2, count($entity->changePassword));
    }

    public function testSetPasswordChange()
    {
        $entity = (new $this->entityclass())->getExample();
        $input = [
            'changePassword' => [
                'unittest2', 'unittest2'
            ]
        ];
        $entity->setPassword($input);
        $this->assertEquals('unittest2', $entity->password);
        $this->assertEquals(2, count($entity->changePassword));
    }

    public function testCreateFromOpenidData()
    {
        $entity = (new $this->entityclass())->getExample();
        $input = [
            'username' => 'johndoe',
            'email' => 'johndoe@muenchen.de',
        ];
        $entity->createFromOpenidData($input);
        $this->assertInstanceOf($this->entityclass, $entity);
        $this->assertEquals('johndoe', $entity->id);
        $this->assertEquals('johndoe@muenchen.de', $entity->email);
        $this->assertTrue($entity->hasDepartment(72), 'Department with ID 72 should be added');
        $this->assertNotEmpty($entity->password, 'Password hash should not be empty');
        $this->assertIsString($entity->password, 'Password hash should be a string');
    }

    public function testGetOidcProviderFromName()
    {
        $entity = (new $this->entityclass())->getExample();

        $entity->id = 'johndoe@muenchen.de';
        $this->assertEquals('muenchen.de', $entity->getOidcProviderFromName());

        $entity->id = 'johndoe';
        $this->assertNull($entity->getOidcProviderFromName());

        $entity->id = 'johndoe@';
        $this->assertNull($entity->getOidcProviderFromName());

        $entity->id = 'john@doe@muenchen.de';
        $this->assertEquals('doe@muenchen.de', $entity->getOidcProviderFromName());

        $entity->id = '';
        $this->assertNull($entity->getOidcProviderFromName());
    }

    public function testLoginPayloadDoesNotRequireDepartments()
    {
        $entity = new \BO\Zmsentities\Useraccount([
            'id' => 'johndoe',
            'password' => 'secret1',
        ]);
        $this->assertTrue($entity->testValid());
    }

    public function testEmptyDepartmentsRejected()
    {
        $this->expectException('\BO\Zmsentities\Exception\SchemaValidation');
        $entity = new \BO\Zmsentities\Useraccount([
            'id' => 'johndoe',
            'password' => 'secret1',
            'departments' => [],
        ]);
        $entity->testValid();
    }

    public function testWorkstationUpdateWithoutDepartmentsIsValid()
    {
        $workstation = (new \BO\Zmsentities\Workstation())->getExample();
        unset($workstation->useraccount['departments']);
        $this->assertTrue($workstation->testValid());
    }

    public function testGetDepartmentListDoesNotPersistOmittedDepartments()
    {
        $entity = new \BO\Zmsentities\Useraccount([
            'id' => 'johndoe',
            'password' => 'secret1',
        ]);
        $this->assertSame(0, $entity->getDepartmentList()->count());
        $this->assertFalse(isset($entity['departments']));
        $this->assertTrue($entity->testValid());
    }

    public function testAddDataAcceptsPlainObject()
    {
        $entity = new \BO\Zmsentities\Useraccount();
        $entity->addData((object) [
            'id' => 'johndoe',
            'password' => 'secret1',
        ]);
        $this->assertSame('johndoe', $entity->id);
        $this->assertTrue($entity->testValid());
    }

    public function testPasswordMatchesLegacyAndModernCredentials()
    {
        $legacy = new $this->entityclass([
            'id' => 'testuser',
            'password' => '128196aca512b2989d1d442455a57629',
        ]);
        $this->assertTrue($legacy->passwordMatches('vorschau'));
        $this->assertFalse($legacy->passwordMatches('wrong-password'));

        $modern = new $this->entityclass([
            'id' => 'testuser',
            'password' => password_hash('vorschau', PASSWORD_DEFAULT),
        ]);
        $this->assertTrue($modern->passwordMatches('vorschau'));
        $this->assertFalse($modern->passwordMatches('wrong-password'));
    }

    public function testPasswordMatchesWrappedLegacyCredential()
    {
        $entity = new $this->entityclass([
            'id' => 'testuser',
            'password' => '128196aca512b2989d1d442455a57629',
        ]);
        $entity->wrapLegacyStoredCredential();
        $this->assertFalse($entity->isLegacyStoredCredential());
        $this->assertTrue($entity->isWrappedStoredCredential());
        $this->assertTrue($entity->passwordMatches('vorschau'));
        $this->assertFalse($entity->passwordMatches('wrong-password'));
        $this->assertFalse($entity->passwordMatches('legacy:128196aca512b2989d1d442455a57629'));
        $this->assertFalse($entity->passwordMatches('128196aca512b2989d1d442455a57629'));
    }

    public function testWithVerifiedHashUpgradesLegacyAndWrappedCredentials()
    {
        $legacy = new $this->entityclass([
            'id' => 'testuser',
            'password' => '128196aca512b2989d1d442455a57629',
        ]);
        $upgradedLegacy = $legacy->withVerifiedHash('vorschau');
        $this->assertNotSame($legacy->password, $upgradedLegacy->password);
        $this->assertTrue(password_verify('vorschau', $upgradedLegacy->password));

        $wrapped = new $this->entityclass([
            'id' => 'testuser',
            'password' => '128196aca512b2989d1d442455a57629',
        ]);
        $wrapped->wrapLegacyStoredCredential();
        $wrappedHash = $wrapped->password;
        $upgradedWrapped = $wrapped->withVerifiedHash('vorschau');
        $this->assertNotSame($wrappedHash, $upgradedWrapped->password);
        $this->assertTrue(password_verify('vorschau', $upgradedWrapped->password));
        $this->assertFalse($upgradedWrapped->passwordMatches('wrong-password'));
    }

    public function testWithVerifiedHashKeepsCredentialWhenPasswordIsWrong()
    {
        $entity = new $this->entityclass([
            'id' => 'testuser',
            'password' => '128196aca512b2989d1d442455a57629',
        ]);
        $unchanged = $entity->withVerifiedHash('wrong-password');
        $this->assertSame($entity->password, $unchanged->password);
    }
}
