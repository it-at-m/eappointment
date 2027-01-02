-- The five-minute migration runs before the hourly import. The live Munich
-- transform and the bundled fallback now both publish 5-minute slots and
-- service counts of duration/5. The import still writes provider slot length,
-- service counts, and opening hours. If any of those come back above 5 minutes,
-- calculateSlots books on that grid. A 45-minute service left at 1 slot then
-- shows as 5 minutes.
--
-- Scale any restored counts and put slot length back to 5 before minutely.
-- Appointment caps were already scaled before the import, and V001 pins
-- Einbürgerung, so slotsPerAppointment stays unchanged here.
-- ZMSKVR-1501 / ZMSKVR-1509 / ZMSKVR-1627

UPDATE `request_provider` `rp`
INNER JOIN `provider` `p` ON `p`.`id` = `rp`.`provider__id` AND `p`.`source` = `rp`.`source`
SET `rp`.`slots` = `rp`.`slots` * (
    CAST(JSON_UNQUOTE(JSON_EXTRACT(`p`.`data`, '$.slotTimeInMinutes')) AS UNSIGNED) DIV 5
)
WHERE JSON_VALID(`p`.`data`)
  AND CAST(JSON_UNQUOTE(JSON_EXTRACT(`p`.`data`, '$.slotTimeInMinutes')) AS UNSIGNED) > 5
  AND MOD(CAST(JSON_UNQUOTE(JSON_EXTRACT(`p`.`data`, '$.slotTimeInMinutes')) AS UNSIGNED), 5) = 0
  AND `rp`.`slots` > 0;

UPDATE `oeffnungszeit`
SET `time_slot` = '00:05:00',
    `version` = IFNULL(`version`, 0) + 1
WHERE TIME_TO_SEC(`time_slot`) > 300
  AND MOD(TIME_TO_SEC(`time_slot`), 300) = 0;

UPDATE `provider`
SET `data` = JSON_SET(`data`, '$.slotTimeInMinutes', 5)
WHERE JSON_VALID(`data`)
  AND CAST(JSON_UNQUOTE(JSON_EXTRACT(`data`, '$.slotTimeInMinutes')) AS UNSIGNED) > 5
  AND MOD(CAST(JSON_UNQUOTE(JSON_EXTRACT(`data`, '$.slotTimeInMinutes')) AS UNSIGNED), 5) = 0;
