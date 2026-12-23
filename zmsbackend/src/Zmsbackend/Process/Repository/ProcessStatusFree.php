<?php

namespace BO\Zmsbackend\Process\Repository;

class ProcessStatusFree extends \BO\Zmsbackend\Query\Base
{
    /**
     * Shared free-process query used by zmsadmin / classic free-slot APIs.
     * Count bookings via the slot_process primary key for each required hierarchy slot,
     * then aggregate once per starting slot. The sequence join preserves the number of
     * simultaneous appointments offered by a free slot.
     *
     * see also \BO\Zmsbackend\Day\Repository\Day::QUERY_DAYLIST_JOIN
     */
    const string QUERY_SELECT_PROCESSLIST_DAYS = '
        SELECT
            "free" AS status,
            CONCAT(year, "-", month, "-", day, " ", time) AS appointments__0__date,
            slotsRequired AS appointments__0__slotCount,
            scopeID AS scope__id
        FROM (' . self::QUERY_AVAILABLE_STARTS . ') AS available
        INNER JOIN slot_sequence sq ON sq.slotsequence <= available.free
    ';

    private const string QUERY_AVAILABLE_STARTS = '
            SELECT s.year, s.month, s.day, s.time, s.scopeID,
                IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots) AS slotsRequired,
                COUNT(DISTINCT h.slotID) AS ancestorCount,
                IFNULL(GREATEST(0, MIN(
                    CAST(IF(:slotType = "intern", s.intern, IF(:slotType = "public", s.`public`, 0)) AS SIGNED)
                    - (SELECT COUNT(*) FROM slot_process p WHERE p.slotID = h.slotID)
                )), 0) AS free
            FROM
                calendarscope c
                INNER JOIN slot s
                    ON c.scopeID = s.scopeID
                        %s
                        AND s.status = "free"
                LEFT JOIN oeffnungszeit a ON s.availabilityID = a.OeffnungszeitID
                INNER JOIN slot_hiera h ON h.ancestorID = s.slotID
                    AND h.ancestorLevel <= IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots)
                INNER JOIN slot s2 ON h.slotID = s2.slotID AND s2.status = "free"
            WHERE NOT EXISTS (
                SELECT 1 FROM closures cc
                WHERE cc.StandortID = s.scopeID AND cc.year = s.year
                    AND cc.month = s.month AND cc.day = s.day
            )
            ' . \BO\Zmsbackend\Day\Repository\Day::QUERY_ON_APPOINTMENT_INTERVAL . '
            GROUP BY s.slotID
            HAVING ancestorCount >= slotsRequired
        ';

    const string QUERY_SELECT_FREE_DATES = '
        SELECT year, month, day, MAX(time) AS lastTime
        FROM (' . self::QUERY_AVAILABLE_STARTS . ') AS available
        WHERE free > 0
        GROUP BY year, month, day
    ';

    const string QUERY_SELECT_SCHEDULED_INTERNAL_DATES = '
        SELECT s.year, s.month, s.day, MAX(s.time) AS lastTime
        FROM calendarscope c
        INNER JOIN slot s ON c.scopeID = s.scopeID %s
        WHERE s.status IN ("free", "full")
            AND s.intern > 0
            AND NOT EXISTS (
                SELECT 1 FROM closures cc
                WHERE cc.StandortID = s.scopeID AND cc.year = s.year
                    AND cc.month = s.month AND cc.day = s.day
            )
        GROUP BY s.year, s.month, s.day
    ';

    /** Free five-minute steps for clerk bookings that do not fit in a single opening section. */
    const string QUERY_SELECT_INTERNAL_SLOT_STEPS = '
        SELECT s.scopeID, s.year, s.month, s.day, s.time, s.slotID,
            TIME_TO_SEC(s.time) AS startSecond,
            IF(' . \BO\Zmsbackend\Day\Repository\Day::EXPR_ON_APPOINTMENT_INTERVAL . ',
                IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots), 0) AS slotsRequired
        FROM calendarscope c
        INNER JOIN slot s ON s.scopeID = c.scopeID %s
            AND s.status = "free" AND s.slotTimeInMinutes = 5
        INNER JOIN oeffnungszeit a ON a.OeffnungszeitID = s.availabilityID
        WHERE (c.slotsRequired > 1 OR :forceRequiredSlots > 1)
            AND s.intern > (SELECT COUNT(*) FROM slot_process p WHERE p.slotID = s.slotID)
            AND NOT EXISTS (
                SELECT 1 FROM closures cc
                WHERE cc.StandortID = s.scopeID AND cc.year = s.year AND cc.month = s.month AND cc.day = s.day
            )
        ORDER BY s.scopeID, s.year, s.month, s.day, s.time, s.slotID
    ';

    /**
     * Citizen calendar-availability free-process query only.
     *
     * Occupancy is pre-aggregated from slot_process (same approach as Day::QUERY_DAYLIST_JOIN_AVAILABILITY).
     *
     * see also \BO\Zmsbackend\Day\Repository\Day::QUERY_DAYLIST_JOIN_AVAILABILITY
     */
    const string QUERY_SELECT_PROCESSLIST_DAYS_AVAILABILITY = '
        SELECT
            -- tmp_avail.*,
            "free" AS status,
            CONCAT(year, "-", month, "-", day, " ", time) AS appointments__0__date,
            slotsRequired AS appointments__0__slotCount,
            scopeID AS scope__id
        FROM
            (SELECT
               COUNT(slotID) as ancestorCount,
               IF(MIN(available - confirmed) > 0, MIN(available - confirmed), 0) as free,
               tmp_ancestor.*
            FROM (SELECT
                IFNULL(occ.confirmed, 0) confirmed,
                IF(:slotType = "intern", s.intern,
                    IF(:slotType = "public", s.`public`, 0)
                    ) available,
                IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots) slotsRequired,
                s.*,
                cc.id
            FROM
                calendarscope c
                INNER JOIN slot s
                    ON c.scopeID = s.scopeID
                        %s
                        AND s.status = "free"
                LEFT JOIN oeffnungszeit a ON s.availabilityID = a.OeffnungszeitID
                LEFT JOIN slot_hiera h ON h.ancestorID = s.slotID
                    AND h.ancestorLevel <= IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots)
                INNER JOIN slot s2 on h.slotID = s2.slotID and s2.status = "free"
                LEFT JOIN (
                    SELECT p.slotID, COUNT(*) AS confirmed
                    FROM slot_process p
                    INNER JOIN slot s_occ
                        ON s_occ.slotID = p.slotID
                    INNER JOIN calendarscope c_occ
                        ON c_occ.scopeID = s_occ.scopeID
                        AND c_occ.year = s_occ.year
                        AND c_occ.month = s_occ.month
                    GROUP BY p.slotID
                ) occ ON occ.slotID = h.slotID
                LEFT JOIN closures cc ON (s.scopeID = cc.StandortID AND s.year = cc.year AND s.month = cc.month and s.day = cc.day)
            WHERE cc.id IS NULL
            ' . \BO\Zmsbackend\Day\Repository\Day::QUERY_ON_APPOINTMENT_INTERVAL . '
            ) AS tmp_ancestor
            GROUP BY slotID
            HAVING ancestorCount >= slotsRequired
            ) AS tmp_avail 
            INNER JOIN slot_sequence sq ON sq.slotsequence <= tmp_avail.free
    ';

    const string GROUPBY_SELECT_PROCESSLIST_DAY = 'GROUP BY scope__id, appointments__0__date';

    public static function buildDaysCondition(array $days): string
    {
        $sql = 'AND (';
        $sqlPats = [];

        foreach ($days as $day) {
            $sqlPats[] = '(c.year = ' . $day->format('Y') . '
                        AND c.month = ' . $day->format('m') . '
                        AND s.day = ' . $day->format('d') . '
                        AND c.year = s.year
                        AND c.month = s.month)';
        }

        return $sql . implode(' OR ', $sqlPats) . ')';
    }
}
