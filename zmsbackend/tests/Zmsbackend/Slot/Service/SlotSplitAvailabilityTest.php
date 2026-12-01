<?php

namespace BO\Zmsbackend\Tests\Slot\Service;

use BO\Zmsbackend\Availability\Service\Availability;
use BO\Zmsbackend\Helper\CalculateSlots;
use BO\Zmsbackend\Process\Exception\ProcessReserveFailed;
use BO\Zmsbackend\Process\Service\Process;
use BO\Zmsbackend\Process\Service\ProcessStatusFree;
use BO\Zmsbackend\Slot\Service\Slot;
use BO\Zmsentities\Availability as AvailabilityEntity;
use BO\Zmsentities\Process as ProcessEntity;
use PHPUnit\Framework\Attributes\DataProvider;

class SlotSplitAvailabilityTest extends \BO\Zmsbackend\Tests\Service\Base
{
    private const int SCOPE_ID = 141;

    private const int AVAILABILITY_ID = 94666;

    public static function bookedDurations(): array
    {
        return ['30 minutes' => [6], '120 minutes' => [24]];
    }

    #[DataProvider('bookedDurations')]
    public function testSplittingAnOpeningKeepsTheWholeVisitOccupied(int $slotCount): void
    {
        [$process, $first, $second] = $this->splitOpeningAroundBooking($slotCount);
        $mappings = $this->readMappings($process);

        $this->assertCount($slotCount, $mappings);
        $this->assertSame(
            [(int) $first->id => 3, (int) $second->id => $slotCount - 3],
            array_count_values(array_column($mappings, 'availabilityID'))
        );
        $this->assertSame((int) $first->id, (new Slot())->readMappedAvailabilityId($process->id));
        $resolved = (new Process())->readEntity($process->id, new \BO\Zmsbackend\Helper\NoAuth(), 1);
        $this->assertSame((int) $first->id, (int) $resolved->getFirstAppointment()->getAvailability()->id);

        // The end is exclusive: a visit starting when the original visit ends must still fit.
        $end = (new \DateTimeImmutable('2016-05-30 03:45'))->modify('+' . ($slotCount * 5) . ' minutes');
        $this->assertNotNull($this->reserveAt($end->format('H:i')));

        $this->expectException(ProcessReserveFailed::class);
        $this->reserveAt('04:00');
    }

    public function testRepairKeepsSplitMappingsAndDoesNotCountOverlapsTwice(): void
    {
        [$process, $first, $second] = $this->splitOpeningAroundBooking();
        $availabilityService = new Availability();
        $overlap = clone $second;
        $overlap->id = null;
        $overlap->endTime = '04:10:00';
        $overlap = $availabilityService->writeEntity($overlap, 2);
        (new Slot())->writeByAvailability($overlap, static::$now);

        // A complete rebuild must use one resource at each time, even with overlapping sections.
        $slotService = new Slot();
        $slotService->deleteSlotProcessMappingFor($process->id);
        $slotService->updateSlotProcessMapping(self::SCOPE_ID);
        $mappings = $this->readMappings($process);
        $this->assertCount(6, $mappings);
        $this->assertCount(6, array_unique(array_column($mappings, 'time')));
        $this->assertSame((int) $first->id, (int) $mappings[0]['availabilityID']);

        $slotService->updateSlotProcessMapping(self::SCOPE_ID);
        $this->assertSame($mappings, $this->readMappings($process));
    }

    public function testDeletingAnAdditionalBookingDoesNotFreeTheOriginalVisit(): void
    {
        [$process] = $this->splitOpeningAroundBooking();
        // Simulate an overbooking left behind by the previous, incomplete mapping implementation.
        (new Slot())->deleteSlotProcessMappingFor($process->id);
        $additional = $this->reserveAt('04:00');
        (new Process())->writeDeletedEntity($additional->id);
        (new Slot())->updateSlotProcessMapping(self::SCOPE_ID);

        $this->assertCount(6, $this->readMappings($process));
        $this->expectException(ProcessReserveFailed::class);
        $this->reserveAt('04:00');
    }

    public function testRepairCountsTheVisitEvenWhenTheContinuationIsAlreadyFull(): void
    {
        [$process] = $this->splitOpeningAroundBooking();
        $slotService = new Slot();
        $slotService->deleteSlotProcessMappingFor($process->id);
        $this->reserveAt('04:00');
        $slotService->updateSlotProcessMapping(self::SCOPE_ID);

        $this->assertCount(6, $this->readMappings($process));
        $row = $slotService->fetchRow('
            SELECT COUNT(*) AS occupied FROM slot_process sp INNER JOIN slot s ON s.slotID = sp.slotID
            WHERE s.scopeID = :scopeId AND s.year = 2016 AND s.month = 5 AND s.day = 30
                AND s.time = "04:00:00" AND s.status IN ("free", "full")
        ', ['scopeId' => self::SCOPE_ID]);
        $this->assertSame(2, (int) $row['occupied']);
        $this->expectException(ProcessReserveFailed::class);
        $this->reserveAt('04:00');
    }

    public function testCitizenAvailabilityDoesNotOfferTheOccupiedContinuation(): void
    {
        [$process] = $this->splitOpeningAroundBooking();
        $calendar = (new \BO\Zmsbackend\Calendar\Service\Calendar())
            ->readResolvedEntity($process->toCalendar(), static::$now, true);
        $dayService = new \BO\Zmsbackend\Day\Service\Day();
        $dayService->writeTemporaryScopeList($calendar, 6);
        $free = (new ProcessStatusFree())->readMinimalFreeProcessesFromCalendar($calendar, 'public', 6);
        $times = array_map(static fn (array $item) => (int) $item['appointments'][0]['date'], $free);

        $this->assertNotContains(strtotime('2016-05-30 04:00'), $times);
        $this->assertContains(strtotime('2016-05-30 04:15'), $times);
        unset($dayService);

        $this->expectException(ProcessReserveFailed::class);
        $this->reserveAt('04:00', 6, 'public');
    }

    public function testClerkCanBookRemainingCapacityAcrossAdjacentOpenings(): void
    {
        $first = $this->updateOpening('03:00:00', '04:00:00');
        $second = $this->addOpening($first, '04:00:00', '06:00:00');
        $overlap = $this->addOpening($first, '03:45:00', '04:15:00');
        (new CalculateSlots())->writePostProcessingByScope($first->scope, static::$now);

        $existing = $this->reserveAt('03:45');
        $this->assertSame(
            [(int) $overlap->id => 6],
            array_count_values(array_column($this->readMappings($existing), 'availabilityID'))
        );

        $service = new ProcessStatusFree();
        $calendar = $existing->toCalendar();
        $appointment = $existing->getFirstAppointment();
        $offered = $service->readFreeProcesses($calendar, static::$now, 'intern', 6)->getAppointmentList();
        $this->assertTrue($offered->hasAppointment($appointment));
        $offeredPublic = $service->readFreeProcesses($calendar, static::$now, 'public', 6)->getAppointmentList();
        $this->assertFalse($offeredPublic->hasAppointment($appointment));

        $secondBooking = $this->reserveAt('03:45');
        $this->assertSame(6, (int) $secondBooking->getFirstAppointment()->getSlotCount());
        $this->assertSame(
            [(int) $first->id => 3, (int) $second->id => 3],
            array_count_values(array_column($this->readMappings($secondBooking), 'availabilityID'))
        );
        $offered = $service->readFreeProcesses($calendar, static::$now, 'intern', 6)->getAppointmentList();
        $this->assertFalse($offered->hasAppointment($appointment));

        $this->expectException(ProcessReserveFailed::class);
        $this->reserveAt('03:45');
    }

    public function testRepairDoesNotTreatMappingsAtAnotherScopeAsOccupied(): void
    {
        [$process, $first] = $this->splitOpeningAroundBooking();
        $target = clone $first;
        $target->id = null;
        $target->scope = (new \BO\Zmsbackend\Scope\Service\Scope())->readEntity(142);
        $target->startTime = '03:45:00';
        $target->endTime = '07:00:00';
        $target = (new Availability())->writeEntity($target, 2);
        $slotService = new Slot();
        $slotService->writeByAvailability($target, static::$now);
        // A moved process can still have stale mappings at its former scope at the same clock times.
        $slotService->perform('UPDATE buerger SET StandortID = 142 WHERE BuergerID = :processId', [
            'processId' => $process->id,
        ]);
        $slotService->updateSlotProcessMapping(142);

        $this->assertCount(6, $this->readMappings($process));
        $this->assertSame(
            [(int) $target->id => 6],
            array_count_values(array_column($this->readMappings($process), 'availabilityID'))
        );
    }

    private function splitOpeningAroundBooking(int $slotCount = 6): array
    {
        $availabilityService = new Availability();
        $first = $this->updateOpening('00:05:00', '07:00:00');
        $process = $this->reserveAt('03:45', $slotCount);
        $this->assertCount($slotCount, $this->readMappings($process));

        $first->endTime = '04:00:00';
        $first->version++;
        $first = $availabilityService->updateEntity($first->id, $first, 2);
        (new Slot())->writeByAvailability($first, static::$now);
        $second = $this->addOpening($first, '04:00:00', '07:00:00');
        (new CalculateSlots())->writePostProcessingByScope($first->scope, static::$now);

        return [$process, $first, $second];
    }

    private function updateOpening(string $start, string $end): AvailabilityEntity
    {
        $service = new Availability();
        $opening = $service->readEntity(self::AVAILABILITY_ID, 2);
        $opening->startDate = strtotime('2016-05-30');
        $opening->endDate = strtotime('2016-05-30');
        $opening->startTime = $start;
        $opening->endTime = $end;
        $opening->slotTimeInMinutes = 5;
        $opening->multipleSlotsAllowed = true;
        $opening->bookable['startInDays'] = 0;
        $opening->bookable['endInDays'] = 60;
        $opening->workstationCount['intern'] = 1;
        $opening->workstationCount['public'] = 1;
        $opening->version++;
        $opening = $service->updateEntity($opening->id, $opening, 2);
        (new Slot())->writeByAvailability($opening, static::$now);
        return $opening;
    }

    private function addOpening(AvailabilityEntity $template, string $start, string $end): AvailabilityEntity
    {
        $opening = clone $template;
        $opening->id = null;
        $opening->startTime = $start;
        $opening->endTime = $end;
        $opening->version = 1;
        $opening = (new Availability())->writeEntity($opening, 2);
        (new Slot())->writeByAvailability($opening, static::$now);
        return $opening;
    }

    private function reserveAt(string $time, int $slotCount = 6, string $slotType = 'intern'): ProcessEntity
    {
        $input = \BO\Zmsbackend\Tests\Process\Service\ProcessTest::getTestProcessEntity();
        $scope = (new \BO\Zmsbackend\Scope\Service\Scope())->readEntity(self::SCOPE_ID);
        $process = new ProcessEntity([
            'appointments' => [[
                'date' => strtotime('2016-05-30 ' . $time),
                'scope' => ['id' => self::SCOPE_ID],
                'slotCount' => $slotCount,
            ]],
            'scope' => $scope,
            'clients' => $input['clients'],
            'requests' => $input['requests'],
            'status' => 'free',
        ]);
        return (new ProcessStatusFree())->writeEntityReserved($process, static::$now, $slotType, $slotCount);
    }

    private function readMappings(ProcessEntity $process): array
    {
        return (new Slot())->fetchAll('
            SELECT s.time, s.availabilityID
            FROM slot_process sp INNER JOIN slot s ON s.slotID = sp.slotID
            WHERE sp.processID = :processId
            ORDER BY s.year, s.month, s.day, s.time, s.availabilityID
        ', ['processId' => $process->id]);
    }
}
