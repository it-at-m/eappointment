import React from 'react'
import $ from 'jquery'
import moment from 'moment'
import Datepicker from '../../lib/inputs/date'

const CACHE_DURATION = 30_000;

class AppointmentDatepicker extends React.Component {
    months = new Map();
    state = { activeMonthKey: null };
    visibleMonthDate = null;    

    componentWillUnmount() {
        for (const month of this.months.values()) {
            month.request?.abort();
        }
    }

    refreshVisibleMonth = () => {
        if (this.visibleMonthDate !== null) {
            this.loadMonth(this.visibleMonthDate);
        }
    };

    clearVisibleMonth = () => {
        this.visibleMonthDate = null;
    };

    loadMonth = (date) => {
        if (!moment(date).isValid()) {
            return;
        }
        this.visibleMonthDate = date;

        const { includeUrl, selectedScope, selectedProcess, getSlotsRequired } = this.props;
        const slotsRequired = getSlotsRequired();
        const month = moment(date).format('YYYY-MM');
        const key = `${slotsRequired}:${month}`;

        this.setState({ activeMonthKey: key });

        const cached = this.months.get(key);
        if (cached?.request || cached?.expiresAt > Date.now()) {
            return;
        }

        const request = $.getJSON(`${includeUrl}/appointmentForm/available-days/`, {
            month,
            selectedscope: selectedScope || 0,
            selectedprocess: selectedProcess || 0,
            slotsRequired
        });
        this.months.set(key, { request });

        request.done((response) => {
            if (
                Array.isArray(response?.availableDates)
                && typeof response.startDate === 'string'
                && typeof response.endDate === 'string'
            ) {
                this.months.set(key, {
                    dates: new Set(response.availableDates),
                    startDate: response.startDate,
                    endDate: response.endDate,
                    expiresAt: Date.now() + CACHE_DURATION
                });
                this.forceUpdate();
            } else {
                this.months.delete(key);
            }
        }).fail(() => this.months.delete(key));
    };

    dayClassName = (date) => {
        const day = moment(date).format('YYYY-MM-DD');
        const { dates, startDate, endDate } = this.months.get(this.state.activeMonthKey) ?? {};

        return dates && day >= startDate && day <= endDate && !dates.has(day)
            ? 'appointment-day-unavailable'
            : '';
    };

    render() {
        return (
            <Datepicker
                id="process_date"
                accessKey="m"
                value={this.props.value}
                onChange={this.props.onChange}
                onOpen={this.loadMonth}
                onClose={this.clearVisibleMonth}
                onMonthChange={this.loadMonth}
                dayClassName={this.dayClassName}
            />
        );
    }
}

export default AppointmentDatepicker;
