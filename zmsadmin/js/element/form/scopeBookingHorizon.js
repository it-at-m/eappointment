export default function scopeBookingHorizon(root = document) {
    const horizonInput = root.querySelector('#scopeBookingHorizonDays')
    const startInput = root.querySelector('#scopeStartInDaysDefault')
    const endInput = root.querySelector('#scopeEndInDaysDefault')
    if (!horizonInput || !startInput || !endInput) {
        return
    }

    const initialStartMaximum = startInput.getAttribute('max')
    const initialMaximum = endInput.getAttribute('max')

    horizonInput.addEventListener('input', function () {
        const horizonValue = horizonInput.value
        if (horizonValue === '') {
            startInput.setAttribute('max', initialStartMaximum)
        } else {
            const horizon = Number(horizonValue)
            const startMaximum = Math.min(99, horizon)
            const currentStart = Number(startInput.value)
            startInput.setAttribute('max', String(Math.max(startMaximum, currentStart)))
        }

        endInput.setAttribute(
            'max',
            horizonValue === '' ? initialMaximum : horizonValue
        )
    })
}
