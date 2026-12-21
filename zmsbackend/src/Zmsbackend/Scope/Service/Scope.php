<?php

namespace BO\Zmsbackend\Scope\Service;

use BO\Zmsentities\Scope as Entity;
use BO\Zmsentities\Collection\ScopeList as Collection;
use BO\Zmsentities\Useraccount;
use BO\Zmsentities\Exception\SchemaValidation;
use BO\Zmsentities\Exception\UserAccountMissingRights;
use BO\Zmsbackend\Query\Scope as ScopeQuery;
use BO\Zmsbackend\Scope\Exception\ScopeNotFound;

/**
 *
 * @SuppressWarnings(Public)
 * @SuppressWarnings(Coupling)
 * @SuppressWarnings(Complexity)
 * @SuppressWarnings(TooManyMethods)
 *
 */
class Scope extends \BO\Zmsbackend\Base
{
    public static $cache = [ ];

    /**
     * @param false|int|string $scopeId
     */
    public function readEntity(string|int|false $scopeId, int $resolveReferences = 0, bool $disableCache = false): ?Entity
    {
        $cacheKey = "scope-$scopeId-$resolveReferences";

        if (!$disableCache && \App::$cache && \App::$cache->has($cacheKey)) {
            $scope = \App::$cache->get($cacheKey);
        }

        if (empty($scope)) {
            $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addEntityMapping()
                ->addResolvedReferences($resolveReferences)
                ->addConditionScopeId($scopeId);
            $scope = $this->fetchOne($query, new Entity());
            if (! $scope->hasId()) {
                return null;
            }

            if (\App::$cache) {
                \App::$cache->set($cacheKey, $scope);
                if (\App::$log) {
                    \App::$log->info('Scope cache set', ['cache_key' => $cacheKey]);
                }
            }
        }

        return $this->readResolvedReferences($scope, $resolveReferences, $disableCache);
    }

    public function readEntitiesByIds(array $scopeIds, int $resolveReferences = 0, bool $disableCache = false): array
    {
        $scopeIds = array_values(array_unique(array_filter(array_map('intval', $scopeIds))));
        if (!$scopeIds) {
            return [];
        }

        $result  = [];
        $missing = [];
        foreach ($scopeIds as $scopeId) {
            $cacheKey = "{$scopeId}-{$resolveReferences}";
            if (!$disableCache && array_key_exists($cacheKey, self::$cache)) {
                $result[$scopeId] = self::$cache[$cacheKey];
            } else {
                $missing[] = $scopeId;
            }
        }

        if ($missing) {
            $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
            $query
                ->addEntityMapping()
                ->addResolvedReferences($resolveReferences)
                ->addConditionScopeIds($missing);

            $fetched = $this->fetchList($query, new Entity());
            foreach ($fetched as $entity) {
                if (!$entity->hasId()) {
                    continue;
                }
                $entity = $this->readResolvedReferences($entity, $resolveReferences);
                $result[$entity->id] = $entity;
                self::$cache["{$entity->id}-{$resolveReferences}"] = $entity;
            }
        }

        $ordered = [];
        foreach ($scopeIds as $id) {
            if (isset($result[$id])) {
                $ordered[$id] = $result[$id];
            }
        }

        return $ordered;
    }

    /**
     * @return \BO\Zmsentities\Schema\Entity
     */
    #[\Override]
    public function readResolvedReferences(
        \BO\Zmsentities\Schema\Entity $entity,
        int $resolveReferences,
        bool $disableCache = false
    ) {
        if (0 < $resolveReferences) {
            $entity['dayoff'] = (new \BO\Zmsbackend\Dayoff\Service\DayOff())->readByScopeId($entity->id, $disableCache);
            $entity['closure'] = (new \BO\Zmsbackend\Availability\Service\Closure())->readByScopeId($entity->id, $disableCache);
        }
        return $entity;
    }

    public function readByClusterId(
        string|int $clusterId,
        int $resolveReferences = 0,
        bool $disableCache = false
    ): Collection {
        $cacheKey = "scopeReadByClusterId-$clusterId-$resolveReferences";

        if (!$disableCache && \App::$cache && \App::$cache->has($cacheKey)) {
            $result = \App::$cache->get($cacheKey);
        }

        if (empty($result)) {
            if ($resolveReferences > 0) {
                $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
                $query->addEntityMapping()
                    ->addResolvedReferences($resolveReferences - 1)
                    ->addConditionClusterId($clusterId);
                $result = $this->fetchList($query, new Entity());
            } else {
                $result = $this->getReader()->perform(
                    (new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT))->getQuerySimpleClusterMatch(),
                    [$clusterId]
                );
            }

            if (\App::$cache && !($result instanceof \PDOStatement)) {
                \App::$cache->set($cacheKey, $result);
                if (\App::$log) {
                    \App::$log->info('Scope cache set', ['cache_key' => $cacheKey]);
                }
            }
        }

        $scopeList = new Collection();
        if (!$result) {
            return $scopeList;
        }

        foreach ($result as $entity) {
            if (0 == $resolveReferences) {
                $entity = new Entity(
                    array(
                        'id' => $entity['id'],
                        'contact' => ['name' => $entity['contact__name']],
                        'shortName' => $entity['shortName'] ?? '',
                        'provider' => [
                            'id' => $entity['provider__id'],
                            'source' => $entity['provider__source'],
                        ],
                        '$ref' => '/scope/' . $entity['id'] . '/'
                    )
                );
                $scopeList->addEntity($entity);
            } else {
                $scopeList->addEntity($this->readResolvedReferences(
                    $entity,
                    $resolveReferences - 1,
                    $disableCache
                ));
            }
        }

        return $scopeList;
    }

    public function readByProviderId(string|int $providerId, int $resolveReferences = 0, bool $disableCache = false): Collection
    {
        $cacheKey = "scopeReadByProviderId-$providerId-$resolveReferences";

        if (!$disableCache && \App::$cache && \App::$cache->has($cacheKey)) {
            $result = \App::$cache->get($cacheKey);
        }

        if (empty($result)) {
            $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addEntityMapping()
                ->addResolvedReferences($resolveReferences)
                ->addConditionProviderId($providerId);
            $result = $this->fetchList($query, new Entity());

            if (\App::$cache) {
                \App::$cache->set($cacheKey, $result);
                if (\App::$log) {
                    \App::$log->info('Scope cache set', ['cache_key' => $cacheKey]);
                }
            }
        }

        $scopeList = new Collection();
        if (count($result)) {
            foreach ($result as $entity) {
                if (0 == $resolveReferences) {
                    $entity = new Entity(
                        array(
                            'id' => $entity->id,
                            '$ref' => '/scope/' . $entity->id . '/'
                        )
                    );
                    $scopeList->addEntity($entity);
                } else {
                    if ($entity instanceof Entity) {
                        $entity = $this->readResolvedReferences(
                            $entity,
                            $resolveReferences - 1,
                            $disableCache
                        );
                        $scopeList->addEntity($entity);
                    }
                }
            }
        }

        return $scopeList;
    }

    public function readByRequestId(string|int $requestId, string $source, int $resolveReferences = 0): Collection
    {
        $scopeList = new Collection();
        $providerList = (new \BO\Zmsbackend\Provider\Service\Provider())->readListBySource($source, 0, true, $requestId);

        foreach ($providerList as $provider) {
            $scopeListByProvider = $this->readByProviderId($provider->getId(), $resolveReferences);
            if ($scopeListByProvider->count()) {
                $scopeList->addList($scopeListByProvider);
            }
        }
        return $scopeList->withUniqueScopes();
    }

    public function readByDepartmentId(int $departmentId, int $resolveReferences = 0, bool $disableCache = false): Collection
    {
        $cacheKey = "scopeReadByDepartmentId-$departmentId-$resolveReferences";

        if (!$disableCache && \App::$cache && \App::$cache->has($cacheKey)) {
            $result = \App::$cache->get($cacheKey);
        }

        $scopeList = new Collection();

        if (empty($result)) {
            if ($resolveReferences > 0) {
                $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
                $query->addEntityMapping()
                    ->addResolvedReferences($resolveReferences)
                    ->addConditionDepartmentId($departmentId);
                $result = $this->fetchList($query, new Entity());

                if (\App::$cache) {
                    \App::$cache->set($cacheKey, $result);
                    if (\App::$log) {
                        \App::$log->info('Scope cache set', ['cache_key' => $cacheKey]);
                    }
                }
            } else {
                $result = $this->getReader()->perform(
                    (new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT))->getQuerySimpleDepartmentMatch(),
                    [$departmentId]
                );
            }
        }

        if ($result) {
            foreach ($result as $entity) {
                if (0 == $resolveReferences) {
                    $entity = new Entity(
                        array(
                            'id' => $entity['id'],
                            'contact' => ['name' => $entity['contact__name']],
                            'shortName' => $entity['shortName'] ?? '',
                            'provider' => [
                                'id' => $entity['provider__id'],
                                'source' => $entity['provider__source'],
                            ],
                            '$ref' => '/scope/' . $entity['id'] . '/'
                        )
                    );
                    $scopeList->addEntity($entity);
                } else {
                    if ($entity instanceof Entity) {
                        $entity = $this->readResolvedReferences($entity, $resolveReferences, $disableCache);
                        $scopeList->addEntity($entity);
                    }
                }
            }
        }

        return $scopeList;
    }
    /** @psalm-api */
    public function readListBySource(string $source, int $resolveReferences = 0)
    {
        $this->testSource($source);
        $query = new \BO\Zmsbackend\Request\Repository\Request(\BO\Zmsbackend\Query\Base::SELECT);
        $query->setResolveLevel($resolveReferences);
        $query->addConditionRequestSource($source);
        $query->addEntityMapping();
        $requestList = $this->readCollection($query);
        return ($requestList->count()) ? $requestList->sortByCustomKey('id') : $requestList;
    }

    /**
     * @return void
     */
    protected function testSource(string $source)
    {
        if (! (new \BO\Zmsbackend\Source\Service\Source())->readEntity($source)) {
            throw new \BO\Zmsbackend\Source\Exception\UnknownDataSource();
        }
    }

    protected function readCollection(\BO\Zmsbackend\Request\Repository\Request $query): Collection
    {
        $requestList = new Collection();
        $statement = $this->fetchStatement($query);
        while ($requestData = $statement->fetch(\PDO::FETCH_ASSOC)) {
            $request = new Entity($query->postProcessJoins($requestData));
            $requestList->addEntity($request);
        }
        return $requestList;
    }

    public function readList(int $resolveReferences = 0, bool $disableCache = false): Collection
    {
        $cacheKey = "scopeReadList-$resolveReferences";

        if (!$disableCache && \App::$cache && \App::$cache->has($cacheKey)) {
            $result = \App::$cache->get($cacheKey);
        }

        if (empty($result)) {
            $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addEntityMapping()
                ->addResolvedReferences($resolveReferences);
            $result = $this->fetchList($query, new Entity());

            if (\App::$cache) {
                \App::$cache->set($cacheKey, $result);
                if (\App::$log) {
                    \App::$log->info('Scope cache set', ['cache_key' => $cacheKey]);
                }
            }
        }

        $scopeList = new Collection();
        if (count($result)) {
            foreach ($result as $entity) {
                if ($entity instanceof Entity) {
                    $entity = $this->readResolvedReferences($entity, $resolveReferences);
                    $scopeList->addEntity($entity);
                }
            }
        }
        return $scopeList;
    }

    /**
     * Id and durations for the delete crons. readList() joins department, mail, and provider.
     */
    public function readDurationList(): Collection
    {
        $rows = $this->fetchAll(
            'SELECT `StandortID` AS `id`, `aktivierungsdauer` AS `activationDuration`,'
            . ' `reservierungsdauer` AS `reservationDuration`'
            . ' FROM `' . \BO\Zmsbackend\Query\Scope::TABLE . '`'
        );
        $scopeList = new Collection();
        foreach ($rows as $row) {
            $scopeList->addEntity(new Entity([
                'id' => $row['id'],
                'preferences' => [
                    'appointment' => [
                        'activationDuration' => $row['activationDuration'],
                        'reservationDuration' => $row['reservationDuration'],
                    ],
                ],
            ]));
        }
        return $scopeList;
    }

    public function readIsOpened(string|int $scopeId, \DateTimeInterface $now): bool
    {
        $isOpened = false;
        $availabilityList = (new \BO\Zmsbackend\Availability\Service\Availability())->readOpeningHoursListByDate($scopeId, $now, 2);
        if ($availabilityList->isOpened($now)) {
            $isOpened = true;
        }
        return $isOpened;
    }

    public function readIsEnabled(string $scopeId, \DateTimeInterface $now): bool
    {
        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping()
            ->setResolveLevel(0)
            ->addConditionScopeId($scopeId);
        $scope = $this->fetchOne($query, new Entity());
        return (
            $this->readIsOpened($scopeId, $now) &&
            $this->readIsGivenNumberInContingent($scopeId) &&
            ! $scope->getStatus('ticketprinter', 'deactivated')
        );
    }

    public function readWaitingNumberUpdated(string|int $scopeId, \DateTimeInterface $dateTime, bool $respectContingent = true)
    {
        if (! $this->readIsGivenNumberInContingent($scopeId) && $respectContingent) {
            throw new \BO\Zmsbackend\Scope\Exception\GivenNumberCountExceeded();
        }
        $this->perform(
            (new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT))->getQueryLastWaitingNumber(),
            ['scope_id' => $scopeId]
        );
        $entity = $this->readEntity($scopeId, 0, true)->updateStatusQueue($dateTime);
        $scope = $this->updateEntity($scopeId, $entity);
        return $scope->getStatus('queue', 'lastGivenNumber');
    }

    public function readDisplayNumberUpdated(string|int $scopeId)
    {
        $this->perform(
            (new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT))->getQueryLastDisplayNumber(),
            ['scope_id' => $scopeId]
        );
        $entity = $this->readEntity($scopeId, 0, true)->incrementDisplayNumber();
        $scope = $this->updateEntity($scopeId, $entity);
        return $scope->getStatus('queue', 'lastDisplayNumber');
    }

    public function readIsGivenNumberInContingent(string|int $scopeId): bool
    {
        $isInContingent = $this->getReader()
            ->fetchValue((new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT))
            ->getQueryGivenNumbersInContingent(), ['scope_id' => $scopeId]);
        return ($isInContingent) ? true : false;
    }

    public function readQueueList(array $scopeIds, \DateTimeInterface $dateTime, int $resolveReferences = 0, array $withEntities = []): \BO\Zmsentities\Collection\QueueList
    {
        if ($resolveReferences > 0) {
            $queueList = (new \BO\Zmsbackend\Process\Service\Process())
                ->readProcessListByScopesAndTime(
                    $scopeIds,
                    $dateTime,
                    $resolveReferences - 1,
                    $withEntities
                )
                ->toQueueList($dateTime);
        } else {
            $queueList = (new \BO\Zmsbackend\Queue\Service\Queue())
                ->readListByScopeAndTime($scopeIds, $dateTime, $resolveReferences);
        }

        return $queueList->withSortedArrival();
    }

    /**
     * @param string[] $withEntities
     *
     */
    public function readWithWorkstationCount(string $scopeId, \DateTimeInterface $dateTime, int $resolveReferences = 0, array $withEntities = [])
    {
        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT, '', false, null, $withEntities);
        $query
            ->addEntityMapping()
            ->addConditionScopeId($scopeId)
            ->addResolvedReferences($resolveReferences)
            ->addSelectWorkstationCount($dateTime);
        $scope = $this->fetchOne($query, new Entity());
        $scope = $this->readResolvedReferences($scope, $resolveReferences);
        return ($scope->hasId()) ? $scope : null;
    }

    /**
     * @param string[] $withEntities
     *
     */
    public function readQueueListWithWaitingTime(\BO\Zmsentities\Useraccount\AccessInterface $scope, \DateTimeInterface|false $dateTime, int $resolveReferences = 0, array $withEntities = [])
    {
        $timeAverage = (int) $scope->getPreference('queue', 'processingTimeAverage');
        if ($timeAverage <= 0) {
            $scope = (new \BO\Zmsbackend\Scope\Service\Scope())->readEntity($scope->id);
            $timeAverage = (int) $scope->getPreference('queue', 'processingTimeAverage');
        }
        if ($timeAverage <= 0) {
            $timeAverage = 12;
        }
        $queueList = $this->readQueueList([$scope->id], $dateTime, $resolveReferences, $withEntities);
        $workstationCount = $scope->getCalculatedWorkstationCount();
        return $queueList->withEstimatedWaitingTime($timeAverage, $workstationCount, $dateTime);
    }

    public function readScopesQueueListWithWaitingTime(Collection $scopes, \DateTimeInterface $dateTime, int $resolveReferences = 0, array $withEntities = [])
    {
        $timeSum = 0;
        $workstationCount = 0;
        $scopeIds = [];
        foreach ($scopes as $scope) {
            $timeSum += $scope->getPreference('queue', 'processingTimeAverage');
            $workstationCount += $scope->getCalculatedWorkstationCount();
            $scopeIds[] = $scope->id;
        }

        $timeAverage = (int) round($timeSum / $scopes->count());
        if ($timeAverage <= 0) {
            $timeAverage = 12;
        }
        $queueList = $this->readQueueList($scopeIds, $dateTime, $resolveReferences, $withEntities);

        return $queueList->withEstimatedWaitingTime($timeAverage, $workstationCount, $dateTime);
    }

    public function readListWithScopeAdminEmail(int $resolveReferences = 0): Collection
    {
        $scopeList = new Collection();
        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addEntityMapping()
            ->addConditionWithAdminEmail()
            ->addResolvedReferences($resolveReferences);
        $result = $this->fetchList($query, new Entity());
        if (count($result)) {
            foreach ($result as $entity) {
                if ($entity instanceof Entity) {
                    $entity = $this->readResolvedReferences($entity, $resolveReferences);
                    $scopeList->addEntity($entity);
                }
            }
        }
        return $scopeList;
    }

    public function writeEntity(Entity $entity, string|int $parentId, bool $canChangeBookingHorizon = false): ?Entity
    {
        $entity->testValid();
        $this->validateBookingConfiguration($entity, $canChangeBookingHorizon);
        $entity->preferences['appointment']['bookingHorizonDays'] ??= Entity::DEFAULT_BOOKING_HORIZON_DAYS;

        self::$cache = [];
        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::INSERT);
        $values = $query->reverseEntityMapping($entity, $parentId);
        $query->addValues($values);
        $this->writeItem($query);
        $lastInsertId = $this->getWriter()
            ->lastInsertId();
        $entity->id = $lastInsertId;
        $this->replacePreferences($entity, writeBookingHorizon: true);

        $this->removeCacheByContext($entity, $parentId);

        return $this->readEntity($lastInsertId);
    }

    public function updateFromInput(string|int $scopeId, array $input, Useraccount $useraccount): ?Entity
    {
        // Serialize scope edits so defaults are validated against the horizon that will be persisted.
        $this->getWriter();
        if (!$this->fetchValue(ScopeQuery::QUERY_LOCK_SCOPE, ['scope_id' => $scopeId])) {
            throw new ScopeNotFound();
        }
        $existingScope = $this->readEntity($scopeId, 1, true);
        if (!$existingScope) {
            throw new ScopeNotFound();
        }

        $scope = $existingScope->withData($input);
        $scope->id = $existingScope->id;
        $scope->testValid('de_DE', 1);
        $writeBookingHorizon = $this->validateBookingConfiguration(
            $scope,
            $useraccount->isSuperUser(),
            $existingScope
        );
        if (!$useraccount->hasPermissions(['scope'])) {
            $scope = $scope->withProviderSourceFrom($existingScope);
        }

        return $this->updateEntity($scopeId, $scope, writeBookingHorizon: $writeBookingHorizon);
    }

    private function validateBookingConfiguration(
        Entity $scope,
        bool $canChangeBookingHorizon,
        ?Entity $existingScope = null
    ): bool {
        $horizon = $scope->getBookingHorizonDays();
        $horizonChanged = $horizon !== ($existingScope?->getBookingHorizonDays() ?? Entity::DEFAULT_BOOKING_HORIZON_DAYS);
        if ($horizonChanged && !$canChangeBookingHorizon) {
            throw new UserAccountMissingRights('Only technical administrators may change the booking horizon');
        }

        $errors = [];
        $checkDefaults = !$existingScope || $horizonChanged;
        $defaults = ['startInDaysDefault' => ['ab', 1], 'endInDaysDefault' => ['bis', 60]];
        foreach ($defaults as $key => [$label, $default]) {
            $value = $scope->getPreference('appointment', $key, false, $default);
            $previous = $existingScope?->getPreference('appointment', $key, false, $default);
            $checkDefaults = $checkDefaults || (string) $value !== (string) $previous;
            $days = filter_var($value, FILTER_VALIDATE_INT);
            if ($days !== false && $days >= 0 && $days <= $horizon) {
                continue;
            }
            $path = "/preferences/appointment/$key";
            $message = sprintf('„Buchbar %s“ muss zwischen 0 und %d Tagen liegen.', $label, $horizon);
            $errors[$path] = [
                'messages' => ['maximum' => $message],
                'headline' => $path,
                'failed' => 1,
                'data' => $value,
            ];
        }
        if ($checkDefaults && $errors) {
            $exception = new SchemaValidation(sprintf('„Buchbar ab/bis“ muss zwischen 0 und %d Tagen liegen.', $horizon));
            $exception->setSchemaName($scope->getEntityName());
            $exception->data = $errors;
            throw $exception;
        }
        return $horizonChanged;
    }

    public function updateEntity(
        string|int $scopeId,
        Entity $entity,
        int $resolveReferences = 0,
        bool $writeBookingHorizon = false
    ): Entity|null {
        self::$cache = [];

        $departmentId = $this->readDepartmentIdByScopeId($scopeId);

        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::UPDATE);
        $query->addConditionScopeId($scopeId);
        $values = $query->reverseEntityMapping($entity);
        $query->addValues($values);
        $this->writeItem($query);
        $this->replacePreferences($entity, $writeBookingHorizon);

        $this->removeCacheByContext($entity, $departmentId);

        return $this->readEntity($scopeId, $resolveReferences, true);
    }

    public function replacePreferences(Entity $entity, bool $writeBookingHorizon = false): void
    {
        if (isset($entity['preferences'])) {
            $preferenceQuery = new \BO\Zmsbackend\Preferences\Service\Preferences();
            $entityName = 'scope';
            $entityId = $entity['id'];
            foreach ($entity['preferences'] as $groupName => $groupValues) {
                foreach ($groupValues as $name => $value) {
                    if ($groupName === 'appointment' && $name === 'bookingHorizonDays' && !$writeBookingHorizon) {
                        continue;
                    }
                    $preferenceQuery->replaceProperty($entityName, $entityId, $groupName, $name, $value);
                }
            }
        }
    }

    public function updateGhostWorkstationCount(\BO\Zmsentities\Scope $entity, \DateTimeInterface $dateTime): Entity
    {
        $departmentId = $this->readDepartmentIdByScopeId($entity->id);

        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::UPDATE);
        $query->addConditionScopeId($entity->id);
        $values = $query->setGhostWorkstationCountEntityMapping($entity, $dateTime);
        $query->addValues($values);
        $this->writeItem($query);

        $this->removeCacheByContext($entity, $departmentId);

        return $entity;
    }

    public function updateEmergency(string|int $scopeId, \BO\Zmsentities\Scope $entity): Entity|null
    {
        self::$cache = [];
        $departmentId = $this->readDepartmentIdByScopeId($scopeId);

        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::UPDATE);
        $query->addConditionScopeId($scopeId);
        $values = $query->setEmergencyEntityMapping($entity);
        $query->addValues($values);
        $this->writeItem($query);

        $this->removeCacheByContext($entity, $departmentId);

        return $this->readEntity($scopeId, 0, true);
    }

    public function writeImageData(string|int $scopeId, \BO\Zmsentities\Mimepart $entity): \BO\Zmsentities\Mimepart
    {
        if ($entity->mime && $entity->content) {
            $this->deleteImage($scopeId);
            $extension = $entity->getExtension();
            if ($extension == 'jpeg') {
                $extension = 'jpg'; //compatibility ZMS1
            }
            $imageName = 's_' . $scopeId . '_bild.' . $extension;
            $this->getWriter()->perform(
                (new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::REPLACE))->getQueryWriteImageData(),
                array(
                    'imagename' => $imageName,
                    'imagedata' => $entity->content
                )
            );
        }
        $entity->id = $scopeId;
        return $entity;
    }

    public function readImageData(string|int $scopeId): \BO\Zmsentities\Mimepart
    {
        $imageName = 's_' . $scopeId . '_bild';
        $imageData = new \BO\Zmsentities\Mimepart();
        $fileData = $this->getReader()->fetchAll(
            (new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT))->getQueryReadImageData(),
            ['imagename' => "$imageName%"]
        );
        if ($fileData) {
            $imageData->content = $fileData[0]['imagecontent'];
            $imageData->mime = pathinfo($fileData[0]['imagename'])['extension'];
        }
        return $imageData;
    }

    public function deleteImage(string|int $scopeId)
    {
        $imageName = 's_' . $scopeId . '_bild';
        return $this->perform((new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::DELETE))->getQueryDeleteImage(), array(
            'imagename' => "$imageName%"
        ));
    }

    public function deleteEntity(string|int $scopeId): Entity|null
    {
        $processListCount = (new \BO\Zmsbackend\Process\Service\Process())->readProcessListCountByScope($scopeId);
        if (0 < $processListCount) {
            throw new \BO\Zmsbackend\Scope\Exception\ScopeHasProcesses();
        }
        self::$cache = [];

        $departmentId = $this->readDepartmentIdByScopeId($scopeId);

        $entity = $this->readEntity($scopeId);
        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::DELETE);
        $query->addConditionScopeId($scopeId);
        $this->deletePreferences($entity);

        $this->removeCacheByContext($entity, $departmentId);

        return ($this->deleteItem($query)) ? $entity : null;
    }

    public function deletePreferences(\BO\Zmsentities\Scope $entity): void
    {
        $preferenceQuery = new \BO\Zmsbackend\Preferences\Service\Preferences();
        $entityName = 'scope';
        $entityId = $entity['id'];
        foreach ($entity['preferences'] as $groupName => $groupValues) {
            foreach (array_keys($groupValues) as $name) {
                $preferenceQuery->deleteProperty($entityName, $entityId, $groupName, $name);
            }
        }
    }

    public function readDepartmentIdByScopeId(int $scopeId)
    {
        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
        return $this->getReader()->fetchValue($query->getQueryDepartmentIdByScopeId(), [$scopeId]);
    }

    public function readClusterIdsByScopeId(string|int $scopeId): array
    {
        $query = new \BO\Zmsbackend\Query\Scope(\BO\Zmsbackend\Query\Base::SELECT);
        $result = $this->getReader()->fetchAll($query->getQueryClusterIdsByScopeId(), [$scopeId]);
        return array_column($result, 'clusterID');
    }

    /**
     * @return void
     */
    public function removeCacheByContext(Entity $scope, int|string|null $departmentId = null)
    {
        if (!\App::$cache) {
            return;
        }

        $invalidatedKeys = [];

        // Invalidate scope entity cache for all resolveReferences levels (0, 1, 2)
        if (isset($scope->id)) {
            for ($resolveReferences = 0; $resolveReferences <= 2; $resolveReferences++) {
                $key = "scope-{$scope->id}-{$resolveReferences}";
                if (\App::$cache->has($key)) {
                    \App::$cache->delete($key);
                    $invalidatedKeys[] = $key;
                }
            }
        }

        // Invalidate scope list cache for all resolveReferences levels (0, 1, 2)
        for ($resolveReferences = 0; $resolveReferences <= 2; $resolveReferences++) {
            $key = "scopeReadList-{$resolveReferences}";
            if (\App::$cache->has($key)) {
                \App::$cache->delete($key);
                $invalidatedKeys[] = $key;
            }
        }

        // Invalidate scopeReadByDepartmentId cache for all resolveReferences levels (0, 1, 2)
        if ($departmentId) {
            for ($resolveReferences = 0; $resolveReferences <= 2; $resolveReferences++) {
                $key = "scopeReadByDepartmentId-{$departmentId}-{$resolveReferences}";
                if (\App::$cache->has($key)) {
                    \App::$cache->delete($key);
                    $invalidatedKeys[] = $key;
                }
            }
        }

        // Invalidate scopeReadByClusterId cache for all clusters containing this scope
        if (isset($scope->id)) {
            $clusterIds = $this->readClusterIdsByScopeId($scope->id);
            foreach ($clusterIds as $clusterId) {
                for ($resolveReferences = 0; $resolveReferences <= 2; $resolveReferences++) {
                    $key = "scopeReadByClusterId-{$clusterId}-{$resolveReferences}";
                    if (\App::$cache->has($key)) {
                        \App::$cache->delete($key);
                        $invalidatedKeys[] = $key;
                    }
                }
            }
        }

        // Invalidate scopeReadByProviderId cache for all resolveReferences levels (0, 1, 2)
        if (isset($scope->provider) && isset($scope->provider['id']) && $scope->provider['id']) {
            $providerId = $scope->provider['id'];
            for ($resolveReferences = 0; $resolveReferences <= 2; $resolveReferences++) {
                $key = "scopeReadByProviderId-{$providerId}-{$resolveReferences}";
                if (\App::$cache->has($key)) {
                    \App::$cache->delete($key);
                    $invalidatedKeys[] = $key;
                }
            }
        }

        if (!empty($invalidatedKeys) && \App::$log) {
            \App::$log->info('Scope cache invalidated', [
                'scope_id' => isset($scope->id) ? $scope->id : 'unknown',
                'invalidated_keys' => $invalidatedKeys
            ]);
        }
    }

    /**
     * @psalm-api
     */
    public function removeCache(\BO\Zmsentities\Scope $scope): void
    {
        $departmentId = isset($scope->id) ? $this->readDepartmentIdByScopeId($scope->id) : null;
        $this->removeCacheByContext($scope, $departmentId);
    }
}
