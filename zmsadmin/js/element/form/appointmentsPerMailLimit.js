export default function appointmentsPerMailLimit(root = document) {
    const min = 2
    const max = 99
    const checkbox = root.querySelector('#appointmentsPerMailUnlimited')
    const input = root.querySelector('#appointmentsPerMailInput')
    const hidden = root.querySelector('#appointmentsPerMailHidden')
    const decrement = root.querySelector('#appointmentsPerMailDecrement')
    const increment = root.querySelector('#appointmentsPerMailIncrement')
    if (!checkbox || !input || !hidden || !decrement || !increment) {
        return
    }

    let lastValue = (input.value !== '' && Number(input.value) >= min)
        ? String(Number(input.value))
        : String(min)

    function updateButtons() {
        const value = Number(input.value || 0)
        const disabled = checkbox.checked || input.disabled
        decrement.disabled = disabled || !(value > min)
        increment.disabled = disabled || !(value < max)
    }

    function setLimitedValue(value) {
        let next = Number(value)
        if (!(next >= min)) {
            next = min
        }
        if (next > max) {
            next = max
        }
        lastValue = String(next)
        input.value = lastValue
        updateButtons()
    }

    function sync() {
        if (checkbox.checked) {
            if (input.value !== '' && Number(input.value) >= min) {
                lastValue = String(Number(input.value))
            }
            input.value = ''
            input.setAttribute('disabled', 'disabled')
            decrement.disabled = true
            increment.disabled = true
            hidden.removeAttribute('disabled')
            hidden.value = ''
            return
        }
        input.removeAttribute('disabled')
        hidden.setAttribute('disabled', 'disabled')
        setLimitedValue(lastValue)
    }

    checkbox.addEventListener('change', sync)
    decrement.addEventListener('click', function () {
        if (checkbox.checked || input.disabled) {
            return
        }
        setLimitedValue(Number(input.value || min) - 1)
    })
    increment.addEventListener('click', function () {
        if (checkbox.checked || input.disabled) {
            return
        }
        setLimitedValue(Number(input.value || min) + 1)
    })
    input.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowUp') {
            event.preventDefault()
            setLimitedValue(Number(input.value || min) + 1)
            return
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault()
            setLimitedValue(Number(input.value || min) - 1)
            return
        }
        if (event.key.length === 1 || event.key === 'Backspace' || event.key === 'Delete') {
            event.preventDefault()
        }
    })
    sync()
}
