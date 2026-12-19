<?php

namespace BO\Zmsbackend\Availability\Service;

use App;
use BO\Zmsbackend\Availability\Exception\AvailabilityListUpdateFailed;
use BO\Zmsbackend\Exception\BadRequest;
use BO\Zmsbackend\Scope\Exception\ScopeNotFound;
use BO\Zmsbackend\Scope\Service\Scope;
use BO\Zmsbackend\Slot\Service\Slot;
use BO\Zmsentities\Availability as Entity;
use BO\Zmsentities\Collection\AvailabilityList as Collection;

/**
 * @SuppressWarnings(Public)
 */
class Availability extends \BO\Zmsbackend\Base implements \BO\Zmsbackend\Interfaces\ResolveReferences
{
    public static $cache = [];

    /**
     * @param false|int|string $availabilityId
     *
     */
    public function readEntity(string|int|false $availabilityId, int $resolveReferences = 0, bool $preferCache = false)
    {
        $cacheKey = "$availabilityId-$resolveReferences";
        if (!$preferCache || !array_key_exists($cacheKey, self::$cache)) {
            $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
            $query
                ->addEntityMapping()
                ->addResolvedReferences($resolveReferences)
                ->addConditionAvailabilityId($availabilityId);
            $availability = $this->fetchOne($query, new Entity());
            $availability = $this->readResolvedReferences($availability, $resolveReferences, $preferCache);
            self::$cache[$cacheKey] = $availability;
        }
        return clone self::$cache[$cacheKey];
    }

    /**
     * @return \BO\Zmsentities\Schema\Entity
     */
    #[\Override]
    public function readResolvedReferences(
        \BO\Zmsentities\Schema\Entity $entity,
        int $resolveReferences,
        bool $preferCache = false
    ) {
        if (1 <= $resolveReferences && $entity->hasId()) {
            if (isset($entity->scope['id'])) {
                $entity['scope'] = (new \BO\Zmsbackend\Scope\Service\Scope())->readEntity(
                    $entity->scope['id'],
                    $resolveReferences - 1,
                    !$preferCache
                );
            }
        }
        return $entity;
    }

    public function readLock(string|int $availabilityId)
    {
        return $this->perform(\BO\Zmsbackend\Availability\Repository\Availability::QUERY_GET_LOCK, ['availabilityId' => $availabilityId]);
    }

    public function readEntityDoubleTypes(string|int $availabilityId, int $resolveReferences = 0)
    {
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addEntityMapping('openinghours')
            ->addResolvedReferences($resolveReferences)
            ->addConditionAvailabilityId($availabilityId)
            ->addConditionDoubleTypes();
        $availability = $this->fetchOne($query, new Entity());
        $availability = $this->readResolvedReferences($availability, $resolveReferences);
        return ($availability->hasId()) ? $availability : null;
    }

    public function readList(
        string|int $scopeId,
        int $resolveReferences = 0,
        ?\DateTimeInterface $startDate = null,
        ?\DateTimeInterface $endDate = null
    ) {
        $scope = new \BO\Zmsentities\Scope(['id' => $scopeId]);
        if (1 <= $resolveReferences) {
            $scope = (new \BO\Zmsbackend\Scope\Service\Scope())->readEntity($scopeId, $resolveReferences - 1);
        }
        $collection = $this->readAvailabilityListByScope($scope, $resolveReferences, $startDate, $endDate);
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addEntityMapping('openinghours')
            ->addConditionOpeningHours()
            ->addResolvedReferences($resolveReferences)
            ->addConditionScopeId($scopeId);
        if ($startDate && $endDate) {
            $query->addConditionTimeframe($startDate, $endDate);
        } elseif ($startDate) {
            $query->addConditionSkipOld($startDate);
        }
        $result = $this->fetchList($query, new Entity());
        if (count($result)) {
            foreach ($result as $entity) {
                $entity['scope'] = $scope;
                $entity->workstationCount['intern'] = 0;
                $entity->workstationCount['public'] = 0;
                if ($entity['type'] == 'appointment') {
                    $entity['description'] = '';
                    $entity->id = '__spontan__' . $entity->id;
                    $entity['type'] = 'openinghours';
                }
                $entity['type'] = ($entity['type'] != 'appointment') ? 'openinghours' : $entity['type'];
                $collection->addEntity($entity);
            }
        }
        return $collection;
    }

    public function readAvailabilityListByScope(
        \BO\Zmsentities\Scope $scope,
        int $resolveReferences = 0,
        ?\DateTimeImmutable $startDate = null,
        ?\DateTimeImmutable $endDate = null
    ): Collection {
        $collection = new Collection();
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionAppointmentHours()
            ->addConditionScopeId($scope->id);
        if ($startDate && $endDate) {
            $query->addConditionTimeframe($startDate, $endDate);
        } elseif ($startDate) {
            $query->addConditionSkipOld($startDate);
        }

        $result = $this->fetchList($query, new Entity());
        if (count($result)) {
            foreach ($result as $entity) {
                if ($entity instanceof Entity) {
                    $entity['scope'] = clone $scope;
                    //skip resolveReferences for using the scope given, TODO check resolvedLevel from scope
                    $collection->addEntity($entity);
                }
            }
        }
        return $collection;
    }

    /*
    ** Terminkunden and Spontankunden rows whose end date is on or before $datetime
    */
    public function readAvailabilityListBefore(\DateTimeImmutable $datetime, int $resolveReferences = 0): Collection
    {
        $collection = new Collection();
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionOnlyOld($datetime);
        $result = $this->fetchList($query, new Entity());
        if (count($result)) {
            foreach ($result as $entity) {
                if ($entity instanceof Entity) {
                    $entity = $this->readResolvedReferences($entity, $resolveReferences);
                    $collection->addEntity($entity);
                }
            }
        }
        return $collection;
    }

    public function readOpeningHoursListByDate(string|int $scopeId, \DateTimeInterface $now, int $resolveReferences = 0): Collection
    {
        $collection = new Collection();
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addEntityMapping('openinghours')
            ->addResolvedReferences($resolveReferences)
            ->addConditionScopeId($scopeId)
            ->addConditionOpeningHours()
            ->addConditionDate($now);
        $result = $this->fetchList($query, new Entity());
        if (count($result)) {
            foreach ($result as $entity) {
                if ($entity instanceof Entity) {
                    $entity = $this->readResolvedReferences($entity, $resolveReferences);
                    $entity->type = 'openinghours';
                    $collection->addEntity($entity);
                }
            }
        }
        return $collection;
    }

    public function readByAppointment(\BO\Zmsentities\Appointment $appointment, int $resolveReferences = 0)
    {
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping();
        $query->addResolvedReferences($resolveReferences);
        $query->addConditionScopeId($appointment->toProperty()->scope->id->get());
        $query->addConditionDate($appointment->toDateTime());
        $query->addConditionAppointmentTime($appointment->toDateTime());
        $entity = $this->fetchOne($query, new Entity());
        $entity->scope = $appointment->scope;
        $entity = $this->readResolvedReferences($entity, $resolveReferences);
        return $entity;
    }

    /**
     * Read all availabilities matching an appointment, overlapping availabilities return more than one entry
     */
    public function readListByAppointment(
        \BO\Zmsentities\Appointment $appointment,
        int $resolveReferences = 0
    ): Collection {
        $collection = new Collection();
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping();
        $query->addResolvedReferences($resolveReferences);
        $query->addConditionScopeId($appointment->toProperty()->scope->id->get());
        $query->addConditionDate($appointment->toDateTime());
        $query->addConditionAppointmentTime($appointment->toDateTime());
        $result = $this->fetchList($query, new Entity());
        foreach ($result as $entity) {
            if ($entity instanceof Entity) {
                $entity->scope = $appointment->scope;
                $entity = $this->readResolvedReferences($entity, $resolveReferences);
                $collection->addEntity($entity);
            }
        }
        return $collection;
    }

    /**
     * write an availability
     *
     * @param \BO\Zmsentities\Availability $entity
     * @param int $resolveReferences
     *
     * @return Entity
     */
    public function writeEntity(\BO\Zmsentities\Availability $entity, int $resolveReferences = 0)
    {
        self::$cache = [];
        $entity->testValid();
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::INSERT);
        $values = $query->reverseEntityMapping($entity);
        $query->addValues($values);
        if (!$this->writeItem($query)) {
            throw new \BO\Zmsbackend\Availability\Exception\AvailabilityCreateFailed();
        }
        $entity->id = $this->getWriter()->lastInsertId();
        return $this->readEntity($entity->id, $resolveReferences);
    }

    /**
     * update an availability
     *
     * @param int|string $entityId
     *
     * @return Entity
     *
     */
    public function updateEntity($entityId, \BO\Zmsentities\Availability $entity, int $resolveReferences = 0)
    {
        self::$cache = [];
        $entity->testValid();
        $query = new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::UPDATE);
        $query->addConditionAvailabilityId($entityId);
        $values = $query->reverseEntityMapping($entity);
        $query->addValues($values);
        $this->writeItem($query);
        return $this->readEntity($entityId, $resolveReferences);
    }

    /**
     * @return array{Collection, array}
     */
    public function updateList(array $input, \DateTimeImmutable $selectedDate, int $resolveReferences): array
    {
        $scopeId = $this->readCommonScopeId($input);
        $scope = (new Scope())->readEntity($scopeId, 1, true);
        if (!$scope) {
            throw new ScopeNotFound();
        }
        $existing = $this->readAvailabilityListByScope($scope, 1);
        $availabilities = new Collection();
        $errors = [];
        foreach ($input as $data) {
            $availability = new Entity($data);
            $availability->testValid();
            $availability->scope = clone $scope;
            $availability->bookingHorizonDays = $scope->getBookingHorizonDays();
            $validationErrors = $this->validateBookableAvailability($availability, $existing, $selectedDate);
            if ($validationErrors) {
                $errors = array_merge($errors, $validationErrors);
            } else {
                $existing->addEntity($availability);
            }
            $availabilities->addEntity($availability);
        }

        $updated = new Collection();
        if ($errors) {
            App::$log->warning('AvailabilityListUpdateFailed: Validation failed', [
                'ids' => array_filter(array_map(
                    static fn (Entity $availability) => $availability->id,
                    $availabilities->getArrayCopy()
                )),
                'scope_id' => $scopeId,
                'errors' => $errors,
            ]);
            return [$updated, $errors];
        }

        $this->getWriter();
        $history = new AvailabilityHistory();
        $slot = new Slot();
        foreach ($availabilities as $availability) {
            $saved = $this->saveAvailability($availability, $resolveReferences, $history);
            // Slot calculation needs the authoritative scope even for a response with resolveReferences=0.
            $slot->writeCalculatedSlots($saved->withProperty('scope', $scope), true);
            $updated->addEntity($saved);
        }

        return [$updated, []];
    }

    private function readCommonScopeId(array $availabilities): int
    {
        $scopeId = null;
        foreach ($availabilities as $index => $availability) {
            $currentScopeId = $availability['scope']['id'] ?? null;
            if (!$currentScopeId) {
                App::$log->warning('Missing scope id in availability', ['index' => $index]);
                throw new BadRequest('Missing scope id in availability list');
            }
            if ($scopeId !== null && $currentScopeId !== $scopeId) {
                App::$log->warning('Inconsistent scopes in availability list', [
                    'first_scope' => $scopeId,
                    'different_scope' => $currentScopeId,
                    'index' => $index,
                ]);
                throw new BadRequest('All availabilities must belong to the same scope');
            }
            $scopeId = $currentScopeId;
        }
        return (int) $scopeId;
    }

    private function validateBookableAvailability(
        Entity $availability,
        Collection $existing,
        \DateTimeImmutable $selectedDate
    ): array {
        $scope = $availability->scope;
        $horizon = $scope->getBookingHorizonDays();
        $start = filter_var(
            $availability->bookable['startInDays'] ?? $scope->getPreference('appointment', 'startInDaysDefault', false, 1),
            FILTER_VALIDATE_INT
        );
        $end = filter_var(
            $availability->bookable['endInDays'] ?? $scope->getPreference('appointment', 'endInDaysDefault', false, 60),
            FILTER_VALIDATE_INT
        );
        if ($start === false || $end === false) {
            return [[
                'type' => 'bookableDayRangeInteger',
                'message' => 'Die Werte bei „Buchbar“ müssen ganze Zahlen sein.'
            ]];
        }
        if ($availability->bookable['endInDays'] === null) {
            $end = min($end, $horizon);
        }

        // Resolve blank form fields on save, as for other new openings.
        $availability->bookable['startInDays'] = $start;
        $availability->bookable['endInDays'] = $end;
        return $existing->validateTimeRangesAndRules(
            $availability->getStartDateTime(),
            $availability->getEndDateTime(),
            $selectedDate,
            $availability->kind ?? 'default',
            $start,
            $end,
            $availability->weekday,
            $horizon
        );
    }

    private function saveAvailability(Entity $availability, int $resolveReferences, AvailabilityHistory $history): Entity
    {
        $isUpdate = $availability->hasId();
        if ($isUpdate) {
            $existing = $this->readEntity($availability->id);
            if (!$existing->hasId()) {
                throw new AvailabilityListUpdateFailed();
            }
            $availability->version = $existing->version + 1;

            $openingHours = $this->readEntityDoubleTypes($existing->id);
            if ($openingHours) {
                $openingHours->workstationCount['intern'] = 0;
                $openingHours->workstationCount['public'] = 0;
                $openingHours->description = '';
                $openingHours->type = 'openinghours';
                $this->writeEntity($openingHours);
            }
            $saved = $this->updateEntity($availability->id, $availability, $resolveReferences);
            $history->writeUpdated($saved);
        } else {
            $saved = $this->writeEntity($availability, $resolveReferences);
            $history->writeCreated($saved);
        }

        App::$log->info($isUpdate ? 'Updated availability' : 'Created new availability', [
            'id' => $saved->id,
            'scope_id' => $availability->scope['id'],
            'version' => $saved->version,
            'startDate' => $availability->startDate,
            'endDate' => $availability->endDate,
            'startTime' => $availability->startTime,
            'endTime' => $availability->endTime,
            'type' => $availability->type,
            'operation' => $isUpdate ? 'update' : 'create',
        ]);
        return $saved;
    }

    /**
     * remove an availability
     *
     * @param int|string $availabilityId
     *
     * @return Entity|null
     */
    public function deleteEntity($availabilityId)
    {
        self::$cache = [];
        $query =  new \BO\Zmsbackend\Availability\Repository\Availability(\BO\Zmsbackend\Query\Base::DELETE);
        $query->addConditionAvailabilityId($availabilityId);
        return $this->deleteItem($query);
    }
}
