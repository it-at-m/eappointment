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
        $preferences = new \BO\Zmsbackend\Preferences\Service\Preferences();
        $preferences->replaceProperty('scope', 141, 'appointment', 'bookingHorizonDays', 365);
        $department = new \BO\Zmsentities\Department();
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $this->setWorkstation()->getUserAccount()->setPermissions('restrictedscope')->addDepartment($department);

        $response = $this->render(['id' => 141], [
            '__body' => '{"preferences":{"appointment":{"endInDaysDefault":240}}}',
        ], []);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals(365, $preferences->readProperty('scope', 141, 'appointment', 'bookingHorizonDays'));
    }

    public function testSavingStaleScopePreferencesDoesNotReplaceBookingHorizon(): void
    {
        $scopeService = new \BO\Zmsbackend\Scope\Service\Scope();
        $staleScope = $scopeService->readEntity(141, 0, true);
        $preferences = new \BO\Zmsbackend\Preferences\Service\Preferences();
        $preferences->replaceProperty('scope', 141, 'appointment', 'bookingHorizonDays', 365);

        $scopeService->replacePreferences($staleScope);

        $this->assertEquals(365, $preferences->readProperty('scope', 141, 'appointment', 'bookingHorizonDays'));
    }

    public function testBookableDefaultErrorsIdentifyBothFieldsWhenBothExceedHorizon(): void
    {
        $department = new \BO\Zmsentities\Department();
        $department->scopes[] = new \BO\Zmsentities\Scope(['id' => 141]);
        $this->setWorkstation()->getUserAccount()->setPermissions('scope')->addDepartment($department);

        try {
            $this->render(['id' => 141], [
                '__body' => '{"preferences":{"appointment":{"startInDaysDefault":200,"endInDaysDefault":300}}}',
            ], []);
            $this->fail('Expected SchemaValidation for defaults above the booking horizon');
        } catch (\BO\Zmsentities\Exception\SchemaValidation $exception) {
            $this->assertSame(
                ['/preferences/appointment/startInDaysDefault', '/preferences/appointment/endInDaysDefault'],
                array_keys($exception->data)
            );
        }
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
        $this->setWorkstation()->getUseraccount()->setPermissions('superuser');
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
        $this->setWorkstation()->getUseraccount()->setPermissions('superuser');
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
