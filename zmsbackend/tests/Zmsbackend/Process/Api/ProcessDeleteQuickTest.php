<?php

namespace BO\Zmsbackend\Tests\Process\Api;

use \BO\Zmsbackend\Process\Service\ProcessStatusFree;
use BO\Zmsbackend\ProcessSearchHistory\Service\ProcessSearchHistory as HistoryService;

class ProcessDeleteQuickTest extends \BO\Zmsbackend\Tests\Api\Base
{
    protected $classname = "ProcessDeleteQuick";

    protected $processId;

    protected $authKey = '';

    #[\Override]
    public function testRendering()
    {
        $this->setWorkstation(123, 'testuser', 167)
            ->getUseraccount()
            ->setPermissions('appointment');
        $slotQuery = new \BO\Zmsbackend\Slot\Service\Slot();
        $this->assertGreaterThan(0, (int) $slotQuery->fetchValue(
            'SELECT COUNT(*) FROM slot_process WHERE processID = :processId',
            ['processId' => 10029]
        ));

        $response = $this->render(['id' => 10029], [], []);
        $this->assertStringContainsString('blocked', (string)$response->getBody());
        $this->assertTrue(200 == $response->getStatusCode());

        $remainingSlotMappings = (new \BO\Zmsbackend\Slot\Service\Slot())->fetchValue(
            'SELECT COUNT(*) FROM slot_process WHERE processID = :processId',
            ['processId' => 10029]
        );
        $this->assertSame(0, (int) $remainingSlotMappings);

        $historyEntry = (new HistoryService())->fetchRow(
            '
                SELECT
                    `process_id`,
                    `status`,
                    `citizen_name`,
                    `finalized_at`
                FROM `process_search_history`
                WHERE `process_id` = :processId
                ORDER BY `id` DESC
                LIMIT 1
            ',
            [
                'processId' => 10029,
            ]
        );

        $this->assertIsArray($historyEntry);
        $this->assertSame(HistoryService::STATUS_CANCELLED_BY_STAFF, $historyEntry['status']);
        $this->assertSame('J525', $historyEntry['citizen_name']);
        $this->assertSame(\App::$now->format('Y-m-d H:i:s'), $historyEntry['finalized_at']);
    }

    public function testIsCalled()
    {
        $this->setWorkstation(123, 'testuser', 141)
            ->getUseraccount()
            ->setPermissions('appointment');
        $this->expectException('BO\Zmsbackend\Process\Exception\ProcessAlreadyCalled');
        $this->expectExceptionCode(404);
        $this->render(['id' => '9999999'], [], []);
    }

    public function testCalledProcessKeepsItsSlotMappings()
    {
        $this->setWorkstation(123, 'testuser', 167)
            ->getUseraccount()
            ->setPermissions('appointment');
        $slotQuery = new \BO\Zmsbackend\Slot\Service\Slot();
        $slotMappingsBefore = (int) $slotQuery->fetchValue(
            'SELECT COUNT(*) FROM slot_process WHERE processID = :processId',
            ['processId' => 10029]
        );
        $this->assertGreaterThan(0, $slotMappingsBefore);

        (new \BO\Zmsbackend\Process\Service\Process())->perform(
            'UPDATE buerger
                SET status = :status, aufrufzeit = :callTime, NutzerID = :userId, AbholortID = 0
                WHERE BuergerID = :processId',
            ['status' => 'called', 'callTime' => '10:00:00', 'userId' => 123, 'processId' => 10029]
        );

        try {
            $this->render(['id' => 10029], [], []);
            $this->fail('Expected a called process to be rejected.');
        } catch (\BO\Zmsbackend\Process\Exception\ProcessAlreadyCalled) {
            // A process called before the delete request must retain its capacity.
        }

        $slotMappingsAfter = (int) $slotQuery->fetchValue(
            'SELECT COUNT(*) FROM slot_process WHERE processID = :processId',
            ['processId' => 10029]
        );
        $this->assertSame($slotMappingsBefore, $slotMappingsAfter);
    }

    public function testRenderingWithInitiator()
    {
        $this->setWorkstation(123, 'testuser', 451)
            ->getUseraccount()
            ->setPermissions('appointment');
        $response = $this->render(['id' => 27147], ['initiator' => 1], []);
        $this->assertStringContainsString('blocked', (string)$response->getBody());
        $this->assertTrue(200 == $response->getStatusCode());
    }

    public function testAuthFailed()
    {
        $this->setWorkstation()
            ->getUseraccount()
            ->setPermissions('appointment');
        $this->expectException('BO\Zmsbackend\Process\Exception\ProcessNoAccess');
        $this->expectExceptionCode(403);
        $this->render(['id' => '10030'], [], []);
    }

    public function testFailedDelete()
    {
        $this->setWorkstation()
            ->getUseraccount()
            ->setPermissions('appointment');
        $this->expectException('BO\Zmsbackend\Process\Exception\ProcessNotFound');
        $this->expectExceptionCode(404);
        $this->render(['id' => 0 ], [], []);
    }
}
