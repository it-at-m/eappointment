<?php

/**
 * @copyright BerlinOnline Stadtportal GmbH & Co. KG
 **/

namespace BO\Zmsentities\Collection;

use BO\Zmsentities\Availability;

/**
 * @SuppressWarnings(Complexity)
 * @extends Base<\BO\Zmsentities\Availability>
 */
class AvailabilityList extends Base
{
    public const string ENTITY_CLASS = '\BO\Zmsentities\Availability';

    public function getMaxWorkstationCount(): mixed
    {
        $max = 0;
        foreach ($this as $availability) {
            if ($availability['workstationCount']['intern'] >  $max) {
                $max = $availability['workstationCount']['intern'];
            }
        }
        return $max;
    }

    public function withCalculatedSlots(): static
    {
        $list = clone $this;
        foreach ($list as $key => $availability) {
            $list[$key] = $availability->withCalculatedSlots();
        }
        return $list;
    }

    public function withType(string $type): static
    {
        $collection = new static();
        foreach ($this as $availability) {
            if ($availability->type == $type) {
                $collection[] = clone $availability;
            }
        }
        return $collection;
    }

    public function withOutDoubles(): static
    {
        $collection = new static();
        foreach ($this as $availability) {
            if (false === $collection->hasMatchOf($availability)) {
                $collection[] = clone $availability;
            }
        }
        return $collection;
    }

    public function hasMatchOf(Availability $availability): Availability|false
    {
        foreach ($this as $item) {
            if ($item->isMatchOf($availability)) {
                return $item;
            }
        }
        return false;
    }

    public function withDateTime(\DateTimeInterface $dateTime): self
    {
        $list = new self();
        foreach ($this as $availability) {
            if ($availability->isOpenedOnDate($dateTime)) {
                $list->addEntity($availability);
            }
        }
        return $list;
    }

    public function withDateTimeInRange(\DateTimeInterface $startDateTime, \DateTimeInterface $endDateTime): mixed
    {
        $list = new self();
        $currentDateTime = \BO\Zmsentities\Helper\DateTime::create($startDateTime);
        while ($currentDateTime <= $endDateTime) {
            foreach ($this as $availability) {
                if ($availability->isOpenedOnDate($currentDateTime)) {
                    $list->addEntity($availability);
                }
            }
            $currentDateTime = $currentDateTime->modify('+1 day');
        }
        return $list->withOutDoubles();
    }

    public function getAvailableSecondsOnDateTime(\DateTimeInterface $dateTime, string $type = "intern"): mixed
    {
        $seconds = 0;
        foreach ($this->withType('appointment')->withDateTime($dateTime) as $availability) {
            $seconds += $availability->getAvailableSecondsPerDay($type);
        }
        return $seconds;
    }

    /*
     * is opened on a day -> not specified by a time
     */
    public function isOpenedByDate(\DateTimeInterface $dateTime, string|false $type = false): bool
    {
        foreach ($this as $availability) {
            if ($availability->isOpenedOnDate($dateTime, $type)) {
                return true;
            }
        }
        return false;
    }

    /*
     * is opened on a day with specified time
     */
    public function isOpened(\DateTimeInterface $dateTime, string $type = "openinghours"): bool
    {
        foreach ($this as $availability) {
            if ($availability->isOpened($dateTime, $type)) {
                return true;
            }
        }
        return false;
    }

    public function hasAppointment(\BO\Zmsentities\Appointment $appointment): bool
    {
        foreach ($this as $availability) {
            if ($availability->hasAppointment($appointment)) {
                return true;
            }
        }
        return false;
    }

    public function getSlotList(): SlotList
    {
        $slotList = new SlotList();
        foreach ($this as $availability) {
            foreach ($availability->getSlotList() as $slot) {
                $slotList->addEntity($slot);
            }
        }
        return $slotList;
    }

    /**
     * Availabilities keyed by id (or tempId), shorter availabilities first (then lower id).
     * This is the only definition of which overlapping availability is preferred: the backend uses it to
     * choose the availability of a booking (Slot::getRequiredSlotsByAvailability()). The only copy is the SQL
     * fallback for unmapped bookings in Availability\Repository\Availability::getJoinExpression().
     *
     * @return array<int|string, Availability>
     */
    public function getSortedByDuration(): array
    {
        $availabilityList = iterator_to_array($this);
        usort($availabilityList, function (Availability $left, Availability $right) {
            $leftDuration = $left->getEndDateTime()->getSecondsOfDay() - $left->getStartDateTime()->getSecondsOfDay();
            $rightDuration = $right->getEndDateTime()->getSecondsOfDay()
                - $right->getStartDateTime()->getSecondsOfDay();
            return [$leftDuration, (int) $left->id] <=> [$rightDuration, (int) $right->id];
        });
        $sorted = [];
        foreach ($availabilityList as $index => $availability) {
            $key = $availability->id ?: ($availability->tempId ?? "index-$index");
            $sorted[$key] = $availability;
        }
        return $sorted;
    }

    /**
     * One slot list per availability, keys and order as in getSortedByDuration()
     *
     * @return array<int|string, SlotList>
     */
    public function getSlotListByAvailability(): array
    {
        $slotLists = [];
        foreach ($this->getSortedByDuration() as $key => $availability) {
            $slotLists[$key] = $availability->getSlotList();
        }
        return $slotLists;
    }

    public function getSlotListByType(mixed $type): SlotList
    {
        $slotList = new SlotList();
        foreach ($this as $availability) {
            if ($availability->type == $type) {
                foreach ($availability->getSlotList() as $slot) {
                    $slotList->addEntity($slot);
                }
            }
        }
        return $slotList;
    }

    public function getConflicts(mixed $startDate, mixed $endDate): ProcessList
    {
        $processList = new ProcessList();
        foreach ($this as $availability) {
            $conflict = $availability->getConflict();
            $currentDate = \BO\Zmsentities\Helper\DateTime::create($startDate);
            $endDateTime = \BO\Zmsentities\Helper\DateTime::create($endDate);
            while ($currentDate <= $endDateTime) {
                if ($availability->isOpenedOnDate($currentDate)) {
                    if ($conflict) {
                        $conflictOnDay = clone $conflict;
                        // to avoid overwrite time settings from availability getConflict lets modify
                        $appointmentTime = $conflictOnDay->getFirstAppointment()->getStartTime()->format('H:i');
                        $newDate = \BO\Zmsentities\Helper\DateTime::create($currentDate);
                        $conflictOnDay->getFirstAppointment()->setDateTime($newDate->modify($appointmentTime));
                        $processList->addEntity($conflictOnDay);
                    }
                    $overlapList = $this->hasOverlapWith($availability, $currentDate);
                    if ($overlapList->count()) {
                        $processList->addList($overlapList);
                    }
                }
                $currentDate = $currentDate->modify('+1day');
            }
        }
        return $processList;
    }

    public function hasOverlapWith(Availability $availability, \DateTimeInterface $currentDate): ProcessList
    {
        $processList = new ProcessList();
        foreach ($this as $availabilityCompare) {
            if ($availabilityCompare->isOpenedOnDate($currentDate)) {
                $overlaps = $availability->getTimeOverlaps($availabilityCompare, $currentDate);
                $processList->addList($overlaps);
            }
        }
        return $processList;
    }

    public function hasDayOffOverride(): bool
    {
        foreach ($this as $availability) {
            if ($availability->overridesDayOff()) {
                return true;
            }
        }
        return false;
    }

    public function validateTimeRangesAndRules(
        \DateTimeImmutable $startDate,
        \DateTimeImmutable $endDate,
        \DateTimeImmutable $selectedDate,
        string $kind,
        mixed $startInDays,
        mixed $endInDays,
        array $weekday,
        int $maxBookableInDays = Availability::DEFAULT_BOOKING_HORIZON_DAYS
    ): array {
        $errorList = [];

        $today = new \DateTimeImmutable('now', $selectedDate->getTimezone());
        $yesterday = (clone $selectedDate)->modify('-1 day');
        $tomorrow = (clone $selectedDate)->modify('+1 day');

        foreach ($this as $availability) {
            $errorList = array_merge(
                $errorList,
                $availability->validateWeekdays($startDate, $endDate, $weekday, $kind),
                $availability->validateStartTime($today, $tomorrow, $startDate, $selectedDate, $kind),
                $availability->validateEndTime($startDate, $endDate),
                $availability->validateOriginEndTime($today, $yesterday, $endDate, $selectedDate, $kind),
                $availability->validateType($kind),
                $availability->validateSlotTime($startDate, $endDate),
                $availability->validateBookableDayRange(
                    (int) $startInDays,
                    (int) $endInDays,
                    $maxBookableInDays
                )
            );
        }
        return $errorList;
    }

    /**
     * @return array
     */
    public function getSummerizedSlotCount(): array
    {
        $slotCounts = [];
        foreach ($this as $item) {
            $itemId = ($item->id) ? $item->id : $item->tempId;
            $slotCounts[$itemId] = (int) $item->getSlotList()->getSummerizedSlot()->intern;
        }
        return $slotCounts;
    }

    /**
     * Booked slots per availability, a booking in overlapping availabilities counts for one of them
     *
     * @return array
     */
    public function getCalculatedSlotCount(\BO\Zmsentities\Collection\ProcessList $processList): array
    {
        return $processList->getCalculatedSlotCountByAvailability($this);
    }


    public function withScope(\BO\Zmsentities\Scope $scope): static
    {
        $list = clone $this;
        foreach ($list as $key => $availability) {
            $list[$key] = $availability->withScope($scope);
        }
        return $list;
    }

    /**
     * @return static
     */
    #[\Override]
    public function withLessData(array $keepArray = [])
    {
        /** @psalm-suppress UnsafeGenericInstantiation */
        $list = new static();
        foreach ($this as $availability) {
            $list->addEntity(clone $availability->withLessData($keepArray));
        }
        return $list;
    }
}
