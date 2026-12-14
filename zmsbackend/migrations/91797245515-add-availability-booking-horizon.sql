-- Store the scope booking horizon that was in effect when an availability was saved.
-- Existing availabilities keep the legacy 180-day cap until they are edited and saved.
ALTER TABLE `oeffnungszeit`
    ADD COLUMN IF NOT EXISTS `booking_horizon_days` INT(11) NOT NULL DEFAULT 180 AFTER `open_until_days`;
