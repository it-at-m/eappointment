<?php

namespace BO\Zmsbackend\Slot\Service;

use BO\Zmsbackend\Config\Service\Config;
use BO\Zmsbackend\Helper\CalculateSlots;
use BO\Zmsdldb\Helper\DateTime;
use BO\Zmsentities\Slot as Entity;
use BO\Zmsentities\Collection\SlotList as Collection;
use BO\Zmsentities\Availability as AvailabilityEntity;
use BO\Zmsentities\Scope as ScopeEntity;

/**
 * @SuppressWarnings(Public)
 * @SuppressWarnings(Complexity)
 * @SuppressWarnings(Coupling)
 * @SuppressWarnings(TooManyMethods)
 */
class Slot extends \BO\Zmsbackend\Base
{
    const int DEFAULT_API_CLIENT_ID = 1;

    /**
     * maximum number of slots per appointment
     */
    const int MAX_SLOTS = 96;

    /**
     * Exclusive safety boundary: the maximum supported horizon is 365 days.
     */
    const int MAX_DAYS_OF_SLOT_CALCULATION = ScopeEntity::MAX_BOOKING_HORIZON_DAYS + 1;

    /**
     * @return \BO\Zmsentities\Collection\SlotList
     *
     */
    public function readByAppointment(
        \BO\Zmsentities\Appointment $appointment,
        int|null $overwriteSlotsCount = null,
        bool $extendSlotList = false,
        bool $lockSlots = false,
        string $slotType = 'intern'
    ) {
        return $this->readReservationByAppointment(
            $appointment,
            $overwriteSlotsCount,
            $extendSlotList,
            $lockSlots,
            $slotType
        )['slotList'];
    }

    /**
     * Like readByAppointment(), but also returns the availability the slots belong to. A reservation maps the
     * process to exactly this availability, so the choice made under the slot locks is the one that is stored.
     *
     * @return array{availability: AvailabilityEntity, slotList: Collection}
     */
    public function readReservationByAppointment(
        \BO\Zmsentities\Appointment $appointment,
        int|null $overwriteSlotsCount = null,
        bool $extendSlotList = false,
        bool $lockSlots = false,
        string $slotType = 'intern'
    ): array {
        $appointment = clone $appointment;
        $availability = $this->readAvailabilityByAppointment(
            $appointment,
            $overwriteSlotsCount,
            $extendSlotList,
            $lockSlots,
            $slotType
        );
        $appointment->slotCount = static::getSlotCountForAvailability(
            $availability,
            $appointment,
            $overwriteSlotsCount
        );
        // Extending the slot list needs the real slot length, an empty availability assumes 10 minutes
        $appointment->availability = ['slotTimeInMinutes' => $availability->slotTimeInMinutes];
        $slotList = $availability->getSlotList()->withSlotsForAppointment($appointment, $extendSlotList);
        if ($lockSlots && count($slotList) > 0) {
            // One FOR UPDATE for all slots avoids row-by-row lock interleaving (deadlocks with calculateSlots).
            $this->lockSlotsForAppointment($slotList, $availability, $appointment->toDateTime());
        } else {
            foreach ($slotList as $slot) {
                $this->readByAvailability($slot, $availability, $appointment->toDateTime(), false);
            }
        }
        return ['availability' => $availability, 'slotList' => $slotList];
    }

    /**
     * Choose the availability an appointment is booked on. Overlapping availabilities offer the same time,
     * so the same rule as in writeSlotProcessMappingFor() decides which one gets the appointment.
     *
     * With $lockSlots the slots of all candidates are locked before their occupancy is read, so concurrent
     * reservations for the same time wait for each other instead of choosing on outdated occupancy.
     */
    public function readAvailabilityByAppointment(
        \BO\Zmsentities\Appointment $appointment,
        int|null $overwriteSlotsCount = null,
        bool $extendSlotList = false,
        bool $lockSlots = false,
        string $slotType = 'intern'
    ): AvailabilityEntity {
        $availabilityService = new \BO\Zmsbackend\Availability\Service\Availability();
        $availabilityList = $availabilityService->readListByAppointment($appointment);
        if (count($availabilityList) === 0) {
            return $availabilityService->readByAppointment($appointment);
        }
        if (count($availabilityList) === 1) {
            return $availabilityList->getFirst();
        }
        $candidateTimes = [];
        $requiredSlots = static::getRequiredSlotsByAvailability(
            $availabilityList,
            $appointment,
            $overwriteSlotsCount,
            $extendSlotList,
            false,
            $candidateTimes
        );
        $scopeId = (int) $appointment->toProperty()->scope->id->get();
        if ($lockSlots) {
            $this->lockCandidateSlots(
                $scopeId,
                array_keys($requiredSlots),
                $candidateTimes,
                $appointment->toDateTime()
            );
        }
        $availabilityId = $this->readPreferredAvailabilityId(
            $scopeId,
            $appointment->toDateTime(),
            $requiredSlots,
            $slotType
        );
        foreach ($availabilityList as $candidate) {
            if ($availabilityId !== null && $candidate->getId() == $availabilityId) {
                return $candidate;
            }
        }
        $sorted = $availabilityList->getSortedByDuration();
        return $sorted[array_key_first($sorted)];
    }

    /**
     * Required slots per candidate availability, in the order of AvailabilityList::getSortedByDuration().
     * This order is the only place that decides which of several overlapping availabilities is preferred.
     *
     * @param bool $keepNotFitting keep candidates the appointment does not fit in completely (an existing
     *        booking must still be mapped somewhere), otherwise they are skipped
     * @param array<string> $candidateTimes filled with the slot times of all candidates
     *
     * @return array<int, int> availability id => required slots
     */
    protected static function getRequiredSlotsByAvailability(
        \BO\Zmsentities\Collection\AvailabilityList $availabilityList,
        \BO\Zmsentities\Appointment $appointment,
        int|null $overwriteSlotsCount,
        bool $extendSlotList,
        bool $keepNotFitting,
        array &$candidateTimes = []
    ): array {
        $requiredSlots = [];
        foreach ($availabilityList->getSortedByDuration() as $candidate) {
            $candidateAppointment = clone $appointment;
            $candidateAppointment->slotCount = static::getSlotCountForAvailability(
                $candidate,
                $appointment,
                $overwriteSlotsCount
            );
            $candidateAppointment->availability = ['slotTimeInMinutes' => $candidate->slotTimeInMinutes];
            try {
                $slotList = $candidate->getSlotList()->withSlotsForAppointment($candidateAppointment, $extendSlotList);
            } catch (\BO\Zmsentities\Exception\AppointmentNotFitInSlotList) {
                if ($keepNotFitting) {
                    $requiredSlots[(int) $candidate->getId()] = max(1, (int) $candidateAppointment->slotCount);
                }
                continue;
            }
            $requiredSlots[(int) $candidate->getId()] = count($slotList);
            foreach ($slotList as $slot) {
                $candidateTimes[] = $slot->getTimeString();
            }
        }
        return $requiredSlots;
    }

    protected static function getSlotCountForAvailability(
        AvailabilityEntity $availability,
        \BO\Zmsentities\Appointment $appointment,
        int|null $overwriteSlotsCount = null
    ): mixed {
        // Check if availability allows multiple slots, but allow overwrite
        if (!$availability->multipleSlotsAllowed || $overwriteSlotsCount >= 1) {
            return ($overwriteSlotsCount >= 1) ? $overwriteSlotsCount : 1;
        }
        return $appointment->slotCount;
    }

    /**
     * @param array<int, int> $requiredSlots candidate availability id => required slots, preferred first
     *        (see getRequiredSlotsByAvailability())
     * @param string $slotType "public" bookings need public capacity, all other bookings intern capacity
     */
    public function readPreferredAvailabilityId(
        int $scopeId,
        \DateTimeInterface $dateTime,
        array $requiredSlots,
        string $slotType = 'intern'
    ): ?int {
        $slotRows = $this->fetchAll(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_SLOT_OCCUPANCY_BY_SCOPE_AND_DAY,
            [
                'scopeID' => $scopeId,
                'year' => $dateTime->format('Y'),
                'month' => $dateTime->format('m'),
                'day' => $dateTime->format('d'),
            ]
        );
        return static::selectPreferredAvailabilityId(
            $slotRows,
            $dateTime->format('H:i:s'),
            $requiredSlots,
            $slotType
        );
    }

    /**
     * Pick one availability for an appointment starting at $time from the free slots of that day.
     *
     * Order: all required slots in a row with free capacity, then all required slots in a row,
     * then only the first slot. Within each group the order of $requiredSlots decides (shorter availability
     * first, see AvailabilityList::getSortedByDuration()).
     * Free capacity is checked against the workstations of the booking type: public bookings must not
     * use workstations that are only open for intern bookings.
     *
     * @param array<array<string, mixed>> $slotRows rows of QUERY_SELECT_SLOT_OCCUPANCY_BY_SCOPE_AND_DAY
     * @param array<int, int> $requiredSlots candidate availability id => required slots, preferred first
     */
    public static function selectPreferredAvailabilityId(
        array $slotRows,
        string $time,
        array $requiredSlots,
        string $slotType = 'intern'
    ): ?int {
        $preference = array_flip(array_map('intval', array_keys($requiredSlots)));
        $capacityField = ($slotType === 'public') ? 'public' : 'intern';
        $slotsByAvailability = [];
        foreach ($slotRows as $row) {
            $slotsByAvailability[(int) $row['availabilityID']][] = $row;
        }
        $startSeconds = static::getSecondsOfDay($time);
        $candidates = [];
        foreach ($slotsByAvailability as $availabilityId => $slots) {
            if (!array_key_exists($availabilityId, $preference)) {
                continue;
            }
            $slotCount = max(1, (int) $requiredSlots[$availabilityId]);
            usort($slots, fn($left, $right) => static::getSecondsOfDay($left['time'])
                <=> static::getSecondsOfDay($right['time']));
            $startIndex = null;
            foreach ($slots as $index => $slot) {
                $slotStart = static::getSecondsOfDay($slot['time']);
                if ($slotStart <= $startSeconds && $startSeconds < $slotStart + (int) $slot['slotTimeInMinutes'] * 60) {
                    $startIndex = $index;
                    break;
                }
            }
            if ($startIndex === null) {
                continue;
            }
            $chain = array_slice($slots, $startIndex, $slotCount);
            $isComplete = count($chain) === $slotCount;
            $hasCapacity = true;
            $previousEnd = null;
            foreach ($chain as $slot) {
                $slotStart = static::getSecondsOfDay($slot['time']);
                if ($previousEnd !== null && $previousEnd !== $slotStart) {
                    $isComplete = false;
                }
                $previousEnd = $slotStart + (int) $slot['slotTimeInMinutes'] * 60;
                if ((int) $slot['confirmed'] >= (int) ($slot[$capacityField] ?? $slot['intern'])) {
                    $hasCapacity = false;
                }
            }
            $candidates[] = [
                'availabilityId' => $availabilityId,
                'rank' => ($isComplete && $hasCapacity) ? 0 : ($isComplete ? 1 : 2),
                'preference' => $preference[$availabilityId],
            ];
        }
        if ($candidates === []) {
            return null;
        }
        usort($candidates, fn($left, $right) => [$left['rank'], $left['preference']]
            <=> [$right['rank'], $right['preference']]);
        return $candidates[0]['availabilityId'];
    }

    protected static function getSecondsOfDay(string $time): int
    {
        $parts = array_map('intval', explode(':', $time));
        return ($parts[0] ?? 0) * 3600 + ($parts[1] ?? 0) * 60 + ($parts[2] ?? 0);
    }

    public function readByAvailability(
        \BO\Zmsentities\Slot $slot,
        AvailabilityEntity $availability,
        \DateTimeInterface $date,
        bool $getLock = false
    ) {
        $data = array();
        $data['scopeID'] = $availability['scope']['id'];
        $data['availabilityID'] = $availability['id'];
        $data['year'] = $date->format('Y');
        $data['month'] = $date->format('m');
        $data['day'] = $date->format('d');
        $data['time'] = $slot->getTimeString();
        $sql = $getLock
            ? \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_SLOT_FOR_UPDATE
            : \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_SLOT;
        $slotID = $this->fetchRow(
            $sql,
            $data
        );
        return $slotID ? $slotID['slotID'] : false ;
    }

    /**
     * Lock all slots required for an appointment in a single SELECT ... FOR UPDATE.
     * Uses ORDER BY slotID ASC so lock acquisition prefers primary-key order.
     */
    protected function lockSlotsForAppointment(
        Collection $slotList,
        AvailabilityEntity $availability,
        \DateTimeInterface $date
    ): void {
        $times = [];
        foreach ($slotList as $slot) {
            if (!$slot instanceof Entity) {
                continue;
            }
            $times[] = $slot->getTimeString();
        }
        $times = array_values(array_unique($times));
        if ($times === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($times), '?'));
        $sql = sprintf(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_SLOTS_FOR_UPDATE,
            $placeholders
        );
        $params = array_merge(
            [
                $availability['scope']['id'],
                $availability['id'],
                $date->format('Y'),
                $date->format('m'),
                $date->format('d'),
            ],
            $times
        );
        $this->fetchAll($sql, $params);
    }

    /**
     * @param array<int|string> $availabilityIds
     * @param array<string> $times
     */
    protected function lockCandidateSlots(
        int $scopeId,
        array $availabilityIds,
        array $times,
        \DateTimeInterface $date
    ): void {
        $availabilityIds = array_values(array_unique(array_map('intval', $availabilityIds)));
        $times = array_values(array_unique($times));
        if ($availabilityIds === [] || $times === []) {
            return;
        }
        $sql = sprintf(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_CANDIDATE_SLOTS_FOR_UPDATE,
            implode(',', array_fill(0, count($availabilityIds), '?')),
            implode(',', array_fill(0, count($times), '?'))
        );
        $this->fetchAll($sql, array_merge(
            [$scopeId, $date->format('Y'), $date->format('m'), $date->format('d')],
            $availabilityIds,
            $times
        ));
    }

    /**
     * @return null|true
     */
    public function hasScopeRelevantChanges(
        \BO\Zmsentities\Scope $scope,
        ?\DateTimeInterface $slotLastChange = null
    ) {
        $startInDaysDefault = (new \BO\Zmsbackend\Preferences\Service\Preferences())
            ->readProperty('scope', $scope->id, 'appointment', 'startInDaysDefault');
        $endInDaysDefault = (new \BO\Zmsbackend\Preferences\Service\Preferences())
            ->readProperty('scope', $scope->id, 'appointment', 'endInDaysDefault');
        if (
            $scope->preferences['appointment']['startInDaysDefault'] != $startInDaysDefault
            || $scope->preferences['appointment']['endInDaysDefault'] != $endInDaysDefault
        ) {
            (new \BO\Zmsbackend\Scope\Service\Scope())->replacePreferences($scope); //TODO remove after ZMS1 is deactivated
            return true;
        }
        $startInDaysChange = (new \BO\Zmsbackend\Preferences\Service\Preferences())
            ->readChangeDateTime('scope', $scope->id, 'appointment', 'startInDaysDefault');
        $endInDaysChange = (new \BO\Zmsbackend\Preferences\Service\Preferences())
            ->readChangeDateTime('scope', $scope->id, 'appointment', 'endInDaysDefault');
        if (
            $startInDaysChange->getTimestamp() > $slotLastChange->getTimestamp()
            || $endInDaysChange->getTimestamp() > $slotLastChange->getTimestamp()
        ) {
            return true;
        }
    }

    public function isAvailabilityOutdated(
        \BO\Zmsentities\Availability $availability,
        \DateTimeInterface $now,
        ?\DateTimeInterface $slotLastChange = null,
        int $oldestSlotVersion = 1
    ): bool {
        $proposedChange = new \BO\Zmsbackend\Helper\AvailabilitySnapShot($availability, $now);
        $formerChange = new \BO\Zmsbackend\Helper\AvailabilitySnapShot($availability, $slotLastChange);

        if ($availability->version > $oldestSlotVersion) {
            $availability['processingNote'][] = 'outdated: availability version change';
            return true;
        }

        if ($formerChange->hasOutdatedAvailability()) {
            $availability['processingNote'][] = 'outdated: availability change';
            return true;
        }
        if (
            $formerChange->hasOutdatedScope()
            && $this->hasScopeRelevantChanges($availability->scope, $slotLastChange)
        ) {
            $availability['processingNote'][] = 'outdated: scope change';
            return true;
        }
        if ($formerChange->hasOutdatedDayoff()) {
            $availability['processingNote'][] = 'outdated: dayoff change';
            return true;
        }
        // Be aware, that last slot change and current time might differ serval days
        //  if the rebuild fails in some way
        if (
            1
            // First check if the bookable end date on current time was already calculated on last slot change
            && !$formerChange->hasBookableDateTime($proposedChange->getLastBookableDateTime())
            // Second check if between last slot change and current time could be a bookable slot
            && (
                (
                    !$formerChange->isOpenedOnLastBookableDay()
                    && $proposedChange->hasBookableDateTimeAfter($formerChange->getLastBookableDateTime())
                )
                // if calculation already happened the day before, check if lastChange time was before opening
                || (
                    $formerChange->isOpenedOnLastBookableDay()
                    && (
                        !$formerChange->isTimeOpenedOnLastBookableDay()
                        || $proposedChange->hasBookableDateTimeAfter(
                            $formerChange->getLastBookableDateTime()->modify('+1day 00:00:00')
                        )
                    )
                )
            )
            // Check if daytime is after booking start time if bookable end of now is calculated
            && (
                !$proposedChange->isOpenedOnLastBookableDay()
                || $proposedChange->isTimeOpenedOnLastBookableDay()
            )
        ) {
            $availability['processingNote'][] = 'outdated: new slots required';
            return true;
        }
        if (
            $availability->getBookableStart($slotLastChange) != $availability->getBookableStart($now)
            // First check, if bookable start from lastChange was not included in bookable time from now
            && !$availability->hasDate($availability->getBookableStart($slotLastChange), $now)
            // Second check, if availability had a bookable time on lastChange before bookable start from now
            && $availability->hasDateBetween(
                $availability->getBookableStart($slotLastChange),
                $availability->getBookableStart($now),
                $slotLastChange
            )
        ) {
            $availability['processingNote'][] = 'outdated: slots invalidated by bookable start';
            return true;
        }
        $availability['processingNote'][] = 'not outdated';
        return false;
    }

    public function writeCalculatedSlots(AvailabilityEntity $availability, bool $checkConfigOnSave = false): void
    {
        $preference = $checkConfigOnSave ? 'calculateSlotsOnSave' : 'calculateSlotsOnDemand';
        $config = (new Config())->readEntity();
        if (in_array(getenv('ZMS_ENV'), explode(',', $config->getPreference('availability', $preference)))) {
            $this->writeByAvailability($availability, \App::$now);
            (new CalculateSlots(\App::DEBUG))->writePostProcessingByScope($availability->scope, \App::$now);
        }
    }

    /**
     * @return bool TRUE if there were changes on slots
     */
    public function writeByAvailability(
        \BO\Zmsentities\Availability $availability,
        \DateTimeInterface $now,
        ?\DateTimeInterface $slotLastChange = null
    ) {
        $now = \BO\Zmsentities\Helper\DateTime::create($now);
        $calculateSlotsUntilDate = \BO\Zmsentities\Helper\DateTime::create($now)
            ->modify('+' . self::MAX_DAYS_OF_SLOT_CALCULATION . ' days');
        if (!$slotLastChange) {
            $slotLastChange = $this->readLastChangedTimeByAvailability($availability);
        }
        $lastGeneratedSlotDate = $this->getLastGeneratedSlotDate($availability);
        $oldestSlotVersion = $this->getOldestSlotVersionByAvailability($availability);
        $availability['processingNote'][] = 'lastchange=' . $slotLastChange->format('c');
        if (!$this->isAvailabilityOutdated($availability, $now, $slotLastChange, $oldestSlotVersion)) {
            return false;
        }
        $startDate = $availability->getBookableStart($now)->modify('00:00:00');
        $stopDate = $availability->getBookableEnd($now);
        $generateNew = empty($lastGeneratedSlotDate) || $availability->version > $oldestSlotVersion;
        (new \BO\Zmsbackend\Availability\Service\Availability())->readLock($availability->id);
        $cancelledSlots = 0;
        $cancelledSlots += $this->fetchAffected(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_CANCEL_AVAILABILITY_BEFORE_BOOKABLE, [
            'availabilityID' => $availability->id,
            'providedDate' => $startDate->format('Y-m-d')
        ]);
        // Cancel slots only if previously generated beyond new bookable end
        if ($lastGeneratedSlotDate && $lastGeneratedSlotDate->getTimestamp() > $stopDate->getTimestamp()) {
            $cancelledSlots += $this->fetchAffected(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_CANCEL_AVAILABILITY_AFTER_BOOKABLE, [
                'availabilityID' => $availability->id,
                'providedDate' => $stopDate->format('Y-m-d')
            ]);
        }
        if ($generateNew) {
            $cancelledSlots += $this->fetchAffected(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_CANCEL_AVAILABILITY, [
                'availabilityID' => $availability->id,
            ]);

            if (!$availability->withData(['bookable' => ['startInDays' => 0]])->hasBookableDates($now)) {
                $availability['processingNote'][] = "cancelled $cancelledSlots slots: availability not bookable ";
                return ($cancelledSlots > 0) ? true : false;
            }

            $scope = $availability->scope;
            \App::$log->info('availability: ', [
                'generate_new' => $generateNew,
                'scope_id' => is_object($scope) && isset($scope->id) ? (int) $scope->id : null,
                'availability_id' => (int) $availability->id,
                'cancelledSlots' => $cancelledSlots
            ]);

            $availability['processingNote'][] = "cancelled $cancelledSlots slots";
        } elseif ($cancelledSlots > 0) {
            $availability['processingNote'][] = "cancelled $cancelledSlots slots";
        }

        $slotlist = $availability->getSlotList();
        $slotlistIntern = $slotlist->withValueFor('public', 0);
        $time = $now->modify('00:00:00');
        if (!$generateNew) {
            $time = $lastGeneratedSlotDate->modify('+1 day')->modify('00:00:00');
        }
        $days = [];
        do {
            if ($availability->withData(['bookable' => ['startInDays' => 0]])->hasDate($time, $now)) {
                $days[] = [
                    'time' => $time,
                    'slotlist' => ($time->getTimestamp() < $startDate->getTimestamp()) ? $slotlistIntern : $slotlist,
                ];
            }
            $time = $time->modify('+1day');
        } while ($time->getTimestamp() <= $stopDate->getTimestamp() && $time->getTimestamp() < $calculateSlotsUntilDate->getTimestamp());

        $status = $this->writeSlotLists($days, $availability);

        return $status || (isset($cancelledSlots) && $cancelledSlots > 0);
    }

    public function writeByScope(\BO\Zmsentities\Scope $scope, \DateTimeInterface $now): \BO\Zmsentities\Collection\AvailabilityList
    {
        $slotLastChange = $this->readLastChangedTimeByScope($scope);
        $availabilityList = (new \BO\Zmsbackend\Availability\Service\Availability())
            ->readAvailabilityListByScope($scope, 0, $slotLastChange->modify('-1 day'))
            ;
        $updatedList = new \BO\Zmsentities\Collection\AvailabilityList();
        foreach ($availabilityList as $availability) {
            $availability->scope = clone $scope; //dayoff is required
            $availabilityStarted = microtime(true);
            $changed = $this->writeByAvailability($availability, $now);
            \App::$log->info($changed ? 'Updated availability' : 'Availability unchanged', [
                'scope_id' => (int) $scope->id,
                'availability_id' => (int) $availability->id,
                'duration_seconds' => round(microtime(true) - $availabilityStarted, 2),
                'changed' => $changed,
                'reason' => $availability['processingNote'] ?? [],
            ]);
            if ($changed) {
                $updatedList->addEntity($availability);
            }
        }
        return $updatedList;
    }

    /**
     * Write every open day in a few statements.
     * A day whose stored times already match keeps its ancestor rows.
     * Days that need a new chain are written together: level 1 is the slot itself,
     * higher levels are the earlier slots that day, at most 96.
     *
     * @param list<array{time: \DateTimeInterface, slotlist: Collection}> $days
     */
    private function writeSlotLists(array $days, AvailabilityEntity $availability): bool
    {
        $createdAt = time();
        $slotRepository = new \BO\Zmsbackend\Slot\Repository\Slot(\BO\Zmsbackend\Query\Base::INSERT);
        $prepared = [];
        foreach ($days as $day) {
            $rows = [];
            foreach ($day['slotlist'] as $slot) {
                $slot = clone $slot;
                $slot->status = 'free';
                $values = $slotRepository->reverseEntityMapping($slot, $availability, $day['time']);
                $values['createTimestamp'] = $createdAt;
                $rows[] = $values;
            }
            if ($rows !== []) {
                $prepared[] = ['time' => $day['time'], 'rows' => $rows];
            }
        }
        if ($prepared === []) {
            return false;
        }

        $storedByDay = $this->readSlotIdsBetween(
            $availability,
            $prepared[0]['time'],
            $prepared[array_key_last($prepared)]['time']
        );
        $updates = [];
        $inserts = [];
        $added = [];
        $unchanged = [];
        foreach ($prepared as $day) {
            $dateKey = $day['time']->format('Y-m-d');
            $stored = $storedByDay[$dateKey] ?? [];
            $clocks = [];
            foreach ($day['rows'] as $values) {
                $clock = $this->slotClock((string) $values['time']);
                $clocks[] = $clock;
                if (isset($stored[$clock])) {
                    $updates[] = \BO\Zmsbackend\Slot\Repository\Slot::packSlotRow($values, $stored[$clock]);
                } else {
                    $inserts[] = \BO\Zmsbackend\Slot\Repository\Slot::packSlotRow($values);
                    $added[$dateKey] = true;
                }
            }
            $unchanged[$dateKey] = $this->clocksMatchStored($stored, $clocks);
        }

        $this->writeExistingSlotRows($updates);
        $this->writeNewSlotRows($inserts);
        if ($inserts !== []) {
            $storedByDay = $this->readSlotIdsBetween(
                $availability,
                $prepared[0]['time'],
                $prepared[array_key_last($prepared)]['time']
            );
            foreach (array_keys($added) as $dateKey) {
                $availability['processingNote'][] = 'Added ' . $dateKey;
            }
        }

        $ancestorChains = [];
        foreach ($prepared as $day) {
            $dateKey = $day['time']->format('Y-m-d');
            if ($unchanged[$dateKey]) {
                continue;
            }
            $stored = $storedByDay[$dateKey] ?? [];
            $orderedSlotIds = [];
            foreach ($day['rows'] as $values) {
                $clock = $this->slotClock((string) $values['time']);
                if (!isset($stored[$clock])) {
                    throw new \RuntimeException('Slot calculation did not store every slot for ' . $dateKey);
                }
                $orderedSlotIds[] = $stored[$clock];
            }
            $ancestorChains[] = ['date' => $dateKey, 'slotIds' => $orderedSlotIds];
        }
        $this->writeAncestorChains($ancestorChains);

        return true;
    }

    /**
     * @return array<string, array<string, int>> date => clock time => slotID, first row wins when a time is stored twice
     */
    private function readSlotIdsBetween(
        AvailabilityEntity $availability,
        \DateTimeInterface $from,
        \DateTimeInterface $to
    ): array {
        $scope = $availability->scope;
        $rows = $this->fetchAll(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_SLOTS_IN_RANGE, [
            'scopeID' => $scope instanceof ScopeEntity ? (int) $scope->id : (int) ($scope['id'] ?? 0),
            'availabilityID' => $availability->id,
            'yearFrom' => $from->format('Y'),
            'yearTo' => $to->format('Y'),
        ]);
        $fromKey = $from->format('Y-m-d');
        $toKey = $to->format('Y-m-d');
        $byDay = [];
        foreach ($rows as $row) {
            $dateKey = sprintf('%04d-%02d-%02d', $row['year'], $row['month'], $row['day']);
            if ($dateKey < $fromKey || $dateKey > $toKey) {
                continue;
            }
            $clock = $this->slotClock((string) $row['time']);
            if (!isset($byDay[$dateKey][$clock])) {
                $byDay[$dateKey][$clock] = (int) $row['slotID'];
            }
        }

        return $byDay;
    }

    /**
     * @param array<string, int> $stored
     * @param list<string> $clocks
     */
    private function clocksMatchStored(array $stored, array $clocks): bool
    {
        if (count($stored) !== count($clocks)) {
            return false;
        }
        foreach ($clocks as $clock) {
            if (!isset($stored[$clock])) {
                return false;
            }
        }

        return true;
    }

    private function slotClock(string $time): string
    {
        $parts = explode(':', $time);

        return sprintf('%02d:%02d:%02d', (int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0));
    }

    /**
     * @param list<list<int|string>> $rows slotID plus SLOT_WRITE_COLUMNS
     */
    private function writeExistingSlotRows(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $statement = \BO\Zmsbackend\Slot\Repository\Slot::upsertSlotRowsSql();
        $this->writeChunks($statement['prefix'], $statement['suffix'], $rows);
    }

    /**
     * @param list<list<int|string>> $rows slot columns, without slotID
     */
    private function writeNewSlotRows(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $statement = \BO\Zmsbackend\Slot\Repository\Slot::insertSlotRowsSql();
        $this->writeChunks($statement['prefix'], $statement['suffix'], $rows);
    }

    /**
     * One chain for every day that changed. The pairs match the old per-slot loop.
     *
     * @param list<array{date: string, slotIds: list<int>}> $days
     */
    private function writeAncestorChains(array $days): void
    {
        if ($days === []) {
            return;
        }
        $repository = \BO\Zmsbackend\Slot\Repository\Slot::class;
        $this->perform($repository::QUERY_CREATE_CALC_SLOT_ORDER);
        $this->perform($repository::QUERY_DELETE_CALC_SLOT_ORDER);
        $slotOrderRows = [];
        foreach ($days as $day) {
            $sequence = 1;
            foreach ($day['slotIds'] as $slotId) {
                $slotOrderRows[] = [$day['date'], $sequence, $slotId];
                $sequence++;
            }
        }
        $this->writeChunks($repository::QUERY_INSERT_CALC_SLOT_ORDER, '', $slotOrderRows);
        $this->perform($repository::QUERY_DELETE_HIERA_FOR_CALC_ORDER);
        $maximumEarlierSlots = self::MAX_SLOTS - 1;
        $this->perform($repository::insertAncestorChainsSql($maximumEarlierSlots));
        $this->perform($repository::QUERY_DELETE_CALC_SLOT_ORDER);
    }

    /**
     * @param list<list<int|string>> $rows
     */
    private function writeChunks(string $sql, string $suffix, array $rows): void
    {
        foreach (\BO\Zmsbackend\Slot\Repository\Slot::chunkedStatements($sql, $suffix, $rows) as $statement) {
            $this->perform($statement['sql'], $statement['parameters']);
        }
    }

    public function readLastChangedTime(): \DateTimeImmutable
    {
        $last = $this->fetchRow(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_LAST_CHANGED
        );
        if (!$last['dateString']) {
            $last['dateString'] = '1970-01-01 12:00';
        }
        return new \DateTimeImmutable($last['dateString'] . \BO\Zmsbackend\Connection\Select::$connectionTimezone);
    }

    public function readLastChangedTimeByScope(ScopeEntity $scope): \DateTimeImmutable
    {
        $last = $this->fetchRow(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_LAST_CHANGED_SCOPE,
            [
                'scopeID' => $scope->id,
            ]
        );
        if (!$last['dateString']) {
            $last['dateString'] = '1970-01-01 12:00';
        }
        return new \DateTimeImmutable($last['dateString'] . \BO\Zmsbackend\Connection\Select::$connectionTimezone);
    }

    public function readLastChangedTimeByAvailability(AvailabilityEntity $availabiliy): \DateTimeImmutable
    {
        $last = $this->fetchRow(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_LAST_CHANGED_AVAILABILITY,
            [
                'availabilityID' => $availabiliy->id,
            ]
        );
        if (!$last['dateString']) {
            $last['dateString'] = '1970-01-01 12:00';
        }
        return new \DateTimeImmutable($last['dateString'] . \BO\Zmsbackend\Connection\Select::$connectionTimezone);
    }

    public function updateSlotProcessMapping(int|string|null $scopeID = null, ?\DateTimeInterface $now = null): int
    {
        $sql = \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_MISSING_PROCESS;
        $params = [];
        if ($now !== null) {
            $sql .= \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_MISSING_PROCESS_FROM_DATE;
            $params['fromDate'] = \DateTimeImmutable::createFromInterface($now)->modify('-1 day')->format('Y-m-d');
        }
        if ($scopeID) {
            $sql .= \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_MISSING_PROCESS_BY_SCOPE;
            $params['scopeID'] = $scopeID;
        }
        $processIdList = $this->fetchAll($sql, $params);
        // Map main processes first, so following processes can take the availability of their main process
        usort($processIdList, fn($left, $right) => [(int) $left['istFolgeterminvon'] > 0, (int) $left['BuergerID']]
            <=> [(int) $right['istFolgeterminvon'] > 0, (int) $right['BuergerID']]);
        foreach ($processIdList as $process) {
            $this->writeSlotProcessMappingFor($process['BuergerID']);
        }

        return count($processIdList);
    }

    public function deleteSlotProcessOnSlot(int|string|null $scopeID = null): void
    {
        if ($scopeID) {
            $this->perform(
                \BO\Zmsbackend\Slot\Repository\Slot::QUERY_DELETE_SLOT_PROCESS_CANCELLED
                . \BO\Zmsbackend\Slot\Repository\Slot::QUERY_DELETE_SLOT_PROCESS_CANCELLED_BY_SCOPE,
                ['scopeID' => $scopeID]
            );
        } else {
            $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_DELETE_SLOT_PROCESS_CANCELLED, []);
        }
    }

    public function deleteSlotProcessOnProcess(int|string|null $scopeID = null): int
    {
        $params = [];
        if ($scopeID) {
            $params['scopeID'] = $scopeID;
        }
        // Delete the stale link only. A slot that still belongs to the appointment stays mapped.
        return $this->fetchAffected(
            \BO\Zmsbackend\Slot\Repository\Slot::deleteStaleSlotProcessSql((bool) $scopeID),
            $params
        );
    }

    /**
     * Map every booked step once. Prefer the chosen availability and continue in other opening sections
     * where it no longer provides slots, without counting overlapping availabilities twice.
     *
     * @param int|null $availabilityId availability already chosen (and locked) by the reservation, otherwise the
     *        availability is chosen like in readAvailabilityByAppointment()
     */
    public function writeSlotProcessMappingFor(string|int $processId, ?int $availabilityId = null): static
    {
        $process = $this->fetchRow(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_PROCESS_FOR_SLOT_MAPPING, [
            'processId' => $processId,
        ]);
        if (!$process) {
            return $this;
        }
        $mainProcessId = (int) $process['istFolgeterminvon'];
        if ($mainProcessId > 0) {
            $mainAvailabilityId = $this->readMappedAvailabilityId($mainProcessId);
            if ($mainAvailabilityId) {
                $this->deleteSlotProcessMappingFor($process['BuergerID']);
                $this->writeSlotProcessMappingForAvailability($process['BuergerID'], $mainAvailabilityId);
                return $this;
            }
            $mainProcess = $this->fetchRow(
                \BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_PROCESS_FOR_SLOT_MAPPING,
                ['processId' => $mainProcessId]
            );
            $process = $mainProcess ? $mainProcess : $process;
        }
        $this->writeSlotProcessMappingForProcessGroup($process, $availabilityId);
        return $this;
    }

    /**
     * @param array<string, mixed> $mainProcess row of QUERY_SELECT_PROCESS_FOR_SLOT_MAPPING
     */
    protected function writeSlotProcessMappingForProcessGroup(array $mainProcess, ?int $availabilityId = null): void
    {
        $processIdList = [$mainProcess['BuergerID']];
        if ((int) $mainProcess['istFolgeterminvon'] === 0) {
            $following = $this->fetchAll(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_FOLLOWING_PROCESS_IDS, [
                'processId' => $mainProcess['BuergerID'],
            ]);
            foreach ($following as $row) {
                $processIdList[] = $row['BuergerID'];
            }
        }
        // Remove existing mappings first, so the group does not count against its own capacity
        foreach ($processIdList as $processId) {
            $this->deleteSlotProcessMappingFor($processId);
        }
        if (!$mainProcess['Datum'] || str_starts_with((string) $mainProcess['Datum'], '0000')) {
            return;
        }
        if ($availabilityId === null) {
            $slotCount = max(1 + (int) $mainProcess['hatFolgetermine'], count($processIdList));
            $dateTime = new \DateTimeImmutable($mainProcess['Datum'] . ' ' . $mainProcess['Uhrzeit']);
            $appointment = new \BO\Zmsentities\Appointment([
                'date' => $dateTime->getTimestamp(),
                'scope' => ['id' => (int) $mainProcess['StandortID']],
                'slotCount' => $slotCount,
            ]);
            $availabilityList = (new \BO\Zmsbackend\Availability\Service\Availability())
                ->readListByAppointment($appointment);
            // The booking already exists, so it is mapped even if it does not fit completely
            $requiredSlots = static::getRequiredSlotsByAvailability(
                $availabilityList,
                $appointment,
                $slotCount,
                false,
                true
            );
            $availabilityId = $this->readPreferredAvailabilityId(
                (int) $mainProcess['StandortID'],
                $dateTime,
                $requiredSlots,
                static::getSlotTypeForMapping($mainProcess)
            );
        }
        if ($availabilityId === null) {
            return;
        }
        foreach ($processIdList as $processId) {
            $this->writeSlotProcessMappingForAvailability($processId, $availabilityId);
        }
    }

    /**
     * Capacity type of an existing booking. The default client is public by column default and is shared by
     * admin bookings and bookings without their own client key, so its access level does not describe them.
     *
     * @param array<string, mixed> $process row of QUERY_SELECT_PROCESS_FOR_SLOT_MAPPING
     */
    public static function getSlotTypeForMapping(array $process): string
    {
        $isOwnApiClient = (int) ($process['apiClientID'] ?? 0) > static::DEFAULT_API_CLIENT_ID;
        $accessLevel = (string) ($process['accesslevel'] ?? '');
        return ($isOwnApiClient && $accessLevel !== '') ? $accessLevel : 'intern';
    }

    protected function writeSlotProcessMappingForAvailability(string|int $processId, int $availabilityId): void
    {
        $this->deleteSlotProcessMappingFor($processId);
        $candidates = $this->fetchAll(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_SLOT_PROCESS_CANDIDATES, [
            'processId' => $processId,
            'availabilityId' => $availabilityId,
        ]);
        $this->writeSlotProcessMappingForSlots($processId, static::selectProcessSlotIds($candidates, $availabilityId));
    }

    /** @param list<int> $slotIds */
    public function writeSlotProcessMappingForSlots(string|int $processId, array $slotIds): void
    {
        $rows = array_map(static fn (int $slotId) => [$slotId, $processId], $slotIds);
        $this->writeChunks(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_INSERT_SLOT_PROCESS, '', $rows);
    }

    /**
     * @param list<array<string, mixed>> $candidates ordered by date, time, availability duration and id
     * @return list<int>
     */
    private static function selectProcessSlotIds(array $candidates, int $availabilityId): array
    {
        $byTime = [];
        foreach ($candidates as $slot) {
            $time = implode('-', [$slot['year'], $slot['month'], $slot['day'], $slot['time']]);
            $byTime[$time][(int) $slot['availabilityID']] = $slot;
        }
        $selected = [];
        $previousId = $availabilityId;
        foreach ($byTime as $slots) {
            $free = array_filter($slots, static fn (array $slot) => (int) $slot['confirmed'] < (int) $slot['intern']);
            // Keep the chosen resource even if full: existing overbookings must still consume capacity.
            $slot = $slots[$availabilityId] ?? $free[$previousId]
                ?? (reset($free) ?: ($slots[$previousId] ?? reset($slots)));
            $selected[] = (int) $slot['slotID'];
            $previousId = (int) $slot['availabilityID'];
        }
        return $selected;
    }

    public function readMappedAvailabilityId($processId): ?int
    {
        $row = $this->fetchRow(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_MAPPED_AVAILABILITY_BY_PROCESS, [
            'processId' => $processId,
        ]);
        return $row ? (int) $row['availabilityID'] : null;
    }

    public function deleteSlotProcessMappingFor(string|int $processId): static
    {
        $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_DELETE_SLOT_PROCESS_ID, [
            'processId' => $processId,
        ]);
        return $this;
    }

    public function reassignSlotProcessMapping(string|int $oldProcessId, string|int $newProcessId): void
    {
        $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_REASSIGN_SLOT_PROCESS, [
            'oldProcessId' => $oldProcessId,
            'newProcessId' => $newProcessId,
        ]);
    }

    public function writeCanceledByTimeAndScope(\DateTimeInterface $dateTime, \BO\Zmsentities\Scope $scope): bool
    {
        $status = $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_UPDATE_SLOT_MISSING_AVAILABILITY_BY_SCOPE, [
            'dateString' => $dateTime->format('Y-m-d'),
            'scopeID' => $scope->id,
        ]);

        return $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_CANCEL_SLOT_OLD_BY_SCOPE, [
            'year' => $dateTime->format('Y'),
            'month' => $dateTime->format('m'),
            'day' => $dateTime->format('d'),
            'time' => $dateTime->format('H:i:s'),
            'scopeID' => $scope->id,
        ]) && $status;
    }

    public function writeCanceledByTime(\DateTimeInterface $dateTime): bool
    {
        $status = $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_UPDATE_SLOT_MISSING_AVAILABILITY, [
            'dateString' => $dateTime->format('Y-m-d'),
        ]);
        return $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_CANCEL_SLOT_OLD, [
            'year' => $dateTime->format('Y'),
            'month' => $dateTime->format('m'),
            'day' => $dateTime->format('d'),
            'time' => $dateTime->format('H:i:s'),
        ]) && $status;
    }

    public function deleteSlotsOlderThan(\DateTimeInterface $dateTime): bool
    {
        $status = $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_DELETE_SLOT_OLD, [
            'year' => $dateTime->format('Y'),
            'month' => $dateTime->format('m'),
            'day' => $dateTime->format('d'),
        ]);
        $status = ($status && $this->perform(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_DELETE_SLOT_HIERA));
        return $status;
    }

    /**
     * This function is for debugging
     */
    public function readRowsByScopeAndDate(
        \BO\Zmsentities\Scope $scope,
        \DateTimeInterface $dateTime
    ) {
        $list = $this->fetchAll(\BO\Zmsbackend\Slot\Repository\Slot::QUERY_SELECT_BY_SCOPE_AND_DAY, [
            'year' => $dateTime->format('Y'),
            'month' => $dateTime->format('m'),
            'day' => $dateTime->format('d'),
            'scopeID' => $scope->id,
        ]);
        return $list;
    }

    public function writeOptimizedSlotTables(): bool
    {
        $queries = [
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_OPTIMIZE_SLOT,
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_OPTIMIZE_SLOT_HIERA,
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_OPTIMIZE_SLOT_PROCESS,
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_OPTIMIZE_PROCESS,
        ];

        $status = true;
        foreach ($queries as $query) {
            try {
                $status = $status && $this->perform($query);
            } catch (\PDOException $e) {
                \App::$log->error("Failed to optimize table with query: $query. Error: " . $e->getMessage(), [
                    'scope_id' => null,
                    'availability_id' => null,
                ]);

                return false;
            }
        }

        return $status;
    }

    private function getLastGeneratedSlotDate(AvailabilityEntity $availability): \DateTimeImmutable|null
    {
        $last = $this->fetchRow(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_LAST_IN_AVAILABILITY,
            [
                'availabilityID' => $availability->id,
            ]
        );

        if (!isset($last['dateString'])) {
            return null;
        }

        return new \DateTimeImmutable($last['dateString'] . \BO\Zmsbackend\Connection\Select::$connectionTimezone);
    }

    private function getOldestSlotVersionByAvailability(AvailabilityEntity $availability)
    {
        $last = $this->fetchRow(
            \BO\Zmsbackend\Slot\Repository\Slot::QUERY_OLDEST_VERSION_IN_AVAILABILITY,
            [
                'availabilityID' => $availability->id,
            ]
        );

        return $last['version'] ?? 1;
    }
}
