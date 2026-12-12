<?php

namespace BO\Zmsstatistic\Tests;

use BO\Zmsstatistic\Helper\ReportHelper;

class ReportHelperWeightedAverageTest extends \PHPUnit\Framework\TestCase
{
    private function createEntity(): \stdClass
    {
        $entity = new \stdClass();
        $entity->data = [
            '2026-01-05' => [
                // busy hour: 90 customers, 10 min
                '08' => ['waitingtime' => 10, 'waitingcount' => 90, 'waytime' => 2],
                // quiet hour: 10 customers, 60 min
                '09' => ['waitingtime' => 60, 'waitingcount' => 10, 'waytime' => 4],
            ],
            '2026-01-06' => [
                '08' => ['waitingtime' => 20, 'waitingcount' => 100, 'waytime' => 0],
            ],
            // per-hour maxima row must not influence the averages
            'max' => [
                '08' => ['waitingtime' => 999, 'waitingcount' => 1],
            ],
        ];
        return $entity;
    }

    public function testDailyAverageIsWeightedByCustomerCount(): void
    {
        $entity = ReportHelper::withMaxAndAverage($this->createEntity(), 'waitingtime');

        // (10*90 + 60*10) / 100 = 15, unweighted would be 35
        $this->assertEqualsWithDelta(15.0, $entity->data['2026-01-05']['average_waitingtime'], 0.0001);
        $this->assertEquals(60, $entity->data['2026-01-05']['max_waitingtime']);
        $this->assertArrayNotHasKey('average_waitingtime', $entity->data['max']);
    }

    public function testGlobalAverageIsWeightedByCustomerCount(): void
    {
        $entity = ReportHelper::withGlobalMaxAndAverage($this->createEntity(), 'waitingtime');

        // (10*90 + 60*10 + 20*100) / 200 = 17.5
        $this->assertEqualsWithDelta(17.5, $entity->data['max']['average_waitingtime'], 0.0001);
        $this->assertEquals(60, $entity->data['max']['max_waitingtime']);
    }

    public function testWayTimeCountsZeroValuesWithCustomers(): void
    {
        $entity = ReportHelper::withGlobalMaxAndAverage($this->createEntity(), 'waytime');

        // (2*90 + 4*10 + 0*100) / 200 = 1.1; waytime 0 with 100 customers is a real value
        $this->assertEqualsWithDelta(1.1, $entity->data['max']['average_waytime'], 0.0001);
    }

    public function testZeroTimeWithCustomersCountsTowardsAverage(): void
    {
        $entity = new \stdClass();
        $entity->data = [
            '2026-01-05' => [
                // early calls: 90 appointment customers with way time 0
                '08' => ['waytime_termin' => 0, 'waycount_termin' => 90],
                '09' => ['waytime_termin' => 10, 'waycount_termin' => 10],
                // no customers: must not count
                '10' => ['waytime_termin' => 0, 'waycount_termin' => 0],
            ],
        ];
        $entity = ReportHelper::withMaxAndAverage($entity, 'waytime_termin');
        $entity = ReportHelper::withGlobalMaxAndAverage($entity, 'waytime_termin');

        // (0*90 + 10*10) / 100 = 1
        $this->assertEqualsWithDelta(1.0, $entity->data['2026-01-05']['average_waytime_termin'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $entity->data['max']['average_waytime_termin'], 0.0001);
        $this->assertEquals(10, $entity->data['max']['max_waytime_termin']);
    }

    public function testTotalsAreWeightedAcrossCustomerTypes(): void
    {
        $entity = new \stdClass();
        $entity->data = [
            '2026-01-05' => [
                '08' => [
                    'waitingtime' => 10, 'waitingcount' => 30,
                    'waitingtime_termin' => 2, 'waitingcount_termin' => 10,
                    'waytime' => 4, 'waytime_termin' => 1, 'waycount_termin' => 10,
                ],
                '09' => [
                    'waitingtime' => 40, 'waitingcount' => 10,
                    'waitingtime_termin' => 0, 'waitingcount_termin' => 0,
                    'waytime' => 0, 'waytime_termin' => 0, 'waycount_termin' => 0,
                ],
            ],
        ];
        $entity = ReportHelper::withTotalCustomers($entity);
        $entity = ReportHelper::withGlobalMaxAndAverage($entity, 'waitingtime_total');

        // hour 08: (10*30 + 2*10) / 40 = 8 with weight 40; hour 09: 40 with weight 10
        // (8*40 + 40*10) / 50 = 14.4
        $this->assertEqualsWithDelta(14.4, $entity->data['max']['average_waitingtime_total'], 0.0001);
        $this->assertSame(40, $entity->data['2026-01-05']['08']['waycount_total']);
    }
}
