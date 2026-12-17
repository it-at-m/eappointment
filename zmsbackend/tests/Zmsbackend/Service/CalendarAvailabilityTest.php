<?php

namespace BO\Zmsbackend\Tests\Service;

use BO\Zmsbackend\Calendar\Service\CalendarAvailability as Query;

class CalendarAvailabilityTest extends Base
{
    public function testReadAvailability()
    {
        $start = \App::$now;
        $end = (clone $start)->modify('+1 month');
        $result = (new Query())->readFromQuery(
            \App::$now,
            'public',
            0,
            $start->format('Y-m-d'),
            $end->format('Y-m-t'),
            '122217',
            '120703',
            '1',
            'dldb',
            'dldb'
        );

        $this->assertArrayHasKey('days', $result);
        $this->assertArrayHasKey('startDate', $result);
        $this->assertArrayHasKey('endDate', $result);
        $this->assertArrayHasKey('slotsStartDate', $result);
        $this->assertArrayHasKey('slotsEndDate', $result);
        $this->assertArrayHasKey('prevBookableDate', $result);
        $this->assertArrayHasKey('nextBookableDate', $result);
        if (count($result['days']) > 0) {
            // Multi-day slots windows are narrowed to the first bookable day.
            $this->assertSame($result['slotsStartDate'], $result['slotsEndDate']);
            $this->assertGreaterThanOrEqual($start->format('Y-m-d'), $result['slotsStartDate']);
            $this->assertLessThanOrEqual($end->format('Y-m-t'), $result['slotsStartDate']);
        }
    }

    public function testCalendarReturnsGeneratedSlotsOnDay365(): void
    {
        $now = static::$now;
        $lastBookableDay = $now->modify('+365 days');
        $date = $lastBookableDay->format('Y-m-d');
        $availability = (new \BO\Zmsbackend\Availability\Service\Availability())->writeEntity(
            new \BO\Zmsentities\Availability([
                'scope' => ['id' => 141],
                'description' => 'Day 365',
                'bookingHorizonDays' => 365,
                'startDate' => $lastBookableDay->getTimestamp(),
                'endDate' => $lastBookableDay->getTimestamp(),
                'startTime' => '08:00:00',
                'endTime' => '09:00:00',
                'weekday' => [strtolower($lastBookableDay->format('l')) => 1],
                'bookable' => ['startInDays' => 0, 'endInDays' => 365],
                'workstationCount' => ['intern' => 1, 'public' => 1],
                'slotTimeInMinutes' => 15,
            ]),
            2
        );
        $written = (new \BO\Zmsbackend\Slot\Service\Slot())->writeByAvailability($availability, $now);
        $this->assertTrue($written, implode('; ', $availability['processingNote'] ?? []));

        $result = (new Query())->readFromQuery(
            $now,
            'public',
            1,
            $date,
            $date,
            '122217',
            '120703',
            '1',
            'dldb',
            'dldb'
        );
        $this->assertSame($date, $result['days'][0]['date'] ?? null);
        $this->assertContains($lastBookableDay->setTime(8, 0)->getTimestamp(), $result['days'][0]['appointments']['122217']);
    }

    public function testSlotsWindowOutsideHorizonDoesNotThrow()
    {
        $start = \App::$now;
        $end = (clone $start)->modify('+1 month');
        $yesterday = (clone $start)->modify('-1 day')->format('Y-m-d');
        $result = (new Query())->readFromQuery(
            \App::$now,
            'public',
            0,
            $start->format('Y-m-d'),
            $end->format('Y-m-t'),
            '122217',
            '120703',
            '1',
            'dldb',
            'dldb',
            $yesterday,
            $yesterday
        );

        $this->assertGreaterThanOrEqual($start->format('Y-m-d'), $result['slotsStartDate']);
        $this->assertLessThanOrEqual($end->format('Y-m-t'), $result['slotsEndDate']);
        $this->assertSame($result['slotsStartDate'], $result['slotsEndDate']);
    }

    public function testServiceCountExceedsMaximum()
    {
        $this->expectException(\BO\Zmsbackend\Slot\Exception\Calendar\InvalidAvailabilityInput::class);
        $this->expectExceptionMessage('serviceCount exceeds maximum of 96');

        $start = \App::$now;
        $end = (clone $start)->modify('+1 month');
        (new Query())->readFromQuery(
            \App::$now,
            'public',
            0,
            $start->format('Y-m-d'),
            $end->format('Y-m-t'),
            '122217',
            '120703',
            '97',
            'dldb',
            'dldb'
        );
    }
}
