-- Location-specific booking horizon, defaulting to 180 days.
INSERT IGNORE INTO `preferences` (`entity`, `id`, `groupName`, `name`, `value`)
SELECT 'scope', `StandortID`, 'appointment', 'bookingHorizonDays', '180'
FROM `standort`;
