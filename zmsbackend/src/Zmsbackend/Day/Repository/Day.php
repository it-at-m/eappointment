<?php

namespace BO\Zmsbackend\Day\Repository;

/**
 *
 * Calculate Slots for available booking times
 */
class Day extends \BO\Zmsbackend\Query\Base
{
    const string QUERY_CREATE_TEMPORARY_SCOPELIST = '
        CREATE TEMPORARY TABLE calendarscope (
            scopeID INT,
            year SMALLINT,
            month TINYINT,
            slotsRequired SMALLINT UNSIGNED,
            appointmentInterval SMALLINT NOT NULL DEFAULT 5,
            PRIMARY KEY (scopeID, year, month) 
        );
    ';

    const string QUERY_INSERT_TEMPORARY_SCOPELIST = '
        INSERT INTO calendarscope SET
            scopeID = :scopeID,
            year = :year,
            month = :month,
            slotsRequired = :slotsRequired,
            appointmentInterval = :appointmentInterval;
    ';

    /**
     * Slot count and stored slot length for each request at the given locations.
     * Placeholders for StandortID IN (...) are injected by Day::readAppointmentIntervalByScope.
     */
    const string QUERY_SELECT_SCOPE_REQUEST_DURATIONS = '
        SELECT sc.`StandortID` AS scopeId,
               rp.`slots` AS slots,
               CAST(JSON_UNQUOTE(JSON_EXTRACT(p.`data`, \'$.slotTimeInMinutes\')) AS UNSIGNED) AS minutes
        FROM `standort` sc
        INNER JOIN `provider` p
            ON p.`id` = sc.`InfoDienstleisterID`
            AND p.`source` = sc.`source`
        INNER JOIN `request_provider` rp
            ON rp.`provider__id` = p.`id`
            AND rp.`source` = p.`source`
            AND rp.`slots` > 0
        WHERE sc.`StandortID` IN (%s)
    ';

    /**
     * On a 5-minute grid, keep a free start only when it lands on the location's
     * appointment step, measured from the opening start. Any other stored slot
     * length already is the step, so those starts stay.
     */
    const string EXPR_ON_APPOINTMENT_INTERVAL = '
        (
            IFNULL(s.`slotTimeInMinutes`, 0) <> 5
            OR MOD(
                TIME_TO_SEC(s.`time`) - TIME_TO_SEC(
                    IF(a.`appointment_start_time`, a.`appointment_start_time`, a.`start_time`)
                ),
                GREATEST(c.`appointmentInterval`, 1) * 60
            ) = 0
        )
    ';

    const string QUERY_ON_APPOINTMENT_INTERVAL = ' AND ' . self::EXPR_ON_APPOINTMENT_INTERVAL;

    const string QUERY_DROP_TEMPORARY_SCOPELIST = 'DROP TEMPORARY TABLE IF EXISTS calendarscope;';

    /**
     * Shared daylist used by zmsadmin / classic /calendar/.
     * Aggregate once per starting slot; count occupied hierarchy slots through the
     * slot_process primary key instead of grouping the joined bookings separately.
     *
     * see also \BO\Zmsbackend\Process\Repository\ProcessStatusFree::QUERY_SELECT_PROCESSLIST_DAYS
     */
    const string QUERY_DAYLIST_JOIN = '
        SELECT
            year,
            LPAD(month, 2, "0") AS month,
            LPAD(day, 2, "0") AS day,
            SUM(public) AS freeAppointments__public,
            SUM(intern) AS freeAppointments__intern,
            SUM(publicall) AS allAppointments__public,
            SUM(internall) AS allAppointments__intern,
            "sum" AS freeAppointments__type,
            "free" AS allAppointments__type,
            "bookable" AS status,
            IFNULL(GROUP_CONCAT(DISTINCT CASE WHEN public > 0 THEN scopeID END SEPARATOR ","), "") AS scopeIDs
        FROM (
            SELECT s.year, s.month, s.day, s.time, s.scopeID,
                IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots) AS slotsRequired,
                GREATEST(1, COUNT(DISTINCT h.slotID)) AS ancestorCount,
                MIN(IFNULL(GREATEST(0, CAST(s.`public` AS SIGNED) -
                    (SELECT CAST(COUNT(*) AS SIGNED) FROM slot_process p WHERE p.slotID = h.slotID)), 0)) AS public,
                MIN(CAST(s.intern AS SIGNED) -
                    (SELECT CAST(COUNT(*) AS SIGNED) FROM slot_process p WHERE p.slotID = h.slotID)) AS intern,
                MIN(s.`public`) AS publicall,
                MIN(s.intern) AS internall
            FROM calendarscope c
            INNER JOIN slot s ON c.scopeID = s.scopeID
                AND c.year = s.year AND c.month = s.month AND s.status = "free"
            LEFT JOIN oeffnungszeit a ON s.availabilityID = a.OeffnungszeitID
            LEFT JOIN slot_hiera h ON h.ancestorID = s.slotID
                AND h.ancestorLevel <= IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots)
            WHERE NOT EXISTS (
                SELECT 1 FROM closures cc
                WHERE cc.StandortID = s.scopeID AND cc.year = s.year
                    AND cc.month = s.month AND cc.day = s.day
            )
            ' . self::QUERY_ON_APPOINTMENT_INTERVAL . '
            GROUP BY s.slotID
            HAVING ancestorCount >= slotsRequired
        ) AS dayaggregate
        GROUP BY year, month, day
        ORDER BY year, month, day;
    ';

    /**
     * Citizen calendar-availability daylist only.
     *
     * Occupancy is pre-aggregated from slot_process and hierarchy slots must be free,
     * so multi-service daylists do not invent bookable days.
     *
     * see also \BO\Zmsbackend\Process\Repository\ProcessStatusFree::QUERY_SELECT_PROCESSLIST_DAYS_AVAILABILITY
     */
    const string QUERY_DAYLIST_JOIN_AVAILABILITY = '
        SELECT
            year,
            LPAD(month, 2, "0") AS month,
            LPAD(day, 2, "0") AS day,
            SUM(public) AS freeAppointments__public,
            SUM(intern) AS freeAppointments__intern,
            SUM(publicall) AS allAppointments__public,
            SUM(internall) AS allAppointments__intern,
            "sum" AS freeAppointments__type,
            "free" AS allAppointments__type,
            "bookable" AS status,
            IFNULL(GROUP_CONCAT(DISTINCT CASE WHEN public > 0 THEN scopeID END SEPARATOR ","), "") AS scopeIDs
        FROM
        (
            SELECT
                year,
                month,
                day,
                time,
                slotsRequired,
                COUNT(slotID) AS ancestorCount,
                MIN(IF(public > confirmed, public - confirmed, 0)) AS public,
                MIN(CAST(intern AS SIGNED) - confirmed) AS intern,
                MIN(public) AS publicall,
                MIN(intern) AS internall,
                scopeID
            FROM
            (
                SELECT
                    IFNULL(occ.confirmed, 0) AS confirmed,
                    IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots) AS slotsRequired,
                    s.slotID,
                    s.year,
                    s.month,
                    s.day,
                    s.time,
                    s.public,
                    s.intern,
                    s.scopeID
                FROM
                    calendarscope c
                    INNER JOIN slot s
                        ON c.scopeID = s.scopeID
                        AND c.year = s.year
                        AND c.month = s.month
                        AND s.status = "free"
                    LEFT JOIN oeffnungszeit a
                        ON s.availabilityID = a.OeffnungszeitID
                    LEFT JOIN slot_hiera h
                        ON h.ancestorID = s.slotID
                        AND h.ancestorLevel <= IF(a.multiple_slots_allowed, c.slotsRequired, :forceRequiredSlots)
                    INNER JOIN slot s2
                        ON h.slotID = s2.slotID
                        AND s2.status = "free"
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
                    ) occ
                        ON occ.slotID = h.slotID
                    LEFT JOIN closures cc
                        ON s.scopeID = cc.StandortID
                        AND s.year = cc.year
                        AND s.month = cc.month
                        AND s.day = cc.day
                WHERE cc.id IS NULL
                ' . self::QUERY_ON_APPOINTMENT_INTERVAL . '
            ) AS slotaggregate
            GROUP BY slotID, scopeID
            HAVING ancestorCount >= slotsRequired
        ) AS dayaggregate
        GROUP BY year, month, day
        ORDER BY year, month, day;
    ';
}
