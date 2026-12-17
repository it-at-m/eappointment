<?php

namespace BO\Zmsbackend\Tests\Availability\Api;

class AvailabilityListUpdateTest extends \BO\Zmsbackend\Tests\Api\Base
{
    protected $classname = "AvailabilityListUpdate";

    #[\Override]
    public function testRendering()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $response = $this->render([], [
            '__body' => '{
                "availabilityList": [
                {
                    "id": 21202,
                    "description": "Test Öffnungszeit update",
                    "scope": {
                        "id": 312
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                    }
                },
                {
                    "description": "Test Öffnungszeit ohne id",
                    "scope": {
                        "id": 312
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                    }
                }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
        $this->assertStringContainsString('availability.json', (string)$response->getBody());
        $this->assertTrue(200 == $response->getStatusCode());
    }
    
    public function testAvailabilityListUpdateFailsWithDifferentScopes()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $this->expectException('BO\\Zmsbackend\\Exception\\BadRequest');
        $this->expectExceptionMessage('All availabilities must belong to the same scope');
        
        $this->render([], [
            '__body' => '{
                "availabilityList": [
                {
                    "id": 21202,
                    "description": "Test Öffnungszeit update",
                    "scope": {
                        "id": 312
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                    }
                },
                {
                    "description": "Test Öffnungszeit ohne id",
                    "scope": {
                        "id": 141
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                    }
                }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
    }

    public function testEmpty()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $this->expectException('\BO\Mellon\Failure\Exception');
        $this->render([], [], []);
    }

    public function testEmptyBody()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $this->expectException('\BO\Zmsbackend\Exception\BadRequest');
        $this->expectExceptionCode(400);
        $this->render([], [
            '__body' => '[]'
        ], []);
    }

    public function testUpdateFailed()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $this->expectException('\BO\Zmsbackend\Availability\Exception\AvailabilityListUpdateFailed');
        $this->expectExceptionCode(400);
        $this->render([], [
            '__body' => '{
                "availabilityList": [
                {
                  "id": 99999,
                  "description": "Test Öffnungszeit update failed",
                  "scope": {
                      "id": 312
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                  }
                }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }',
            'migrationfix' => 0
        ], []);
    }

    public function testWeekdayValidation()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $response = $this->render([], [
            '__body' => '{
                "availabilityList": [
                    {
                        "description": "Test invalid weekday configuration",
                        "scope": {
                            "id": 141
                        },
                        "weekday": {
                            "monday": 0,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                        }
                    }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
        $this->assertEquals(400, $response->getStatusCode());
        $responseData = json_decode((string)$response->getBody(), true);
        $this->assertArrayHasKey('meta', $responseData);
        $this->assertTrue($responseData['meta']['error']);
        $this->assertArrayHasKey('message', $responseData['meta']);
        $this->assertNotEmpty($responseData['meta']['message']);
        $this->assertArrayHasKey('exception', $responseData['meta']);
        $this->assertEquals('BO\\Zmsbackend\\Availability\\Exception\\AvailabilityListUpdateFailed', $responseData['meta']['exception']);
        $this->assertArrayHasKey('data', $responseData);
        $this->assertEmpty($responseData['data']);
        $messageData = json_decode($responseData['meta']['message'], true);
        $this->assertArrayHasKey('errors', $messageData);
        $this->assertNotEmpty($messageData['errors']);
        $this->assertEquals('weekdayRequired', $messageData['errors'][0]['type']);
        $this->assertEquals('Mindestens ein Wochentag muss ausgewählt sein.', $messageData['errors'][0]['message']);
    }

    public function testStartTimeValidation()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $response = $this->render([], [
            '__body' => '{
                "availabilityList": [
                    {
                        "description": "Test invalid start time",
                        "scope": {
                            "id": 141
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "17:00:00",
                        "endTime": "09:00:00",
                        "slotTimeInMinutes": 60,
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                        }
                    }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
        $this->assertEquals(400, $response->getStatusCode());
        $responseData = json_decode((string)$response->getBody(), true);
        $this->assertArrayHasKey('meta', $responseData);
        $this->assertTrue($responseData['meta']['error']);
        $this->assertArrayHasKey('message', $responseData['meta']);
        $this->assertNotEmpty($responseData['meta']['message']);
        $this->assertArrayHasKey('exception', $responseData['meta']);
        $this->assertEquals('BO\\Zmsbackend\\Availability\\Exception\\AvailabilityListUpdateFailed', $responseData['meta']['exception']);
        $this->assertArrayHasKey('data', $responseData);
        $this->assertEmpty($responseData['data']);
        $messageData = json_decode($responseData['meta']['message'], true);
        $this->assertArrayHasKey('errors', $messageData);
        $this->assertNotEmpty($messageData['errors']);
        $this->assertEquals('endTime', $messageData['errors'][0]['type']);
        $this->assertEquals('Die Endzeit darf nicht vor der Startzeit liegen.', $messageData['errors'][0]['message']);
    }

    public function testSlotTimeValidation()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $this->expectException('\BO\Zmsentities\Exception\SchemaValidation');
        $this->render([], [
            '__body' => '{
                "availabilityList": [
                    {
                        "description": "Test invalid slot time",
                        "scope": {
                            "id": 141
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": "invalid",
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                        }
                    }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
    }

    public function testBookableDayRangeValidation()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $response = $this->render([], [
            '__body' => '{
                "availabilityList": [
                    {
                        "description": "Test invalid bookable day range",
                        "scope": {
                            "id": 141
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "bookable": {
                            "startInDays": 31,
                            "endInDays": 30
                        },
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                        }
                    }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
        $this->assertEquals(400, $response->getStatusCode());
        $responseData = json_decode((string)$response->getBody(), true);
        $this->assertArrayHasKey('meta', $responseData);
        $this->assertTrue($responseData['meta']['error']);
        $this->assertArrayHasKey('message', $responseData['meta']);
        $this->assertNotEmpty($responseData['meta']['message']);
        $this->assertArrayHasKey('exception', $responseData['meta']);
        $this->assertEquals('BO\\Zmsbackend\\Availability\\Exception\\AvailabilityListUpdateFailed', $responseData['meta']['exception']);
        $this->assertArrayHasKey('data', $responseData);
        $this->assertEmpty($responseData['data']);
        $messageData = json_decode($responseData['meta']['message'], true);
        $this->assertArrayHasKey('errors', $messageData);
        $this->assertNotEmpty($messageData['errors']);
        $this->assertEquals('bookableDayRange', $messageData['errors'][0]['type']);
        $this->assertEquals('Bitte geben Sie im Feld \'von\' eine kleinere Zahl ein als im Feld \'bis\', wenn Sie bei \'Buchbar\' sind.', $messageData['errors'][0]['message']);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([181, 400])]
    #[\PHPUnit\Framework\Attributes\TestWith([null, 200])]
    public function testBookableEndHonorsHorizon(?int $endInDays, int $expectedStatus): void
    {
        $this->setWorkstation()->getUseraccount()->setPermissions('availability');
        \BO\Zmsbackend\Connection\Select::getWriteConnection()->perform(
            'UPDATE standort SET Termine_bis = 240 WHERE StandortID = 141'
        );
        $response = $this->render([], [
            '__body' => '{
                "availabilityList": [
                    {
                        "description": "Test range above the scope booking horizon",
                        "scope": {"id": 141},
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "bookable": {"startInDays": 1, "endInDays": ' . json_encode($endInDays) . '},
                        "workstationCount": {"public": 1, "intern": 1}
                    }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);

        $responseData = json_decode((string) $response->getBody(), true);
        $this->assertSame($expectedStatus, $response->getStatusCode());
        if ($expectedStatus === 400) {
            $messageData = json_decode($responseData['meta']['message'], true);
            $this->assertSame('bookableDayRangeMax', $messageData['errors'][0]['type']);
        } else {
            $this->assertSame(180, (int) $responseData['data'][0]['bookable']['endInDays']);
        }
    }

    public function testTypeValidation()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $this->expectException('\BO\Zmsentities\Exception\SchemaValidation');
        $this->render([], [
            '__body' => '{
                "availabilityList": [
                    {
                        "description": "Test invalid type",
                        "scope": {
                            "id": 141
                        },
                        "weekday": {
                            "monday": 1,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "09:00:00",
                        "endTime": "17:00:00",
                        "slotTimeInMinutes": 60,
                        "type": "invalid_type",
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                        }
                    }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
    }

    public function testMultipleValidationErrors()
    {
        $this->setWorkstation() ->getUseraccount() ->setPermissions('availability');
        $response = $this->render([], [
            '__body' => '{
                "availabilityList": [
                    {
                        "description": "Test multiple validation errors",
                        "scope": {
                            "id": 141
                        },
                        "weekday": {
                            "monday": 0,
                            "tuesday": 0,
                            "wednesday": 0,
                            "thursday": 0,
                            "friday": 0,
                            "saturday": 0,
                            "sunday": 0
                        },
                        "startDate": ' . strtotime("+1 day") . ',
                        "endDate": ' . strtotime("+30 days") . ',
                        "startTime": "17:00:00",
                        "endTime": "09:00:00",
                        "slotTimeInMinutes": 60,
                        "bookable": {
                            "startInDays": 31,
                            "endInDays": 30
                        },
                        "workstationCount": {
                            "public": 1,
                            "intern": 0
                        }
                    }
                ],
                "selectedDate": "' . date("Y-m-d", strtotime("+1 day")) . '"
            }'
        ], []);
        $this->assertEquals(400, $response->getStatusCode());
        $responseData = json_decode((string)$response->getBody(), true);
        $this->assertArrayHasKey('meta', $responseData);
        $this->assertTrue($responseData['meta']['error']);
        $this->assertArrayHasKey('message', $responseData['meta']);
        $this->assertNotEmpty($responseData['meta']['message']);
        $this->assertArrayHasKey('exception', $responseData['meta']);
        $this->assertEquals('BO\\Zmsbackend\\Availability\\Exception\\AvailabilityListUpdateFailed', $responseData['meta']['exception']);
        $this->assertArrayHasKey('data', $responseData);
        $this->assertEmpty($responseData['data']);

        $messageData = json_decode($responseData['meta']['message'], true);
        $this->assertArrayHasKey('errors', $messageData);
        $this->assertNotEmpty($messageData['errors']);
        
        // Should have at least 3 different types of errors
        $errorTypes = array_unique(array_column($messageData['errors'], 'type'));
        $this->assertGreaterThanOrEqual(3, count($errorTypes));
        
        // Check for specific error types
        $this->assertContains('weekdayRequired', $errorTypes);
        $this->assertContains('endTime', $errorTypes);
        $this->assertContains('bookableDayRange', $errorTypes);
        
        // Check for specific error messages
        $errorMessages = array_column($messageData['errors'], 'message');
        $this->assertContains('Mindestens ein Wochentag muss ausgewählt sein.', $errorMessages);
        $this->assertContains('Die Endzeit darf nicht vor der Startzeit liegen.', $errorMessages);
        $this->assertContains('Bitte geben Sie im Feld \'von\' eine kleinere Zahl ein als im Feld \'bis\', wenn Sie bei \'Buchbar\' sind.', $errorMessages);
    }
}
