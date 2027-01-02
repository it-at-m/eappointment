<?php

namespace BO\Zmsbackend\Process\Service;

use BO\Zmsbackend\Process\Repository\ProcessStatusFree as Repository;
use BO\Zmsentities\Collection\DayList;
use BO\Zmsentities\Day;
use BO\Zmsentities\Process as Entity;
use BO\Zmsentities\Collection\ProcessList as Collection;

/**
 * @SuppressWarnings(Coupling)
 */
class ProcessStatusFree extends Process
{
    /**
     * @return (\BO\Zmsbackend\Day\Service\Day|\BO\Zmsentities\Calendar|array)[]
     *
     */
    private function prepareCalendarAndDays(
        \BO\Zmsentities\Calendar $calendar,
        \DateTimeInterface $now,
        int|null $slotsRequired = null
    ): array {
        $calendar = (new \BO\Zmsbackend\Calendar\Service\Calendar())->readResolvedEntity($calendar, $now, true);
        $dayquery = new \BO\Zmsbackend\Day\Service\Day();
        $dayquery->writeTemporaryScopeList($calendar, $slotsRequired);

        return [$calendar, $dayquery, $this->buildDaysList($calendar)];
    }

    private function buildDaysList(\BO\Zmsentities\Calendar $calendar): array
    {
        $selectedDate = $calendar->getFirstDay();
        $days = [$selectedDate];
        if ($calendar->getLastDay(false)) {
            $days = [];
            while ($selectedDate <= $calendar->getLastDay(false)) {
                $days[] = $selectedDate;
                $selectedDate = $selectedDate->modify('+1 day');
            }
        }

        return $days;
    }

    /**
     * Prefer concrete days already on the calendar (e.g. bookable days only).
     * Falls back to the full firstDay→lastDay range when no days are set.
     */
    private function buildDaysListFromCalendarDays(\BO\Zmsentities\Calendar $calendar): array
    {
        if (!isset($calendar->days) || count($calendar->days) < 1) {
            return $this->buildDaysList($calendar);
        }

        $daysByDate = [];
        foreach ($calendar->days as $day) {
            if (!$day instanceof \BO\Zmsentities\Day) {
                $day = new \BO\Zmsentities\Day($day);
            }
            $dateTime = $day->toDateTime();
            $daysByDate[$dateTime->format('Y-m-d')] = $dateTime;
        }

        if ($daysByDate === []) {
            return $this->buildDaysList($calendar);
        }

        ksort($daysByDate);

        return array_values($daysByDate);
    }

    public function readMinimalFreeProcessesFromCalendar(
        \BO\Zmsentities\Calendar $calendar,
        string $slotType = 'public',
        ?int $slotsRequired = null,
        bool $groupData = false
    ): array {
        $days = $this->buildDaysListFromCalendarDays($calendar);
        if ($days === []) {
            return [];
        }

        $processData = $this->getProcessDataHandle(
            $days,
            $slotType,
            $slotsRequired,
            $groupData,
            true
        );

        $processInfos = [];
        while ($item = $processData->fetch(\PDO::FETCH_ASSOC)) {
            $processInfo = $this->extractProcessInfo($item, $calendar);
            if ($processInfo) {
                $processInfos[] = $processInfo;
            }
        }

        $processData->closeCursor();

        return $this->deduplicateWithRoundRobin($processInfos);
    }

    private function getProcessDataHandle(
        array $days,
        string $slotType,
        int|null $slotsRequired,
        bool $groupData,
        bool $useAvailabilityQuery = false,
        ?\DateTimeInterface $appointmentTime = null
    ) {
        $query = $useAvailabilityQuery
            ? \BO\Zmsbackend\Process\Repository\ProcessStatusFree::QUERY_SELECT_PROCESSLIST_DAYS_AVAILABILITY
            : \BO\Zmsbackend\Process\Repository\ProcessStatusFree::QUERY_SELECT_PROCESSLIST_DAYS;

        $condition = \BO\Zmsbackend\Process\Repository\ProcessStatusFree::buildDaysCondition($days);
        $params = [
            'slotType' => $slotType,
            'forceRequiredSlots' =>
                ($slotsRequired === null || $slotsRequired < 1) ? 1 : intval($slotsRequired),
        ];
        if ($appointmentTime !== null) {
            // Reserving only needs to verify the requested time, not every slot on that day.
            $condition .= ' AND s.time = :appointmentTime';
            $params['appointmentTime'] = $appointmentTime->format('H:i:s');
        }

        return $this->fetchHandle(
            sprintf($query, $condition)
            . ($groupData ? \BO\Zmsbackend\Process\Repository\ProcessStatusFree::GROUPBY_SELECT_PROCESSLIST_DAY : ''),
            $params
        );
    }

    public function readFreeDates(
        \BO\Zmsentities\Calendar $calendar,
        \DateTimeInterface $now,
        int $slotsRequired,
        bool $includeFullDays = false
    ): DayList {
        $today = $now->format('Y-m-d');
        $currentTime = $now->format('H:i:s');
        $dayList = new DayList();
        if ($calendar->getLastDay()->format('Y-m-d') < $today) {
            return $dayList;
        }

        [, $dayQuery, $days] = $this->prepareCalendarAndDays($calendar, $now, $slotsRequired);
        $days = array_filter($days, static fn ($day) => $day->format('Y-m-d') >= $today);
        $condition = Repository::buildDaysCondition($days);
        $rows = $this->fetchAll(
            sprintf(Repository::QUERY_SELECT_FREE_DATES, $condition),
            [
                'slotType' => 'intern',
                'forceRequiredSlots' => max(1, $slotsRequired),
            ]
        );

        $dayStatuses = [];
        foreach ($rows as $row) {
            $date = sprintf('%04d-%02d-%02d', $row['year'], $row['month'], $row['day']);
            if ($date !== $today || $row['lastTime'] > $currentTime) {
                $dayStatuses[$date] = Day::BOOKABLE;
            }
        }

        $missingDays = array_filter($days, static fn ($day) => !isset($dayStatuses[$day->format('Y-m-d')]));
        if ($slotsRequired !== 1 && $missingDays !== []) {
            foreach ((new SplitInternalSlots())->readPlans($missingDays, $slotsRequired) as $plan) {
                [$date, $time] = explode(' ', $plan['appointments__0__date']);
                $date = sprintf('%04d-%02d-%02d', ...explode('-', $date));
                if ($date !== $today || $time > $currentTime) {
                    $dayStatuses[$date] = Day::BOOKABLE;
                }
            }
        }

        if ($includeFullDays) {
            $dayStatuses += $this->readFullDates($missingDays, $today, $currentTime);
        }
        foreach ($days as $day) {
            $status = $dayStatuses[$day->format('Y-m-d')] ?? null;
            if ($status !== null) {
                $dayList->addEntity((new Day(['status' => $status]))->setDateTime($day));
            }
        }
        // Keep calendarscope available until all queries have finished.
        unset($dayQuery);
        return $dayList;
    }

    /** @return array<string, string> */
    private function readFullDates(array $days, string $today, string $currentTime): array
    {
        if ($days === []) {
            return [];
        }

        $condition = Repository::buildDaysCondition($days);
        $fullDates = [];
        foreach ($this->fetchAll(sprintf(Repository::QUERY_SELECT_SCHEDULED_INTERNAL_DATES, $condition)) as $row) {
            $date = sprintf('%04d-%02d-%02d', $row['year'], $row['month'], $row['day']);
            if ($date !== $today || $row['lastTime'] > $currentTime) {
                $fullDates[$date] = Day::FULL;
            }
        }
        return $fullDates;
    }

    public function readFreeProcesses(
        \BO\Zmsentities\Calendar $calendar,
        \DateTimeInterface $now,
        string $slotType = 'public',
        int|null $slotsRequired = null,
        bool $groupData = false,
        ?\DateTimeInterface $appointmentTime = null
    ): Collection {
        list($calendar, $dayquery, $days) = $this->prepareCalendarAndDays($calendar, $now, $slotsRequired);
        $processList = $this->readPreparedFreeProcesses(
            $calendar,
            $days,
            $slotType,
            $slotsRequired,
            $groupData,
            $appointmentTime
        );
        unset($dayquery);
        return $processList;
    }

    private function readPreparedFreeProcesses(
        \BO\Zmsentities\Calendar $calendar,
        array $days,
        string $slotType,
        int|null $slotsRequired,
        bool $groupData,
        ?\DateTimeInterface $appointmentTime
    ): Collection {
        $processList = new Collection();
        $scopeList = [];
        foreach ($this->readClassicFreeProcessRows($days, $slotType, $slotsRequired, $groupData, $appointmentTime) as $item) {
            $process = new \BO\Zmsentities\Process($item);
            $process->requests = $calendar->requests;
            $process->appointments->getFirst()->setDateByString(
                $process->appointments->getFirst()->date,
                'Y-m-d H:i:s'
            );

            if (! isset($scopeList[$process->scope->id])) {
                $scopeList[$process->scope->id] = $calendar->scopes->getEntity($process->scope->id);
            }

            $process->scope = $scopeList[$process->scope->id];
            $process->queue['withAppointment'] = 1;
            $process->appointments->getFirst()->scope = $process->scope;
            $processList->addEntity($process);
        }
        return $processList;
    }

    private function readClassicFreeProcessRows(
        array $days,
        string $slotType,
        ?int $slotsRequired,
        bool $groupData,
        ?\DateTimeInterface $appointmentTime = null
    ): iterable {
        $includeSplitSlots = $slotType === 'intern' && $appointmentTime === null && $slotsRequired !== 1;
        $regularStarts = [];
        $handle = $this->getProcessDataHandle($days, $slotType, $slotsRequired, $groupData, false, $appointmentTime);
        while ($row = $handle->fetch(\PDO::FETCH_ASSOC)) {
            if ($includeSplitSlots) {
                $regularStarts[$row['scope__id']][$row['appointments__0__date']] = true;
            }
            yield $row;
        }
        $handle->closeCursor();

        // Prefer regular bookings; offer split capacity only where there is no regular start.
        if ($includeSplitSlots) {
            foreach ((new SplitInternalSlots())->readPlans($days, $slotsRequired) as $plan) {
                if (!isset($regularStarts[$plan['scope__id']][$plan['appointments__0__date']])) {
                    unset($plan['slotIds']);
                    yield $plan;
                }
            }
        }
    }

    public function readFreeProcessesMinimalDeduplicated(
        \BO\Zmsentities\Calendar $calendar,
        \DateTimeInterface $now,
        string $slotType = 'public',
        ?int $slotsRequired = null,
        bool $groupData = false
    ): array {
        list($calendar, $dayquery, $days) = $this->prepareCalendarAndDays($calendar, $now, $slotsRequired);
        $processInfos = [];
        foreach ($this->readClassicFreeProcessRows($days, $slotType, $slotsRequired, $groupData) as $item) {
            $processInfo = $this->extractProcessInfo($item, $calendar);
            if ($processInfo) {
                $processInfos[] = $processInfo;
            }
        }

        unset($dayquery);

        return $this->deduplicateWithRoundRobin($processInfos);
    }

    /**
     * Keep one free process per round-robin group + timestamp.
     *
     * Default group is the provider id. When provider.data.sharedBookingOfficeIds
     * is set, all peer providers share one group so the same wall-clock slot is
     * offered once and successive timeslots round-robin across eligible scopes
     * of every peer (ZMSKVR-1046). Scopes that cannot fit the slot never appear
     * here, so fall-through is preserved.
     *
     * @param array<int, array<string, mixed>> $processInfos
     * @return array<int, array<string, mixed>>
     */
    private function deduplicateWithRoundRobin(array $processInfos): array
    {
        // Composite key: round-robin group (provider or shared-office set) + slot timestamp.
        $candidatesByGroupTimestampKey = [];
        $groupTimestampKeyOrder = [];
        foreach ($processInfos as $processInfo) {
            $roundRobinGroupKey = self::resolveRoundRobinGroupKey(
                (string) $processInfo['providerId'],
                $processInfo['sharedBookingOfficeIds'] ?? null
            );
            $groupTimestampKey = $roundRobinGroupKey . '_' . $processInfo['date'];
            if (!isset($candidatesByGroupTimestampKey[$groupTimestampKey])) {
                $groupTimestampKeyOrder[] = $groupTimestampKey;
                $candidatesByGroupTimestampKey[$groupTimestampKey] = [];
            }
            $candidatesByGroupTimestampKey[$groupTimestampKey][] = $processInfo;
        }

        $roundRobinIndexByGroup = [];
        $deduplicatedProcesses = [];
        foreach ($groupTimestampKeyOrder as $groupTimestampKey) {
            $candidates = self::uniqueCandidatesSortedByScopeId(
                $candidatesByGroupTimestampKey[$groupTimestampKey]
            );
            $roundRobinGroupKey = self::resolveRoundRobinGroupKey(
                (string) $candidates[0]['providerId'],
                $candidates[0]['sharedBookingOfficeIds'] ?? null
            );
            $roundRobinTimeslotIndex = $roundRobinIndexByGroup[$roundRobinGroupKey] ?? 0;
            $chosenCandidate = $candidates[
                self::pickRoundRobinIndex($roundRobinTimeslotIndex, count($candidates))
            ];
            $roundRobinIndexByGroup[$roundRobinGroupKey] = $roundRobinTimeslotIndex + 1;
            $deduplicatedProcesses[] = $this->createMinimalProcess($chosenCandidate);
        }

        return $deduplicatedProcesses;
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     * @return array<int, array<string, mixed>>
     */
    private static function uniqueCandidatesSortedByScopeId(array $candidates): array
    {
        $candidatesByScopeId = [];
        foreach ($candidates as $candidate) {
            $candidatesByScopeId[(string) $candidate['scopeId']] = $candidate;
        }
        $uniqueCandidates = array_values($candidatesByScopeId);
        usort(
            $uniqueCandidates,
            static fn (array $left, array $right): int =>
                ((int) $left['scopeId']) <=> ((int) $right['scopeId'])
        );

        return $uniqueCandidates;
    }

    /**
     * @internal Exposed for unit tests.
     * @param array<int, int|string>|null $sharedBookingOfficeIds
     */
    public static function resolveRoundRobinGroupKey(
        string $providerId,
        ?array $sharedBookingOfficeIds
    ): string {
        if (!is_array($sharedBookingOfficeIds) || $sharedBookingOfficeIds === []) {
            return $providerId;
        }

        $sortedSharedOfficeIds = array_map('intval', $sharedBookingOfficeIds);
        sort($sortedSharedOfficeIds, SORT_NUMERIC);

        return implode(',', $sortedSharedOfficeIds);
    }

    /**
     * @internal Exposed for unit tests.
     */
    public static function pickRoundRobinIndex(int $timeslotIndex, int $candidateCount): int
    {
        if ($candidateCount < 1) {
            throw new \InvalidArgumentException('candidateCount must be >= 1');
        }

        return $timeslotIndex % $candidateCount;
    }

    private function extractProcessInfo(array $item, \BO\Zmsentities\Calendar $calendar): ?array
    {
        $scopeId = $item['scope__id'] ?? null;
        $dateString = $item['appointments__0__date'] ?? null;

        if (!$scopeId || !$dateString) {
            return null;
        }

        $date = strtotime($dateString);
        if (!$date) {
            return null;
        }

        $scope = $calendar->scopes->getEntity($scopeId);
        if (!$scope) {
            return null;
        }

        $providerId = $scope->getProviderId();
        if (!$providerId) {
            return null;
        }

        $sharedBookingOfficeIds = null;
        $provider = $scope->getProvider();
        if (
            $provider
            && isset($provider->data['sharedBookingOfficeIds'])
            && is_array($provider->data['sharedBookingOfficeIds'])
            && $provider->data['sharedBookingOfficeIds'] !== []
        ) {
            $sharedBookingOfficeIds = array_map('intval', $provider->data['sharedBookingOfficeIds']);
        }

        return [
            'scopeId' => $scopeId,
            'source' => $scope->getSource(),
            'providerId' => $providerId,
            'sharedBookingOfficeIds' => $sharedBookingOfficeIds,
            'date' => $date
        ];
    }

    private function createMinimalProcess(array $processInfo): array
    {
        return [
            '$schema' => 'https://schema.berlin.de/queuemanagement/process.json',
            'scope' => [
                'id' => $processInfo['scopeId'],
                'source' => $processInfo['source'],
                'provider' => [
                    'id' => $processInfo['providerId'],
                    'source' => $processInfo['source'],
                ]
            ],
            'appointments' => [
                [
                    'date' => (string)$processInfo['date'],
                    'scope' => [
                        'id' => $processInfo['scopeId'],
                        'source' => $processInfo['source'],
                        'provider' => [
                            'id' => $processInfo['providerId'],
                            'source' => $processInfo['source'],
                        ]
                    ]
                ]
            ]
        ];
    }

    public function readReservedProcesses(int $resolveReferences = 2): Collection
    {
        $processList = new Collection();
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionAssigned()
            ->addConditionIsReserved();
        $resultData = $this->fetchList($query, new Entity());
        foreach ($resultData as $process) {
            if (2 == $resolveReferences) {
                $process->requests = (new \BO\Zmsbackend\Request\Service\Request())->readRequestByProcessId($process->id, $resolveReferences);
                $process->scope = (new \BO\Zmsbackend\Scope\Service\Scope())->readEntity($process->getScopeId(), $resolveReferences);
            }
            if ($process instanceof Entity) {
                $processList->addEntity($process);
            }
        }
        return $processList;
    }

    /**
     * Insert a new process if there are free slots
     *
     * @param \BO\Zmsentities\Process $process
     * @param \DateTimeInterface $now
     * @param String $slotType
     * @param Int $slotsRequired we cannot use process.appointments.0.slotCount, because setting slotsRequired is
     *        a priviliged operation. Just using the input would be a security flaw to get a wider selection of times
     *        If slotsRequired = 0, readFreeProcesses() uses the slotsRequired based on request-provider relation
     */
    public function writeEntityReserved(
        \BO\Zmsentities\Process $process,
        \DateTimeInterface $now,
        string $slotType = "public",
        int $slotsRequired = 0,
        int $resolveReferences = 0,
        ?\BO\Zmsentities\Useraccount $userAccount = null
    ): ?\BO\Zmsentities\Process {
        $maxAttempts = 3;
        $attempt = 0;
        while (true) {
            try {
                return $this->writeEntityReservedAttempt(
                    $process,
                    $now,
                    $slotType,
                    $slotsRequired,
                    $resolveReferences,
                    $userAccount
                );
            } catch (\BO\Zmsbackend\Exception\Pdo\DeadLockFound $exception) {
                $attempt++;
                if ($attempt >= $maxAttempts) {
                    throw $exception;
                }
                $this->resetWriteTransactionAfterDeadlock();
                usleep(50000 * $attempt);
            }
        }
    }

    protected function writeEntityReservedAttempt(
        \BO\Zmsentities\Process $process,
        \DateTimeInterface $now,
        string $slotType = "public",
        int $slotsRequired = 0,
        int $resolveReferences = 0,
        ?\BO\Zmsentities\Useraccount $userAccount = null
    ): ?\BO\Zmsentities\Process {
        $process = clone $process;
        $process->status = 'reserved';
        $appointment = $process->getAppointments()->getFirst();
        $appointmentTime = $appointment->toDateTime();
        // Calendar lookup and the first free-slot check stay outside the slot lock.
        $this->getWriter();
        [$calendar, $dayquery, $days] = $this->prepareCalendarAndDays(
            $process->toCalendar(),
            $now,
            $slotsRequired
        );
        $freeProcessList = $this->readPreparedFreeProcesses(
            $calendar,
            $days,
            $slotType,
            $slotsRequired,
            false,
            $appointmentTime
        );
        $availabilityId = $slotIds = null;
        try {
            if ($freeProcessList->getAppointmentList()->hasAppointment($appointment)) {
                [$availabilityId, $slotCount] = $this->lockRegularReservation(
                    $appointment,
                    $calendar,
                    $days,
                    $slotType,
                    $slotsRequired,
                    $userAccount !== null
                );
            } elseif ($slotType === 'intern' && $slotsRequired !== 1) {
                $slotIds = (new SplitInternalSlots())->lockPlan($days, $slotsRequired, $appointment);
                $slotCount = count($slotIds);
            } else {
                $slotCount = 0;
            }
        } catch (\BO\Zmsbackend\Exception\Pdo\LockTimeout) {
            throw new \BO\Zmsbackend\Process\Exception\ProcessReserveFailed();
        }
        if ($slotCount === 0) {
            throw new \BO\Zmsbackend\Process\Exception\ProcessReserveFailed();
        }
        unset($dayquery);

        // One row stores the length. The save maps every step of that length on the chosen availability.
        if ($process->id === 0) {
            $process = $this->writeNewProcess(
                $process,
                $now,
                0,
                $slotCount - 1,
                true,
                $userAccount,
                $availabilityId,
                $slotIds
            );
        } elseif ($process->id <= 99999) {
            throw new \Exception("SQL UPDATE error on inserting new $process");
        } else {
            throw new \BO\Zmsbackend\Process\Exception\ProcessReserveFailed();
        }
        $this->writeRequestsToDb($process);
        return $this->readEntity($process->getId(), new \BO\Zmsbackend\Helper\NoAuth(), $resolveReferences);
    }

    /** @return array{?int, int} */
    private function lockRegularReservation(
        \BO\Zmsentities\Appointment $appointment,
        \BO\Zmsentities\Calendar $calendar,
        array $days,
        string $slotType,
        int $slotsRequired,
        bool $extendSlotList
    ): array {
        $reservation = (new \BO\Zmsbackend\Slot\Service\Slot())->readReservationByAppointment(
            $appointment,
            $slotsRequired,
            $extendSlotList,
            true,
            $slotType
        );
        $free = $this->readPreparedFreeProcesses($calendar, $days, $slotType, $slotsRequired, false, $appointment->toDateTime());
        $count = $free->getAppointmentList()->hasAppointment($appointment) ? count($reservation['slotList']) : 0;
        return [(int) $reservation['availability']->getId() ?: null, $count];
    }

    /**
     * After InnoDB aborts a transaction on deadlock, clear PDO state and start a fresh transaction.
     */
    protected function resetWriteTransactionAfterDeadlock(): void
    {
        $connection = \BO\Zmsbackend\Connection\Select::getWriteConnection();
        if ($connection->inTransaction()) {
            try {
                $connection->rollBack();
            } catch (\PDOException $exception) {
                \App::$log->warning('Rollback after deadlock failed', [
                    'error' => $exception->getMessage(),
                ]);
            }
        }
        if (!$connection->inTransaction()) {
            $connection->beginTransaction();
        }
    }
}
