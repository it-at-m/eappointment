export default function scopeBookingHorizon(root = document) {
    const horizonInput = root.querySelector('#scopeBookingHorizonDays')
    const endInput = root.querySelector('#scopeEndInDaysDefault')
    if (!horizonInput || !endInput) {
        return
    }

    const initialMaximum = endInput.getAttribute('max')
    horizonInput.addEventListener('input', function () {
        endInput.setAttribute(
            'max',
            horizonInput.value === '' ? initialMaximum : horizonInput.value
        )
    })
}
