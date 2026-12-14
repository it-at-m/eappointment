<?php

namespace BO\Zmsbackend\Tests\Scope\Api;

class ScopeUpdateTest extends \BO\Zmsbackend\Tests\Api\Base
{
    protected $classname = "ScopeUpdate";

    #[\Override]
    public function testRendering()
    {
        $department = (new \BO\Zmsentities\Department());
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $this->setWorkstation()->getUserAccount()->setPermissions('scope')->addDepartment($department);
        $response = $this->render(['id' => 141], [
            '__body' => $this->readFixture('GetScope_lessData.json')
        ], []);
        $this->assertStringContainsString('scope.json', (string)$response->getBody());
        $this->assertTrue(200 == $response->getStatusCode());
    }

    public function testAppointmentAdminCannotChangeBookingHorizon(): void
    {
        $department = new \BO\Zmsentities\Department();
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $useraccount = $this->setWorkstation()->getUserAccount();
        $useraccount->setPermissions('scope')->addDepartment($department);
        $useraccount->roles = ['appointment_admin'];

        $body = json_decode($this->readFixture('GetScope_lessData.json'), true);
        $body['preferences']['appointment']['bookingHorizonDays'] = 365;

        $this->expectException(\BO\Zmsentities\Exception\UserAccountMissingRights::class);
        $this->render(['id' => 141], ['__body' => json_encode($body)], []);
    }

    public function testTechnicalAdminCanChangeBookingHorizon(): void
    {
        $useraccount = $this->setWorkstation()->getUserAccount();
        $useraccount->setPermissions('superuser');

        $body = json_decode($this->readFixture('GetScope_lessData.json'), true);
        $body['preferences']['appointment']['bookingHorizonDays'] = 365;

        $response = $this->render(['id' => 141], ['__body' => json_encode($body)], []);
        $responseData = json_decode((string) $response->getBody(), true);

        $this->assertSame(
            [200, 365],
            [
                $response->getStatusCode(),
                (int) $responseData['data']['preferences']['appointment']['bookingHorizonDays']
            ]
        );
    }

    public function testAppointmentAdminCanChangeBookableDefaultWithoutChangingHorizon(): void
    {
        $department = new \BO\Zmsentities\Department();
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $this->setWorkstation()->getUserAccount()->setPermissions('scope')->addDepartment($department);

        $body = json_decode($this->readFixture('GetScope_lessData.json'), true);
        $body['preferences']['appointment']['endInDaysDefault'] = 120;

        $response = $this->render(['id' => 141], ['__body' => json_encode($body)], []);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testAppointmentAdminCanChangeBookableDefaults(): void
    {
        $department = new \BO\Zmsentities\Department();
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $this->setWorkstation()->getUserAccount()->setPermissions('scope')->addDepartment($department);

        $body = json_decode($this->readFixture('GetScope_lessData.json'), true);
        $body['preferences']['appointment']['endInDaysDefault'] = 120;

        $response = $this->render(['id' => 141], ['__body' => json_encode($body)], []);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testEmpty()
    {
        $this->setWorkstation();
        $this->expectException('\BO\Mellon\Failure\Exception');
        $this->render([], [], []);
    }

    public function testUnvalidInput()
    {
        // unvalid email
        $this->setWorkstation();
        $this->expectException('\BO\Zmsentities\Exception\SchemaValidation');
        $this->expectExceptionCode(400);
        $this->render(['id' => 141], [
            '__body' => '{
              "$schema": "https://schema.berlin.de/queuemanagement/scope.json",
              "id": "141",
              "hint": "Nr. wird zum Termin aufgerufen",
              "shortName": "",
              "contact": {
                  "name": "Bürgeramt Heerstraße",
                  "street": "Heerstr. 12, 14052 Berlin",
                  "email": "test",
                  "country": "Germany"
              }
            }'
        ], []);
    }

    public function testNotFound()
    {
        $this->setWorkstation()->getUseraccount()->setPermissions('scope');
        $this->expectException('\BO\Zmsbackend\Scope\Exception\ScopeNotFound');

        $this->expectExceptionCode(404);
        $this->render(['id' => 999], [
            '__body' => $this->readFixture('GetScope_lessData.json')
        ], []);
    }

    public function testNoRights()
    {
        $this->setWorkstation();
        $this->expectException('BO\Zmsentities\Exception\UserAccountMissingRights');
        $this->render(['id' => 141], [
            '__body' => $this->readFixture('GetScope_lessData.json')
        ], []);
    }

    public function testUnvalidAppointmentsPerMailOne()
    {
        $this->setWorkstation();
        $this->expectException('\BO\Zmsentities\Exception\SchemaValidation');
        $this->expectExceptionCode(400);
        $body = json_decode($this->readFixture('GetScope_lessData.json'), true);
        $body['preferences']['client']['appointmentsPerMail'] = '1';
        try {
            $this->render(['id' => 141], [
                '__body' => json_encode($body)
            ], []);
        } catch (\BO\Zmsentities\Exception\SchemaValidation $exception) {
            $this->assertSame(
                ['oneOf' => 'Bitte geben Sie für die maximale Anzahl an Terminen pro E-Mail-Adresse eine Zahl größer oder gleich zwei ein.'],
                $exception->data['/preferences/client/appointmentsPerMail']['messages']
            );
            throw $exception;
        }
    }

    public function testRouteIdNotOverriddenByBody()
    {
        $department = (new \BO\Zmsentities\Department());
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $this->setWorkstation()->getUseraccount()->setPermissions('scope')->addDepartment($department);

        $body = json_decode($this->readFixture('GetScope_lessData.json'), true);
        $body['id'] = 999;

        $response = $this->render(['id' => 141], [
            '__body' => json_encode($body)
        ], []);
        $responseData = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(141, $responseData['data']['id']);
    }

    public function testProviderSourceNotChangedForRestrictedScope()
    {
        $department = (new \BO\Zmsentities\Department());
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $this->setWorkstation()->getUseraccount()->setPermissions('restrictedscope')->addDepartment($department);

        $body = json_decode($this->readFixture('GetScope_lessData.json'), true);
        $originalProviderId = $body['provider']['id'];
        $body['provider']['id'] = 999999;
        $body['provider']['source'] = 'unittest';

        $response = $this->render(['id' => 141], [
            '__body' => json_encode($body)
        ], []);
        $responseData = json_decode((string) $response->getBody(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($originalProviderId, $responseData['data']['provider']['id']);
        $this->assertEquals('dldb', $responseData['data']['provider']['source']);
    }
}
