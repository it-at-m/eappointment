import React from 'react'
import PropTypes from 'prop-types'

import moment from 'moment/min/moment-with-locales';
moment.locale('de')

import Board from '../layouts/board'
import TableBodyLayout from '../layouts/tableBody'
import calendarNavigation from '../widgets/calendarNavigation'
import * as constants from './index.js'

const TableView = (props) => {
    const { onDelete, onSelect, onAbort, timestamp, availabilityList, data } = props;

    const sortedAvailabilityList = [...availabilityList].sort((a, b) => {
        if (a.type === 'appointment' && b.type !== 'appointment') return -1;
        if (a.type !== 'appointment' && b.type === 'appointment') return 1;

        const aTime = a.startTime || '';
        const bTime = b.startTime || '';
        return aTime.localeCompare(bTime);
    });

    const titleTime = moment(timestamp, 'X').format('dddd, DD.MM.YYYY')
    const TableBody = <TableBodyLayout
        availabilityList={sortedAvailabilityList}
        data={data}
        scope={props.scope}
        onDelete={onDelete}
        onSelect={onSelect}
        onAbort={onAbort}
        historyUrl={props.historyUrl}
        canViewAvailabilityHistory={props.canViewAvailabilityHistory}
        historyRefreshKey={props.historyRefreshKey}
    />
    return (
        <Board className="board--light availability-timetable"
               title={titleTime}
               titleAside={calendarNavigation(props.links)}
               headerRight={constants.headerRight(props.links, props.onNewAvailability)}
               headerMiddle={constants.headerMiddle()}
               body={TableBody}
               footer=""
        />
    )
}

TableView.defaultProps = {

}

TableView.propTypes = {
    timestamp: PropTypes.number,
    links: PropTypes.object,
    scope: PropTypes.object,
    data: PropTypes.object,
    availabilityList: PropTypes.array,
    onNewAvailability: PropTypes.func,
    onDelete: PropTypes.func.isRequired,
    onSelect: PropTypes.func.isRequired,
    onAbort: PropTypes.func.isRequired,
    historyUrl: PropTypes.string,
    canViewAvailabilityHistory: PropTypes.bool,
    historyRefreshKey: PropTypes.oneOfType([PropTypes.number, PropTypes.string])
}

export default TableView

