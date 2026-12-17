export const DEFAULT_MAX_BOOKABLE_IN_DAYS = 180

export function getMaxBookableInDays(scope) {
    const value = Number(scope?.preferences?.appointment?.bookingHorizonDays)
    return Number.isInteger(value) && value >= 1 && value <= 365 ? value : DEFAULT_MAX_BOOKABLE_IN_DAYS
}
