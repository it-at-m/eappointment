<?php

namespace BO\Zmsstatistic\Tests;

class StatusTest extends Base
{
    protected $arguments = [];
    protected $parameters = [];

    #[\Override]
    public function testRendering()
    {
        $this->setApiCalls(
            [
                [
                    'function' => 'readGetResult',
                    'url' => '/workstation/',
                    'response' => $this->readFixture("GET_Workstation_Resolved2.json")
                ],
                [
                    'function' => 'readGetResult',
                    'url' => '/status/',
                    'response' => $this->readFixture("GET_status.json")
                ]
            ]
        );
        $response = parent::testRendering();
        $body = (string)$response->getBody();
        $this->assertStringContainsString('status--table', $body);
        $this->assertStringContainsString('<th>Version</th>', $body);
        $this->assertStringContainsString('Betriebsstatus des Systems', $body);
        $this->assertStringContainsString('Anzahl der Abholer für Dokumente', $body);
        $this->assertStringContainsString('Anzahl der aktuell aufgerufenen Termine', $body);
        $this->assertStringContainsString('Anzahl der aktuell geparkten Termine', $body);
        $this->assertStringContainsString('Anzahl der gebuchten Termine mit Bürgerlogin', $body);
        $booked = strpos($body, 'Anzahl der gebuchten Termine</th>');
        $withLogin = strpos($body, 'Anzahl der gebuchten Termine mit Bürgerlogin');
        $multipleServices = strpos($body, 'Anzahl der gebuchten Termine mit mehr als einer Dienstleistung');
        $superuser = strpos($body, 'Technische Administration');
        $this->assertNotFalse($booked);
        $this->assertNotFalse($withLogin);
        $this->assertNotFalse($multipleServices);
        $this->assertNotFalse($superuser);
        $this->assertGreaterThan($booked, $withLogin);
        $this->assertGreaterThan($withLogin, $multipleServices);
        $this->assertLessThan($superuser, $multipleServices);
        $this->assertStringContainsString('Letzter Import Dienstleistungsdatenbank', $body);
        $this->assertStringContainsString('Alter noch nicht versendeter Mails', $body);
        $this->assertStringContainsString('Anzahl noch nicht versendeter Mails', $body);
        $this->assertStringContainsString('Aktive Sitzungen der Mitarbeitenden', $body);
        $this->assertStringContainsString('Nur für technische Administration sichtbar', $body);
        $this->assertStringContainsString('zmsstatistic PHP-Version', $body);
        $this->assertStringContainsString(PHP_VERSION, $body);
        $this->assertStringContainsString('zmsstatistic Node-Version', $body);
        $this->assertStringContainsString('zmsbackend PHP-Version', $body);
        $this->assertStringContainsString('1.2.3-zmsbackend', $body);
        $this->assertStringContainsString('Automatische Tests', $body);
        $this->assertStringContainsString('zmsautomation', $body);
        $this->assertStringContainsString('branch=next', $body);
        $this->assertStringContainsString('86861', $body);
    }

    public function testWithoutSuperuserPermissionHidesOperationsMetrics()
    {
        $this->setApiCalls(
            [
                [
                    'function' => 'readGetResult',
                    'url' => '/workstation/',
                    'response' => $this->readFixture("GET_Workstation_BasicRights.json")
                ],
                [
                    'function' => 'readGetResult',
                    'url' => '/status/',
                    'response' => $this->readFixture("GET_status.json")
                ]
            ]
        );
        $response = parent::testRendering();
        $body = (string)$response->getBody();
        $this->assertStringContainsString('Anzahl der aktuell aufgerufenen Termine', $body);
        $this->assertStringContainsString('Anzahl der aktuell geparkten Termine', $body);
        $this->assertStringContainsString('Anzahl der gebuchten Termine mit Bürgerlogin', $body);
        $this->assertStringContainsString('Anzahl der gebuchten Termine mit mehr als einer Dienstleistung', $body);
        $this->assertStringNotContainsString('Letzter Import Dienstleistungsdatenbank', $body);
        $this->assertStringNotContainsString('Auslastung der Datenbankverbindungen', $body);
        $this->assertStringNotContainsString('Status des Datenbank-Clusters', $body);
        $this->assertStringNotContainsString('Sekundengenaues Backup', $body);
        $this->assertStringNotContainsString('Alter noch nicht versendeter Mails', $body);
        $this->assertStringNotContainsString('Anzahl noch nicht versendeter Mails', $body);
        $this->assertStringNotContainsString('Aktive Sitzungen der Mitarbeitenden', $body);
        $this->assertStringNotContainsString('Nur für technische Administration sichtbar', $body);
        $this->assertStringNotContainsString('PHP-Version', $body);
        $this->assertStringNotContainsString('Node-Version', $body);
        $this->assertStringNotContainsString('Automatische Tests', $body);
        $this->assertStringNotContainsString('zmsautomation', $body);
    }

    public function testWithoutWorkstation()
    {
        $this->expectException('\BO\Zmsentities\Exception\UserAccountMissingLogin');
        $exception = new \BO\Zmsclient\Exception();
        $exception->template = 'BO\Zmsentities\Exception\UserAccountMissingLogin';
        $this->setApiCalls(
            [
                [
                    'function' => 'readGetResult',
                    'url' => '/workstation/',
                    'exception' => $exception
                ]
            ]
        );
        parent::testRendering();
    }
}
