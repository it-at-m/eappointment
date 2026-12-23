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

        const cached = this.months.get(key);
        if (cached?.request || cached?.expiresAt > Date.now()) {
            this.setState({ activeMonthKey: key });
            return;
        }

        const request = $.getJSON(`${includeUrl}/appointmentForm/available-days/`, {
            month,
            selectedscope: selectedScope || 0,
            selectedprocess: selectedProcess || 0,
            slotsRequired
        });
        this.months.set(key, { request });
        this.setState({ activeMonthKey: key });

        request.done((response) => {
            if (
                Array.isArray(response?.availableDates)
                && typeof response.startDate === 'string'
                && typeof response.endDate === 'string'
            ) {
                this.months.set(key, {
                    dates: new Set(response.availableDates),
                    fullDates: new Set(Array.isArray(response.fullDates) ? response.fullDates : []),
                    startDate: response.startDate,
                    endDate: response.endDate,
                    expiresAt: Date.now() + CACHE_DURATION
                });
            } else {
                this.months.delete(key);
            }
            this.forceUpdate();
        }).fail((_request, textStatus) => {
            this.months.delete(key);
            if (textStatus !== 'abort') {
                this.forceUpdate();
            }
        });
    };

    dayClassName = (date) => {
        const day = moment(date).format('YYYY-MM-DD');
        const { dates, fullDates, startDate, endDate } = this.months.get(this.state.activeMonthKey) ?? {};

        if (!dates || day < startDate || day > endDate || dates.has(day)) {
            return '';
        }
        return fullDates.has(day) ? 'appointment-day-full' : 'appointment-day-unavailable';
    };

    render() {
        const isLoading = Boolean(this.months.get(this.state.activeMonthKey)?.request);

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
            >
                <div className="appointment-datepicker-status" role="status">
                    {isLoading ? 'Verfügbarkeit wird geladen …' : ''}
                </div>
            </Datepicker>
        );
    }
}

export default AppointmentDatepicker;
