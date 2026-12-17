// --------------------------------------------------------
// ZMS Admin behavior
// --------------------------------------------------------

//import 'babel-polyfill';

// Import base libs
import $ from "jquery";
import moment from 'moment/min/moment-with-locales';

// Import Views
//import AccessKeyView from './page/accesskeys'
import EmergencyView from './block/emergency'
//import LoginFormView from './block/index/loginform'
//import DepartmentLinksView from './block/department/links'
//import DepartmentDaysOffView from './block/department/daysOff'
//import TicketPrinterConfigView from './block/ticketprinter/config'
//import CallDisplayConfigView from './block/calldisplay/config'
import ConfigView from './page/config'
import CounterView from './page/counter'
import WorkstationView from './page/workstation'
import UseraccountView from './page/useraccount'
import StatisticView from './page/statistic'

import LoginScopeSelectView from './block/scope/loginselectform'
import EmergencyEnd from './block/scope/emergencyend'
import RolesListView from './block/roles-list'
//import AvailabilityDayPage from './page/availabilityDay'
import WeekCalendarPage from './page/weekCalendar'
import printScopeAppointmentsByDay from './page/scopeAppointmentsByDay/print'
import printWaitingNumber from './page/waitingnumber/print'
//import bindReact from './lib/bindReact.js'
import { getDataAttributes } from './lib/utils'

import preventFormResubmit from './element/form/preventFormResubmit'
import focusFirstErrorElement from './element/form/focusFirstErrorElement'
import maxChars from './element/form/maxChars'
import validateClusterScopes from './element/form/validateClusterScopes'
import scopeMultiselect from './element/form/scopeMultiselect'
import appointmentsPerMailLimit from './element/form/appointmentsPerMailLimit'
import DialogHandler from './lib/dialogHandler'

// Import JS from patternlab
import accordion from 'bo-zms-layout-js/behavior/accordion';
import tabs from 'bo-zms-layout-js/behavior/tabs';
import collapse from 'bo-zms-layout-js/behavior/collapse';
import stickytrigger from 'bo-zms-layout-js/behavior/form-actions--sticky-trigger';
import navigationprimary from 'bo-zms-layout-js/behavior/navigation-primary';
import datepicker from 'bo-zms-layout-js/behavior/datepicker';
import infotext from 'bo-zms-layout-js/behavior/form-infotext-flyin';
import metanavi from 'bo-zms-layout-js/behavior/header-metanavi-popup';
import formalerts from 'bo-zms-layout-js/behavior/formalerts-flyin';

// Import overall-calendar from ./page/overallCalendar
import './page/overallCalendar/overallCalendar.js';

// load patternlab JS
function loadResources() {
    accordion();
    tabs();
    collapse();
    datepicker();
    stickytrigger();
    infotext();
    formalerts();
    metanavi();
    navigationprimary();
}

// Bind jQuery on $ for testing
window.$ = $;

moment.locale('de')

// Init Views
//new AccessKeyView(document);

loadResources();

$('.emergency').each(function () {
    new EmergencyView(this, getDataAttributes(this));
})

$('.metalinks').each(function () {
    //new MetaLinksView(this, getDataAttributes(this));
})

$('.counter-view').each(function () {
    new CounterView(this, getDataAttributes(this));
})

$('.workstation-view').each(function () {
    new WorkstationView(this, getDataAttributes(this));
})

$('.useraccount-edit-view').each(function () {
    new UseraccountView(this, getDataAttributes(this));
})

$('.calendar-weektable').each(function () {
    new WeekCalendarPage(this, getDataAttributes(this));
})

$('.config-view').each(function () {
    new ConfigView(this, getDataAttributes(this));
})


$('[data-scope-select-form]').each(function () {
    new LoginScopeSelectView(this, getDataAttributes(this));
})

$('.emergency-end').each(function () {
    new EmergencyEnd(this, getDataAttributes(this));
})

$('.client-processed').each(function () {
    new StatisticView(this, getDataAttributes(this));
})

$('.roles-list').each(function () {
    new RolesListView(this, getDataAttributes(this));
})

$('[data-scope-multiselect]').each(function () {
    scopeMultiselect(this);
})

$('form').each(function () {
    if ($(this).find('#scope-validation-error').length > 0) {
        validateClusterScopes(this);
    }
    preventFormResubmit(this);
    focusFirstErrorElement(this);
    appointmentsPerMailLimit(this);
})

$('textarea.maxchars').each(function () {
    maxChars(this);
})

$('input.charcounter').each(function () {
    maxChars(this);
})

printScopeAppointmentsByDay();
printWaitingNumber();
DialogHandler.hideMessages();

// Say hello
console.log("Welcome to the ZMS admin interface...");


// hook up react components
//bindReact('.availabilityDayRoot', AvailabilityDayPage)
//bindReact('[data-department-daysoff]', DepartmentDaysOffView)
//bindReact('[data-ticketprinter-config]', TicketPrinterConfigView)
//bindReact('[data-calldisplay-config]', CallDisplayConfigView)

// Matomo Tracking – Proof of Concept
function initMatomoTracking() {
    const config = document.getElementById('matomo-tracking');

    if (!config || !config.dataset.url ||
        config.dataset.siteId !== '79') {
        return;
    }

    const url = config.dataset.url.replace(/\/+$/, '') + '/';

    const paq = window._paq = window._paq || [];

    // Tracker configuration
    paq.push(['setTrackerUrl', url + 'matomo.php']);
    paq.push(['setSiteId', config.dataset.siteId]);

    // Privacy settings
    paq.push(['disableCookies']);
    paq.push(['setDoNotTrack', true]);
    paq.push(['disableCampaignParameters']);
    paq.push(['disableBrowserFeatureDetection']);
    paq.push(['disablePerformanceTracking']);

    // Sanitized page information
    paq.push(['setCustomUrl',
        window.location.origin + '/analytics/admin/' +
        config.dataset.page
    ]);

    paq.push(['setReferrerUrl',
        window.location.origin + '/analytics/admin/'
    ]);

    paq.push(['setDocumentTitle', config.dataset.title]);

    // Track page view
    paq.push(['trackPageView']);

    // Load Matomo asynchronously
    const script = document.createElement('script');
    script.async = true;
    script.src = url + 'matomo.js';
    script.referrerPolicy = 'no-referrer';

    document.head.appendChild(script);
}

initMatomoTracking();
