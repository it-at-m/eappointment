<?php

namespace BO\Zmsentities\Tests;

use \BO\Zmsentities\Availability;
use \BO\Zmsentities\Collection\AvailabilityList;

/**
 * @SuppressWarnings(PublicMethod)
 *
 */
class AvailabilityTest extends EntityCommonTests
{
    const string DEFAULT_TIME = '2016-01-01 12:50:00'; //friday

    public $entityclass = '\BO\Zmsentities\Availability';

    public $collectionclass = '\BO\Zmsentities\Collection\AvailabilityList';

    protected static $weekdayNameList = [
        'sunday',
        'monday',
        'tuesday',
        'wednesday',
        'thursday',
        'friday',
        'saturday'
    ];

    public function testDefaultSlotTimeInMinutesIsFive(): void
    {
        $this->assertSame(5, (new Availability())->slotTimeInMinutes);
    }

    public function testHasDay()
    {
        $entity = new $this->entityclass();
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $now = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity['startDate'] = $time->getTimestamp();
        $entity['startTime'] = $time->format('H:i');
        $entity['endDate'] = $time->modify("+2month")
            ->getTimestamp();
        $entity['endTime'] = $time->modify("+2month 17:10:00")
            ->format('H:i');
        $entity['weekday']['friday'] = 1;
        $entity['repeat']['afterWeeks'] = 2;
        $entity['scope'] = new \BO\Zmsentities\Scope([
            'dayoff' => new \BO\Zmsentities\Collection\DayoffList(),
        ]);

        $this->assertTrue($entity->getDuration() == 60, "Availability duration does not match");
        $this->assertFalse(
            $entity->hasDate($time, $now),
            'Availability should not be valid on startDate, case bookable on 1 day in the future'
        );
        $this->assertTrue(
            $entity->hasDate($time->modify('+2week'), $now),
            'Availability should be valid in the second week afterwards'
        );
        $this->assertFalse(
            $entity->hasDate($time->modify('+3days'), $now),
            'Availability should not be valid on a monday if only friday is given'
        );
        $entity['weekday']['monday'] = 1;
        $this->assertTrue(
            $entity->hasDate($time->modify('+10days'), $now),
            'Availability should be valid on a monday if friday and monday is given'
        );
        $this->assertFalse(
            $entity->hasDate($time->modify('+1week'), $now),
            'Availability should not be valid in the first week afterwards if repeating is set to every 2 weeks'
        );
        $entity['repeat']['weekOfMonth'] = 2;
        $this->assertEquals(
            $entity['repeat']['weekOfMonth'],
            \BO\Zmsentities\Helper\DateTime::create($time->modify('+1week'))->getWeekOfMonth()
        );

        $this->assertTrue(
            $entity->hasDate($time->modify('+1week'), $now),
            'Availability should be valid in the second week of the month'
        );


        $this->assertFalse(
            $entity->hasDate($time->modify('+3week'), $now),
            'Availability should be not valid in the fourth week of the month'
        );

        $entity['startDate'] = $time->modify('+1day')
            ->getTimestamp();
        $entity['repeat']['afterWeeks'] = 2;
        $entity['repeat']['weekOfMonth'] = 0;
        $this->assertTrue(
            $entity->hasDate($time->modify('+2week'), $now),
            'Availability on afterWeeks=2 should be valid in the third week after startDate +1 day'
        );
        $entity['endDate'] = $time->modify("-1day")
            ->getTimestamp();
        $this->assertFalse($entity->hasDate($time->modify('+1week'), $now), 'EndDate is smaller than startDate');
    }

    public function testWeekOnDifferentBeginnings()
    {
        $entity = new $this->entityclass();
        // A friday
        $time = new \DateTimeImmutable('2016-04-01 11:55:00');
        $now = new \DateTimeImmutable('2016-04-01 11:55:00');
        $entity['startDate'] = $time->getTimestamp();
        $entity['startTime'] = $time->format('H:i');
        $entity['endDate'] = $time->modify("+2month")
            ->getTimestamp();
        $entity['endTime'] = $time->modify("+2month 17:10:00")
            ->format('H:i');
        $entity['weekday']['friday'] = 1;
        $entity['repeat']['afterWeeks'] = 2;
        $entity['scope'] = new \BO\Zmsentities\Scope([
            'dayoff' => new \BO\Zmsentities\Collection\DayoffList(),
        ]);

        // start = friday
        $this->assertTrue(
            $entity->hasDate($time->modify('+2week'), $now),
            'Availability should be valid in the second week afterwards, if beginning is in the same week'
        );
        // start = saturday
        $entity['startDate'] = $time->modify('+1day')->getTimestamp();
        $this->assertTrue(
            $entity->hasDate($time->modify('+2week'), $now),
            'Availability should be valid in the second week afterwards, if beginning is in the same week'
        );
        // start = sunday
        $entity['startDate'] = $time->modify('+2day')->getTimestamp();
        $this->assertTrue(
            $entity->hasDate($time->modify('+2week'), $now),
            'Availability should be valid in the second week afterwards, if beginning is in the same week'
        );
        // start = monday
        $entity['startDate'] = $time->modify('+3day')->getTimestamp();
        $this->assertFalse(
            $entity->hasDate($time->modify('+2week'), $now),
            'Availability should not be valid in the second week afterwards, if beginning is in the next week'
        );
    }

    public function testWeekCase35851()
    {
        $entity = new $this->entityclass();
        // A friday
        $time = new \DateTimeImmutable('2019-01-02 11:55:00');
        $now = new \DateTimeImmutable('2019-02-28 11:55:00');
        $entity['startDate'] = $time->getTimestamp();
        $entity['startTime'] = $time->format('H:i');
        $entity['endDate'] = $time->modify("+12month")
            ->getTimestamp();
        $entity['endTime'] = $time->modify("+12month 17:10:00")
            ->format('H:i');
        $entity['weekday']['wednesday'] = 1;
        $entity['repeat']['afterWeeks'] = 2;
        $entity['scope'] = new \BO\Zmsentities\Scope([
            'dayoff' => new \BO\Zmsentities\Collection\DayoffList(),
        ]);

        $this->assertTrue(
            $entity->hasDate(new \DateTimeImmutable('2019-03-13 00:00:00'), $now),
            'This week 13.3. should be valid'
        );
        $this->assertFalse(
            $entity->hasDate(new \DateTimeImmutable('2019-03-20 00:00:00'), $now),
            'This week 20.3. should not be valid'
        );
        $this->assertTrue(
            $entity->hasDate(new \DateTimeImmutable('2019-03-27 00:00:00'), $now),
            'This week 27.3. should be valid'
        );
        $this->assertFalse(
            $entity->hasDate(new \DateTimeImmutable('2019-04-03 00:00:00'), $now),
            'This week 3.4. should not be valid'
        );
    }

    public function testGetAvailableSecondsPerDay()
    {
        $entity = (new $this->entityclass())->getExample();
        $withCalculatedSlots = $entity->withCalculatedSlots();
        $this->assertEquals(5346000, $withCalculatedSlots->getAvailableSecondsPerDay());
    }

    public function testGetAvailableSecondsOnDateTime()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = (new $this->entityclass())->getExample();
        $entity['startDate'] = $time->getTimestamp();
        $entity['endDate'] = $time->modify("+2month")->getTimestamp();
        $entity['weekday']['friday'] = 1;
        $entity['repeat']['afterWeeks'] = 2;
        $entity['scope'] = new \BO\Zmsentities\Scope([
            'dayoff' => new \BO\Zmsentities\Collection\DayoffList(),
        ]);
        $collection = new $this->collectionclass();
        $collection->addEntity($entity);
        $collection = $collection->withCalculatedSlots();
        $this->assertEquals(5346000, $collection->getAvailableSecondsOnDateTime($time));
    }

    public function testDayOff()
    {
        $dayOffTime = new \DateTimeImmutable(self::DEFAULT_TIME);
        $time = new \DateTimeImmutable('2015-11-26 12:30:00');
        $now = new \DateTimeImmutable('2015-11-26 12:30:00');
        $entity = new $this->entityclass();
        $entity['startDate'] = $time->getTimestamp();
        $entity['endDate'] = $time->modify("+2month")->getTimestamp();
        $dayOff[] = new \BO\Zmsentities\Dayoff(array(
            'date' => 1451649000,
            'name' => 'Neujahr'
        ));
        $entity['scope'] = (new \BO\Zmsentities\Scope(
            array('dayoff' => $dayOff)
        ));
        $this->assertTrue(
            $entity->hasDayOff($dayOffTime),
            'Time ' . $time->format('Y-m-d') . ' must be dayoff time'
        );
        $this->assertFalse(
            $entity->hasDayOff($time),
            'Time ' . $time->format('Y-m-d') . ' is not a dayoff time'
        );

        $weekDayName = self::$weekdayNameList[$dayOffTime->format('w')];
        $entity['weekday'][$weekDayName] = 1;
        $this->assertFalse(
            $entity->hasDate($dayOffTime, $now),
            'Time ' . $dayOffTime->format('Y-m-d') . ' is a dayoff time'
        );
    }

    public function testDayOffFailed()
    {
        $this->expectException('\BO\Zmsentities\Exception\DayoffMissing');
        $dayOffTime = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = (new $this->entityclass())->hasDayOff($dayOffTime);
    }

    public function testOverridesDayOffRespectsWeekdayConfiguration()
    {
        $entity = new $this->entityclass();
        $date = new \DateTimeImmutable(self::DEFAULT_TIME); // friday

        $entity['startDate'] = $date->getTimestamp();
        $entity['endDate'] = $date->getTimestamp();
        $entity['startTime'] = '08:00:00';
        $entity['endTime'] = '12:00:00';

        $entity['weekday'] = [
            'sunday' => 0,
            'monday' => 0,
            'tuesday' => 0,
            'wednesday' => 0,
            'thursday' => 0,
            'friday' => 1,
            'saturday' => 0,
        ];

        $entity['scope'] = [
            'dayoff' => [
                [
                    'date' => $date->getTimestamp(),
                    'lastChange' => $date->getTimestamp(),
                    'name' => 'Feiertag',
                ],
            ],
        ];

        $this->assertTrue(
            $entity->overridesDayOff(),
            'Availability should override a day off on an active weekday'
        );

        $entity['weekday']['friday'] = 0;

        $this->assertFalse(
            $entity->overridesDayOff(),
            'Availability should not override a day off on an inactive weekday'
        );
    }

    public function testOverridesDayOffWithoutDayoffData()
    {
        $entity = new $this->entityclass();
        $date = new \DateTimeImmutable(self::DEFAULT_TIME); // friday

        $entity['startDate'] = $date->getTimestamp();
        $entity['endDate'] = $date->getTimestamp();
        $entity['startTime'] = '08:00:00';
        $entity['endTime'] = '12:00:00';
        $entity['weekday']['friday'] = 1;

        $entity['scope'] = [];

        $this->assertFalse(
            $entity->overridesDayOff(),
            'OverridesDayOff should return false when scope has no dayoff data'
        );
    }

    public function testIsNewerThan()
    {
        $dateTime = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new $this->entityclass();
        $this->assertFalse($entity->isNewerThan($dateTime));
        $entity->lastChange = $dateTime->modify('+1 day')->getTimestamp();
        $this->assertTrue($entity->isNewerThan($dateTime));
    }

    public function testIsBookable()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new $this->entityclass();
        $entity['startDate'] = $time->getTimestamp();
        $entity['endDate'] = $time->modify("+2month")->getTimestamp();
        $endInDays = $entity->bookable['endInDays'];

        $this->assertFalse(
            $entity->isBookable($time, $time),
            'Availability default should be, that you cannot reserve an appointment for today'
        );
        $this->assertTrue(
            $entity->isBookable($time->modify('+1day'), $time),
            'Availability default should be, that you cannot reserve an appointment for the next day'
        );

        try {
            $entity->bookable['endInDays'] = null;
            $entity->isBookable($time->modify('+7 days'), $time);
            $this->fail("Expected exception ProcessBookableFailed not thrown");
        } catch (\BO\Zmsentities\Exception\ProcessBookableFailed $exception) {
            $this->assertEquals(
                'Undefined end time for booking, try to set the scope properly',
                $exception->getMessage()
            );
        }
        $entity->bookable['endInDays'] = $endInDays;
        try {
            $entity->bookable['startInDays'] = null;
            $entity->isBookable($time->modify('+7 days'), $time);
            $this->fail("Expected exception ProcessBookableFailed not thrown");
        } catch (\BO\Zmsentities\Exception\ProcessBookableFailed $exception) {
            $this->assertEquals(
                'Undefined start time for booking, try to set the scope properly',
                $exception->getMessage()
            );
        }
        $entity->bookable['endInDays'] = null;

        $entity['scope'] = (new \BO\Zmsentities\Scope())->getExample();
        $this->assertFalse(
            $entity->isBookable($time, $time),
            'Availability default should be, that you cannot reserve an appointment for today'
        );

        $entity->bookable['startInDays'] = 2;
        $entity->bookable['endInDays'] = 1;
        $this->assertFalse(
            $entity->isBookable($time->modify("+1month"), $time),
            'Availability endInDays is before startInDays'
        );

        $entity['endDate'] = $time->modify("+90 day")->getTimestamp();
        $entity->bookable['endInDays'] = 60;
        $entity['workstationCount']['intern'] = 3;
        $entity['weekday']['friday'] = 1;
        $entity['scope'] = new \BO\Zmsentities\Scope([
            'dayoff' => new \BO\Zmsentities\Collection\DayoffList(),
        ]);
        $this->assertTrue($entity->hasBookableDates($time), 'Availability shoud have bookable dates');
        $entity['workstationCount']['intern'] = 0;
        $this->assertFalse(
            $entity->hasBookableDates($time),
            'Availability should not be bookable on missing workstation'
        );
        $entity['workstationCount']['intern'] = 1;
        $entity['weekday']['friday'] = 0;
        $this->assertFalse(
            $entity->hasBookableDates($time),
            'Availability should not be bookable on missing weekday'
        );
        $entity['weekday']['friday'] = 1;
        $entity['startDate'] = $time->modify("+61 day")->getTimestamp();
        $this->assertFalse(
            $entity->hasBookableDates($time),
            'Availability should not be bookable if not started'
        );
        $entity['startDate'] = $time->modify("-60 day")->getTimestamp();
        $entity['endDate'] = $time->modify("-2 day")->getTimestamp();
        $this->assertFalse(
            $entity->hasBookableDates($time),
            'Availability should not be bookable if in the past'
        );
        $entity['endDate'] = $time->modify("+20 day")->getTimestamp();
        $this->assertFalse(
            $entity->hasDateBetween($time->modify("-2 day"), $time->modify("-1 day"), $time),
            'Availability should not have dates in the past'
        );
    }

    public function testIsBookableByScopeEnd()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new $this->entityclass();
        $entity->bookable['startInDays'] = null;
        $entity->bookable['endInDays'] = null;
        $entity['startDate'] = $time->modify("-60 day")->getTimestamp();
        $entity['endDate'] = $time->modify("+200 day")->getTimestamp();
        $entity['scope'] = (new \BO\Zmsentities\Scope())->getExample();
        $this->assertTrue(
            $entity->isBookable($time->modify("+1month"), $time),
            'Availability endInDays is before startInDays'
        );
    }

    public function testBookableEndUsesAvailabilityEndWithinScopeHorizon(): void
    {
        $now = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new Availability([
            'endDate' => $now->modify('+400 days')->getTimestamp(),
            'endTime' => '17:00:00',
            'bookable' => ['startInDays' => 0, 'endInDays' => 200],
            'scope' => [
                'preferences' => [
                    'appointment' => [
                        'endInDaysDefault' => 300,
                        'bookingHorizonDays' => 365,
                    ],
                ],
            ],
        ]);

        $this->assertSame(
            $now->modify('+200 days')->format('Y-m-d'),
            $entity->getBookableEnd($now)->format('Y-m-d')
        );
    }

    public function testBookableEndIsCappedByCurrentScopeHorizon(): void
    {
        $now = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new Availability([
            'endDate' => $now->modify('+400 days')->getTimestamp(),
            'endTime' => '17:00:00',
            'bookable' => ['startInDays' => 0, 'endInDays' => 200],
            'scope' => [
                'preferences' => [
                    'appointment' => [
                        'endInDaysDefault' => 300,
                        'bookingHorizonDays' => 180,
                    ],
                ],
            ],
        ]);

        $this->assertSame(
            $now->modify('+180 days')->format('Y-m-d'),
            $entity->getBookableEnd($now)->format('Y-m-d')
        );
    }

    public function testBookableEndSupportsFull365DayHorizon(): void
    {
        $now = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new Availability([
            'endDate' => $now->modify('+400 days')->getTimestamp(),
            'endTime' => '17:00:00',
            'bookable' => ['startInDays' => 0, 'endInDays' => 365],
            'scope' => [
                'preferences' => [
                    'appointment' => [
                        'endInDaysDefault' => 365,
                        'bookingHorizonDays' => 365,
                    ],
                ],
            ],
        ]);

        $this->assertSame(
            $now->modify('+365 days')->format('Y-m-d'),
            $entity->getBookableEnd($now)->format('Y-m-d')
        );
    }

    public function testBookableDayRangeIsValidatedWhenNoAvailabilitiesExist(): void
    {
        $startDateTime = new \DateTimeImmutable(self::DEFAULT_TIME);
        $errors = (new AvailabilityList())->validateTimeRangesAndRules(
            $startDateTime,
            $startDateTime->modify('+1 hour'),
            $startDateTime,
            'default',
            1,
            181,
            [],
            180
        );

        $this->assertSame('bookableDayRangeMax', $errors[0]['type']);
    }

    public function testExistingAvailabilityKeepsStoredHorizonAfterScopeUpdate(): void
    {
        $now = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new Availability([
            'endDate' => $now->modify('+400 days')->getTimestamp(),
            'endTime' => '17:00:00',
            'bookable' => ['startInDays' => 0, 'endInDays' => 365],
            'bookingHorizonDays' => 180,
            'scope' => [
                'preferences' => [
                    'appointment' => [
                        'bookingHorizonDays' => 180,
                        'endInDaysDefault' => 365,
                    ],
                ],
            ],
        ]);
        $beforeUpdate = $entity->getBookableEnd($now)->format('Y-m-d');

        $updatedScope = $entity['scope'];
        $updatedScope['preferences']['appointment']['bookingHorizonDays'] = 365;
        $entity['scope'] = $updatedScope;
        $afterUpdate = $entity->getBookableEnd($now)->format('Y-m-d');

        $this->assertSame(
            [$now->modify('+180 days')->format('Y-m-d'), $now->modify('+180 days')->format('Y-m-d')],
            [$beforeUpdate, $afterUpdate]
        );
    }

    public function testIsBookableMidnight()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity = new $this->entityclass();
        $entity->bookable['startInDays'] = 0;
        $entity['startDate'] = $time->getTimestamp();
        $entity['endDate'] = $time->modify("+2month")->getTimestamp();
        $entity['startTime'] = $time->modify('-1 hour')->format('H:i');
        $this->assertTrue(
            $entity->isBookable($time->modify("+2month"), $time),
            "Last Day should be bookable"
        );
        $entity['startTime'] = $time->modify('+1 hour')->format('H:i');
        $this->assertFalse(
            $entity->isBookable($time->modify("+2month"), $time),
            "Last Day opening hour did not started yet"
        );
        $entity['endDate'] = $entity['startDate'];
        $entity->bookable['endInDays'] = 0;
        $this->assertTrue(
            $entity->isBookable($time, $time),
            "Current Day should be bookable independent of current time"
        );
    }

    public function testIsBookableOnEndDate()
    {
        $time = new \DateTimeImmutable('2016-02-01 11:00');
        $entityOH = $this->getExampleWithTypeOpeningHours($time);
        $entityOH->bookable['startInDays'] = 0;
        $entityOH->bookable['endInDays'] = 29;
        $this->assertFalse(
            $entityOH->isBookable($time->modify("+1month"), $time),
            'Availability endInDays is before startInDays'
        );
    }

    public function testSlotList()
    {
        $slotListResult = new \BO\Zmsentities\Collection\SlotList(
            array(
                new \BO\Zmsentities\Slot(
                    array(
                        'time' => '12:00',
                        'public' => 0,
                        'intern' => 3
                    )
                ),
                new \BO\Zmsentities\Slot(
                    array(
                        'time' => '13:30',
                        'public' => 0,
                        'intern' => 3
                    )
                ),
                new \BO\Zmsentities\Slot(
                    array(
                        'time' => '15:00',
                        'public' => 0,
                        'intern' => 3
                    )
                ),
                new \BO\Zmsentities\Slot(
                    array(
                        'time' => '16:30',
                        'public' => 0,
                        'intern' => 3
                    )
                )
            )
            // If the last slot is equal to the stop time, there should not be a slot! (Do not remove this comment)
            // 4 => array (
            // 'time' => '18:00',
            // 'public' => 0,
            // 'intern' => 3,
            // ),
        );
        $time = new \DateTimeImmutable('12:00:00');
        $entity = new $this->entityclass(
            [
                'startTime' => $time->format('H:i'),
                'endTime' => $time->modify("18:00:00")
                    ->format('H:i'),
                'slotTimeInMinutes' => 90
            ]
        );
        $entity['workstationCount']['intern'] = 3;
        $slotList = $entity->getSlotList();
        $this->assertEquals($slotList, $slotListResult);
        $entity['slotTimeInMinutes'] = 0;
        $slotList = $entity->getSlotList();
        $this->assertEquals($slotList, new \BO\Zmsentities\Collection\SlotList());
        // var_dump((string)$entity);
    }

    public function testSlotListRealExample()
    {
        $entity = new $this->entityclass(
            [
                'id' => '93181',
                'weekday' => array(
                    'monday' => '0',
                    'tuesday' => '4',
                    'wednesday' => '0',
                    'thursday' => '0',
                    'friday' => '0',
                    'saturday' => '0',
                    'sunday' => '0'
                ),
                'repeat' => array(
                    'afterWeeks' => '2',
                    'weekOfMonth' => '0'
                ),
                'bookable' => array(
                    'startInDays' => '0',
                    'endInDays' => '60'
                ),
                'workstationCount' => array(
                    'public' => '2',
                    'intern' => '2'
                ),
                'slotTimeInMinutes' => '15',
                'startDate' => '1461024000',
                'endDate' => '1461024000',
                'startTime' => '12:00:00',
                'endTime' => '16:00:00',
                'multipleSlotsAllowed' => '0'
            ]
        );
        $slotList = $entity->getSlotList();
        $this->assertTrue(16 == count($slotList));
        //$this->assertTrue($entity->hasDate(new \DateTime('2016-04-19')));
    }

    public function testWithCalculatedSlots()
    {
        $entity = (new $this->entityclass())->getExample();
        $withCalculatedSlots = $entity->withCalculatedSlots();
        $this->assertTrue(81 == $withCalculatedSlots['workstationCount']['public'], $withCalculatedSlots);
    }

    public function testGetSlotList()
    {
        $collection = new $this->collectionclass();
        $entity = (new $this->entityclass())->getExample();
        $collection->addEntity($entity);
        $slotList = $collection->getSlotList();
        $this->assertTrue(28 == count($slotList));
        $this->assertEquals('10:00', $slotList->getFirst()['time']);
        $this->assertEquals('10:12', $slotList[1]['time']);
    }

    public function testToString()
    {
        $entity = (new $this->entityclass())->getExample();
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entity['startDate'] = $time->getTimestamp();
        $entity['endDate'] = $time->modify("+2month")->getTimestamp();
        $entity['repeat']['afterWeeks'] = 1;
        $entity['repeat']['weekOfMonth'] = 1;
        $this->assertStringContainsString('Availability.appointment #1234', $entity->__toString());
    }

    public function testCollection()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $collection = new $this->collectionclass();
        $entity = (new $this->entityclass())->getExample();
        $collection->addEntity($entity);

        $entityOH = $this->getExampleWithTypeOpeningHours($time);
        $collection->addEntity($entityOH);

        $this->assertTrue($collection->isOpened($time));
        $this->assertTrue($collection->isOpenedByDate($time));
        $this->assertFalse($collection->isOpenedByDate($time->modify('+ 1 day')));

        $this->assertEntityList($this->entityclass, $collection);
        $this->assertTrue(
            2 == count($collection),
            'Amount of entities in collection failed, 2 expected (' .
                count($collection) . ' found)'
        );

        $this->assertTrue(
            10 == $collection->getMaxWorkstationCount(),
            'Failed to get correct max workstation count, 10 expected'
        );

        $this->assertTrue(
            81 == $collection->withCalculatedSlots()[0]['workstationCount']['public'],
            'Failed to get list with calculated slots'
        );
        $collection->addEntity($entity);
        $this->assertTrue($collection->count() == 3);
        $collection = $collection->withOutDoubles();
        $this->assertTrue($collection->count() == 2);

        $this->assertEquals(1, $collection->withDateTime($time)->count());
        $this->assertEquals(1, $collection->withType('openinghours')->count());
        $this->assertEquals(1, $collection->withType('appointment')->count());

        $appointment = (new \BO\Zmsentities\Appointment())->getExample();
        $this->assertFalse($collection->hasAppointment($appointment));
        $appointment->setTime(self::DEFAULT_TIME);
        $this->assertTrue($collection->hasAppointment($appointment));
    }

    public function testUnopenedNoDay()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $collection = new $this->collectionclass();
        $entityOH = $this->getExampleWithTypeOpeningHours($time);
        $entityOH->endTime = '11:00:00';
        $collection->addEntity($entityOH);
        $this->assertFalse($collection->isOpened($time));
        $this->assertTrue($collection->isOpenedByDate($time), "Day should be covered although time is after endTime");
    }

    public function testUnopenedWrongType()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entityOH = $this->getExampleWithTypeOpeningHours($time);
        $entityOH->endTime = '11:00:00';
        $this->assertFalse($entityOH->isOpened($time, 'appointment'));
    }

    public function testOneTimer()
    {
        $time = new \DateTimeImmutable(self::DEFAULT_TIME);
        $entityOH = $this->getExampleWithTypeOpeningHours($time);
        $entityOH->offsetSet('endTime', '13:00:00');
        $entityOH->offsetSet('repeat', array('afterWeeks' => 0, 'weekOfMonth' => 0));
        $this->assertTrue($entityOH->isOpened($time));
    }

    // only testable with correct week of month calcuation in Helper\Datetime Class
    /*
    public function testX1Week()
    {
        $entity = new $this->entityclass();
        $time = new \DateTimeImmutable('2016-04-01 11:55:00');
        $now = new \DateTimeImmutable('2016-04-01 11:55:00');
        $entity['startDate'] = $time->getTimestamp();
        $entity['startTime'] = $time->format('H:i');
        $entity['endDate'] = $time->modify("+2month")
            ->getTimestamp();
        $entity['endTime'] = $time->modify("+2month 17:10:00")
            ->format('H:i');
        $entity['weekday']['wednesday'] = 1;
        $entity['repeat']['afterWeeks'] = 0;
        $entity['repeat']['weekOfMonth'] = 1;
        $entity['scope'] = new \BO\Zmsentities\Scope([
            'dayoff' => new \BO\Zmsentities\Collection\DayoffList(),
        ]);

        $this->assertTrue(
            $entity->hasWeek($time),
            'This day, Friday 1.4.2016, is in first week of month and should be valid'
        );
        $this->assertFalse(
            $entity->hasWeek(new \DateTimeImmutable('2016-04-04 11:55:00')),
            'This day, Monday 4.4.2016, is in second week of month and should be unvalid'
        );
        $this->assertFalse(
            $entity->hasWeek(new \DateTimeImmutable('2016-05-02 11:55:00')),
            'This day, Monday 2.5.2016, is in second week of month and should be unvalid'
        );
        $this->assertFalse(
            $entity->hasWeek(new \DateTimeImmutable('2016-05-09 11:55:00')),
            'This day, Monday 9.5.2016, is in second week of month and should be unvalid'
        );
        $this->assertFalse(
            $entity->hasWeekDay($time),
            'This day, Friday 1.4.2016, is not booked weekday'
        );
        $this->assertTrue(
            $entity->hasWeekDay(new \DateTimeImmutable('2016-05-04 11:55:00')),
            'This day, Wednesday 4.5.2016, is a valid booked weekday'
        );
    }

    public function testX2Week()
    {
        $entity = new $this->entityclass();
        $time = new \DateTimeImmutable('2016-04-01 11:55:00');
        $now = new \DateTimeImmutable('2016-04-01 11:55:00');
        $entity['startDate'] = $time->getTimestamp();
        $entity['startTime'] = $time->format('H:i');
        $entity['endDate'] = $time->modify("+2month")
            ->getTimestamp();
        $entity['endTime'] = $time->modify("+2month 17:10:00")
            ->format('H:i');
        $entity['weekday']['wednesday'] = 1;
        $entity['repeat']['afterWeeks'] = 0;
        $entity['repeat']['weekOfMonth'] = 2;
        $entity['scope'] = new \BO\Zmsentities\Scope([
            'dayoff' => new \BO\Zmsentities\Collection\DayoffList(),
        ]);

        $this->assertTrue(
            $entity->hasWeek(new \DateTimeImmutable('2016-04-04 11:55:00')),
            'This day, Monday 4.4.2016, is in second week of month and should be valid'
        );
        $this->assertFalse(
            $entity->hasWeek($time),
            'This day, Friday 1.4.2016, is in first week of month and should be unvalid'
        );
        $this->assertTrue(
            $entity->hasWeek(new \DateTimeImmutable('2016-05-02 11:55:00')),
            'This day, Monday 2.5.2016, is in second week of month and should be valid'
        );
        $this->assertFalse(
            $entity->hasWeek(new \DateTimeImmutable('2016-05-09 11:55:00')),
            'This day, Monday 9.5.2016, is in third week of month and should be unvalid'
        );
        $this->assertFalse(
            $entity->hasWeekDay($time),
            'This day, Monday 4.4.2016, is not booked weekday'
        );
        $this->assertTrue(
            $entity->hasWeekDay(new \DateTimeImmutable('2016-05-11 11:55:00')),
            'This day, Wednesday 11.5.2016, is a valid booked weekday'
        );
    }
    */

    public function testWithScope()
    {
        $entity = (new $this->entityclass())->getExample();
        $scope = (new \BO\Zmsentities\Scope())->getExample();
        $entity = $entity->withScope($scope);
        $this->assertEquals(123, $entity->scope->id);

        $collection = new $this->collectionclass();
        $entity2 = (new $this->entityclass())->getExample();
        $collection->addEntity($entity2);
        $collection = $collection->withScope($scope);
        $this->assertEquals(123, $collection->getFirst()->scope->id);
    }

    /**
     * @SuppressWarnings(Length)
     *
     */
    public function testSortedByDuration()
    {
        $availabilityData = [
            'type' => 'appointment',
            'weekday' => ['monday' => '2'],
            'repeat' => ['afterWeeks' => '1'],
            'startDate' => strtotime('2016-04-04'),
            'endDate' => strtotime('2016-04-04'),
        ];
        $list = new \BO\Zmsentities\Collection\AvailabilityList([
            new Availability($availabilityData + ['id' => '3', 'startTime' => '08:00:00', 'endTime' => '18:00:00']),
            new Availability($availabilityData + ['id' => '9', 'startTime' => '10:00:00', 'endTime' => '12:00:00']),
            new Availability($availabilityData + ['id' => '4', 'startTime' => '13:00:00', 'endTime' => '15:00:00']),
        ]);
        // shorter first, equal duration: lower id first
        $this->assertSame([4, 9, 3], array_keys($list->getSortedByDuration()));
    }

    public function testConflicts()
    {
        $availability = new Availability([
            'id' => '1',
            'weekday' => array(
                'monday' => '0',
                'tuesday' => '4',
                'wednesday' => '0',
                'thursday' => '0',
                'friday' => '0',
                'saturday' => '0',
                'sunday' => '0'
            ),
            'repeat' => array(
                'afterWeeks' => '1',
            ),
            'workstationCount' => array(
                'public' => '2',
                'intern' => '2'
            ),
            'slotTimeInMinutes' => '15',
            'startDate' => strtotime('2016-04-19'),
            'endDate' => strtotime('2016-04-19'),
            'startTime' => '12:00:00',
            'endTime' => '16:00:00',
        ]);
        $availabilityOverlap = new Availability([
            'id' => '2',
            'weekday' => array(
                'monday' => '0',
                'tuesday' => '4',
                'wednesday' => '0',
                'thursday' => '0',
                'friday' => '0',
                'saturday' => '0',
                'sunday' => '0'
            ),
            'repeat' => array(
                'afterWeeks' => '1',
            ),
            'workstationCount' => array(
                'public' => '2',
                'intern' => '2'
            ),
            'slotTimeInMinutes' => '15',
            'startDate' => strtotime('2016-04-19'),
            'endDate' => strtotime('2016-04-19'),
            'startTime' => '10:00:00',
            'endTime' => '13:00:00',
        ]);
        $availabilitySlotsize = new Availability([
            'id' => '3',
            'weekday' => array(
                'monday' => '0',
                'tuesday' => '4',
                'wednesday' => '0',
                'thursday' => '0',
                'friday' => '0',
                'saturday' => '0',
                'sunday' => '0'
            ),
            'repeat' => array(
                'afterWeeks' => '1',
            ),
            'workstationCount' => array(
                'public' => '2',
                'intern' => '2'
            ),
            'slotTimeInMinutes' => '25',
            'startDate' => strtotime('2016-04-19'),
            'endDate' => strtotime('2016-04-19'),
            'startTime' => '09:00:00',
            'endTime' => '10:00:00',
        ]);
        $availabilityOverlap2 = new Availability([
            'id' => '4',
            'weekday' => array(
                'monday' => '0',
                'tuesday' => '4',
                'wednesday' => '0',
                'thursday' => '0',
                'friday' => '0',
                'saturday' => '0',
                'sunday' => '0'
            ),
            'repeat' => array(
                'afterWeeks' => '1',
            ),
            'workstationCount' => array(
                'public' => '2',
                'intern' => '2'
            ),
            'slotTimeInMinutes' => '15',
            'startDate' => strtotime('2016-04-19'),
            'endDate' => strtotime('2016-04-19'),
            'startTime' => '15:00:00',
            'endTime' => '17:00:00',
        ]);
        $availabilityEqual = new Availability([
            'id' => '5',
            'weekday' => array(
                'monday' => '0',
                'tuesday' => '4',
                'wednesday' => '0',
                'thursday' => '0',
                'friday' => '0',
                'saturday' => '0',
                'sunday' => '0'
            ),
            'repeat' => array(
                'afterWeeks' => '1',
            ),
            'workstationCount' => array(
                'public' => '2',
                'intern' => '2'
            ),
            'slotTimeInMinutes' => '15',
            'startDate' => strtotime('2016-04-19'),
            'endDate' => strtotime('2016-04-19'),
            'startTime' => '12:00:00',
            'endTime' => '16:00:00',
        ]);
        $availabilityWrongStartAndEnd = new Availability([
            'id' => '6',
            'weekday' => array(
                'monday' => '0',
                'tuesday' => '4',
                'wednesday' => '0',
                'thursday' => '0',
                'friday' => '0',
                'saturday' => '0',
                'sunday' => '0'
            ),
            'repeat' => array(
                'afterWeeks' => '1',
            ),
            'workstationCount' => array(
                'public' => '2',
                'intern' => '2'
            ),
            'slotTimeInMinutes' => '15',
            'startDate' => strtotime('2016-04-19'),
            'endDate' => strtotime('2016-04-20'),
            'startTime' => '17:00:00',
            'endTime' => '11:00:00',
        ]);
        $availabilityList = new AvailabilityList([
            $availability,
            $availabilityOverlap,
            $availabilitySlotsize,
            $availabilityOverlap2,
            $availabilityEqual,
            $availabilityWrongStartAndEnd
        ]);
        $startDate = new \DateTimeImmutable('2016-04-19 09:00');
        $endDate = new \DateTimeImmutable('2016-04-19 16:00');
        $conflicts = $availabilityList->getConflicts($startDate, $startDate);
        $list = [];
        foreach ($conflicts as $conflict) {
            $id = $conflict->getFirstAppointment()->getAvailability()->getId();
            if (! isset($list[$conflict->amendment])) {
                $list[$conflict->amendment] = [];
            }
            if (! isset($list[$conflict->amendment][$id])) {
                $list[$conflict->amendment][$id] = 1;
            } else {
                $list[$conflict->amendment][$id] += 1;
            }
        }
    
        // Überschneidende Öffnungszeiten (1, 2, 4, 6) sind erlaubt, ihre Arbeitsplätze werden addiert
        $this->assertArrayNotHasKey('Zwei Öffnungszeiten überschneiden sich.', $list);

        // Availability 1 und 5 sind sich jeweils gleich
        $this->assertEquals(1, $list['Zwei Öffnungszeiten sind gleich.'][1]);
        $this->assertEquals(1, $list['Zwei Öffnungszeiten sind gleich.'][5]);

        // Availability 3 hat eine falsche Slotgröße
        $this->assertEquals(
            1,
            $list['Der eingestellte Zeitschlitz von 25 Minuten sollte in die eingestellte Uhrzeit passen.'][3]
        );
    }


    protected function getExampleWithTypeOpeningHours(\DateTimeImmutable $time)
    {
        return new $this->entityclass(
            [
                'id' => '93181',
                'weekday' => array(
                    'monday' => '0',
                    'tuesday' => '0',
                    'wednesday' => '0',
                    'thursday' => '0',
                    'friday' => '1',
                    'saturday' => '0',
                    'sunday' => '0'
                ),
                'repeat' => array(
                    'afterWeeks' => '2',
                    'weekOfMonth' => '0'
                ),
                'bookable' => array(
                    'startInDays' => '0',
                    'endInDays' => '60'
                ),
                'workstationCount' => array(
                    'public' => '2',
                    'intern' => '2'
                ),
                'slotTimeInMinutes' => '15',
                'startDate' => $time->getTimestamp(),
                'endDate' => $time->getTimestamp(),
                'startTime' => '12:00:00',
                'endTime' => '16:00:00',
                'multipleSlotsAllowed' => '0',
                'scope' => array(
                    'id' => 141,
                    'provider' => array(
                        'id' => 123456,
                        'name' => 'Flughafen Schönefeld, Aufsicht',
                        'source' => 'dldb'
                    ),
                    'shortName' => 'Zentrale'
                ),
                'type' => 'openinghours'
            ]
        );
    }

    public function testValidateWeekdaysIncludesEndDayDespiteClockTime(): void
    {
        $entity = new Availability();
        $zone = new \DateTimeZone('Europe/Berlin');
        $weekday = array_fill_keys(self::$weekdayNameList, 0);
        $weekday['friday'] = 1;
        $weekday['saturday'] = 1;
        $weekday['sunday'] = 1;

        // 08.05.2026 14:30 through 10.05.2026 00:00: Friday, Saturday and Sunday.
        $start = new \DateTimeImmutable('2026-05-08 14:30:00', $zone);
        $end = new \DateTimeImmutable('2026-05-10 00:00:00', $zone);
        $this->assertSame([], $entity->validateWeekdays($start, $end, $weekday, ''));

        $weekday['sunday'] = 0;
        $saturdayEnd = new \DateTimeImmutable('2026-05-09 00:00:00', $zone);
        $this->assertSame([], $entity->validateWeekdays($start, $saturdayEnd, $weekday, ''));

        $midweek = array_fill_keys(self::$weekdayNameList, 0);
        $midweek['monday'] = 1;
        $midweek['wednesday'] = 1;
        $monday = new \DateTimeImmutable('2026-05-04 16:00:00', $zone);
        $wednesday = new \DateTimeImmutable('2026-05-06 00:00:00', $zone);
        $this->assertSame([], $entity->validateWeekdays($monday, $wednesday, $midweek, ''));
    }

    public function testValidateWeekdaysRejectsDayOutsideRange(): void
    {
        $entity = new Availability();
        $zone = new \DateTimeZone('Europe/Berlin');
        $weekday = array_fill_keys(self::$weekdayNameList, 0);
        $weekday['monday'] = 1;

        $start = new \DateTimeImmutable('2026-05-08 09:00:00', $zone);
        $end = new \DateTimeImmutable('2026-05-10 12:00:00', $zone);
        $errors = $entity->validateWeekdays($start, $end, $weekday, '');

        $this->assertCount(1, $errors);
        $this->assertSame('invalidWeekday', $errors[0]['type']);
        $this->assertStringContainsString('Montag', $errors[0]['message']);
    }

    public function testValidateWeekdaysIncludesDayAfterDstFallback(): void
    {
        $entity = new Availability();
        $zone = new \DateTimeZone('Europe/Berlin');
        $weekday = array_fill_keys(self::$weekdayNameList, 0);
        $weekday['sunday'] = 1;
        $weekday['monday'] = 1;

        // 25.10.2026 is the DST fallback Sunday. The following Monday must still count.
        $start = new \DateTimeImmutable('2026-10-23 15:00:00', $zone);
        $end = new \DateTimeImmutable('2026-10-26 00:00:00', $zone);
        $this->assertSame([], $entity->validateWeekdays($start, $end, $weekday, ''));
    }
}
