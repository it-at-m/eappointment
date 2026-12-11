<?php

namespace BO\Zmsbackend\Process\Service;

use BO\Zmsbackend\Process\Repository\ProcessStatusFree as Repository;
use BO\Zmsbackend\Slot\Service\Slot;
use BO\Zmsentities\Appointment;

/** Find a free workstation at every five-minute step, including across opening sections. */
final class SplitInternalSlots extends \BO\Zmsbackend\Base
{
    private const int STEP_SECONDS = 5 * 60;

    /**
     * @return iterable<array{status: string, appointments__0__date: string, appointments__0__slotCount: int,
     *     scope__id: int, slotIds: list<int>}>
     */
    public function readPlans(array $days, ?int $slotsRequired, ?Appointment $appointment = null): iterable
    {
        $condition = Repository::buildDaysCondition($days);
        $params = ['forceRequiredSlots' => max(1, (int) $slotsRequired)];
        $startTime = null;
        if ($appointment !== null) {
            $startTime = $appointment->toDateTime()->format('H:i:s');
            $condition .= ' AND s.scopeID = :scopeId AND s.time >= :startTime';
            $params['scopeId'] = (int) $appointment->scope->id;
            $params['startTime'] = $startTime;
        }
        $stepsByDay = $startsByDay = [];
        foreach ($this->fetchAll(sprintf(Repository::QUERY_SELECT_INTERNAL_SLOT_STEPS, $condition), $params) as $row) {
            $date = $row['year'] . '-' . $row['month'] . '-' . $row['day'];
            $day = $row['scopeID'] . ':' . $date;
            $second = (int) $row['startSecond'];
            $stepsByDay[$day][$second] ??= (int) $row['slotID'];
            $count = (int) $row['slotsRequired'];
            if ($count > 1 && $count <= Slot::MAX_SLOTS && ($startTime === null || $row['time'] === $startTime)) {
                $startsByDay[$day][$second] ??= [
                    'status' => 'free',
                    'appointments__0__date' => $date . ' ' . $row['time'],
                    'appointments__0__slotCount' => $count,
                    'scope__id' => (int) $row['scopeID'],
                    'slotIds' => [(int) $row['slotID']],
                ];
            }
        }

        foreach ($startsByDay as $day => $starts) {
            $steps = $stepsByDay[$day];
            foreach ($starts as $second => $plan) {
                $count = $plan['appointments__0__slotCount'];
                for ($i = 1; $i < $count; $i++) {
                    $next = $steps[$second + $i * self::STEP_SECONDS] ?? null;
                    if ($next === null) {
                        continue 2;
                    }
                    $plan['slotIds'][] = $next;
                }
                yield $plan;
            }
        }
    }

    /** @return list<int> */
    public function lockPlan(array $days, ?int $slotsRequired, Appointment $appointment): array
    {
        foreach ($this->readPlans($days, $slotsRequired, $appointment) as $plan) {
            $slotIds = $plan['slotIds'];
            $placeholders = implode(',', array_fill(0, count($slotIds), '?'));
            $this->fetchAll(
                "SELECT slotID FROM slot WHERE slotID IN ($placeholders) ORDER BY slotID FOR UPDATE",
                $slotIds
            );
            // Recheck occupancy under the locks. A different plan could contain rows we did not lock.
            foreach ($this->readPlans($days, $slotsRequired, $appointment) as $lockedPlan) {
                return $lockedPlan['slotIds'] === $slotIds ? $slotIds : [];
            }
        }
        return [];
    }
}
