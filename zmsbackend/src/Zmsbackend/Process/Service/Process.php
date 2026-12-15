<?php

namespace BO\Zmsbackend\Process\Service;

use BO\Zmsentities\Collection\AppointmentList;
use BO\Zmsentities\Process as Entity;
use BO\Zmsentities\Scope as ScopeEntity;
use BO\Zmsentities\Collection\ProcessList as Collection;
use BO\Zmsbackend\Helper\ProcessStatus;

/**
 *
 * @SuppressWarnings(CouplingBetweenObjects)
 * @SuppressWarnings(TooManyPublicMethods)
 * @SuppressWarnings(Complexity)
 * @SuppressWarnings(TooManyMethods)
 */
class Process extends \BO\Zmsbackend\Base implements \BO\Zmsbackend\Interfaces\ResolveReferences
{
    /**
     * @param \BO\Zmsbackend\Helper\NoAuth|null|string $authKey
     * @param int|null|string $processId
     */
    public function readEntity(int|string|null $processId = null, string|\BO\Zmsbackend\Helper\NoAuth|null $authKey = null, int $resolveReferences = 2): ?Entity
    {
        if (null === $processId || null === $authKey) {
            return null;
        }
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionProcessId($processId);
        if (!$authKey instanceof \BO\Zmsbackend\Helper\NoAuth) {
            $query->addConditionAuthKey($authKey);
        }
        $process = $this->fetchOne($query, new Entity());
        $process = $this->readResolvedReferences($process, $resolveReferences);

        return $process;
    }

    /**
     * Read a process while holding its row lock for the rest of the current transaction.
     */
    public function readEntityForUpdate(
        int|string $processId,
        string|\BO\Zmsbackend\Helper\NoAuth $authKey,
        int $resolveReferences = 2
    ): Entity {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $this->perform($query->getLockProcessId(), ['processId' => $processId]);

        return $this->readEntity($processId, $authKey, $resolveReferences) ?? new Entity();
    }

    public function readById(string|int $processId, int $resolveReferences = 1): Entity
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionProcessId($processId);
        return $this->fetchOne($query, new Entity());
    }

    /**
     *
     * @return \BO\Zmsentities\Schema\Entity
     */
    #[\Override]
    public function readResolvedReferences(\BO\Zmsentities\Schema\Entity $entity, int $resolveReferences)
    {
        if (0 <= $resolveReferences) {
            if ($entity->archiveId) {
                $entity->requests = (new \BO\Zmsbackend\Request\Service\Request())
                    ->readRequestByArchiveId($entity->archiveId, $resolveReferences - 1);
            } else {
                $entity->requests = (new \BO\Zmsbackend\Request\Service\Request())
                    ->readRequestByProcessId($entity->id, $resolveReferences - 1);
            }
        }
        return $entity;
    }


    /**
     * Update a process without changing appointment or scope
     *
     * @param null|string $previousStatus
     *
     */
    public function updateEntity(\BO\Zmsentities\Process $process, \DateTimeInterface $now, int $resolveReferences = 0, string|null $previousStatus = null, ?\BO\Zmsentities\Useraccount $useraccount = null): Entity
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::UPDATE);
        $query->addConditionProcessId($process->getId());
        $query->addConditionAuthKey($process->getAuthKey());
        $query->addValuesUpdateProcess($process, $now, 0, $previousStatus);
        if ($this->perform($query->getLockProcessId(), ['processId' => $process->getId()])) {
            $this->writeItem($query);
            $this->writeRequestsToDb($process);
        }
        $process = $this->readEntity($process->getId(), $process->authKey, $resolveReferences);
        if (!$process->getId()) {
            throw new \BO\Zmsbackend\Process\Exception\ProcessUpdateFailed();
        }
        $this->perform(\BO\Zmsbackend\Process\Repository\Process::QUERY_UPDATE_FOLLOWING_PROCESS, [
            'reserved' => ($process->status == 'reserved') ? 1 : 0,
            'processID' => $process->getId(),
        ]);
        \BO\Zmsbackend\Log\Service\Log::writeProcessLog("UPDATE (\BO\Zmsbackend\Process\Service\Process::updateEntity) $process ", \BO\Zmsbackend\Log\Service\Log::ACTION_EDITED, $process, $useraccount);
        return $process;
    }

    public function updateEntityDisplayNumber(Entity $process): Entity
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::UPDATE);
        $query->addConditionProcessId($process->getId());
        $query->addConditionAuthKey($process->getAuthKey());

        $process->displayNumber = $query->getNewDisplayNumber($process);
        $query->addValueDisplayNumber($process);
        if ($this->perform($query->getLockProcessId(), ['processId' => $process->getId()])) {
            $this->writeItem($query);
        }

        \BO\Zmsbackend\Log\Service\Log::writeProcessLog("UPDATE (updateEntityDisplayNumber) $process ", \BO\Zmsbackend\Log\Service\Log::ACTION_EDITED, $process);
        return $process;
    }

    /**
     * Update a process with overbooked slots
     *
     * @param \BO\Zmsentities\Process $process
     * @param \DateTimeInterface $now
     * @param Int $slotsRequired we cannot use process.appointments.0.slotCount, because setting slotsRequired is
     *        a priviliged operation. Just using the input would be a security flaw to get a wider selection of times
     *        If slotsRequired = 0, readFreeProcesses() uses the slotsRequired based on request-provider relation
     * @psalm-api
     */
    public function updateEntityWithSlots(\BO\Zmsentities\Process $process, \DateTimeInterface $now, ?string $slotType = "intern", $slotsRequired = 0, int $resolveReferences = 0, ?\BO\Zmsentities\Useraccount $userAccount = null)
    {
        if ('intern' != $slotType) {
            return $this->updateEntity($process, $now, $resolveReferences, null, $userAccount);
        }
        $process = clone $process;
        $appointment = $process->getAppointments()->getFirst();
        $slotService = new \BO\Zmsbackend\Slot\Service\Slot();
        $reservation = $slotService->readReservationByAppointment($appointment, $slotsRequired, true);
        $slotList = $reservation['slotList'];
        $availabilityId = (int) $reservation['availability']->getId() ?: null;
        $processEntityList = $this->readEntityList($process->getId());
        foreach ($processEntityList as $entity) {
            if ($process->getId() != $entity->getId()) {
                $this->writeDeletedEntity($entity->getId());
            }
        }
        // One row stores the length. Map its steps after that length is saved, on the availability
        // chosen under the slot lock.
        $appointment->addSlotCount($slotList->count());
        $processEntity = $this->updateEntity($process, $now, $resolveReferences, null, $userAccount);
        $savedProcess = $this->readEntity($process->getId(), $process->authKey, $resolveReferences);
        if ($savedProcess instanceof Entity) {
            $process = $savedProcess;
        }
        $slotService->writeSlotProcessMappingFor($process->getId(), $availabilityId);

        \BO\Zmsbackend\Log\Service\Log::writeProcessLog("CREATE (\BO\Zmsbackend\Process\Service\Process::updateEntityWithSlots) $process ", \BO\Zmsbackend\Log\Service\Log::ACTION_EDITED, $process, $userAccount);
        return $processEntity;
    }

    public function redirectToScope(Entity $process, \BO\Zmsentities\Scope $scope, int $waitingNumber, ?\BO\Zmsentities\Useraccount $useraccount = null): Entity
    {
        $datetime = \App::$now;
        $process->setStatus('confirmed');
        $appointment = $process->getFirstAppointment();
        $date = (new \DateTimeImmutable())->setTimestamp($appointment->date);
        $date = $date->setTime(0, 0, 0);
        $appointment->date = $date->getTimestamp();
        $process->appointments = new AppointmentList([$appointment]);
        $newQueueNumber = (new \BO\Zmsbackend\Scope\Service\Scope())->readWaitingNumberUpdated($scope->id, $datetime);
        $process->addQueue($newQueueNumber, $datetime);
        $process->queue['number'] = $waitingNumber;
        $process->priority = \BO\Zmsentities\Collection\QueueList::DEFAULT_PRIORITY_WITH_APPOINTMENT;
        $process = $this->writeNewProcess($process, $datetime);
        \BO\Zmsbackend\Log\Service\Log::writeProcessLog("CREATE (\BO\Zmsbackend\Process\Service\Process::redirectToScope) $process ", \BO\Zmsbackend\Log\Service\Log::ACTION_REDIRECTED, $process, $useraccount);
        $this->writeRequestsToDb($process);
        return $process;
    }

    public function readSlotCount(\BO\Zmsentities\Process $process): Entity
    {
        $scope = new \BO\Zmsentities\Scope($process->scope);
        $requestRelationList = (new \BO\Zmsbackend\RequestRelation\Service\RequestRelation())
            ->readListByProviderId($scope->getProviderId(), $scope->getSource());
        $appointment = $process->getAppointments()->getFirst();
        $appointment->slotCount = 0;
        foreach ($process->requests as $request) {
            foreach ($requestRelationList as $requestRelation) {
                if ($requestRelation->getRequest()->getId() == $request->getId()) {
                    $appointment->slotCount += $requestRelation->getSlotCount();
                }
            }
        }
        $appointment->slotCount = round($appointment->slotCount, 0);
        return $process;
    }

    /**
     * write a new process with appointment and keep id and authkey from original process
     */
    public function writeEntityWithNewAppointment(\BO\Zmsentities\Process $process, \BO\Zmsentities\Appointment $appointment, \DateTimeInterface $now, string $slotType = 'public', int $slotsRequired = 0, int $resolveReferences = 0, bool $keepReserved = false): Entity|null
    {
        // clone to new process with id = 0 and new appointment to reserve
        $processNew = clone $process;
        $processNew->id = 0;
        $processNew->scope = $appointment->scope;
        $processNew->queue['arrivalTime'] = 0;
        $processNew->queue['number'] = 0;
        $processNew->appointments = (new \BO\Zmsentities\Collection\AppointmentList())->addEntity($appointment);
//delete old process with following processes
        $this->writeDeletedEntity($process->getId());
//reserve new appointment
        $processNew = \BO\Zmsbackend\Process\Service\ProcessStatusFree::init()
            ->writeEntityReserved($processNew, $now, $slotType, $slotsRequired);
        $processTempNewId = $processNew->getId();
// reassign credentials of new process with credentials of old process
        $processNew->withReassignedCredentials($process);
// update new process with old credentials, also assigned requests and following slots
        $this->updateFollowingProcesses($processTempNewId, $processNew);
        $this->updateReassignedRequests($processTempNewId, $processNew->getId());
        // Keep the exact slots reserved, including any continuation in another opening section.
        (new \BO\Zmsbackend\Slot\Service\Slot())->reassignSlotProcessMapping($processTempNewId, $processNew->getId());
        \BO\Zmsbackend\Log\Service\Log::writeProcessLog("UPDATE (\BO\Zmsbackend\Process\Service\Process::writeEntityWithNewAppointment) $process ", \BO\Zmsbackend\Log\Service\Log::ACTION_EDITED, $process);
        $status = ($keepReserved) ? Entity::STATUS_RESERVED : ENTITY::STATUS_CONFIRMED;
        return $this->updateProcessStatus($processNew, $status, $now, $resolveReferences);
    }

    /**
     * update following process with new credentials (also change process id if necessary)
     */
    public function updateFollowingProcesses(string|int $processId, \BO\Zmsentities\Process $processData): void
    {
        $this->perform(\BO\Zmsbackend\Process\Repository\Process::QUERY_REASSIGN_PROCESS_CREDENTIALS, [
            'newProcessId' => $processData->getId(),
            'newAuthKey' => $processData->getAuthKey(),
            'processId' => $processId
        ]);
        $processEntityList = $this->readEntityList($processId);
        if ($processEntityList->count()) {
            foreach ($processEntityList as $entity) {
                if ($entity->getId() != $processId) {
                    $this->perform(\BO\Zmsbackend\Process\Repository\Process::QUERY_REASSIGN_FOLLWING_PROCESS, [
                        'newProcessId' => $processData->getId(),
                        'processId' => $processId
                    ]);
                }
            }
        }
    }

    /**
     * update process requests with new credentials
     */
    public function updateReassignedRequests(string|int $processId, string|int $newProcessId): void
    {
        $this->perform(\BO\Zmsbackend\Process\Repository\Process::QUERY_REASSIGN_PROCESS_REQUESTS, [
            'newProcessId' => $newProcessId,
            'processId' => $processId
        ]);
    }

    /**
     * write a new process to DB
     * @param list<int>|null $slotIds exact slots already selected and locked for a split reservation
     */
    protected function writeNewProcess(
        \BO\Zmsentities\Process $process,
        \DateTimeInterface $dateTime,
        int $parentProcess = 0,
        int $childProcessCount = 0,
        bool $retry = true,
        ?\BO\Zmsentities\Useraccount $userAccount = null,
        ?int $availabilityId = null,
        ?array $slotIds = null
    ) {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::INSERT);
        $process->id = $this->readNewProcessId();
        $process->setRandomAuthKey();
        $process->createTimestamp = $dateTime->getTimestamp();
        if ($parentProcess !== 0) {
            $process->displayNumber = '';
        }

        $query->addValuesNewProcess($process, $parentProcess, $childProcessCount);

        if ($parentProcess === 0 && !empty($process->getDisplayNumber())) {
            $query->addValueDisplayNumber($process);
        }

        $query->addValuesScopeData($process);
        $query->addValuesAppointmentData($process);
        $query->addValuesUpdateProcess($process, $dateTime, $parentProcess);
        try {
            $this->writeItem($query);
        } catch (\BO\Zmsbackend\Exception\Pdo\PDOFailed $exception) {
            if ($retry) {
        // First try might fail if two processes are created with the same number at the same time
                sleep(1);
        // Let the other process complete his transaction
                return $this->writeNewProcess($process, $dateTime, $parentProcess, $childProcessCount, false, $userAccount, $availabilityId, $slotIds);
            }
            throw new \BO\Zmsbackend\Process\Exception\ProcessCreateFailed($exception->getMessage());
        }
        $slotService = new \BO\Zmsbackend\Slot\Service\Slot();
        if ($slotIds !== null) {
            $slotService->writeSlotProcessMappingForSlots($process->id, $slotIds);
        } else {
            $slotService->writeSlotProcessMappingFor($process->id, $availabilityId);
        }
        $checksum = ($userAccount) ? sha1($process->id . '-' . $userAccount->getId()) : '';

        \BO\Zmsbackend\Log\Service\Log::writeProcessLog("CREATE (\BO\Zmsbackend\Process\Service\Process::writeNewProcess) $process $checksum ", \BO\Zmsbackend\Log\Service\Log::ACTION_NEW, $process, $userAccount);
        return $process;
    }

    /**
     * Fetch a free process ID from DB
     *
     */
    protected function readNewProcessId()
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $newProcessId = $this->fetchValue($query->getQueryNewProcessId());
        return $newProcessId;
    }

    /**
     * Read auth data by processId (for request-side auth checks).
     *
     * @return array{authKey: string}|null
     */
    public function readAuthKeyByProcessId(string|int $processId)
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addEntityMapping()
            ->addResolvedReferences(0)
            ->addConditionProcessId($processId);
        $process = $this->fetchOne($query, new Entity());
        return ($process->hasId()) ? array(
            'authKey' => $process->authKey
        ) : null;
    }

    protected function readList(\PDOStatement $statement, int $resolveReferences): Collection
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $processList = new Collection();
        $processIds = [];
        while ($processData = $statement->fetch(\PDO::FETCH_ASSOC)) {
            $entity = new Entity($query->postProcessJoins($processData));
            // The availability join may match a process once per overlapping availability
            if ($entity->getId() && isset($processIds[$entity->getId()])) {
                continue;
            }
            $processIds[$entity->getId()] = true;
            $entity = $this->readResolvedReferences($entity, $resolveReferences);
            $processList->addEntity($entity);
        }
        return $processList;
    }

    protected function readProcessesWithoutRequests(\PDOStatement $statement): Collection
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $processList = new Collection();
        while ($processData = $statement->fetch(\PDO::FETCH_ASSOC)) {
            $processList->addEntity(new Entity($query->postProcessJoins($processData)));
        }
        return $processList;
    }

    protected function attachAllRequestsInOneQuery(Collection $processList, int $resolveReferences): Collection
    {
        if ($processList->count() === 0 || $resolveReferences < 0) {
            return $processList;
        }

        $processIds = [];
        foreach ($processList as $process) {
            if ($process->hasId()) {
                $processIds[] = $process->getId();
            }
        }

        $requestsByProcessId = (new \BO\Zmsbackend\Request\Service\Request())
            ->readAllRequestsForProcessIds($processIds, $resolveReferences - 1);

        foreach ($processList as $process) {
            if (!$process->hasId()) {
                continue;
            }
            $process->requests = $requestsByProcessId[(int) $process->getId()]
                ?? new \BO\Zmsentities\Collection\RequestList();
        }

        return $processList;
    }

    /**
     * Read list with following processes in DB
     */
    public function readEntityList(string|int $processId, int $resolveReferences = 0)
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionProcessIdFollow($processId);
        $statement = $this->fetchStatement($query);
        return $this->readList($statement, $resolveReferences)->sortByAppointmentDate();
    }

    public function readByWorkstation(\BO\Zmsentities\Workstation $workstation, int $resolveReferences = 0)
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionWorkstationId($workstation->id);
        $process = $this->fetchOne($query, new Entity());
        return ($process->hasId()) ? $this->readResolvedReferences($process, $resolveReferences) : null;
    }

    /**
     * Read processList by scopeId and DateTime
     *
     * @param array|int $scopeIds
     * @param \DateTimeInterface $dateTime
     *
     * @return Collection
     *
     */
    public function readProcessListByScopesAndTime(
        $scopeIds,
        \DateTimeInterface $dateTime,
        int $resolveReferences = 0,
        array $withEntities = []
    ) {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT, '', false, null, $withEntities);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionScopeIds($scopeIds)
            ->addConditionAssigned()
            ->addConditionIgnoreSlots()
            ->addConditionTime($dateTime)
            ->removeDuplicates();
        $statement = $this->fetchStatement($query);
        return $this->readList($statement, $resolveReferences);
    }

    /**
     * Read conflictList by scope and date range
     *
     * @param \BO\Zmsentities\Scope $scope
     * @param \DateTimeInterface|null $startDate
     * @param \DateTimeInterface|null $endDate
     * @param \DateTimeInterface|null $now
     * @param int $resolveReferences
     *
     * @return Collection
     */
    public function readConflictListByScopeAndTime(\BO\Zmsentities\Scope $scope, ?\DateTimeInterface $startDate = null, ?\DateTimeInterface $endDate = null, ?\DateTimeInterface $now = null, int $resolveReferences = 1)
    {
        $availabilityList = (new \BO\Zmsbackend\Availability\Service\Availability())
            ->readAvailabilityListByScope($scope, 0, $startDate, $endDate)
            ->withScope($scope);
        if (! $endDate) {
            $availabilityList = $availabilityList->withDateTime($startDate);
            $endDate = $startDate;
        }
        $currentDate = ($startDate) ? $startDate : $now;
        $conflictList = $availabilityList->getConflicts($startDate, $endDate);
        while ($currentDate <= $endDate) {
            $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
            $query
                ->addResolvedReferences($resolveReferences)
                ->addEntityMapping()
                ->addConditionScopeId($scope->getId())
                ->addConditionAssigned()
                ->addConditionIgnoreSlots();
            $query->addConditionTime($currentDate);
            $statement = $this->fetchStatement($query);
            $processList = $this->readList($statement, $resolveReferences);
            $processList = $processList->toQueueList($currentDate)->withoutStatus(['queued'])->toProcessList();
            $conflictList->addList($processList->withOutAvailability($availabilityList));
            $currentDate = $currentDate->modify('+1 day');
        }
        $conflictList = $conflictList->withoutExpiredAppointmentDate($now);
        return $conflictList;
    }


    /**
     * Read processList by scopeId and status
     *
     * @return Collection
     *
     */
    public function readProcessListByScopeAndStatus(int $scopeId, string $status, int $resolveReferences = 0, int $limit = 1000, ?int $offset = null)
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionScopeId($scopeId) //removed because of dismatching scope and pickup scope
            ->addConditionStatus($status)
            ->addLimit($limit, $offset);
        $statement = $this->fetchStatement($query);
        return $this->readList($statement, $resolveReferences);
    }

    /**
     * Read processList by clusterId and DateTime
     *
     * @param int $clusterId
     * @param \DateTimeInterface $dateTime
     *
     * @return Collection
     */
    public function readProcessListByClusterAndTime($clusterId, \DateTimeInterface $dateTime)
    {
        $cluster = (new \BO\Zmsbackend\Cluster\Service\Cluster())->readEntity($clusterId, 1);
        $scopeIds = [];
        if ($cluster->scopes->count()) {
            foreach ($cluster->scopes as $scope) {
                $scopeIds[] = $scope->id;
            }
        }

        return $this->readProcessListByScopesAndTime($scopeIds, $dateTime);
    }

    /**
     * Read processList by scopeId to get a number of all processes of a scope
     *
     * @param int $scopeId
     *
     * @return Collection
     */
    public function readProcessListCountByScope($scopeId)
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addCountValue()
            ->addConditionAssigned()
            ->addConditionIgnoreSlots()
            ->addConditionScopeId($scopeId);
        $statement = $this->fetchStatement($query);
        $result = $statement->fetch(\PDO::FETCH_ASSOC);
        return $result['processCount'];
    }

    /**
     * Read processList by mail address
     *
     * @return Collection
     */
    public function readProcessListByMailAddress(string $mailAddress, ?int $scopeId = null, int $resolveReferences = 0, int $limit = 2000): Collection
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionMail($mailAddress, true)
            ->addConditionIgnoreSlots()
            ->addLimit($limit);
        if ($scopeId) {
            $query->addConditionScopeId($scopeId);
        }

        $statement = $this->fetchStatement($query);
        return $this->readList($statement, $resolveReferences);
    }

    /**
     * Read processList by mail address and statuslist
     *
     * @return Collection
     *
     */
    public function readListByMailAndStatusList(string $mailAddress, array $statusList, int $resolveReferences = 1, int $limit = 300): Collection
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionMail($mailAddress, true)
            ->addConditionIgnoreSlots()
            ->addLimit($limit);
        $statement = $this->fetchStatement($query);
        $collection = $this->readList($statement, $resolveReferences);
        return $collection->toProcessListByStatusList($statusList);
    }


    /**
     * Markiere einen Termin als bestätigt
     *
     * @param \BO\Zmsentities\Process $process
     *
     * @return Entity|null
     *
     */
    public function updateProcessStatus(Entity $process, string $status, \DateTimeInterface $dateTime, int $resolveReferences = 0, ?\BO\Zmsentities\Useraccount $userAccount = null)
    {
        $process = (new ProcessStatus())
            ->writeUpdatedStatus($process, $status, $dateTime, $resolveReferences, $userAccount);

        /** @var Entity $process */
        if ($this->shouldUpdateDisplayNumber($process, $status)) {
            $this->updateEntityDisplayNumber($process);
        }

        return $process;
    }

    public function shouldUpdateDisplayNumber(Entity $process, string $status): bool
    {
        if ($status !== 'preconfirmed' && $status !== 'confirmed') {
            return false;
        }
        $displayNumberPrefix = $process->scope->getPreference('queue', 'displayNumberPrefix');
        if (empty($displayNumberPrefix)) {
            return false;
        }

        if (str_starts_with($process->getDisplayNumber(), $displayNumberPrefix)) {
            return false;
        }

        return true;
    }

    /**
     * Löscht einen Termin aus der Datenbank
     * Regulär sollte aber \BO\Zmsbackend\Process\Service\ProcessStatusArchived::writeEntityFinished()
     * oder self::writeBlockedEntity() verwendet werden.
     *
     * @return bool
     */
    public function writeDeletedEntity(string|int $processId): bool
    {
        $processEntityList = $this->readEntityList($processId);
        $status = false;
        if ($processEntityList->count()) {
            foreach ($processEntityList as $entity) {
                $entityId = $entity->getId();
                $query = \BO\Zmsbackend\Process\Repository\Process::QUERY_DELETE;
                $status = $this->perform($query, array(
                    $entityId,
                    $entityId
                ));
                if ($status) {
                            $this->deleteRequestsForProcessId($entityId);
                            (new \BO\Zmsbackend\Slot\Service\Slot())->deleteSlotProcessMappingFor($entityId);
                            \BO\Zmsbackend\Log\Service\Log::writeProcessLog("DELETE (\BO\Zmsbackend\Process\Service\Process::writeDeletedEntity) $entityId ", \BO\Zmsbackend\Log\Service\Log::ACTION_DELETED, $entity);
                }
            }
        }

        return $status;
    }

    /**
     * ACHTUNG: Nur noch als Helferfunction vor Refactoring durch MF,
     * damit unittests und zmsappointment wie gewohnt funktionieren
     *
     * @param int|string $processId
     * @param string $authKey
     *
     * @return Entity|null
     */
    public function deleteEntity($processId, $authKey)
    {
        return $this->writeCanceledEntity($processId, $authKey);
    }

    /**
     * Markiere einen Termin als abgesagt
     *
     * @param int|string $processId
     * @param string $authKey
     *
     * @return Entity|null
     */
    public function writeCanceledEntity($processId, $authKey, ?\DateTimeInterface $now = null, ?\BO\Zmsentities\Useraccount $useraccount = null)
    {
        $canceledTimestamp = ($now) ? $now->getTimestamp() : (new \DateTimeImmutable())->getTimestamp();
        $newAuthKey = bin2hex(random_bytes(32));
        $query = \BO\Zmsbackend\Process\Repository\Process::QUERY_CANCELED;
        $this->perform($query, [
            'processId' => $processId,
            'authKey' => $authKey,
            'canceledTimestamp' => $canceledTimestamp,
            'newAuthKey' => $newAuthKey
        ]);
        $process = $this->readEntity($processId, new \BO\Zmsbackend\Helper\NoAuth(), 0);
        \BO\Zmsbackend\Log\Service\Log::writeProcessLog("DELETE (\BO\Zmsbackend\Process\Service\Process::writeCanceledEntity) $processId ", \BO\Zmsbackend\Log\Service\Log::ACTION_CANCELED, $process, $useraccount);
        return $process;
    }

    /**
     * Markiere einen Termin als dereferenced
     *
     * @param \BO\Zmsentities\Process $process
     * @param bool $releaseSlots
     * @param \BO\Zmsentities\Useraccount|null $useraccount
     *
     * @return Entity|null
     */
    public function writeBlockedEntity(\BO\Zmsentities\Process $process, bool $releaseSlots = false, ?\BO\Zmsentities\Useraccount $useraccount = null)
    {
        $amendment = $process->toDerefencedAmendment();
        $customTextfield = $process->toDerefencedcustomTextfield();
        $customTextfield2 = $process->toDerefencedcustomTextfield2();
        if (!isset($process->queue['status'])) {
            $process->queue['status'] = $process->status;
        }
        $process->status = 'blocked';
        $query = \BO\Zmsbackend\Process\Repository\Process::QUERY_DEREFERENCED;
        $status = $this->perform($query, array(
            $amendment,
            $customTextfield,
            $customTextfield2,
            $process->id,
            $process->authKey,
            $process->id
        ));
        if ($status) {
            $processEntityList = $this->readEntityList($process->id);
            if ($processEntityList->count()) {
                foreach ($processEntityList as $entity) {
                    $entityId = $entity->getId();
                    if ($releaseSlots) {
                        (new \BO\Zmsbackend\Slot\Service\Slot())->deleteSlotProcessMappingFor($entityId);
                    }
                    \BO\Zmsbackend\Log\Service\Log::writeProcessLog("DELETE (\BO\Zmsbackend\Process\Service\Process::writeBlockedEntity) $entityId ", \BO\Zmsbackend\Log\Service\Log::ACTION_DELETED, $process, $useraccount);
                }
            }
        }
        return $status;
    }

    protected function writeRequestsToDb(\BO\Zmsentities\Process $process): void
    {
        // Beware of resolveReferences=0 to not delete the existing requests, except for queued processes
        $hasRequests = ($process->requests && count($process->requests));
        if ($hasRequests || 'queued' == $process->status) {
            $this->deleteRequestsForProcessId($process->id);
        }
        if ($hasRequests) {
            $query = new \BO\Zmsbackend\Request\Repository\XRequest(\BO\Zmsbackend\Query\Base::INSERT);
            foreach ($process->requests as $request) {
                if ($request->id >= 0) {
        // allow deleting requests with a -1 request
                    $query->addValues([
                            'AnliegenID' => $request['id'],
                            'source' => $request['source'],
                            'BuergerID' => $process->id
                        ]);
                    $this->writeItem($query);
                }
            }
        }
    }

    protected function deleteRequestsForProcessId(string|int $processId): bool
    {
        $status = false;
        if (0 < $processId) {
            $query = new \BO\Zmsbackend\Request\Repository\XRequest(\BO\Zmsbackend\Query\Base::DELETE);
            $query->addConditionProcessId($processId);
            $status = $this->deleteItem($query);
        }
        return $status;
    }

    public function readExpiredProcessList(\DateTimeInterface $expirationDate, int $limit = 500, int $resolveReferences = 0, ?int $offset = null)
    {
        $selectQuery = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $selectQuery
            ->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionProcessDeleteInterval($expirationDate)
            ->addConditionIgnoreSlots()
            ->addLimit($limit, $offset);
        $statement = $this->fetchStatement($selectQuery);
        return $this->readList($statement, $resolveReferences);
    }
    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function readUnconfirmedProcessList(\DateTimeInterface $expirationDate, int $scopeId = 0, int $limit = 500, ?int $offset = null, int $resolveReferences = 0)
    {
        $selectQuery = $this->newDeleteListQuery();
        $selectQuery
            ->addConditionScopeId($scopeId)
            ->addConditionProcessExpiredIPTimeStamp($expirationDate)
            ->addConditionStatus('preconfirmed')
            ->addConditionIgnoreSlots()
            ->addLimit($limit, $offset);
        return $this->readDeleteList($selectQuery);
    }

    public function readExpiredProcessListByStatus(\DateTimeInterface $expirationDate, string $status, int $limit = 500, ?int $offset = null, int $resolveReferences = 0)
    {
        $selectQuery = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $selectQuery
            ->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionProcessDeleteBeforeDate($expirationDate)
            ->addConditionStatus($status)
            ->addConditionIgnoreSlots()
            ->addLimit($limit, $offset);
        $statement = $this->fetchStatement($selectQuery);
        return $this->readList($statement, $resolveReferences);
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function readExpiredReservationsList(\DateTimeInterface $expirationDate, string|int $scopeId, int $limit = 500, ?int $offset = null, int $resolveReferences = 0)
    {
        $selectQuery = $this->newDeleteListQuery();
        $selectQuery
            ->addConditionScopeId($scopeId)
            ->addConditionIsReserved()
            ->addConditionProcessExpiredIPTimeStamp($expirationDate)
            ->addConditionIgnoreSlots()
            ->addLimit($limit, $offset);
        return $this->readDeleteList($selectQuery);
    }

    protected function newDeleteListQuery(): \BO\Zmsbackend\Process\Repository\Process
    {
        $selectQuery = new \BO\Zmsbackend\Process\Repository\Process(
            \BO\Zmsbackend\Query\Base::SELECT,
            '',
            false,
            null,
            ['delete-list']
        );
        $selectQuery->addDeleteListColumns();
        return $selectQuery;
    }

    protected function readDeleteList(\BO\Zmsbackend\Process\Repository\Process $selectQuery): Collection
    {
        $statement = $this->fetchStatement($selectQuery);
        $processList = new Collection();
        while ($row = $statement->fetch(\PDO::FETCH_ASSOC)) {
            $processList->addEntity(new Entity([
                'id' => $row['id'],
                'status' => $row['status'],
                'createTimestamp' => $row['createTimestamp'],
            ]));
        }
        $statement->closeCursor();
        return $processList;
    }

    public function readEmailReminderProcessListByInterval(\DateTimeInterface $now, \DateTimeInterface $lastRun, int $defaultReminderInMinutes, int $limit = 500, ?int $offset = null, int $resolveReferences = 0)
    {
        $selectQuery = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $selectQuery
            ->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionProcessMailReminder($now, $lastRun, $defaultReminderInMinutes)
            ->addConditionAssigned()
            ->addConditionIgnoreSlots()
            ->addConditionStatus('confirmed')
            ->addLimit($limit, $offset);
        $statement = $this->fetchStatement($selectQuery);
        return $this->readList($statement, $resolveReferences)->withDepartmentHasMailFrom();
    }

    public function readDeallocateProcessList(\DateTimeInterface $now, int $limit = 500, ?int $offset = null, int $resolveReferences = 0)
    {
        $selectQuery = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $selectQuery
            ->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionDeallocate($now)
            ->addConditionIgnoreSlots()
            ->addLimit($limit, $offset);
        $statement = $this->fetchStatement($selectQuery);
        return $this->readList($statement, $resolveReferences);
    }

    public function isAppointmentAllowedWithSameMail(Entity $entity): bool
    {
        if (empty($entity->getClients()) || empty($entity->getClients()->getFirst())) {
            return true;
        }

        $maxAppointmentsPerMail = $entity->scope->getAppointmentsPerMail();
        $emailToCheck = $entity->getClients()->getFirst()->email;
        if ($maxAppointmentsPerMail < 1 || empty($emailToCheck)) {
            return true;
        }

        if ($this->isMailWhitelisted($emailToCheck, $entity->scope)) {
            return true;
        }

        $processes = $this->readProcessListByMailAddress($entity->getClients()->getFirst()->email, $entity->scope->id);
        $activeAppointments = 0;
        foreach ($processes as $process) {
            // Skip the process under change so list order cannot short-circuit the limit
            // check (a reserved sibling with a lower id used to make preconfirm succeed).
            if ($entity->id == $process->id) {
                continue;
            }

            if (in_array($process->getStatus(), ['preconfirmed', 'confirmed'])) {
                $activeAppointments++;
                if ($activeAppointments >= $maxAppointmentsPerMail) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function isMailWhitelisted(string $email, ScopeEntity $scope): bool
    {
        $emailsWithNoLimit = explode(',', $scope->getWhitelistedMails());
        if (empty($emailsWithNoLimit)) {
            return false;
        }

        foreach ($emailsWithNoLimit as $whitelistedMail) {
            $whitelistedMail = trim($whitelistedMail);
            if ($email === $whitelistedMail) {
                return true;
            }

            if (str_starts_with($whitelistedMail, '@') && str_contains($email, $whitelistedMail)) {
                return true;
            }
        }

        return false;
    }

    public function readProcessWithSameDayAndDisplayNumber(string|int $scopeId, string $displayNumber, string $date)
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping()
            ->addResolvedReferences(1)
            ->addConditionScopeId($scopeId)
            ->addConditionDate($date)
            ->addConditionDisplayNumber($displayNumber)
            ->addLimit(1);

        $process = $this->fetchOne($query, new Entity());

        return $this->readResolvedReferences($process, 1);
    }

    public function readProcessListByExternalUserId(string $externalUserId, ?int $filterId = null, ?string $status = null, int $resolveReferences = 0, int $limit = 1000): Collection
    {
        $query = new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addConditionExternalUserId($externalUserId);
        if (!is_null($filterId)) {
            $query->addConditionProcessId($filterId);
        }
        if (!is_null($status)) {
            $query->addConditionStatus($status);
        }
        $query
            ->addLimit($limit);

        $statement = $this->fetchStatement($query);
        $processList = $this->readProcessesWithoutRequests($statement);
        return $this->attachAllRequestsInOneQuery($processList, (int) $resolveReferences);
    }

    public function readAssignedWorkstationIdForUpdate(int $processId): ?int
    {
        $query = (new \BO\Zmsbackend\Process\Repository\Process(\BO\Zmsbackend\Query\Base::SELECT))->getLockAssignedWorkstationId();
        $value = $this->fetchValue($query, ['processId' => $processId]);

        if ($value === false || $value === null) {
            return null;
        }

        return (int) $value;
    }
}
