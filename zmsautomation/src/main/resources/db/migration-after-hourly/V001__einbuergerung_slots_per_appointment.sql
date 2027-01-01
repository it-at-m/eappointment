-- After the hourly import, Einbürgerung at office 10471 needs 18 five-minute slots.
-- The pre-hourly seed scales slotsPerAppointment only to 12, and the raise-to-fit
-- migration runs before that import. Keep scope 78 able to book the service once.

UPDATE `standort`
SET `slots_per_appointment` = 18
WHERE `StandortID` = 78
  AND (`slots_per_appointment` IS NULL OR `slots_per_appointment` < 18);

INSERT INTO `preferences` (`entity`, `id`, `groupName`, `name`, `value`, `updateTimestamp`)
VALUES ('scope', 78, 'client', 'slotsPerAppointment', '18', NOW())
ON DUPLICATE KEY UPDATE
  `value` = IF(CAST(`preferences`.`value` AS UNSIGNED) < 18, '18', `preferences`.`value`),
  `updateTimestamp` = NOW();
