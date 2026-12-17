export default function scopeBookingHorizon(root = document) {
    const horizonInput = root.querySelector('#scopeBookingHorizonDays')
    const startInput = root.querySelector('#scopeStartInDaysDefault')
    const endInput = root.querySelector('#scopeEndInDaysDefault')
    if (!horizonInput || !startInput || !endInput) {
        return
    }

    const initialHorizon = Number(horizonInput.value)
    const initialStartMaximum = startInput.getAttribute('max')
    const initialEndMaximum = endInput.getAttribute('max')

    horizonInput.addEventListener('input', function () {
        const horizonValue = horizonInput.value
        if (horizonValue === '' || Number(horizonValue) === initialHorizon) {
            startInput.setAttribute('max', initialStartMaximum)
            endInput.setAttribute('max', initialEndMaximum)
            return
        }

        const horizon = Number(horizonValue)
        const startMaximum = Math.min(99, horizon)
        const currentStart = Number(startInput.value)
        startInput.setAttribute('max', String(Math.max(startMaximum, currentStart)))
        endInput.setAttribute(
            'max',
            horizonValue
        )
    })
}
