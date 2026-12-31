<?php

namespace BO\Zmsbackend\Useraccount\Service;

use BO\Zmsbackend\Application as App;
use BO\Zmsentities\Useraccount as Entity;
use BO\Zmsentities\Collection\UseraccountList as Collection;

/**
 * @SuppressWarnings(Public)
 * @SuppressWarnings(TooManyMethods)
 * @SuppressWarnings(ExcessiveClassComplexity)
 *
 */
class Useraccount extends \BO\Zmsbackend\Base
{
    private const string CACHE_VERSION_KEY = 'useraccountCacheVersion';
    private const string CACHE_INDEX_PREFIX = 'useraccountCacheIndex-';
    private const string CACHE_INDEX_GLOBAL = 'all';

    /**
     * Read or initialize the cache version for all useraccount-related cache entries.
     */
    protected function getUseraccountCacheVersion(): int
    {
        if (!App::$cache) {
            return 1;
        }

        $version = App::$cache->get(self::CACHE_VERSION_KEY);
        if (!is_int($version) || $version < 1) {
            $version = 1;
            App::$cache->set(self::CACHE_VERSION_KEY, $version);
        }

        return $version;
    }

    public function invalidateAllCaches(): void
    {
        if (!App::$cache) {
            return;
        }
        App::$cache->set(self::CACHE_VERSION_KEY, $this->getUseraccountCacheVersion() + 1);
    }

    /**
     * Register a cache key for one or more department IDs so we can invalidate
     * only the affected department-based caches later on.
     *
     * Note: This method uses a non-atomic read-modify-write pattern which may
     * experience race conditions under high concurrency. Lost index entries are
     * handled by the version-bump fallback in removeCache(), ensuring eventual
     * consistency at the cost of a full cache invalidation.
     *
     * @see https://github.com/it-at-m/eappointment/issues/1804
     *      Migration to Redis for atomic operations is tracked in issue #1804.
     *
     * @param array $departmentIds Department IDs to associate with the cache key
     * @param string $cacheKey The cache key to register
     */
    protected function registerCacheKeyForDepartments(array $departmentIds, string $cacheKey): void
    {
        if (!App::$cache || empty($departmentIds)) {
            return;
        }

        $departmentIds = array_values(array_unique(array_filter($departmentIds, function ($id) {
            return $id !== null && $id !== '';
        })));

        foreach ($departmentIds as $departmentId) {
            $indexKey = $this->getCacheIndexKey($departmentId);
            $existing = App::$cache->get($indexKey);
            if (!is_array($existing)) {
                $existing = [];
            }
            if (!in_array($cacheKey, $existing, true)) {
                $existing[] = $cacheKey;
                App::$cache->set($indexKey, $existing);
            }
        }
    }

    protected function deleteCacheKey(string $cacheKey): bool
    {
        if (!App::$cache) {
            return false;
        }

        if (App::$cache->has($cacheKey)) {
            App::$cache->delete($cacheKey);
            return true;
        }

        return false;
    }

    protected function invalidateDepartmentCaches(array $departmentIds): bool
    {
        if (!App::$cache) {
            return false;
        }

        $departmentIds = array_values(array_unique(array_filter($departmentIds, function ($id) {
            return $id !== null && $id !== '';
        })));

        $foundAny = false;

        foreach ($departmentIds as $departmentId) {
            $indexKey = $this->getCacheIndexKey($departmentId);
            $indexExists = App::$cache->has($indexKey);
            $cacheKeys = $indexExists ? App::$cache->get($indexKey) : [];
            if (!is_array($cacheKeys)) {
                $cacheKeys = [];
            }

            if ($indexExists) {
                $foundAny = true;
            }

            foreach ($cacheKeys as $cacheKey) {
                if ($this->deleteCacheKey($cacheKey)) {
                    $foundAny = true;
                }
            }

            App::$cache->delete($indexKey);
        }

        return $foundAny;
    }

    protected function getCacheIndexKey(string|int $departmentId): string
    {
        return self::CACHE_INDEX_PREFIX . $departmentId;
    }

    protected function extractDepartmentIdsFromEntity(\BO\Zmsentities\Useraccount $useraccount): array
    {
        $ids = [];
        foreach ($useraccount->getDepartmentList() as $department) {
            if (is_object($department) && isset($department->id)) {
                $ids[] = $department->id;
            } elseif (is_array($department) && isset($department['id'])) {
                $ids[] = $department['id'];
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    protected function readDepartmentIdsForLoginName(string $loginName): array
    {
        if (!$loginName) {
            return [];
        }

        $query = \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_READ_ASSIGNED_DEPARTMENTS;
        $departmentData = $this->getReader()->fetchAll($query, ['useraccountName' => $loginName]);

        $ids = [];
        foreach ($departmentData as $row) {
            if (isset($row['id'])) {
                $ids[] = $row['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    protected function collectDepartmentIdsForInvalidation(\BO\Zmsentities\Useraccount $useraccount, array $previousDepartmentIds = []): array
    {
        $currentFromEntity = $this->extractDepartmentIdsFromEntity($useraccount);
        $currentFromDatabase = $this->readDepartmentIdsForLoginName($useraccount->id ?? null);

        $departmentIds = array_merge(
            $previousDepartmentIds,
            $currentFromEntity,
            $currentFromDatabase
        );

        $departmentIds[] = self::CACHE_INDEX_GLOBAL;

        return array_values(array_unique(array_filter($departmentIds, function ($id) {
            return $id !== null && $id !== '';
        })));
    }

    protected function collectUseraccountIdentifiers(\BO\Zmsentities\Useraccount $useraccount): array
    {
        $identifiers = [];

        if (isset($useraccount->id)) {
            $identifiers[] = $useraccount->id;
        }

        if (isset($useraccount->loginname) && $useraccount->loginname !== $useraccount->id) {
            $identifiers[] = $useraccount->loginname;
        }

        return array_values(array_unique(array_filter($identifiers, function ($identifier) {
            return $identifier !== null && $identifier !== '';
        })));
    }

    protected function applyWorkstationAccessFilter(\BO\Zmsbackend\Useraccount\Repository\Useraccount $query, ?\BO\Zmsentities\Workstation $workstation): bool
    {
        if (!$workstation || $workstation->getUseraccount()->isSuperUser()) {
            return true; // No filtering needed for superusers
        }

        $workstationUserId = $this->readEntityIdByLoginName($workstation->getUseraccount()->id);
        $workstationDepartmentIds = $workstation->getDepartmentList()->getIds();

        // If no departments loaded, return empty result for security
        if (empty($workstationDepartmentIds)) {
            return false; // Signal to return empty collection
        }

        $query->addConditionWorkstationAccess(
            $workstationUserId,
            $workstationDepartmentIds,
            false // We already checked isSuperUser above
        );

        return true;
    }
    /**
     * Sanitize cache key by replacing reserved characters
     * Reserved characters: {}()/\@:
     *
     * @return string|string[]
     *
     */
    protected function sanitizeCacheKey(string $key): array|string
    {
        return str_replace(['{', '}', '(', ')', '/', '\\', '@', ':'], '_', $key);
    }

    public function readIsUserExisting(string $loginName, string|false $password = false): bool
    {
        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping()
            ->setResolveLevel(0)
            ->addConditionLoginName($loginName);
        if ($password) {
            $query->addConditionPassword($password);
        }
        $useraccount = $this->fetchOne($query, new Entity());
        return ($useraccount->hasId()) ? true : false;
    }

    public function readEntity(string $loginname, int $resolveReferences = 1, bool $disableCache = false)
    {
        $version = $this->getUseraccountCacheVersion();
        $cacheKey = $this->sanitizeCacheKey("useraccount-v{$version}-$loginname-$resolveReferences");
        $useraccount = null;

        if (!$disableCache && App::$cache && App::$cache->has($cacheKey)) {
            $useraccount = App::$cache->get($cacheKey);
            if ($useraccount && App::$log) {
                App::$log->info('Useraccount cache hit', [
                    'cache_key' => $cacheKey,
                    'loginname' => $loginname,
                    'resolveReferences' => $resolveReferences,
                ]);
            }
        }

        if (empty($useraccount)) {
            $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionLoginName($loginname);
            $useraccount = $this->fetchOne($query, new Entity());
            if (!$useraccount->hasId()) {
                return null;
            }

            $useraccount = $this->readResolvedReferences($useraccount, $resolveReferences);

            if (App::$cache) {
                App::$cache->set($cacheKey, $useraccount);
                if (App::$log) {
                    App::$log->info('Useraccount cache set', [
                        'cache_key' => $cacheKey,
                        'loginname' => $loginname,
                        'resolveReferences' => $resolveReferences,
                        'useraccount_id' => $useraccount->id
                    ]);
                }
            }
        }

        return $useraccount;
    }

    /**
     * @return Entity
     */
    #[\Override]
    public function readResolvedReferences(\BO\Zmsentities\Schema\Entity $entity, int $resolveReferences): Entity
    {
        if (!$entity instanceof Entity) {
            throw new \InvalidArgumentException('Expected ' . Entity::class);
        }
        if (0 < $resolveReferences && $entity->toProperty()->id->get()) {
            $entity->departments = $this->readAssignedDepartmentList($entity, $resolveReferences);
        }
        return $entity;
    }

    /**
     * @SuppressWarnings(NPathComplexity)
     */
    public function readList(int $resolveReferences = 0, bool $disableCache = false, ?\BO\Zmsentities\Workstation $workstation = null)
    {
        $version = $this->getUseraccountCacheVersion();
        $workstationKey = '';
        if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
            $workstationKey = '-workstation-' . $workstation->getUseraccount()->id;
        }
        $cacheKey = $this->sanitizeCacheKey("useraccountReadList-v{$version}-$resolveReferences$workstationKey");
        $result = null;

        if (!$disableCache && App::$cache && App::$cache->has($cacheKey)) {
            $result = App::$cache->get($cacheKey);
            if ($result && App::$log) {
                App::$log->info('Useraccount list cache hit', [
                    'cache_key' => $cacheKey,
                    'resolveReferences' => $resolveReferences,
                    'count' => $result->count()
                ]);
            }
        }

        if (empty($result)) {
            $collection = new Collection();
            $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addOrderByName();

            // Apply workstation access filtering if provided
            if (!$this->applyWorkstationAccessFilter($query, $workstation)) {
                $result = new Collection();
                return $result;
            }

            $result = $this->fetchList($query, new Entity());
            if (count($result)) {
                foreach ($result as $entity) {
                    $collection->addEntity($entity);
                }
                if (0 < $resolveReferences) {
                    $departmentMap = $this->readAssignedDepartmentListsForAll($collection, $resolveReferences - 1);
                    foreach ($collection as $entity) {
                        if (isset($departmentMap[$entity->id])) {
                            $entity->departments = $departmentMap[$entity->id];
                        }
                    }
                }
            }
            $result = $collection;

            if (App::$cache) {
                App::$cache->set($cacheKey, $result);
                $this->registerCacheKeyForDepartments([self::CACHE_INDEX_GLOBAL], $cacheKey);
                if (App::$log) {
                    App::$log->info('Useraccount list cache set', [
                        'cache_key' => $cacheKey,
                        'resolveReferences' => $resolveReferences,
                        'count' => $result->count()
                    ]);
                }
            }
        }

        return $result;
    }

    protected function readListStatement(\PDOStatement $statement, int $resolveReferences): Collection
    {
        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
        $collection = new Collection();
        while ($userAccountData = $statement->fetch(\PDO::FETCH_ASSOC)) {
            $entity = new Entity($query->postProcessJoins($userAccountData));
            $collection->addEntity($entity);
        }
        if (0 < $resolveReferences && count($collection) > 0) {
            $departmentMap = $this->readAssignedDepartmentListsForAll($collection, $resolveReferences - 1);
            foreach ($collection as $entity) {
                if (isset($departmentMap[$entity->id])) {
                    $entity->departments = $departmentMap[$entity->id];
                }
            }
        }
        return $collection;
    }

    public function readAssignedDepartmentList(Entity $useraccount, int $resolveReferences = 0)
    {
        if ($useraccount->isSuperUser()) {
            $query = \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_READ_SUPERUSER_DEPARTMENTS;
            $departmentData = $this->getReader()->fetchAll($query);
        } else {
            $query = \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_READ_ASSIGNED_DEPARTMENTS;
            $departmentData = $this->getReader()->fetchAll($query, ['useraccountName' => $useraccount->id]);
        }
        return $this->buildDepartmentList($departmentData, $resolveReferences);
    }

    protected function readAssignedDepartmentListsForAll(Collection $useraccounts, int $resolveReferences = 0): array
    {
        if (count($useraccounts) === 0) {
            return [];
        }

        list($superusers, $regularUsers) = $this->separateSuperusersFromRegularUsers($useraccounts);
        $result = [];

        if (count($superusers) > 0) {
            $result = array_merge($result, $this->loadSuperuserDepartments($superusers, $resolveReferences));
        }

        if (count($regularUsers) > 0) {
            $result = array_merge($result, $this->loadRegularUserDepartments($regularUsers, $resolveReferences));
        }

        return $result;
    }

    /**
     * @return array[]
     *
     */
    protected function separateSuperusersFromRegularUsers(Collection $useraccounts): array
    {
        $superusers = [];
        $regularUsers = [];
        foreach ($useraccounts as $useraccount) {
            if ($useraccount->isSuperUser()) {
                $superusers[] = $useraccount->id;
            } else {
                $regularUsers[] = $useraccount->id;
            }
        }
        return [$superusers, $regularUsers];
    }

    protected function loadSuperuserDepartments(array $superusers, int $resolveReferences = 0): array
    {
        // Load all departments once - all superusers have access to all departments
            $query = \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_READ_SUPERUSER_DEPARTMENTS;
            $departmentIds = $this->getReader()->fetchAll($query);
        $departmentList = $this->buildDepartmentList($departmentIds, $resolveReferences);

        // Reuse the same list for all superusers - no need to clone since they all get the same departments
        $result = [];
        foreach ($superusers as $useraccountName) {
            $result[$useraccountName] = $departmentList;
        }
        return $result;
    }

    protected function loadRegularUserDepartments(array $regularUsers, int $resolveReferences = 0)
    {
        $placeholders = str_repeat('?,', count($regularUsers) - 1) . '?';
        $query = str_replace(':useraccountNames', $placeholders, \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_READ_ASSIGNED_DEPARTMENTS_FOR_ALL);
        $allAssignments = $this->getReader()->fetchAll($query, $regularUsers);

        $assignmentsByUser = $this->groupAssignmentsByUser($allAssignments);
        return $this->buildDepartmentListsForUsers($regularUsers, $assignmentsByUser, $resolveReferences);
    }

    /**
     * @return array[]
     *
     */
    protected function groupAssignmentsByUser(array $allAssignments): array
    {
        $assignmentsByUser = [];
        foreach ($allAssignments as $assignment) {
            $useraccountName = $assignment['useraccountName'];
            if (!isset($assignmentsByUser[$useraccountName])) {
                $assignmentsByUser[$useraccountName] = [];
            }
            $assignmentsByUser[$useraccountName][] = $assignment;
        }
        return $assignmentsByUser;
    }

    /**
     * @return \BO\Zmsentities\Collection\DepartmentList[]
     *
     */
    protected function buildDepartmentListsForUsers(array $useraccountNames, array $assignmentsByUser, int $resolveReferences = 0): array
    {
        // Collect ALL unique department IDs from all useraccounts
        $allDepartmentIds = [];
        $departmentIdsByUser = [];

        foreach ($useraccountNames as $useraccountName) {
            $departmentIdsByUser[$useraccountName] = [];
            if (isset($assignmentsByUser[$useraccountName])) {
                foreach ($assignmentsByUser[$useraccountName] as $item) {
                    $departmentId = $item['id'];
                    if (!isset($allDepartmentIds[$departmentId])) {
                        $allDepartmentIds[$departmentId] = true;
                    }
                    $departmentIdsByUser[$useraccountName][] = $departmentId;
                }
            }
        }

        // Load ALL departments in ONE query
        $allDepartments = [];
        if (!empty($allDepartmentIds)) {
            $uniqueDepartmentIds = array_keys($allDepartmentIds);
            $allDepartments = (new \BO\Zmsbackend\Department\Service\Department())->readEntitiesByIds($uniqueDepartmentIds, $resolveReferences);
        }

        // Build department lists for each useraccount from the pre-loaded departments
        $result = [];
        foreach ($useraccountNames as $useraccountName) {
            $departmentList = new \BO\Zmsentities\Collection\DepartmentList();
            if (isset($departmentIdsByUser[$useraccountName])) {
                foreach ($departmentIdsByUser[$useraccountName] as $departmentId) {
                    if (isset($allDepartments[$departmentId])) {
                        // Clone department so each useraccount gets its own instance
                        $departmentList->addEntity(clone $allDepartments[$departmentId]);
                    }
                }
            }
            $result[$useraccountName] = $departmentList;
        }

        return $result;
    }

    protected function buildDepartmentList(array $items, int $resolveReferences = 0): \BO\Zmsentities\Collection\DepartmentList
    {
        $departmentList = new \BO\Zmsentities\Collection\DepartmentList();

        if (empty($items)) {
            return $departmentList;
        }

        $departmentIds = [];
        foreach ($items as $item) {
            $departmentIds[] = $item['id'];
        }

        $departments = (new \BO\Zmsbackend\Department\Service\Department())->readEntitiesByIds($departmentIds, $resolveReferences);

        foreach ($departmentIds as $id) {
            if (isset($departments[$id])) {
                // Clone department so the list has its own instances
                $departmentList->addEntity(clone $departments[$id]);
            }
        }

        return $departmentList;
    }

    public function readEntityByAuthKey(string $xAuthKey, int $resolveReferences = 0)
    {
        $hashedAuthKey = hash('sha256', $xAuthKey);
        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionXauthKey($hashedAuthKey);
        $entity = ($hashedAuthKey) ? $this->fetchOne($query, new Entity()) : new Entity();
        return $this->readResolvedReferences($entity, $resolveReferences);
    }

    public function readEntityByUserId(string|int $userId, int $resolveReferences = 0)
    {
        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addEntityMapping()
            ->addResolvedReferences($resolveReferences)
            ->addConditionUserId($userId);
        $entity = ($userId) ? $this->fetchOne($query, new Entity()) : new Entity();
        return $this->readResolvedReferences($entity, $resolveReferences);
    }

    /**
     * @SuppressWarnings(NPathComplexity)
     */
    public function readCollectionByDepartmentIds(array $departmentIds, int $resolveReferences = 0, bool $disableCache = false, ?\BO\Zmsentities\Workstation $workstation = null)
    {
        sort($departmentIds);
        $version = $this->getUseraccountCacheVersion();
        $workstationKey = '';
        if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
            $workstationKey = '-workstation-' . $workstation->getUseraccount()->id;
        }
        $cacheKey = $this->sanitizeCacheKey("useraccountReadByDepartmentIds-v{$version}-" . implode(',', $departmentIds) . "-$resolveReferences$workstationKey");
        $result = null;

        if (!$disableCache && App::$cache && App::$cache->has($cacheKey)) {
            $result = App::$cache->get($cacheKey);
            if ($result && App::$log) {
                App::$log->info('Useraccount department list cache hit', [
                    'cache_key' => $cacheKey,
                    'department_ids' => $departmentIds,
                    'resolveReferences' => $resolveReferences,
                    'count' => $result->count()
                ]);
            }
        }

        if (empty($result)) {
            $collection = new Collection();
            $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addResolvedReferences($resolveReferences)
            ->addConditionDepartmentIds($departmentIds)
            ->addEntityMapping()
            ->addOrderByName();

            // Exclude superusers if workstation user is not superuser
            if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
                $query->addConditionExcludeSuperusers();
            }

            $result = $this->fetchList($query, new Entity());
            if (count($result)) {
                foreach ($result as $entity) {
                    $collection->addEntity($entity);
                }
                if (0 < $resolveReferences) {
                    $departmentMap = $this->readAssignedDepartmentListsForAll($collection, $resolveReferences - 1);
                    foreach ($collection as $entity) {
                        if (isset($departmentMap[$entity->id])) {
                            $entity->departments = $departmentMap[$entity->id];
                        }
                    }
                }
            }
            $result = $collection;

            if (App::$cache) {
                App::$cache->set($cacheKey, $result);
                $this->registerCacheKeyForDepartments($departmentIds, $cacheKey);
                if (App::$log) {
                    App::$log->info('Useraccount department list cache set', [
                        'cache_key' => $cacheKey,
                        'department_ids' => $departmentIds,
                        'resolveReferences' => $resolveReferences,
                        'count' => $result->count()
                    ]);
                }
            }
        }

        return $result;
    }

    public function writeEntity(\BO\Zmsentities\Useraccount $entity, int $resolveReferences = 0)
    {
        if ($this->readIsUserExisting($entity->id)) {
            throw new \BO\Zmsbackend\Useraccount\Exception\DuplicateEntry();
        }

        $roleNames = $this->extractRequestedRoleNames($entity);
        if (count($roleNames) !== 1) {
            throw new \BO\Zmsbackend\Useraccount\Exception\RoleAssignmentFailed();
        }

        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::INSERT);
        $values = $query->reverseEntityMapping($entity);
        $query->addValues($values);
        $this->writeItem($query);

        $userId = (int) $this->readEntityIdByLoginName($entity->id);
        $this->replaceUserRoles($userId, $roleNames);
        $this->updateAssignedDepartments($entity);

        $this->removeCache($entity);

        return $this->readEntity($entity->getId(), $resolveReferences, true);
    }

    protected function extractRequestedRoleNames(Entity $entity): array
    {
        $roles = $entity->offsetExists('roles') ? $entity['roles'] : [];
        if (!is_array($roles)) {
            return [];
        }

        $requestedRoles = [];
        foreach ($roles as $roleName) {
            if (!is_string($roleName)) {
                continue;
            }

            $roleName = trim($roleName);
            if ($roleName === '' || isset($requestedRoles[$roleName])) {
                continue;
            }

            $requestedRoles[$roleName] = true;
        }

        return array_keys($requestedRoles);
    }

    protected function replaceUserRoles(int $userId, array $roleNames): void
    {
        if (count($roleNames) !== 1) {
            throw new \BO\Zmsbackend\Useraccount\Exception\RoleAssignmentFailed();
        }

        $this->perform(\BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_DELETE_USER_ROLES, [$userId]);

        $placeholders = implode(', ', array_fill(0, count($roleNames), '?'));
        $query = str_replace(
            ':roleNames',
            $placeholders,
            \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_INSERT_USER_ROLES_BY_NAME
        );

        $this->perform($query, array_merge([$userId], $roleNames));

        $count = (int) $this->fetchValue(
            'SELECT COUNT(*) FROM user_role WHERE user_id = ?',
            [$userId]
        );

        if ($count !== 1) {
            throw new \BO\Zmsbackend\Useraccount\Exception\RoleAssignmentFailed();
        }
    }

    public function writeUpdatedEntity(string $loginName, Entity $entity, int $resolveReferences = 0)
    {
        $previousDepartmentIds = $this->readDepartmentIdsForLoginName($loginName);
        $userId = null;
        $roleNames = [];

        // Extract requested role names (if present)
        $requestedRoles = $this->extractRequestedRoleNames($entity);

        if (count($requestedRoles) > 0) {
            $userId = (int) $this->readEntityIdByLoginName($loginName);
            $roleNames = $requestedRoles;
        }

        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::UPDATE);
        $query->addConditionLoginName($loginName);
        $values = $query->reverseEntityMapping($entity);
        $query->addValues($values);
        $this->writeItem($query);
        $this->updateAssignedDepartments($entity);

        if (count($roleNames) > 0) {
            try {
                $this->replaceUserRoles($userId, $roleNames);
            } catch (\Throwable $e) {
                if (App::$log) {
                    App::$log->warning('user_role update on useraccount save failed', [
                        'login' => $loginName,
                        'message' => $e->getMessage(),
                    ]);
                }
                throw $e;
            }
        }

        $this->removeCache($entity, $previousDepartmentIds, $loginName);

        return $this->readEntity($entity->getId(), $resolveReferences, true);
    }

    /**
     * @return list<array{id: int|string, loginName: string, password: string}>
     */
    public function readLegacyStoredCredentials(): array
    {
        $rows = $this->fetchAll(
            \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_READ_LEGACY_STORED_CREDENTIALS
        );
        $legacyRows = [];
        foreach ($rows as $row) {
            $entity = new Entity([
                'id' => $row['loginName'],
                'password' => $row['password'],
            ]);
            if ($entity->isLegacyStoredCredential()) {
                $legacyRows[] = [
                    'id' => $row['id'],
                    'loginName' => $row['loginName'],
                    'password' => $row['password'],
                ];
            }
        }
        return $legacyRows;
    }

    public function writeWrappedStoredCredential(
        int|string $id,
        string $loginName,
        string $currentHash,
        string $wrappedHash
    ): bool {
        $updated = $this->fetchAffected(
            \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_WRITE_WRAPPED_STORED_CREDENTIAL,
            [$wrappedHash, $id, $currentHash]
        );
        if ($updated < 1) {
            return false;
        }
        $entity = $this->readEntity($loginName, 0, true);
        if ($entity) {
            $this->removeCache($entity);
        } else {
            $this->removeCache(new Entity(['id' => $loginName]));
        }
        return true;
    }

    public function deleteEntity(string $loginName): bool
    {
        // Read entity before deletion to get cache info
        $entity = $this->readEntity($loginName, 0, true);
        $previousDepartmentIds = $this->readDepartmentIdsForLoginName($loginName);

        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::DELETE);
        $query->addConditionLoginName($loginName);
        $this->deleteAssignedDepartments($loginName);
        $result = $this->deleteItem($query);

        if ($entity && $entity->hasId()) {
            $this->removeCache($entity, $previousDepartmentIds, $loginName);
        }

        return $result;
    }

    protected function updateAssignedDepartments(Entity $entity): void
    {
        $loginName = $entity->id;
        if (!$entity->isSuperUser()) {
            $this->deleteAssignedDepartments($loginName);
            $userId = $this->readEntityIdByLoginName($loginName);
            foreach ($entity->getDepartmentList() as $department) {
                $this->perform(
                    \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_WRITE_ASSIGNED_DEPARTMENTS,
                    array(
                        $userId,
                        $department['id']
                    )
                );
            }
        }
    }

    protected function readEntityIdByLoginName(string $loginName)
    {
        $query = \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_READ_ID_BY_USERNAME;
        $result = $this->getReader()->fetchOne($query, [$loginName]);
        return $result['id'];
    }

    protected function deleteAssignedDepartments(string $loginName)
    {
        $query = \BO\Zmsbackend\Useraccount\Repository\Useraccount::QUERY_DELETE_ASSIGNED_DEPARTMENTS;
        $userId = $this->readEntityIdByLoginName($loginName);
        return $this->perform($query, [$userId]);
    }

    protected function buildSearchCacheKey(string $prefix, int $resolveReferences, ?\BO\Zmsentities\Workstation $workstation, string $queryString, array $departmentIds = []): string
    {
        $version = $this->getUseraccountCacheVersion();
        $workstationKey = '';
        if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
            $workstationKey = '-workstation-' . $workstation->getUseraccount()->id;
        }
        $departmentKey = empty($departmentIds) ? '' : '-' . implode(',', $departmentIds);
        return $this->sanitizeCacheKey(
            "{$prefix}-v{$version}{$departmentKey}-$resolveReferences$workstationKey-query-" . md5($queryString)
        );
    }

    protected function getCachedResult(string $cacheKey, bool $disableCache, string $logMessage, array $logContext = [])
    {
        $result = null;
        if (!$disableCache && App::$cache && App::$cache->has($cacheKey)) {
            $result = App::$cache->get($cacheKey);
            if ($result && App::$log) {
                $logContext['cache_key'] = $cacheKey;
                $logContext['count'] = $result->count();
                App::$log->info($logMessage, $logContext);
            }
        }
        return $result;
    }

    protected function setCachedResult(string $cacheKey, \BO\Zmsentities\Collection\UseraccountList $result, array $departmentIds, string $logMessage, array $logContext = []): void
    {
        if (App::$cache) {
            App::$cache->set($cacheKey, $result);
            $this->registerCacheKeyForDepartments($departmentIds, $cacheKey);
            if (App::$log) {
                $logContext['cache_key'] = $cacheKey;
                $logContext['count'] = $result->count();
                App::$log->info($logMessage, $logContext);
            }
        }
    }

    protected function executeSearchQuery(array $parameter, int $resolveReferences, ?\BO\Zmsentities\Workstation $workstation): Collection
    {
        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
        $query
            ->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addOrderByName();

        // For superusers: select all users without department filtering
        // For non-superusers: apply department-based access filtering
        if (!$this->applyWorkstationAccessFilter($query, $workstation)) {
            return new Collection();
        }

        if (isset($parameter['query'])) {
            if (preg_match('#^\d+$#', $parameter['query'])) {
                $query->addConditionUserId($parameter['query']);
                $query->addConditionSearch($parameter['query'], true);
            } else {
                $query->addConditionSearch($parameter['query']);
            }
        }

        $collection = new Collection();
        $result = $this->fetchList($query, new Entity());
        if (count($result)) {
            foreach ($result as $entity) {
                $collection->addEntity($entity);
            }
            if (0 < $resolveReferences) {
                $departmentMap = $this->readAssignedDepartmentListsForAll($collection, $resolveReferences - 1);
                foreach ($collection as $entity) {
                    if (isset($departmentMap[$entity->id])) {
                        $entity->departments = $departmentMap[$entity->id];
                    }
                }
            }
        }
        return $collection;
    }

    protected function executeSearchByDepartmentIdsQuery(array $departmentIds, array $parameter, int $resolveReferences, ?\BO\Zmsentities\Workstation $workstation): Collection
    {
        $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
        $query->addResolvedReferences($resolveReferences)
            ->addEntityMapping()
            ->addOrderByName();

        if (isset($parameter['query'])) {
            if (preg_match('#^\d+$#', $parameter['query'])) {
                $query->addConditionUserId($parameter['query']);
                $query->addConditionDepartmentIdsAndSearch($departmentIds, $parameter['query'], true);
            } else {
                $query->addConditionDepartmentIdsAndSearch($departmentIds, $parameter['query']);
            }
        } else {
            $query->addConditionDepartmentIds($departmentIds);
        }

        // Exclude superusers if workstation user is not superuser
        if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
            $query->addConditionExcludeSuperusers();
        }

        $collection = new Collection();
        $result = $this->fetchList($query, new Entity());
        if (count($result)) {
            foreach ($result as $entity) {
                $collection->addEntity($entity);
            }
            if (0 < $resolveReferences) {
                $departmentMap = $this->readAssignedDepartmentListsForAll($collection, $resolveReferences - 1);
                foreach ($collection as $entity) {
                    if (isset($departmentMap[$entity->id])) {
                        $entity->departments = $departmentMap[$entity->id];
                    }
                }
            }
        }
        return $collection;
    }

    /**
     * @SuppressWarnings(NPathComplexity)
     *
     */
    public function readSearch(array $parameter, int $resolveReferences = 0, ?\BO\Zmsentities\Workstation $workstation = null, bool $disableCache = false)
    {
        $queryString = isset($parameter['query']) ? $parameter['query'] : '';
        $cacheKey = $this->buildSearchCacheKey('useraccountReadSearch', $resolveReferences, $workstation, $queryString);
        $result = $this->getCachedResult($cacheKey, $disableCache, 'Useraccount search cache hit', [
            'query' => $queryString,
            'resolveReferences' => $resolveReferences
        ]);

        if (empty($result)) {
            $result = $this->executeSearchQuery($parameter, $resolveReferences, $workstation);
            $this->setCachedResult($cacheKey, $result, [self::CACHE_INDEX_GLOBAL], 'Useraccount search cache set', [
                'query' => $queryString,
                'resolveReferences' => $resolveReferences
            ]);
        }

        return $result;
    }

    /**
     * @SuppressWarnings(NPathComplexity)
     *
     */
    public function readSearchByDepartmentIds(array $departmentIds, array $parameter, int $resolveReferences = 0, ?\BO\Zmsentities\Workstation $workstation = null, bool $disableCache = false)
    {
        sort($departmentIds);
        $queryString = isset($parameter['query']) ? $parameter['query'] : '';
        $cacheKey = $this->buildSearchCacheKey('useraccountReadSearchByDepartmentIds', $resolveReferences, $workstation, $queryString, $departmentIds);
        $result = $this->getCachedResult($cacheKey, $disableCache, 'Useraccount search by department cache hit', [
            'department_ids' => $departmentIds,
            'query' => $queryString,
            'resolveReferences' => $resolveReferences
        ]);

        if (empty($result)) {
            $result = $this->executeSearchByDepartmentIdsQuery($departmentIds, $parameter, $resolveReferences, $workstation);
            $this->setCachedResult($cacheKey, $result, $departmentIds, 'Useraccount search by department cache set', [
                'department_ids' => $departmentIds,
                'query' => $queryString,
                'resolveReferences' => $resolveReferences
            ]);
        }

        return $result;
    }

    public function readListRole(?string $roleName, int $resolveReferences = 0, ?\BO\Zmsentities\Workstation $workstation = null)
    {
        $version = $this->getUseraccountCacheVersion();
        $workstationKey = '';
        if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
            $workstationKey = '-workstation-' . $workstation->getUseraccount()->id;
        }

        $cacheKey = $this->sanitizeCacheKey(
            "useraccountReadByRole-v{$version}-" . ($roleName ?? 'null') . "-$resolveReferences$workstationKey"
        );
        $result = null;

        if (App::$cache && App::$cache->has($cacheKey)) {
            $result = App::$cache->get($cacheKey);
            if ($result && App::$log) {
                App::$log->info('Useraccount role list cache hit', [
                    'cache_key' => $cacheKey,
                    'role_name' => $roleName,
                    'resolveReferences' => $resolveReferences,
                    'count' => $result->count()
                ]);
            }
        }

        if (empty($result)) {
            $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addResolvedReferences($resolveReferences)
                ->addEntityMapping()
                ->addOrderByName();

            if (!empty($roleName)) {
                $query->addConditionRoleName($roleName);
            }

            if (!$this->applyWorkstationAccessFilter($query, $workstation)) {
                return new Collection();
            }

            $statement = $this->fetchStatement($query);
            $result = $this->readListStatement($statement, $resolveReferences);

            if (App::$cache) {
                App::$cache->set($cacheKey, $result);
                $this->registerCacheKeyForDepartments([self::CACHE_INDEX_GLOBAL], $cacheKey);
                if (App::$log) {
                    App::$log->info('Useraccount role list cache set', [
                        'cache_key' => $cacheKey,
                        'role_name' => $roleName,
                        'resolveReferences' => $resolveReferences,
                        'count' => $result->count()
                    ]);
                }
            }
        }

        return $result;
    }

    /**
     * @SuppressWarnings(NPathComplexity)
     *
     * @param bool $disableCache
     *
     */
    public function readListByRoleAndDepartmentIds(?string $roleName, array $departmentIds, int $resolveReferences = 0, bool $disableCache = false, ?\BO\Zmsentities\Workstation $workstation = null)
    {
        sort($departmentIds);
        $version = $this->getUseraccountCacheVersion();
        $workstationKey = '';
        if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
            $workstationKey = '-workstation-' . $workstation->getUseraccount()->id;
        }

        $cacheKey = $this->sanitizeCacheKey(
            "useraccountReadByRoleAndDepartmentIds-v{$version}-$roleName-" . implode(',', $departmentIds) . "-$resolveReferences$workstationKey"
        );
        $result = null;

        if (!$disableCache && App::$cache && App::$cache->has($cacheKey)) {
            $result = App::$cache->get($cacheKey);
            if ($result && App::$log) {
                App::$log->info('Useraccount role and department list cache hit', [
                    'cache_key' => $cacheKey,
                    'role_name' => $roleName,
                    'department_ids' => $departmentIds,
                    'resolveReferences' => $resolveReferences,
                    'count' => $result->count()
                ]);
            }
        }

        if (empty($result)) {
            if (empty($roleName) || empty($departmentIds)) {
                return new Collection();
            }

            $query = new \BO\Zmsbackend\Useraccount\Repository\Useraccount(\BO\Zmsbackend\Query\Base::SELECT);
            $query->addResolvedReferences($resolveReferences)
                ->addEntityMapping()
                ->addOrderByName();

            $query->addConditionRoleName($roleName);
            $query->addConditionDepartmentIds($departmentIds);

            if ($workstation && !$workstation->getUseraccount()->isSuperUser()) {
                $query->addConditionExcludeSuperusers();
            }

            $statement = $this->fetchStatement($query);
            $result = $this->readListStatement($statement, $resolveReferences);

            if (App::$cache) {
                App::$cache->set($cacheKey, $result);
                $this->registerCacheKeyForDepartments($departmentIds, $cacheKey);
                if (App::$log) {
                    App::$log->info('Useraccount role and department list cache set', [
                        'cache_key' => $cacheKey,
                        'role_name' => $roleName,
                        'department_ids' => $departmentIds,
                        'resolveReferences' => $resolveReferences,
                        'count' => $result->count()
                    ]);
                }
            }
        }

        return $result;
    }

    /**
     * @return void
     */
    public function removeCache(Entity $useraccount, array $previousDepartmentIds = [], ?string $oldLoginName = null)
    {
        if (!App::$cache) {
            return;
        }

        $currentVersion = $this->getUseraccountCacheVersion();
        $identifiers = $this->collectUseraccountIdentifiers($useraccount);
        // Add old loginname to identifiers if provided and not already in the list
        // This ensures cache keys for the old loginname are invalidated when loginname changes
        if ($oldLoginName !== null && !in_array($oldLoginName, $identifiers, true)) {
            $identifiers[] = $oldLoginName;
        }
        $removedEntityKeys = [];

        foreach ($identifiers as $identifier) {
            for ($i = 0; $i <= 2; $i++) {
                $cacheKey = $this->sanitizeCacheKey("useraccount-v{$currentVersion}-{$identifier}-$i");
                if ($this->deleteCacheKey($cacheKey)) {
                    $removedEntityKeys[] = $cacheKey;
                }
            }
        }

        $departmentIds = $this->collectDepartmentIdsForInvalidation($useraccount, $previousDepartmentIds);
        $removedDepartmentCaches = $this->invalidateDepartmentCaches($departmentIds);

        $versionBumped = false;
        $newVersion = $currentVersion;

        if (!$removedDepartmentCaches) {
            $newVersion = $currentVersion + 1;
            App::$cache->set(self::CACHE_VERSION_KEY, $newVersion);
            $versionBumped = true;
        }

        if (App::$log) {
            App::$log->info('Useraccount caches invalidated after mutation', [
                'useraccount_id' => $useraccount->id,
                'identifiers' => $identifiers,
                'removed_entity_cache_keys' => $removedEntityKeys,
                'department_ids' => $departmentIds,
                'version_bumped' => $versionBumped,
                'old_version' => $currentVersion,
                'new_version' => $newVersion,
            ]);
        }
    }
}
