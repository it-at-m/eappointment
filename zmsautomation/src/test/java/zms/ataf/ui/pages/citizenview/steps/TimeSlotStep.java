package zms.ataf.ui.pages.citizenview.steps;

import java.time.Duration;
import java.time.Instant;
import java.time.ZoneId;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

import org.openqa.selenium.JavascriptExecutor;
import org.openqa.selenium.TimeoutException;
import org.openqa.selenium.remote.RemoteWebDriver;
import org.openqa.selenium.support.ui.WebDriverWait;
import org.testng.Assert;

import com.fasterxml.jackson.databind.JsonNode;
import com.fasterxml.jackson.databind.ObjectMapper;

import ataf.core.logging.ScenarioLogManager;
import ataf.web.utils.DriverUtil;
import zms.ataf.helpers.ViewportSizes;
import zms.ataf.rest.dto.zmscitizenapi.ThinnedProcess;
import zms.ataf.rest.steps.CitizenApiSteps;
import zms.ataf.ui.pages.citizenview.CitizenViewPage;
import zms.ataf.ui.pages.citizenview.CitizenViewPageContext;
import zms.ataf.ui.pages.citizenview.support.CitizenViewJson;
import zms.ataf.ui.pages.citizenview.support.CitizenViewScripts;
import zms.ataf.ui.pages.citizenview.support.CitizenViewWaits;
import zms.ataf.ui.pages.citizenview.support.FuehrerscheinstelleScopeHints;
import zms.ataf.ui.pages.citizenview.support.RuppertstrasseWartezoneHints;
import zms.ataf.ui.pages.citizenview.support.ShadowDom;
import zms.ataf.ui.pages.citizenview.support.SlotBookingState;
import java.util.Objects;
import java.util.Set;
import java.util.HashSet;

/**
 * Time-slot (Zeit) step: calendar/list toggle, hours, slot highlight/click, and reserve-from-slot.
 */
public final class TimeSlotStep {

    private static final String NO_APPOINTMENT_CALLOUT = "Aktuell ist kein Termin verfügbar.";
    private static final String NO_APPOINTMENT_CALLOUT_TEXT =
            "Bitte versuchen Sie es noch einmal zu einem späteren Zeitpunkt.";
    private static final String TIME_HEADING = "Datum und Uhrzeit";
    private static final String NEW_APPOINTMENTS_INFO_LINK = "Wann gibt es neue Termine?";
    private static final String INVALID_LOCATION_SERVICE_CALLOUT =
            "Ungültige Kombination aus Ort und Leistung.";
    private static final String INVALID_LOCATION_SERVICE_CALLOUT_TEXT =
            "Die angegebene Dienstleistung ist an diesem Standort nicht verfügbar.";
    /** Frontend generic fallback (networkError / failed applyCalendarResponse), not the blue empty-day info. */
    private static final String GENERIC_API_ERROR_CALLOUT = "Ein Fehler ist aufgetreten.";


    /**
     * A slow Kontakt page is not a taken slot. Only the explicit error clears the pending timestamp.
     * An unfinished reserve tries the next slot once. {@code pendingReserveTimestamp} stays set so a late
     * Kontakt page still records the slot whose Weiter was clicked, even after a later highlight overwrites
     * {@code __zmsCitizenViewSlotId}.
     */
    public enum ReserveOutcome {
        CONTACT,
        /**
         * Rebooking already left Termin for Übersicht (Verschieben abbrechen without the
         * Ausgewählter Termin callout). Do not click Weiter again and do not require Kontaktdaten.
         */
        REBOOKING_OVERVIEW,
        SLOT_TAKEN,
        /** Citizen API 429 / Zu viele Anfragen — wait out the window and retry same slot. */
        RATE_LIMITED,
        /** Mail-limit callout on Termin. Leave it on screen for the scenario assertion. */
        MAIL_LIMIT,
        /** Captcha callout stayed up and the reserve never stored this slot. */
        CAPTCHA_EXPIRED,
        UNFINISHED
    }


    private final CitizenViewPageContext context;
    private final ShadowDom shadow;
    private final CitizenViewJson json;
    private final ProviderLocationStep providerLocation;
    private final SlotBookingState slotState;
    private final CitizenViewPage page;
    private final int defaultWaitSeconds;
    /** First time "Ihre Sitzung ist abgelaufen." was seen during the current reserve poll. */
    private long captchaExpirySeenAt;

    public TimeSlotStep(
            CitizenViewPageContext context,
            ShadowDom shadow,
            CitizenViewJson json,
            ProviderLocationStep providerLocation,
            SlotBookingState slotState,
            CitizenViewPage page,
            int defaultWaitSeconds) {
        this.context = context;
        this.shadow = shadow;
        this.json = json;
        this.providerLocation = providerLocation;
        this.slotState = slotState;
        this.page = page;
        this.defaultWaitSeconds = defaultWaitSeconds;
    }

    /**
     * True when at least one timeslot button for the real booking OfficeID is in the DOM
     * ({@code #provider-{officeId}-timeslot-*} or {@code [data-provider-id="{officeId}"]}).
     */
    public boolean deepTimeslotPresentForProvider(int officeId) {
        context.set();
        String script =
                "var oid=String(arguments[0]);"
                        + "var prefix='provider-'+oid+'-timeslot-';"
                        + "function walk(root){"
                        + " if(!root)return false;"
                        + " if(root.nodeType===1){"
                        + "  var id=root.id||'';"
                        + "  if(id.indexOf(prefix)===0)return true;"
                        + "  if(root.getAttribute&&root.getAttribute('data-provider-id')===oid"
                        + "    &&((root.classList&&root.classList.contains('timeslot'))"
                        + "      ||(root.classList&&root.classList.contains('grid-item'))))return true;"
                        + "  if(root.shadowRoot&&walk(root.shadowRoot))return true;"
                        + " }"
                        + " var c=root.children;if(c)for(var i=0;i<c.length;i++)if(walk(c[i]))return true;"
                        + " return false;"
                        + "}"
                        + "return walk(document.body);";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, officeId));
    }

    /**
     * Assert no timeslot buttons exist for the given real provider ids (e.g. Ausbildung peer
     * when the selected service is not offered there). Checks the current hour/day-part only.
     */
    public void assertTimeslotsAbsentForProviders(int... officeIds) {
        context.set();
        Objects.requireNonNull(officeIds, "officeIds required");
        Assert.assertTrue(officeIds.length > 0, "officeIds required");
        for (int officeId : officeIds) {
            Assert.assertFalse(
                    deepTimeslotPresentForProvider(officeId),
                    "Expected no timeslot with data-provider-id / id for provider " + officeId);
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: no timeslot for provider {} (as expected)", officeId);
        }
    }

    /**
     * A fitting length shows slots, then the same day in the list, and does not show the empty-day callout.
     */
    public void assertBookableDayInCalendarAndList(int officeId) {
        context.set();
        ensureBookableTimeslotVisible(officeId);
        Assert.assertFalse(
                genericApiErrorCalloutVisible(),
                "Calendar showed '" + GENERIC_API_ERROR_CALLOUT + "' for office " + officeId
                        + " (frontend generic/network error, not the blue empty-day callout)");
        Assert.assertTrue(
                deepTimeslotPresentForProvider(officeId),
                "Expected a timeslot for office " + officeId);
        Assert.assertFalse(
                shadow.shadowDomContainsText(NO_APPOINTMENT_CALLOUT),
                "A fitting appointment must not show '" + NO_APPOINTMENT_CALLOUT + "'");
        Assert.assertTrue(
                shadow.deepClickButtonByAriaContains("Zur Listenansicht wechseln"),
                "Could not switch to the list view");
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.deepElementExists("#listViewAccordion") && !genericApiErrorCalloutVisible(),
                "List view accordion after calendar→list for office " + officeId);
        Assert.assertTrue(
                shadow.deepElementExists("#listViewAccordion"),
                "List view should show the bookable day");
        Assert.assertFalse(
                shadow.shadowDomContainsText(NO_APPOINTMENT_CALLOUT),
                "List view must not show '" + NO_APPOINTMENT_CALLOUT + "' for a fitting appointment");
        Assert.assertTrue(
                shadow.deepClickButtonByAriaContains("Zur Kalenderansicht wechseln"),
                "Could not switch back to the calendar");
        ensureBookableTimeslotVisible(officeId);
        Assert.assertFalse(
                genericApiErrorCalloutVisible(),
                "Calendar showed '" + GENERIC_API_ERROR_CALLOUT + "' after returning from the list");
        Assert.assertTrue(
                deepTimeslotPresentForProvider(officeId),
                "Calendar should still show a timeslot for office " + officeId + " after the list");
    }

    /**
     * After an Ort toggle from an empty office, the calendar can stay on the blue callout or an
     * empty hour. Page Später / the next day, and re-check the office once if the callout sticks.
     */
    private void ensureBookableTimeslotVisible(int officeId) {
        waitUntilCalendarSettled(officeId, true);
        if (deepTimeslotPresentForProvider(officeId) && !genericApiErrorCalloutVisible()) {
            return;
        }
        // Empty Ort toggle or a Firefox fetch race can leave the red generic error callout
        // with no slots; re-check the office so available-calendar is fetched again.
        if (providerLocation.deepProviderCheckboxChecked(officeId)) {
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: re-toggle provider {} after empty Ort / generic calendar error",
                            officeId);
            shadow.deepClickRequired("#checkbox-provider-" + officeId);
            providerLocation.waitUntilProviderToggleSettled(15);
            shadow.deepClickRequired("#checkbox-provider-" + officeId);
            providerLocation.waitUntilProviderToggleSettled(30);
            waitUntilCalendarSettled(officeId, true);
            if (deepTimeslotPresentForProvider(officeId) && !genericApiErrorCalloutVisible()) {
                return;
            }
        }
        // Riem order day (V61) is CURDATE()+7; booked-out may empty day+4. Allow enough day moves.
        int dayMoves = 0;
        for (int attempt = 1; attempt <= 16; attempt++) {
            if (deepTimeslotPresentForProvider(officeId)) {
                return;
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: no timeslot for office {} yet (attempt {}); try Später",
                            officeId,
                            attempt);
            if (deepMucSpinnerVisible()) {
                if (!finishInFlightCalendarLoad()) {
                    return;
                }
                continue;
            }
            if (clickCitizenViewLaterOnceIfAvailable()) {
                CitizenViewWaits.sleepQuiet(1200L);
                try {
                    waitUntilAppointmentSlotsReady(Math.min(45, slotBookingWaitTimeoutSeconds()));
                } catch (Exception e) {
                    ScenarioLogManager.getLogger()
                            .warn(
                                    "zmscitizenview slot wait after Später (bookable day): {}",
                                    e.toString());
                }
                continue;
            }
            if (dayMoves >= 10 || !openNextCalendarDayAndWaitForSlots()) {
                return;
            }
            dayMoves++;
        }
    }

    /**
     * A length that does not fit leaves the day unselected. The blue info callout is the empty state,
     * and neither the calendar nor the list offers that day.
     */
    public void assertNoBookableDay(int officeId) {
        context.set();
        waitUntilCalendarSettled(officeId, false);
        assertNoAppointmentInfoCalloutVisible();
        Assert.assertFalse(
                deepTimeslotPresentForProvider(officeId),
                "A day that does not fit must not show a timeslot for office " + officeId);
        Assert.assertFalse(
                shadow.deepElementExists("#listViewAccordion"),
                "List view must not offer a day that does not fit");
        Assert.assertFalse(
                shadow.deepAriaContains("Zur Listenansicht wechseln"),
                "Calendar/list toggle must stay hidden when no day fits");
    }

    /**
     * Empty Ort/Zeit state: blue info callout for noAppointmentForThisScope / noAppointmentForThisDay
     * (same German keys), H2 time heading, H3 callout title, fixed body text. Calendar toggle stays
     * hidden while the spinner is gone.
     */
    /**
     * True when the blue empty-state info callout is already in the DOM (spinner may still be
     * clearing). Used by Ort keep-only to avoid paging calendar days looking for slots.
     */
    public boolean isNoAppointmentInfoCalloutPresent() {
        context.set();
        return shadow.deepInfoCalloutContains(NO_APPOINTMENT_CALLOUT)
                && shadow.shadowDomContainsText(NO_APPOINTMENT_CALLOUT_TEXT);
    }

    public void assertNoAppointmentInfoCalloutVisible() {
        context.set();
        long deadline = System.currentTimeMillis() + Math.max(30, defaultWaitSeconds) * 1000L;
        while (System.currentTimeMillis() < deadline) {
            if (!deepMucSpinnerVisible()
                    && shadow.deepInfoCalloutContains(NO_APPOINTMENT_CALLOUT)
                    && shadow.shadowDomContainsText(NO_APPOINTMENT_CALLOUT_TEXT)) {
                break;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        Assert.assertFalse(deepMucSpinnerVisible(), "Spinner must finish before the empty-state callout");
        Assert.assertTrue(
                shadow.deepInfoCalloutContains(NO_APPOINTMENT_CALLOUT),
                "Expected the blue info callout '" + NO_APPOINTMENT_CALLOUT + "'");
        Assert.assertTrue(
                shadow.shadowDomContainsText(NO_APPOINTMENT_CALLOUT_TEXT),
                "Expected callout body '" + NO_APPOINTMENT_CALLOUT_TEXT + "'");
        Assert.assertTrue(
                shadow.visibleHeadingShows(2, TIME_HEADING),
                "Expected H2 '" + TIME_HEADING + "' above the empty-state callout");
        Assert.assertTrue(
                shadow.visibleHeadingShows(3, NO_APPOINTMENT_CALLOUT),
                "Expected H3 callout title '" + NO_APPOINTMENT_CALLOUT + "'");
        Assert.assertFalse(
                shadow.deepAriaContains("Zur Listenansicht wechseln"),
                "Calendar/list toggle must stay hidden when no appointment is available");
        Assert.assertFalse(
                noAppointmentErrorCalloutVisible(),
                "No-appointment callout must stay info/blue, not error/red");
    }

    public void assertNoAppointmentInfoCalloutNotVisible() {
        context.set();
        Assert.assertFalse(
                shadow.deepInfoCalloutContains(NO_APPOINTMENT_CALLOUT),
                "Did not expect the empty-state callout '" + NO_APPOINTMENT_CALLOUT + "'");
    }

    /**
     * Rebooking an unpublished/internal service: available-calendar returns
     * invalidLocationAndServiceCombination and the Termin step shows that warning.
     */
    public void assertInvalidLocationAndServiceCombinationCalloutVisible() {
        context.set();
        long deadline = System.currentTimeMillis() + Math.max(30, defaultWaitSeconds) * 1000L;
        while (System.currentTimeMillis() < deadline) {
            if (!deepMucSpinnerVisible()
                    && shadow.deepWarningCalloutContains(INVALID_LOCATION_SERVICE_CALLOUT)
                    && shadow.shadowDomContainsText(INVALID_LOCATION_SERVICE_CALLOUT_TEXT)) {
                break;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        Assert.assertFalse(deepMucSpinnerVisible(), "Spinner must finish before the invalid-combo callout");
        Assert.assertTrue(
                shadow.deepWarningCalloutContains(INVALID_LOCATION_SERVICE_CALLOUT),
                "Expected the warning callout '" + INVALID_LOCATION_SERVICE_CALLOUT + "'");
        Assert.assertTrue(
                shadow.shadowDomContainsText(INVALID_LOCATION_SERVICE_CALLOUT_TEXT),
                "Expected callout body '" + INVALID_LOCATION_SERVICE_CALLOUT_TEXT + "'");
    }

    /**
     * Custom scope infoForAllAppointments is offered via the ghost link on the empty-state callout.
     */
    public void assertNoAppointmentCustomInfoLinkVisible() {
        context.set();
        assertNoAppointmentInfoCalloutVisible();
        assertNewAppointmentsInfoLinkVisible();
    }

    /**
     * Link above the timeslot grid (or list) when selected offices have infoForAllAppointments.
     * Matches a visible button/anchor, not the modal title text alone.
     */
    public void assertNewAppointmentsInfoLinkVisible() {
        context.set();
        Assert.assertTrue(
                newAppointmentsInfoLinkPresent(),
                "Expected visible '" + NEW_APPOINTMENTS_INFO_LINK + "' button for availability info");
    }

    /**
     * Opens the Pattern Lab modal from the ghost link (empty callout or above timeslots).
     * muc-button hosts are often zero-sized, so click a painted descendant when needed.
     */
    public void openNewAppointmentsInfoModal() {
        context.set();
        assertNewAppointmentsInfoLinkVisible();
        ScenarioLogManager.getLogger().info("zmscitizenview: open '{}'", NEW_APPOINTMENTS_INFO_LINK);
        boolean clicked = false;
        try {
            clicked = Boolean.TRUE.equals(new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                    .until(d -> clickNewAppointmentsInfoLink() ? Boolean.TRUE : null));
        } catch (TimeoutException e) {
            clicked = false;
        }
        Assert.assertTrue(clicked, "Could not click '" + NEW_APPOINTMENTS_INFO_LINK + "'");
        waitForAvailabilityInfoModalOpen();
    }

    public void assertAvailabilityInfoModalTitle() {
        context.set();
        waitForAvailabilityInfoModalOpen();
        Assert.assertTrue(
                modalTitleIs(NEW_APPOINTMENTS_INFO_LINK),
                "Expected modal H2 title '" + NEW_APPOINTMENTS_INFO_LINK + "'");
    }

    public void assertAvailabilityInfoModalContains(String fragment) {
        context.set();
        Objects.requireNonNull(fragment, "fragment");
        waitForAvailabilityInfoModalOpen();
        Assert.assertTrue(
                modalBodyOrTitleContains(fragment),
                "Expected availability info modal to contain '" + fragment + "'");
    }

    public void assertAvailabilityInfoModalHasHeading(String headingFragment) {
        context.set();
        Objects.requireNonNull(headingFragment, "headingFragment");
        waitForAvailabilityInfoModalOpen();
        Assert.assertTrue(
                modalHasHeadingContaining(headingFragment),
                "Expected modal H3 containing '" + headingFragment + "'");
    }

    /**
     * Standort grouping: the hint under the H3 that contains {@code headingFragment} must include
     * {@code contentFragment}.
     */
    public void assertAvailabilityInfoModalShowsUnderHeading(String contentFragment, String headingFragment) {
        context.set();
        Objects.requireNonNull(contentFragment, "contentFragment");
        Objects.requireNonNull(headingFragment, "headingFragment");
        waitForAvailabilityInfoModalOpen();
        Assert.assertTrue(
                modalHeadingGroupContains(headingFragment, contentFragment),
                "Expected '"
                        + contentFragment
                        + "' under modal H3 containing '"
                        + headingFragment
                        + "'");
    }

    public void assertAvailabilityInfoModalHasNoProviderHeading() {
        context.set();
        waitForAvailabilityInfoModalOpen();
        Assert.assertFalse(
                modalHasAnyH3(),
                "Identical infoForAllAppointments should omit Standort H3 headings in the modal");
    }

    /**
     * Custom HTML is shown in the modal after the ghost link on the empty-state callout.
     */
    public void assertNoAppointmentCustomInfoContains(String fragment) {
        context.set();
        Objects.requireNonNull(fragment, "fragment");
        assertNoAppointmentCustomInfoLinkVisible();
        openNewAppointmentsInfoModal();
        assertAvailabilityInfoModalTitle();
        assertAvailabilityInfoModalContains(fragment);
    }

    private static final String FIND_INFO_LINK_SCRIPT =
            "var label=arguments[0];"
                    + "function shown(el){var n=el;while(n&&n.nodeType===1){"
                    + "var st=window.getComputedStyle(n);"
                    + "if(st.display==='none'||st.visibility==='hidden'||st.opacity==='0')return false;"
                    + "if(n.parentElement){n=n.parentElement;continue;}"
                    + "var root=n.getRootNode&&n.getRootNode();n=root&&root.host?root.host:null;}"
                    + "return true;}"
                    + "function insideModal(el){var n=el;while(n&&n.nodeType===1){"
                    + "if((n.tagName||'').toUpperCase()==='MUC-MODAL')return true;"
                    + "if(n.parentElement){n=n.parentElement;continue;}"
                    + "var root=n.getRootNode&&n.getRootNode();n=root&&root.host?root.host:null;}"
                    + "return false;}"
                    + "function box(el){if(!el||el.nodeType!==1||!el.getBoundingClientRect)return false;"
                    + "var r=el.getBoundingClientRect();if(r.width<=0||r.height<=0)return false;"
                    + "var st=window.getComputedStyle(el);return st.visibility!=='hidden'&&st.display!=='none'&&st.opacity!=='0';}"
                    + "function painted(el){if(box(el))return el;var found=null;"
                    + "function w(n){if(!n||found)return;if(n.nodeType===1&&n!==el&&box(n)){found=n;return;}"
                    + "if(n.shadowRoot)w(n.shadowRoot);var c=n.children;if(c)for(var i=0;i<c.length;i++)w(c[i]);}"
                    + "w(el);return found;}"
                    + "function textOf(n){var s='';if(!n)return s;if(n.nodeType===3)return n.nodeValue||'';"
                    + "if(n.shadowRoot)s+=' '+textOf(n.shadowRoot);"
                    + "var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)s+=' '+textOf(c[i]);return s;}"
                    + "function walk(n){if(!n)return null;"
                    + "var tag=(n.tagName||'').toUpperCase();"
                    + "if(tag==='MUC-BUTTON'||tag==='BUTTON'||tag==='A'){"
                    + "var t=textOf(n).replace(/\\s+/g,' ').trim();"
                    + "if(t.indexOf(label)>=0&&shown(n)&&!insideModal(n))return n;}"
                    + "if(n.shadowRoot){var inner=walk(n.shadowRoot);if(inner)return inner;}"
                    + "var c=n.children;if(c)for(var i=0;i<c.length;i++){var hit=walk(c[i]);if(hit)return hit;}"
                    + "return null;}"
                    + "return walk(document.body);";

    private boolean newAppointmentsInfoLinkPresent() {
        Object node = ((JavascriptExecutor) DriverUtil.getDriver())
                .executeScript(FIND_INFO_LINK_SCRIPT, NEW_APPOINTMENTS_INFO_LINK);
        return node != null;
    }

    private boolean clickNewAppointmentsInfoLink() {
        // Same helpers as FIND_INFO_LINK_SCRIPT, then click a painted descendant.
        String script =
                FIND_INFO_LINK_SCRIPT.replace(
                        "return walk(document.body);",
                        "var node=walk(document.body);if(!node)return false;"
                                + "var hit=painted(node)||node;hit.scrollIntoView({block:'center'});hit.click();"
                                + "return true;");
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, NEW_APPOINTMENTS_INFO_LINK));
    }

    private void waitForAvailabilityInfoModalOpen() {
        try {
            new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                    .until(d -> availabilityInfoModalOpen() ? Boolean.TRUE : null);
        } catch (TimeoutException e) {
            Assert.fail("Availability info modal did not open");
        }
    }

    private boolean availabilityInfoModalOpen() {
        // MucModal may expose open as boolean, "", or "true". CI screenshots showed the dialog
        // open while open-attribute / host-box checks timed out: the host is often zero-sized
        // (closed shadow) while slotted title/body stay painted in light DOM.
        String script =
                "var title=arguments[0];"
                        + "function box(el){if(!el||el.nodeType!==1||!el.getBoundingClientRect)return false;"
                        + "var r=el.getBoundingClientRect();if(r.width<=8||r.height<=8)return false;"
                        + "var st=window.getComputedStyle(el);"
                        + "return st.visibility!=='hidden'&&st.display!=='none'&&st.opacity!=='0';}"
                        + "function anyPainted(el){if(!el)return false;if(box(el))return true;"
                        + "function w(n){if(!n)return false;if(n.nodeType===1&&n!==el&&box(n))return true;"
                        + "if(n.shadowRoot&&w(n.shadowRoot))return true;"
                        + "var c=n.children;if(c)for(var i=0;i<c.length;i++)if(w(c[i]))return true;"
                        + "return false;}return w(el);}"
                        + "function textOf(n){var s='';if(!n)return s;if(n.nodeType===3)return n.nodeValue||'';"
                        + "if(n.shadowRoot)s+=' '+textOf(n.shadowRoot);"
                        + "var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)s+=' '+textOf(c[i]);return s;}"
                        + "function norm(s){return (s||'').replace(/\\s+/g,' ').trim();}"
                        + "function isOpenFlag(n){"
                        + " if(n.open===true||n.open==='')return true;"
                        + " if(String(n.open).toLowerCase()==='true')return true;"
                        + " if(!n.hasAttribute||!n.hasAttribute('open'))return false;"
                        + " var a=n.getAttribute('open');"
                        + " if(a===null)return true;"
                        + " a=String(a).toLowerCase();"
                        + " return a===''||a==='true';}"
                        + "function titlePaintedOutsideTrigger(root){"
                        + " if(!root)return false;"
                        + " var hs=root.querySelectorAll('h1,h2,[slot=\"title\"],.m-dialog__title,.modal-title');"
                        + " for(var i=0;i<hs.length;i++){"
                        + "  var t=norm(textOf(hs[i]));"
                        + "  if((t===title||t.indexOf(title)===0)&&box(hs[i]))return true;}"
                        + " var all=root.querySelectorAll('*');"
                        + " for(var j=0;j<all.length;j++){"
                        + "  if(all[j].shadowRoot&&titlePaintedOutsideTrigger(all[j].shadowRoot))return true;}"
                        + " return false;}"
                        + "function walk(n){if(!n)return false;"
                        + "var tag=(n.tagName||'').toUpperCase();"
                        + "var role=n.getAttribute&&n.getAttribute('role');"
                        + "if(tag==='MUC-MODAL'||tag==='DIALOG'||role==='dialog'){"
                        + " if(isOpenFlag(n))return true;"
                        + " if(textOf(n).indexOf(title)>=0&&anyPainted(n))return true;}"
                        + "if(n.shadowRoot&&walk(n.shadowRoot))return true;"
                        + "var c=n.children;if(c)for(var i=0;i<c.length;i++)if(walk(c[i]))return true;"
                        + "return false;}"
                        + "return walk(document.body)||titlePaintedOutsideTrigger(document.body);";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, NEW_APPOINTMENTS_INFO_LINK));
    }

    private boolean modalTitleIs(String expectedTitle) {
        String script =
                "var expected=arguments[0];"
                        + "function norm(s){return (s||'').replace(/\\s+/g,' ').trim();}"
                        + "function box(el){if(!el||el.nodeType!==1||!el.getBoundingClientRect)return false;"
                        + "var r=el.getBoundingClientRect();if(r.width<=8||r.height<=8)return false;"
                        + "var st=window.getComputedStyle(el);"
                        + "return st.visibility!=='hidden'&&st.display!=='none'&&st.opacity!=='0';}"
                        + "function anyPainted(el){if(!el)return false;if(box(el))return true;"
                        + "function w(n){if(!n)return false;if(n.nodeType===1&&n!==el&&box(n))return true;"
                        + "if(n.shadowRoot&&w(n.shadowRoot))return true;"
                        + "var c=n.children;if(c)for(var i=0;i<c.length;i++)if(w(c[i]))return true;"
                        + "return false;}return w(el);}"
                        + "function textOf(n){var s='';if(!n)return s;if(n.nodeType===3)return n.nodeValue||'';"
                        + "if(n.shadowRoot)s+=' '+textOf(n.shadowRoot);"
                        + "var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)s+=' '+textOf(c[i]);return s;}"
                        + "function isOpenFlag(n){"
                        + " if(n.open===true||n.open==='')return true;"
                        + " if(String(n.open).toLowerCase()==='true')return true;"
                        + " if(!n.hasAttribute||!n.hasAttribute('open'))return false;"
                        + " var a=n.getAttribute('open');"
                        + " if(a===null)return true;"
                        + " a=String(a).toLowerCase();"
                        + " return a===''||a==='true';}"
                        + "function titles(root,out){"
                        + " if(!root)return;"
                        + " var hs=root.querySelectorAll('h1,h2,[slot=\"title\"],.m-dialog__title,.modal-title');"
                        + " for(var i=0;i<hs.length;i++)out.push(norm(textOf(hs[i])));"
                        + " var all=root.querySelectorAll('*');"
                        + " for(var j=0;j<all.length;j++)if(all[j].shadowRoot)titles(all[j].shadowRoot,out);"
                        + "}"
                        + "function matchTitle(list){"
                        + " for(var k=0;k<list.length;k++)"
                        + "  if(list[k]===expected||list[k].indexOf(expected)===0)return true;"
                        + " return false;}"
                        + "function walkModal(n){if(!n)return null;"
                        + "var tag=(n.tagName||'').toUpperCase();"
                        + "var role=n.getAttribute&&n.getAttribute('role');"
                        + "if(tag==='MUC-MODAL'||tag==='DIALOG'||role==='dialog'){"
                        + " if(isOpenFlag(n)||(textOf(n).indexOf(expected)>=0&&anyPainted(n)))return n;}"
                        + "if(n.shadowRoot){var inner=walkModal(n.shadowRoot);if(inner)return inner;}"
                        + "var c=n.children;if(c)for(var i=0;i<c.length;i++){var hit=walkModal(c[i]);if(hit)return hit;}"
                        + "return null;}"
                        + "var modal=walkModal(document.body);"
                        + "if(modal){var list=[];titles(modal,list);if(modal.shadowRoot)titles(modal.shadowRoot,list);"
                        // Title nodes only (h1/h2/[slot=title]/ — never body or trigger text.
                        + " if(matchTitle(list))return true;}"
                        + "var painted=[];titles(document.body,painted);"
                        + "return matchTitle(painted);";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, expectedTitle));
    }

    private static final String MODAL_OPEN_FIND_PREFIX =
            "function box(el){if(!el||el.nodeType!==1||!el.getBoundingClientRect)return false;"
                    + "var r=el.getBoundingClientRect();if(r.width<=8||r.height<=8)return false;"
                    + "var st=window.getComputedStyle(el);"
                    + "return st.visibility!=='hidden'&&st.display!=='none'&&st.opacity!=='0';}"
                    + "function anyPainted(el){if(!el)return false;if(box(el))return true;"
                    + "function w(n){if(!n)return false;if(n.nodeType===1&&n!==el&&box(n))return true;"
                    + "if(n.shadowRoot&&w(n.shadowRoot))return true;"
                    + "var c=n.children;if(c)for(var i=0;i<c.length;i++)if(w(c[i]))return true;"
                    + "return false;}return w(el);}"
                    + "function textOf(n){var s='';if(!n)return s;if(n.nodeType===3)return n.nodeValue||'';"
                    + "if(n.shadowRoot)s+=' '+textOf(n.shadowRoot);"
                    + "var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)s+=' '+textOf(c[i]);return s;}"
                    + "function isOpenFlag(n){"
                    + " if(n.open===true||n.open==='')return true;"
                    + " if(String(n.open).toLowerCase()==='true')return true;"
                    + " if(!n.hasAttribute||!n.hasAttribute('open'))return false;"
                    + " var a=n.getAttribute('open');"
                    + " if(a===null)return true;"
                    + " a=String(a).toLowerCase();"
                    + " return a===''||a==='true';}"
                    + "function walkModal(n){if(!n)return null;"
                    + "var tag=(n.tagName||'').toUpperCase();"
                    + "var role=n.getAttribute&&n.getAttribute('role');"
                    + "if(tag==='MUC-MODAL'||tag==='DIALOG'||role==='dialog'){"
                    + " if(isOpenFlag(n)||(textOf(n).indexOf('"
                    + NEW_APPOINTMENTS_INFO_LINK
                    + "')>=0&&anyPainted(n)))return n;}"
                    + "if(n.shadowRoot){var inner=walkModal(n.shadowRoot);if(inner)return inner;}"
                    + "var c=n.children;if(c)for(var i=0;i<c.length;i++){var hit=walkModal(c[i]);if(hit)return hit;}"
                    + "return null;}";

    private boolean modalBodyOrTitleContains(String fragment) {
        String script =
                "var needle=arguments[0];"
                        + MODAL_OPEN_FIND_PREFIX
                        + "var modal=walkModal(document.body);if(!modal)return false; "
                        + "return textOf(modal).indexOf(needle)>=0;";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, fragment));
    }

    private boolean modalHasHeadingContaining(String headingFragment) {
        String script =
                "var needle=arguments[0];"
                        + MODAL_OPEN_FIND_PREFIX
                        + "function headings(root,out){"
                        + " if(!root)return;"
                        + " var hs=root.querySelectorAll('h3');"
                        + " for(var i=0;i<hs.length;i++)out.push((textOf(hs[i])||'').replace(/\\s+/g,' ').trim());"
                        + " var all=root.querySelectorAll('*');"
                        + " for(var j=0;j<all.length;j++)if(all[j].shadowRoot)headings(all[j].shadowRoot,out);"
                        + "}"
                        + "var modal=walkModal(document.body);if(!modal)return false;"
                        + "var list=[];headings(modal,list);if(modal.shadowRoot)headings(modal.shadowRoot,list);"
                        + "for(var k=0;k<list.length;k++)if(list[k].indexOf(needle)>=0)return true;"
                        + "return false;";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, headingFragment));
    }

    private boolean modalHeadingGroupContains(String headingFragment, String contentFragment) {
        String script =
                "var headingNeedle=arguments[0];var contentNeedle=arguments[1];"
                        + MODAL_OPEN_FIND_PREFIX
                        + "function collectH3(root,out){"
                        + " if(!root)return;"
                        + " var hs=root.querySelectorAll('h3');"
                        + " for(var i=0;i<hs.length;i++)out.push(hs[i]);"
                        + " var all=root.querySelectorAll('*');"
                        + " for(var j=0;j<all.length;j++)if(all[j].shadowRoot)collectH3(all[j].shadowRoot,out);"
                        + "}"
                        + "function plain(n){return (textOf(n)||'').replace(/\\s+/g,' ').trim();}"
                        + "var modal=walkModal(document.body);if(!modal)return false;"
                        + "var hs=[];collectH3(modal,hs);if(modal.shadowRoot)collectH3(modal.shadowRoot,hs);"
                        + "for(var k=0;k<hs.length;k++){"
                        + " if(plain(hs[k]).indexOf(headingNeedle)<0)continue;"
                        + " var sib=hs[k].nextElementSibling;"
                        + " if(sib&&plain(sib).indexOf(contentNeedle)>=0)return true;"
                        + " var parent=hs[k].parentElement;"
                        + " if(parent&&plain(parent).indexOf(contentNeedle)>=0"
                        + "  &&plain(parent).indexOf(headingNeedle)>=0)return true;"
                        + "}"
                        + "return false;";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(script, headingFragment, contentFragment));
    }

    private boolean modalHasAnyH3() {
        String script =
                MODAL_OPEN_FIND_PREFIX
                        + "function countH3(root){if(!root)return 0;var n=root.querySelectorAll('h3').length;"
                        + "var all=root.querySelectorAll('*');"
                        + "for(var j=0;j<all.length;j++)if(all[j].shadowRoot)n+=countH3(all[j].shadowRoot);"
                        + "return n;}"
                        // null = host missing (distinct from false = open modal with zero H3s).
                        + "var modal=walkModal(document.body);if(!modal)return null;"
                        + "return countH3(modal)>0;";
        Object result = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script);
        Assert.assertNotNull(result, "Availability info modal host not found for H3 check");
        return Boolean.TRUE.equals(result);
    }

    private boolean noAppointmentErrorCalloutVisible() {
        String script =
                "var needle=arguments[0];"
                        + "function textOf(node){return (node.innerText||node.textContent||'');}"
                        + "function isErrorCallout(node){"
                        + " if(!node||!node.classList)return false;"
                        + " if(!node.classList.contains('m-callout'))return false;"
                        + " var err=node.classList.contains('m-callout--error')"
                        + "  ||node.classList.contains('m-callout--danger')"
                        + "  ||(node.getAttribute('data-type')||'')==='error';"
                        + " return err&&textOf(node).indexOf(needle)>=0;"
                        + "}"
                        + "function walk(root){"
                        + " if(!root)return false;"
                        + " var nodes=root.querySelectorAll('.m-callout');"
                        + " for(var i=0;i<nodes.length;i++){if(isErrorCallout(nodes[i]))return true;}"
                        + " var all=root.querySelectorAll('*');"
                        + " for(var j=0;j<all.length;j++){"
                        + "  if(all[j].shadowRoot&&walk(all[j].shadowRoot))return true;"
                        + " }"
                        + " return false;"
                        + "}"
                        + "return walk(document.body);";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, NO_APPOINTMENT_CALLOUT));
    }

    public void assertCalendarListToggleShows(String activeLabel) {
        context.set();
        JsonNode state = waitForToggleLabels(activeLabel);
        String heading = state.path("heading").asText();
        Assert.assertEquals(heading, "Datum und Uhrzeit", "Time heading was " + heading);
        JsonNode labels = state.path("labels");
        Assert.assertEquals(labels.size(), 2, "Expected Kalenderansicht and Listenansicht beside the toggle");
        assertToggleColor(labels.get(0), "Kalenderansicht", "Kalenderansicht".equals(activeLabel));
        assertToggleColor(labels.get(1), "Listenansicht", "Listenansicht".equals(activeLabel));
    }

    public void assertToggleSitsBesideHeadingOnDesktop() {
        context.set();
        RemoteWebDriver driver = DriverUtil.getDriver();
        driver.manage().window().setSize(ViewportSizes.DESKTOP);
        CitizenViewWaits.sleepQuiet(800L);
        JsonNode wide = waitForToggleLabels(null);
        Assert.assertTrue(
                wide.path("toggleLeft").asDouble() > wide.path("headingRight").asDouble() - 8,
                "On a wide window the toggle sits beside the heading: " + wide);
    }

    public void assertToggleSitsBelowHeadingOnPhone() {
        context.set();
        RemoteWebDriver driver = DriverUtil.getDriver();
        driver.manage().window().setSize(ViewportSizes.MOBILE);
        // Viewport change remounts the toggle; wait past the color transition + layout settle.
        CitizenViewWaits.sleepQuiet(800L);
        JsonNode narrow = waitForToggleLabels(null);
        Assert.assertTrue(
                narrow.path("toggleTop").asDouble() >= narrow.path("headingBottom").asDouble() - 4,
                "On a phone the toggle sits below the heading: " + narrow);
    }

    public void switchToListView() {
        context.set();
        Assert.assertTrue(
                shadow.deepClickButtonByAriaContains("Zur Listenansicht wechseln"),
                "Could not switch to the list view");
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> shadow.deepElementExists("#listViewAccordion"));
    }

    public void switchToCalendarView() {
        context.set();
        // Default is Kalenderansicht; the toggle aria only offers "Zur Kalenderansicht wechseln"
        // while Listenansicht is active.
        if (!shadow.deepElementExists("#listViewAccordion")) {
            return;
        }
        Assert.assertTrue(
                shadow.deepClickButtonByAriaContains("Zur Kalenderansicht wechseln"),
                "Could not switch to the calendar");
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> !shadow.deepElementExists("#listViewAccordion"));
        // The calendar remounts on the earliest hour, so a slot picked later in the list
        // is not in the DOM until Später is opened again.
        revealMarkedTimeslot();
    }

    public void assertListDateAccordions(int expectedCount) {
        context.set();
        JsonNode state = waitForListAccordionCount(expectedCount);
        Assert.assertEquals(state.path("count").asInt(), expectedCount, "Date accordion count: " + state);
        rememberListAccordions(state);
    }

    public void assertLoadedListDateAccordions() {
        context.set();
        JsonNode state = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    JsonNode node = listSnapshot();
                    return node.path("count").asInt() > 0 ? node : null;
                });
        rememberListAccordions(state);
    }

    private void rememberListAccordions(JsonNode state) {
        slotState.listAccordionCount = state.path("count").asInt();
        Assert.assertTrue(slotState.listAccordionCount > 0, "Date accordion count: " + state);
        Assert.assertEquals(state.path("expanded").get(0).asText(), "true", "The first date stays open: " + state);
        for (int i = 1; i < state.path("expanded").size(); i++) {
            Assert.assertEquals(
                    state.path("expanded").get(i).asText(), "false", "Only the first date is open: " + state);
        }
        for (JsonNode label : state.path("labels")) {
            Assert.assertTrue(
                    label.asText().matches(
                            "(Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag), \\d{2}\\.\\d{2}\\.\\d{4}"),
                    "Date heading should be a weekday and a date: " + label.asText());
        }
        slotState.openListHeading = state.path("labels").get(0).asText();
    }

    /** The next month can arrive across more than one render, so wait until the count stops growing. */
    private JsonNode waitForListToGrow(int before) {
        long deadline = System.currentTimeMillis() + defaultWaitSeconds * 1000L;
        int last = before;
        int stableReads = 0;
        JsonNode settled = null;
        while (System.currentTimeMillis() < deadline) {
            JsonNode snap = listSnapshot();
            int now = snap.path("count").asInt();
            if (now > before && now == last) {
                stableReads++;
                if (stableReads >= 2) {
                    settled = snap;
                    break;
                }
            } else {
                stableReads = now > before ? 1 : 0;
            }
            last = now;
            CitizenViewWaits.sleepQuiet(300L);
        }
        Assert.assertNotNull(settled, "Mehr laden did not add dates past " + before);
        return settled;
    }

    public void assertOpenListGroupsByHour() {
        // Hour groups need more than 18 appointments on that day. A late clock leaves
        // today under that threshold (leftover evening slots, or Vormittag only), and
        // the list always opens the first date. Timestamps on the open date can lag,
        // so the three waits stay on that date. The next date is opened only after
        // all three miss.
        for (int move = 0; move < 16; move++) {
            JsonNode grouped = waitThreeTimesForOpenListHourGroups();
            if (grouped != null) {
                assertHourLabels(grouped);
                slotState.listHourLabel = firstHourLabel(grouped);
                ScenarioLogManager.getLogger()
                        .info("zmscitizenview: list groups by hour after {} date move(s)", move);
                return;
            }
            if (openFollowingListDate()) {
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: open list has no hour groups after 3 waits; opened the next date (move {})",
                                move + 1);
                continue;
            }
            if (loadMoreListDatesQuietly() && openFollowingListDate()) {
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: no later list date in view; loaded more dates (move {})",
                                move + 1);
                continue;
            }
            break;
        }
        Assert.fail("Open list date did not group times by hour after 3 waits on each date");
    }

    /** 15s, then 12s, then the default 60s, all on the date that is already open. */
    private JsonNode waitThreeTimesForOpenListHourGroups() {
        int[] waits = {15, 12, defaultWaitSeconds};
        JsonNode last = listSnapshot();
        for (int attempt = 0; attempt < waits.length; attempt++) {
            last = waitForOpenListHourRange(waits[attempt]);
            if (hasHourRange(last)) {
                return last;
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: open list date has no hour groups after wait {} of 3 ({}s)",
                            attempt + 1,
                            waits[attempt]);
        }
        return null;
    }

    /** Polls the open accordion for an hour bucket, or returns the last snapshot. */
    private JsonNode waitForOpenListHourRange(int seconds) {
        long deadline = System.currentTimeMillis() + seconds * 1000L;
        JsonNode last = listSnapshot();
        while (System.currentTimeMillis() < deadline) {
            last = listSnapshot();
            if (hasHourRange(last)) {
                return last;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        return last;
    }

    /** The open accordion has rendered its time labels, or the last snapshot if none arrived. */
    private JsonNode waitForOpenListLabels(int seconds) {
        long deadline = System.currentTimeMillis() + seconds * 1000L;
        JsonNode last = listSnapshot();
        while (System.currentTimeMillis() < deadline) {
            last = listSnapshot();
            if (last.path("timeLabels").size() > 0) {
                return last;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        return last;
    }

    private static boolean hasHourRange(JsonNode node) {
        if (node == null) {
            return false;
        }
        for (JsonNode label : node.path("timeLabels")) {
            if (label.asText().matches("\\d{1,2}:00-\\d{1,2}:59")) {
                return true;
            }
        }
        return false;
    }

    /** Opens the date after the one that is open. The first collapsed date would be an earlier short day. */
    private boolean openFollowingListDate() {
        JsonNode clicked = json.citizenJson(
                "(function(){var headers=cssAll('#listViewAccordion h4.m-accordion__section-header');"
                        + "var openIdx=-1;"
                        + "for(var i=0;i<headers.length;i++){var b=headers[i].querySelector('button');"
                        + "if(b&&b.getAttribute('aria-expanded')==='true')openIdx=i;}"
                        + "var next=headers[openIdx+1];if(!next)return {clicked:false,len:headers.length};"
                        + "var b=next.querySelector('button');if(!b)return {clicked:false};"
                        + "b.scrollIntoView({block:'center'});b.click();"
                        + "return {clicked:true,targetLabel:textOf(b)};})()");
        if (!clicked.path("clicked").asBoolean()) {
            return false;
        }
        String target = clicked.path("targetLabel").asText("");
        long deadline = System.currentTimeMillis() + 3_000L;
        while (System.currentTimeMillis() < deadline) {
            if (target.equals(expandedListHeading(listSnapshot()))) {
                return true;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        return true;
    }

    private boolean loadMoreListDatesQuietly() {
        JsonNode before = listSnapshot();
        int beforeCount = before.path("count").asInt();
        if (beforeCount < 1 || !shadow.clickButtonContaining("Mehr laden")) {
            return false;
        }
        try {
            new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(20))
                    .until(d -> listSnapshot().path("count").asInt() > beforeCount);
            return true;
        } catch (TimeoutException e) {
            return false;
        }
    }

    public void assertCalendarGroupsByHour() {
        // Midnight / next-day opening-hour windows can land on a short day (Vormittag only).
        // Advance until a busy day shows HH:00-HH:59 groups, then assert.
        for (int day = 0; day < 10; day++) {
            JsonNode snap = calendarSnapshot();
            if (hourLabel(snap) != null) {
                assertHourLabels(snap);
                ScenarioLogManager.getLogger()
                        .info("zmscitizenview: calendar groups by hour after {} day move(s)", day);
                return;
            }
            if (day == 9 || !openNextCalendarDayAndWaitForSlots()) {
                break;
            }
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: no hour groups yet; opened next calendar day (move {})", day + 1);
        }
        JsonNode state = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> hourLabel(calendarSnapshot()));
        assertHourLabels(state);
    }

    public void assertOpenListGroupsByMorning() {
        JsonNode state = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    JsonNode node = listSnapshot();
                    for (JsonNode label : node.path("timeLabels")) {
                        if ("Vormittag".equals(label.asText())) {
                            return node;
                        }
                    }
                    return null;
                });
        assertMorningLabels(state);
    }

    public void assertCalendarGroupsByMorning() {
        JsonNode state = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> morningLabel(calendarSnapshot()));
        assertMorningLabels(state);
    }

    /**
     * Open hour: each office that has a slot is a map-pin heading, in the same order as the checkboxes.
     *
     * <p>Parallel Personalausweis booking can empty Ruppertstraße in the first open hour. Page Später
     * / next calendar days until that office has a map-pin heading again, then assert order.
     */
    public void assertOpenHourListsOfficesWithMapPin() {
        context.set();
        for (int attempt = 0; attempt < 16; attempt++) {
            JsonNode titles = locationTitles().path("titles");
            if (titles.size() > 1 && titlesContainOffice(titles, "Bürgerbüro Ruppertstraße")) {
                providerLocation.assertOfficeOrder(titles, false, false);
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: open hour lists offices with Ruppertstraße after {} adjust(s)",
                                attempt);
                return;
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: open hour missing Ruppertstraße (titles={}); try Später / next day ({}/15)",
                            titles,
                            attempt + 1);
            if (deepMucSpinnerVisible()) {
                if (!finishInFlightCalendarLoad()) {
                    break;
                }
                continue;
            }
            if (clickCitizenViewLaterOnceIfAvailable()) {
                waitUntilAppointmentSlotsReadyQuiet(Math.min(30, slotBookingWaitTimeoutSeconds()));
                continue;
            }
            if (!openNextCalendarDayAndWaitForSlots()) {
                break;
            }
        }
        JsonNode titles =
                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                        .until(
                                d -> {
                                    JsonNode node = locationTitles().path("titles");
                                    return node.size() > 1 ? node : null;
                                });
        providerLocation.assertOfficeOrder(titles, false, false);
    }

    private static boolean titlesContainOffice(JsonNode titles, String officeName) {
        if (titles == null || !titles.isArray()) {
            return false;
        }
        for (JsonNode title : titles) {
            String text = title.path("text").asText("");
            if (ProviderLocationStep.frequencyName(text) != null
                    && officeName.equals(ProviderLocationStep.frequencyName(text))) {
                return true;
            }
            if (text.contains(officeName)) {
                return true;
            }
        }
        return false;
    }

    /**
     * ZMSKVR-151 / ZMSKVR-714: open the list day that has Feuerwache 10 (Riem, day+4 in ATAF) and
     * assert that day's headings end with 10. Other days only get ascending checks (one Wache per
     * day in fixtures). List hour pagers often open on another day's hour — Später until titles
     * show.
     */
    public void assertFeuerwacheListTitlesInNumericOrder() {
        context.set();
        Assert.assertTrue(
                shadow.deepElementExists("#listViewAccordion"),
                "List view accordion required under Verfügbare Termine");
        JsonNode headers = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    JsonNode node = listSnapshot();
                    return node.path("count").asInt() >= 1 ? node : null;
                });
        int dayCount = headers.path("count").asInt();
        Assert.assertTrue(dayCount >= 1, "Expected list date accordions: " + headers);
        JsonNode titlesWithTen = null;
        StringBuilder report = new StringBuilder();
        for (int day = 0; day < dayCount; day++) {
            openListDateAtIndex(day);
            JsonNode titles = waitForOpenListLocationTitles();
            java.util.List<Integer> numbers =
                    ProviderLocationStep.feuerwacheNumbersFromTitles(titles);
            report.append(" day")
                    .append(day)
                    .append('=')
                    .append(numbers);
            if (numbers.isEmpty()) {
                continue;
            }
            if (numbers.contains(10)) {
                titlesWithTen = titles;
            } else {
                providerLocation.assertFeuerwacheTitlesAscending(titles);
            }
        }
        Assert.assertNotNull(
                titlesWithTen,
                "Feuerwache 10 must appear under Verfügbare Termine (open Riem day+4)."
                        + report);
        providerLocation.assertFeuerwacheTitlesInNumericOrder(titlesWithTen);
    }

    /**
     * Open list days keep the previous day's hour; advance Später until {@code h5.location-title}
     * appears (or the pager is exhausted).
     */
    private JsonNode waitForOpenListLocationTitles() {
        for (int attempt = 0; attempt < 8; attempt++) {
            CitizenViewWaits.sleepQuiet(400L);
            JsonNode titles = locationTitles().path("titles");
            if (titles.size() > 0) {
                return titles;
            }
            JsonNode later =
                    json.citizenJson(
                            "(function(){var open=cssAll('#listViewAccordion section.m-accordion__section-content.show')[0];"
                                    + "if(!open)return {clicked:false,reason:'no-open'};"
                                    + "var btn=findButton(open,'Später');if(!btn)return {clicked:false,reason:'no-btn'};"
                                    + "if(isDisabled(btn))return {clicked:false,disabled:true};"
                                    + "var inner=btn.shadowRoot&&btn.shadowRoot.querySelector('button');"
                                    + "(inner||btn).click();return {clicked:true};})()");
            if (!later.path("clicked").asBoolean()) {
                break;
            }
        }
        return locationTitles().path("titles");
    }

    /** Expand the list-view date accordion at {@code index} (0-based). */
    private void openListDateAtIndex(int index) {
        // citizenJson exposes Selenium args as __args; an IIFE would shadow arguments.
        JsonNode clicked = json.citizenJson(
                "(function(){var idx=__args[0];"
                        + "var headers=cssAll('#listViewAccordion h4.m-accordion__section-header');"
                        + "if(idx<0||idx>=headers.length)return {clicked:false,reason:'index',len:headers.length};"
                        + "var h=headers[idx];if(!h)return {clicked:false,reason:'header'};"
                        + "var b=h.querySelector('button');if(!b)return {clicked:false,reason:'button'};"
                        + "if(b.getAttribute('aria-expanded')==='true')return {clicked:true,already:true};"
                        + "b.scrollIntoView({block:'center'});b.click();return {clicked:true};})()",
                index);
        Assert.assertTrue(
                clicked.path("clicked").asBoolean(),
                "Could not open list date accordion " + index + ": " + clicked);
    }

    /** Früher is a disabled ghost button. Später is an enabled ghost button. */
    public void assertCalendarGhostPagerStartsAtFirstGroup() {
        context.set();
        JsonNode buttons = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    JsonNode node = calendarGhostButtons();
                    boolean earlierReady = node.path("earlier").path("present").asBoolean()
                            && node.path("earlier").path("disabled").asBoolean();
                    boolean laterReady = node.path("later").path("present").asBoolean()
                            && !node.path("later").path("disabled").asBoolean();
                    return earlierReady && laterReady ? node : null;
                });
        assertGhostButton(buttons.path("earlier"), "Früher", "chevron-left", true);
        assertGhostButton(buttons.path("later"), "Später", "chevron-right", false);
    }

    public void moveCalendarHour(boolean later) {
        context.set();
        JsonNode before = calendarSnapshot();
        String current = firstHourLabel(before);
        if (later) {
            slotState.calendarHourBeforeMove = current;
        }
        String word = later ? "Später" : "Früher";
        JsonNode clicked = json.citizenJson(
                "(function(){var btn=findButton(document.body,__args[0]);if(!btn)return {clicked:false};"
                        + "if(isDisabled(btn))return {clicked:false,disabled:true};"
                        + "var inner=btn.shadowRoot&&btn.shadowRoot.querySelector('button');"
                        + "(inner||btn).click();return {clicked:true};})()",
                word);
        Assert.assertTrue(clicked.path("clicked").asBoolean(), "Could not click " + word + ": " + clicked);
        String next = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    String label = hourLabelOrEmpty(calendarSnapshot());
                    return !label.isEmpty() && !label.equals(current) ? label : null;
                });
        if (!later) {
            Assert.assertEquals(
                    next,
                    slotState.calendarHourBeforeMove,
                    "Früher should return to " + slotState.calendarHourBeforeMove + " but showed " + next);
        }
    }

    /** Clear the first office that is actually listed under the open hour. */
    public void clearFirstShownOffice() {
        context.set();
        JsonNode titles = locationTitles().path("titles");
        Assert.assertTrue(titles.size() > 0, "No office heading to clear: " + titles);
        String id = titles.get(0).path("id").asText();
        Assert.assertTrue(id.startsWith("provider-"), "Office heading id: " + titles.get(0));
        try {
            slotState.hiddenOfficeId = Integer.parseInt(id.substring("provider-".length()));
        } catch (NumberFormatException e) {
            Assert.fail("Office heading id is not a number: " + titles.get(0) + " " + e.getMessage());
            return;
        }
        shadow.deepClickRequired("#checkbox-provider-" + slotState.hiddenOfficeId);
        providerLocation.waitUntilProviderToggleSettled(15);
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> !shadow.deepElementExists("#timeslot-grid-provider-" + slotState.hiddenOfficeId));
    }

    public void assertClearedOfficeIsHidden() {
        context.set();
        Assert.assertTrue(slotState.hiddenOfficeId > 0, "No office was cleared");
        Assert.assertFalse(
                providerLocation.deepProviderCheckboxChecked(slotState.hiddenOfficeId),
                "Office " + slotState.hiddenOfficeId + " should be unchecked");
        Assert.assertFalse(
                shadow.deepElementExists("#timeslot-grid-provider-" + slotState.hiddenOfficeId),
                "Cleared office " + slotState.hiddenOfficeId + " should leave the available times");
        // Unchecking an office refetches the multi-office day. Headings stay hidden while that
        // request is in flight, and under shard load it outlasts the normal 60s wait.
        if (!finishInFlightCalendarLoad()) {
            Assert.fail(
                    "Cleared office "
                            + slotState.hiddenOfficeId
                            + " left the calendar loading, so the remaining headings never returned");
        }
        JsonNode titles =
                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(slotBookingWaitTimeoutSeconds()))
                        .until(
                                d -> {
                                    JsonNode node = locationTitles().path("titles");
                                    return node.size() > 0 ? node : null;
                                });
        for (JsonNode title : titles) {
            Assert.assertNotEquals(
                    title.path("id").asText(),
                    "provider-" + slotState.hiddenOfficeId,
                    "Cleared office is still a heading: " + titles);
        }
    }

    /** One office shows every group at once, with no location heading and no Früher or Später. */
    public void assertSingleOfficeGroupsTimesWithoutLocationHeadings() {
        context.set();
        JsonNode state = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> hourLabel(calendarSnapshot()));
        assertHourLabels(state);
        Assert.assertFalse(
                state.path("earlier").path("present").asBoolean(),
                "One office hides Früher: " + state.path("earlier"));
        Assert.assertFalse(
                state.path("later").path("present").asBoolean(),
                "One office hides Später: " + state.path("later"));
        Assert.assertEquals(
                locationTitles().path("titles").size(),
                0,
                "One office has no location heading: " + locationTitles());
    }

    public void assertEarlierAndLaterAreEachOnOneLine() {
        JsonNode state = waitForPagerButtons();
        Assert.assertEquals(state.path("earlier").path("lines").asInt(), 1, "Früher should stay on one line: " + state.path("earlier"));
        Assert.assertEquals(state.path("later").path("lines").asInt(), 1, "Später should stay on one line: " + state.path("later"));
    }

    public void assertListEarlierStartsDisabled() {
        JsonNode state = waitForPagerButtons();
        assertPagerButton(state.path("earlier"), "Früher", true);
        assertPagerButton(state.path("later"), "Später", false);
    }

    public void moveOpenListHour(boolean later) {
        JsonNode before = listSnapshot();
        String current = firstHourLabel(before);
        if (later) {
            slotState.listHourBeforeMove = current;
        }
        slotState.listHourLabel = current;
        String word = later ? "Später" : "Früher";
        JsonNode clicked = json.citizenJson(
                "(function(){var open=cssAll('#listViewAccordion section.m-accordion__section-content.show')[0];"
                        + "var btn=findButton(open,__args[0]);if(!btn)return {clicked:false};"
                        + "if(isDisabled(btn))return {clicked:false,disabled:true};"
                        + "var inner=btn.shadowRoot&&btn.shadowRoot.querySelector('button');"
                        + "(inner||btn).click();return {clicked:true};})()",
                word);
        Assert.assertTrue(clicked.path("clicked").asBoolean(), "Could not click " + word + ": " + clicked);
        CitizenViewWaits.sleepQuiet(500L);
        JsonNode after = listSnapshot();
        String next = firstHourLabel(after);
        Assert.assertNotEquals(next, slotState.listHourLabel, word + " should show another hour. before=" + before + " after=" + after);
        if (!later) {
            Assert.assertEquals(next, slotState.listHourBeforeMove, "Früher should return to " + slotState.listHourBeforeMove + " but showed " + next);
        }
        slotState.listHourLabel = next;
    }

    public void loadMoreListDates() {
        JsonNode before = waitForListAccordionCount(slotState.listAccordionCount);
        int beforeCount = before.path("count").asInt();
        String firstHeading = before.path("labels").get(0).asText();
        String openHeading = expandedListHeading(before);
        Assert.assertFalse(openHeading.isEmpty(), "Mehr laden needs an open date: " + before);
        slotState.openListHeading = openHeading;
        Assert.assertTrue(shadow.clickButtonContaining("Mehr laden"), "Could not click Mehr laden");
        JsonNode after = waitForListToGrow(beforeCount);
        int count = after.path("count").asInt();
        // The list opens on five dates. A short month shows fewer, so the same click also
        // fills that gap and can add more than three visible dates. Once five are showing,
        // Mehr laden adds at most three.
        int allowed = beforeCount + 3 + Math.max(0, 5 - beforeCount);
        Assert.assertTrue(
                count > beforeCount && count <= allowed,
                "Mehr laden adds at most three dates once five are shown: " + after);
        Assert.assertEquals(after.path("labels").get(0).asText(), firstHeading, "Mehr laden keeps the first date");
        Assert.assertEquals(expandedListHeading(after), openHeading, "Mehr laden keeps the open date");
        slotState.listAccordionCount = count;
    }

    private static String expandedListHeading(JsonNode state) {
        for (int i = 0; i < state.path("labels").size(); i++) {
            if ("true".equals(state.path("expanded").get(i).asText())) {
                return state.path("labels").get(i).asText();
            }
        }
        return "";
    }

    public void openTheNextListDate() {
        JsonNode clicked = json.citizenJson(
                "(function(){var headers=cssAll('#listViewAccordion h4.m-accordion__section-header');"
                        + "var openLabel='';var target=null;var targetLabel='';"
                        + "for(var i=0;i<headers.length;i++){var b=headers[i].querySelector('button');"
                        + "var label=textOf(b||headers[i]);"
                        + "if(b&&b.getAttribute('aria-expanded')==='true')openLabel=label;"
                        + "else if(!target&&b){target=b;targetLabel=label;}}"
                        + "if(!target)return {clicked:false,openLabel:openLabel};"
                        + "target.scrollIntoView({block:'center'});target.click();"
                        + "return {clicked:true,openLabel:openLabel,targetLabel:targetLabel};})()");
        Assert.assertTrue(clicked.path("clicked").asBoolean(), "Could not open another date: " + clicked);
        slotState.openListHeading = clicked.path("openLabel").asText();
        String opened = clicked.path("targetLabel").asText();
        CitizenViewWaits.sleepQuiet(500L);
        JsonNode after = listSnapshot();
        int openCount = 0;
        boolean previousClosed = false;
        boolean nextOpen = false;
        for (int i = 0; i < after.path("labels").size(); i++) {
            boolean expanded = "true".equals(after.path("expanded").get(i).asText());
            if (expanded) {
                openCount++;
            }
            if (after.path("labels").get(i).asText().equals(slotState.openListHeading)) {
                previousClosed = !expanded;
            }
            if (after.path("labels").get(i).asText().equals(opened)) {
                nextOpen = expanded;
            }
        }
        Assert.assertTrue(previousClosed, "The previous date should close: " + after);
        Assert.assertTrue(nextOpen, "The chosen date should open: " + after);
        Assert.assertEquals(openCount, 1, "One date stays open: " + after);
    }

    public void selectVisibleTimeslot() {
        context.set();
        slotState.previousTimeslotId = slotState.markedTimeslotId;
        String skip = slotState.markedTimeslotId == null ? "" : slotState.markedTimeslotId;
        // Busy Passkalender days can leave a single free slot in the open hour (e.g. only 12:55).
        // A second select must then advance Später or open the next list date — not time out.
        for (int attempt = 0; attempt < 8; attempt++) {
            JsonNode node = tryClickVisibleNonPrimaryTimeslot(skip);
            if (node != null && node.path("clicked").asBoolean()) {
                slotState.markedTimeslotId = node.path("id").asText("");
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: selected timeslot id={} (attempt {}, skip={})",
                                slotState.markedTimeslotId,
                                attempt,
                                skip.isEmpty() ? "(none)" : skip);
                CitizenViewWaits.sleepQuiet(400L);
                return;
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: no free timeslot yet (attempt {}, skip={}); try Später / next list date",
                            attempt,
                            skip.isEmpty() ? "(none)" : skip);
            if (tryAdvanceListOrCalendarLaterQuietly()) {
                CitizenViewWaits.sleepQuiet(600L);
                continue;
            }
            if (tryOpenAnotherListDateQuietly()) {
                CitizenViewWaits.sleepQuiet(600L);
                continue;
            }
            break;
        }
        Assert.fail(
                "Could not select a visible timeslot"
                        + (skip.isEmpty() ? "" : " other than " + skip)
                        + " — open hour/date had no other free slot (Später and next list date unavailable).");
    }

    /** Clicks the first non-primary, enabled timeslot in the open list accordion (or anywhere if not in list). */
    private JsonNode tryClickVisibleNonPrimaryTimeslot(String skip) {
        return json.citizenJson(
                "(function(){var skip=__args[0]==null?'':String(__args[0]);"
                        + "var open=cssAll('#listViewAccordion section.m-accordion__section-content.show')[0]||null;"
                        + "function inOpen(el){if(!open)return true;var n=el;while(n){if(n===open)return true;"
                        + "if(n.parentElement){n=n.parentElement;continue;}"
                        + "var root=n.getRootNode&&n.getRootNode();n=root&&root.host?root.host:null;}return false;}"
                        + "var slots=cssAll('.timeslot');var target=null;"
                        + "for(var i=0;i<slots.length;i++){var el=slots[i];if(!shown(el)||!inOpen(el))continue;"
                        + "var id=el.id||'';if(skip&&id===skip)continue;"
                        + "if(isPrimary(el))continue;"
                        + "var inner=el.shadowRoot&&el.shadowRoot.querySelector('button');"
                        + "if(inner&&inner.disabled)continue;target=el;break;}"
                        + "if(!target)return {clicked:false};target.scrollIntoView({block:'center'});"
                        + "var press=target.shadowRoot&&target.shadowRoot.querySelector('button');"
                        + "(press||target).click();return {clicked:true,id:target.id||''};})()",
                skip);
    }

    /** Soft Später in open list hour pager, else calendar/list float-right Später. */
    private boolean tryAdvanceListOrCalendarLaterQuietly() {
        JsonNode listLater = json.citizenJson(
                "(function(){var open=cssAll('#listViewAccordion section.m-accordion__section-content.show')[0];"
                        + "var btn=findButton(open,'Später');if(!btn)return {clicked:false};"
                        + "if(isDisabled(btn))return {clicked:false,disabled:true};"
                        + "var inner=btn.shadowRoot&&btn.shadowRoot.querySelector('button');"
                        + "(inner||btn).click();return {clicked:true};})()");
        if (listLater.path("clicked").asBoolean()) {
            ScenarioLogManager.getLogger().info("zmscitizenview: advanced open list date with Später for another timeslot");
            return true;
        }
        return clickCitizenViewLaterOnceIfAvailable();
    }

    /** Soft open of another list-date accordion when the current day has no remaining free slot. */
    private boolean tryOpenAnotherListDateQuietly() {
        JsonNode clicked = json.citizenJson(
                "(function(){var headers=cssAll('#listViewAccordion h4.m-accordion__section-header');"
                        + "if(!headers.length)return {clicked:false};"
                        + "var target=null;var targetLabel='';"
                        + "for(var i=0;i<headers.length;i++){var b=headers[i].querySelector('button');"
                        + "if(!b||b.getAttribute('aria-expanded')==='true')continue;"
                        + "target=b;targetLabel=textOf(b);break;}"
                        + "if(!target)return {clicked:false};"
                        + "target.scrollIntoView({block:'center'});target.click();"
                        + "return {clicked:true,targetLabel:targetLabel};})()");
        if (!clicked.path("clicked").asBoolean()) {
            return false;
        }
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: opened list date {} for another timeslot",
                        clicked.path("targetLabel").asText(""));
        return true;
    }

    /**
     * Several locations show only the current hour. Switching back to the calendar reloads that hour
     * to the earliest one, and paging only forward walks past the marked time to the end of the day.
     * The slot id is {@code provider-…-timeslot-<unix>}; page toward that Berlin hour and wait until
     * the hour label actually changes before looking for the id again.
     */
    private void revealMarkedTimeslot() {
        String slotId = slotState.markedTimeslotId;
        if (slotId == null || slotId.isEmpty()) {
            return;
        }
        long deadline = System.currentTimeMillis() + Math.max(defaultWaitSeconds, 45) * 1000L;
        int pages = 0;
        boolean loggedWaiting = false;
        while (System.currentTimeMillis() < deadline && pages < 16) {
            if (timeslotStyle(slotId).path("found").asBoolean()) {
                return;
            }
            if (deepMucSpinnerVisible() || !deepTimeslotClickablePresent()) {
                CitizenViewWaits.sleepQuiet(400L);
                continue;
            }
            Integer targetHour = markedSlotHour(slotId);
            Integer visibleHour = visibleCalendarHour();
            if (targetHour != null && visibleHour != null && visibleHour.equals(targetHour)) {
                if (!loggedWaiting) {
                    ScenarioLogManager.getLogger()
                            .warn(
                                    "zmscitizenview: marked timeslot {} belongs to hour {} but is not in the DOM yet",
                                    slotId,
                                    targetHour);
                    loggedWaiting = true;
                }
                CitizenViewWaits.sleepQuiet(400L);
                continue;
            }
            if (!pageOnceTowardMarkedTimeslot(slotId)) {
                return;
            }
            pages++;
        }
    }

    /** One Früher or Später, chosen so the open hour moves toward the marked slot. */
    private boolean pageOnceTowardMarkedTimeslot(String slotId) {
        Integer targetHour = markedSlotHour(slotId);
        Integer visibleHour = visibleCalendarHour();
        if (targetHour != null && visibleHour != null && !visibleHour.equals(targetHour)) {
            String before = hourLabelOrEmpty(calendarSnapshot());
            boolean later = visibleHour < targetHour;
            boolean clicked = later ? clickCitizenViewLaterOnceIfAvailable() : clickOpenListEarlierOnce();
            if (!clicked) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: cannot page {} from {} toward hour {}",
                                later ? "Später" : "Früher",
                                before,
                                targetHour);
                return false;
            }
            ScenarioLogManager.getLogger()
                    .warn(
                            "zmscitizenview: marked hour is {}; open hour is {}; clicked {}",
                            targetHour,
                            before,
                            later ? "Später" : "Früher");
            waitForHourLabelChange(before);
            return true;
        }
        if (clickCitizenViewLaterOnceIfAvailable()) {
            CitizenViewWaits.sleepQuiet(500L);
            return true;
        }
        return clickOpenListEarlierOnce();
    }

    private static Integer markedSlotHour(String slotId) {
        if (slotId == null || slotId.isEmpty()) {
            return null;
        }
        Matcher matcher = Pattern.compile("timeslot-(\\d+)").matcher(slotId);
        if (!matcher.find()) {
            return null;
        }
        long epochSeconds = Long.parseLong(matcher.group(1));
        return Instant.ofEpochSecond(epochSeconds).atZone(ZoneId.of("Europe/Berlin")).getHour();
    }

    private Integer visibleCalendarHour() {
        Matcher matcher = Pattern.compile("^(\\d{1,2}):00-").matcher(hourLabelOrEmpty(calendarSnapshot()));
        if (!matcher.find()) {
            return null;
        }
        return Integer.parseInt(matcher.group(1));
    }

    private void waitForHourLabelChange(String before) {
        long deadline = System.currentTimeMillis() + 8_000L;
        while (System.currentTimeMillis() < deadline) {
            String now = hourLabelOrEmpty(calendarSnapshot());
            if (!now.isEmpty() && !now.equals(before)) {
                return;
            }
            CitizenViewWaits.sleepQuiet(200L);
        }
    }

    /** The marked id is on screen but still an outline button. Click that control again. */
    private void reclickMarkedTimeslot() {
        String slotId = slotState.markedTimeslotId;
        if (slotId == null || slotId.isEmpty()) {
            return;
        }
        ScenarioLogManager.getLogger()
                .warn("zmscitizenview: marked timeslot {} is not primary; clicking it again", slotId);
        json.citizenJson(
                "(function(){var id=__args[0]==null?'':String(__args[0]);var slots=cssAll('.timeslot');"
                        + "for(var i=0;i<slots.length;i++){if((slots[i].id||'')!==id)continue;"
                        + "slots[i].scrollIntoView({block:'center'});"
                        + "var press=slots[i].shadowRoot&&slots[i].shadowRoot.querySelector('button');"
                        + "(press||slots[i]).click();return {clicked:true};}"
                        + "return {clicked:false};})()",
                slotId);
    }

    /** One Früher in the open list hour, or on the calendar when the list is closed. */
    private boolean clickOpenListEarlierOnce() {
        JsonNode earlier = json.citizenJson(
                "(function(){var open=cssAll('#listViewAccordion section.m-accordion__section-content.show')[0];"
                        + "var btn=findButton(open||document.body,'Früher');if(!btn||isDisabled(btn))return {clicked:false};"
                        + "var inner=btn.shadowRoot&&btn.shadowRoot.querySelector('button');"
                        + "(inner||btn).click();return {clicked:true};})()");
        if (earlier.path("clicked").asBoolean()) {
            ScenarioLogManager.getLogger()
                    .warn("zmscitizenview: marked timeslot not in the open hour; clicked Früher");
            return true;
        }
        return false;
    }

    public void assertMarkedTimeslotIsWhiteOnBlue() {
        context.set();
        revealMarkedTimeslot();
        long started = System.currentTimeMillis();
        int[] nudges = {0};
        JsonNode slot = new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    JsonNode node = timeslotStyle(slotState.markedTimeslotId);
                    if (node.path("found").asBoolean() && "primary".equals(node.path("variant").asText())) {
                        // Firefox paints #005A9F on the host; the inner button stays rgb(255,255,255).
                        return node;
                    }
                    // The callout can fill while the button stays an outline, or the open hour
                    // no longer contains the id. Nudge a few times instead of polling a stale hour.
                    long waited = System.currentTimeMillis() - started;
                    if (nudges[0] < 3 && waited > (nudges[0] + 1) * 8_000L) {
                        nudges[0]++;
                        if (node.path("found").asBoolean()) {
                            reclickMarkedTimeslot();
                        } else {
                            pageOnceTowardMarkedTimeslot(slotState.markedTimeslotId);
                        }
                    }
                    return null;
                });
        Assert.assertEquals(
                slot.path("variant").asText(),
                "primary",
                "Selected time should be the primary button (white on #005A9F). slot=" + slot);
    }

    public void assertPreviousTimeslotIsNotMarked() {
        Assert.assertNotNull(slotState.previousTimeslotId, "No earlier timeslot was selected");
        JsonNode previous = timeslotStyle(slotState.previousTimeslotId);
        if (previous.path("found").asBoolean()) {
            Assert.assertNotEquals(
                    previous.path("variant").asText(),
                    "primary",
                    "The previous time should no longer be marked: " + previous);
        }
        JsonNode current = timeslotStyle(slotState.markedTimeslotId);
        Assert.assertEquals(current.path("variant").asText(), "primary", "The new time should be marked: " + current);
    }

    public void assertTimeslotsPresentForProviders(int... officeIds) {
        context.set();
        Objects.requireNonNull(officeIds, "officeIds required");
        Assert.assertTrue(officeIds.length > 0, "officeIds required");
        Set<Integer> remaining = new HashSet<>();
        for (int officeId : officeIds) {
            remaining.add(officeId);
        }
        int dayMoves = 0;
        for (int attempt = 1; attempt <= 10 && !remaining.isEmpty(); attempt++) {
            Set<Integer> foundThisPass = new HashSet<>();
            for (int officeId : remaining) {
                if (deepTimeslotPresentForProvider(officeId)) {
                    foundThisPass.add(officeId);
                    ScenarioLogManager.getLogger()
                            .info("zmscitizenview: timeslot present for provider {}", officeId);
                }
            }
            remaining.removeAll(foundThisPass);
            if (remaining.isEmpty()) {
                break;
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: still missing timeslots for providers {} (attempt {}); try Später",
                            remaining,
                            attempt);
            if (deepMucSpinnerVisible()) {
                if (!finishInFlightCalendarLoad()) {
                    break;
                }
                continue;
            }
            if (clickCitizenViewLaterOnceIfAvailable()) {
                CitizenViewWaits.sleepQuiet(1200L);
                try {
                    waitUntilAppointmentSlotsReady(Math.min(45, slotBookingWaitTimeoutSeconds()));
                } catch (Exception e) {
                    ScenarioLogManager.getLogger()
                            .warn("zmscitizenview slot wait after Später (assert providers): {}", e.toString());
                }
                continue;
            }
            if (dayMoves >= 3 || !openNextCalendarDayAndWaitForSlots()) {
                break;
            }
            dayMoves++;
        }
        Assert.assertTrue(
                remaining.isEmpty(),
                "Expected timeslots with data-provider-id / id for providers; still missing " + remaining);
        scrollTimeSlotGridIntoViewForScreenshots();
    }

    public void assertAvailableAppointmentsShown() {
        context.set();
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> shadow.visibleHeadingShows(3, "Verfügbare Termine"));
        Assert.assertTrue(
                shadow.visibleHeadingShows(3, "Verfügbare Termine"),
                "Expected a visible Verfügbare Termine heading after an office is selected.");
    }

    /**
     * Skip the slot that was already reserved so the next highlight is a different appointment.
     */
    public void highlightAnotherTimeslotForOffice(int officeId) {
        context.set();
        long previous = readStoredSlotTimestamp();
        Assert.assertTrue(previous > 0, "No previous timeslot to skip.");
        slotState.rememberedAppointmentEpoch = previous;
        // Stepping back to Termin mounts the calendar again. Under a full shard the
        // slot request can outlast the 45s wait while MucSpinner is still showing.
        waitForSlotsAfterReturningToTermin();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: highlight another timeslot for office {} skipping {}", officeId, previous);
        Assert.assertTrue(
                highlightPreferredTimeslotForOfficeOrAbsent(officeId, Long.toString(previous)),
                "zmscitizenview: could not highlight another timeslot for provider " + officeId);
    }

    /**
     * Scrolls the provider's time slot grid into the viewport center so {@code @AfterStep} full-page screenshots show
     * the slot area (not only the calendar above the fold). Safe to call after Ort selection when slots exist.
     */
    public void scrollTimeSlotGridIntoViewForScreenshots() {
        context.set();
        String script;
        if (slotState.lastSlotBookingOfficeId < 0) {
            script =
                    "function fg(r){if(!r)return null;var q=r.querySelector('[id^=\"timeslot-grid-provider-\"]');"
                            + "if(q)return q;var a=r.querySelectorAll('*');for(var i=0;i<a.length;i++)"
                            + "if(a[i].shadowRoot){var x=fg(a[i].shadowRoot);if(x)return x;}return null;}"
                            + "var g=fg(document.body);if(g){g.scrollIntoView({block:'center'});window.scrollBy(0,72);}"
                            + "return true;";
            ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script);
            return;
        }
        script =
                "var oid=arguments[0];"
                        + "function findGrid(root,id){if(!root)return null;var g=root.querySelector('#timeslot-grid-provider-'+id);"
                        + "if(g)return g;var all=root.querySelectorAll('*');for(var i=0;i<all.length;i++)"
                        + "if(all[i].shadowRoot){var f=findGrid(all[i].shadowRoot,id);if(f)return f;}return null;}"
                        + "var grid=findGrid(document.body,oid);if(grid){grid.scrollIntoView({block:'center'});"
                        + "window.scrollBy(0,72);}return true;";
        ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, slotState.lastSlotBookingOfficeId);
    }

    /** True when at least one bookable slot control exists (list or calendar). */
    public boolean deepTimeslotClickablePresent() {
        context.set();
        String script =
                "function has(root){if(!root)return false;"
                        + "var all=root.querySelectorAll('*');"
                        + "for(var i=0;i<all.length;i++){var n=all[i];"
                        + "if(n.id&&n.id.indexOf('-timeslot-')>=0)return true;"
                        + "if(n.classList&&n.classList.contains('timeslot'))return true;"
                        + "if(n.shadowRoot&&has(n.shadowRoot))return true;}return false;}"
                        + "return has(document.body);";
        return Boolean.TRUE.equals(
                ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script));
    }

    /** German MucSpinner copy ({@code de-DE.json} {@code spinnerText}). */
    public static final String DE_APPOINTMENT_SPINNER_TEXT = "Wir suchen nach passenden Terminen...";

    /** Last Muc spinner snapshot from {@link #waitUntilMucSpinnerSeen(String, int)}. */
    private JsonNode lastMucSpinnerSnapshot;

    /**
     * Day tiles inside {@code .muc-calendar-wrap}, including shadow roots. {@code freeDay} skips the
     * selected tile, disabled tiles, and off-month tiles.
     */
    private static final String CALENDAR_DAY_TILES_JS =
            "function calWalk(root, visit){"
                    + "if(!root||!root.querySelectorAll)return false;"
                    + "var nodes=root.querySelectorAll('*');"
                    + "for(var i=0;i<nodes.length;i++){"
                    + "if(visit(nodes[i]))return true;"
                    + "if(nodes[i].shadowRoot&&calWalk(nodes[i].shadowRoot,visit))return true;}"
                    + "return false;}"
                    + "function calendarWrap(){var wrap=null;"
                    + "calWalk(document,function(el){"
                    + "if(el.matches&&el.matches('.muc-calendar-wrap')){wrap=el;return true;}return false;});"
                    + "return wrap;}"
                    + "function dayTiles(wrap){var days=[];"
                    + "calWalk(wrap,function(el){"
                    + "if(el.classList&&el.classList.contains('muc-calendar-item')&&el.getAttribute('role')==='button')days.push(el);"
                    + "return false;});return days;}"
                    + "function freeDay(tile){"
                    + "if(!tile||tile.classList.contains('selected'))return false;"
                    + "if(tile.getAttribute('aria-disabled')==='true'||tile.classList.contains('disabled-tile')||tile.classList.contains('off-month'))return false;"
                    + "return /^\\d{1,2}$/.test((tile.textContent||'').replace(/\\s+/g,' ').trim());}";

    /**
     * Shared DOM helpers for Muc spinner snapshots. Used by the armed MutationObserver/rAF watcher
     * and by the click scripts that only perform the action (no sync poll — that blocks the event
     * loop and hides the flash the watcher is meant to catch).
     */
    private static final String MUC_SPINNER_JS_HELPERS =
            "function vis(el){if(!el)return false;var s=getComputedStyle(el);"
                    + "if(s.display==='none'||s.visibility==='hidden'||parseFloat(s.opacity)===0)return false;"
                    + "var r=el.getBoundingClientRect();return r.width>=8&&r.height>=8;}"
                    + "function textOf(n){var s='';if(!n)return s;if(n.nodeType===3)return n.nodeValue||'';"
                    + "if(n.shadowRoot)s+=textOf(n.shadowRoot);var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)s+=textOf(c[i]);return s;}"
                    + "function walk(n,fn){if(!n)return;fn(n);if(n.shadowRoot)walk(n.shadowRoot,fn);"
                    + "var c=n.children;if(c)for(var i=0;i<c.length;i++)walk(c[i],fn);}"
                    // MucSpinner often joins label fragments without spaces ("Wir suchennach…");
                    // match on a whitespace-stripped form so that does not flake the assertion.
                    + "function norm(s){return String(s||'').replace(/\\s+/g,'').toLowerCase();}"
                    + "function snap(scroll){var out={visible:false,text:'',ort:false,calendar:false,zeit:false};"
                    + "var spinEl=null;"
                    + "walk(document.body,function(n){"
                    + "if(!n||n.nodeType!==1)return;"
                    + "if(n.classList&&n.classList.contains('m-spinner-container')&&vis(n)){"
                    + "spinEl=n;out.visible=true;out.text=textOf(n).replace(/\\s+/g,' ').trim();}"
                    + "var tag=(n.tagName||'').toUpperCase();"
                    + "if(tag==='H2'&&textOf(n).replace(/\\s+/g,' ').trim()==='Ort'&&vis(n))out.ort=true;"
                    + "if((n.classList&&(n.classList.contains('muc-calendar-wrap')||n.classList.contains('calendar-root'))"
                    + "||tag==='MUC-CALENDAR')&&vis(n))out.calendar=true;"
                    + "if((tag==='H2'||tag==='H3')&&(textOf(n).indexOf('Datum und Uhrzeit')>=0"
                    + "||textOf(n).replace(/\\s+/g,' ').trim()==='Zeit')&&vis(n))out.zeit=true;"
                    + "});"
                    + "if(scroll&&spinEl){try{spinEl.scrollIntoView({block:'center',inline:'nearest'});}catch(e){}"
                    + "out.text=textOf(spinEl).replace(/\\s+/g,' ').trim();}"
                    + "return out;}"
                    + "function matchesWant(s,want){return !!(s&&s.visible&&norm(s.text).indexOf(norm(want))>=0);}";

    /**
     * MucSpinner lives in {@code .m-spinner-container}; shown while days load and again after a calendar day change
     * until slot API returns ({@code CalendarView.vue}).
     */
    public boolean deepMucSpinnerVisible() {
        return mucSpinnerSnapshot().path("visible").asBoolean(false);
    }

    /**
     * Painted Muc spinner plus whether Ort / calendar / Zeit heading are also painted (ZMSKVR-604 /
     * ZMSKVR-1011).
     */
    public JsonNode mucSpinnerSnapshot() {
        context.set();
        return json.citizenJson("(function(){" + MUC_SPINNER_JS_HELPERS + "return snap(true);})()");
    }

    /** Whitespace-insensitive Muc spinner copy match (MucSpinner may omit spaces between nodes). */
    private static boolean mucSpinnerTextMatches(String actual, String expected) {
        if (actual == null || expected == null) {
            return false;
        }
        String a = actual.replaceAll("\\s+", "").toLowerCase();
        String e = expected.replaceAll("\\s+", "").toLowerCase();
        return a.contains(e);
    }

    /**
     * Arm a page-side watcher before the action that should show the spinner. A MutationObserver +
     * rAF loop records the first matching snapshot even if the spinner clears before Selenium's next
     * poll (fast CI / warm cache).
     */
    public void armMucSpinnerWatch(String expectedText) {
        context.set();
        String want = expectedText == null ? "" : expectedText.trim();
        ((JavascriptExecutor) DriverUtil.getDriver())
                .executeScript(
                        MUC_SPINNER_JS_HELPERS
                                + "var want=arguments[0];"
                                + "try{if(window.__zmsMucSpinnerObs){window.__zmsMucSpinnerObs.disconnect();}}catch(e){}"
                                + "try{if(window.__zmsMucSpinnerRaf){cancelAnimationFrame(window.__zmsMucSpinnerRaf);}}catch(e2){}"
                                + "window.__zmsMucSpinnerCatch=null;"
                                + "window.__zmsMucSpinnerWant=want;"
                                + "function check(){if(window.__zmsMucSpinnerCatch)return;"
                                + "var s=snap(true);if(matchesWant(s,want)){window.__zmsMucSpinnerCatch=s;}}"
                                + "window.__zmsMucSpinnerObs=new MutationObserver(check);"
                                + "window.__zmsMucSpinnerObs.observe(document.documentElement,{subtree:true,childList:true,attributes:true,characterData:true});"
                                + "function loop(){check();if(!window.__zmsMucSpinnerCatch){"
                                + "window.__zmsMucSpinnerRaf=requestAnimationFrame(loop);}}"
                                + "check();loop();",
                        want);
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: armed Muc spinner watch for '{}'", want);
    }

    /**
     * Wait until the armed watcher (or a live snapshot) saw {@code expectedText}. Prefer arming
     * before the click so a sub-frame flash is not missed.
     */
    public void waitUntilMucSpinnerSeen(String expectedText, int maxSeconds) {
        context.set();
        String want = expectedText == null ? "" : expectedText.trim();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: waiting up to {}s for Muc spinner text '{}'", maxSeconds, want);
        try {
            lastMucSpinnerSnapshot =
                    new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(maxSeconds))
                            .pollingEvery(Duration.ofMillis(50))
                            .until(
                                    d -> {
                                        Object caught =
                                                ((JavascriptExecutor) d)
                                                        .executeScript(
                                                                "return window.__zmsMucSpinnerCatch||null;");
                                        if (caught instanceof java.util.Map<?, ?> map) {
                                            return new ObjectMapper().valueToTree(map);
                                        }
                                        JsonNode snap = mucSpinnerSnapshot();
                                        if (!snap.path("visible").asBoolean(false)) {
                                            return null;
                                        }
                                        return mucSpinnerTextMatches(snap.path("text").asText(""), want)
                                                ? snap
                                                : null;
                                    });
        } catch (TimeoutException e) {
            JsonNode last = mucSpinnerSnapshot();
            Assert.fail(
                    "Muc spinner with text \""
                            + want
                            + "\" did not appear within "
                            + maxSeconds
                            + "s (last="
                            + last
                            + "). Fast loads can flash the spinner — watcher must be armed before the action.");
            return;
        } finally {
            disarmMucSpinnerWatch();
        }
        // Bring the spinner (and its label) fully into the viewport for screenshots / re-read.
        mucSpinnerSnapshot();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: Muc spinner seen: {}", lastMucSpinnerSnapshot);
    }

    private void disarmMucSpinnerWatch() {
        try {
            ((JavascriptExecutor) DriverUtil.getDriver())
                    .executeScript(
                            "try{if(window.__zmsMucSpinnerObs){window.__zmsMucSpinnerObs.disconnect();}}catch(e){}"
                                    + "try{if(window.__zmsMucSpinnerRaf){cancelAnimationFrame(window.__zmsMucSpinnerRaf);}}catch(e2){}"
                                    + "window.__zmsMucSpinnerObs=null;window.__zmsMucSpinnerRaf=null;");
        } catch (RuntimeException ignored) {
            // page may already be gone
        }
    }

    public void assertLastMucSpinnerText(String expectedText) {
        Assert.assertNotNull(lastMucSpinnerSnapshot, "Catch the appointment Muc spinner first");
        String text = lastMucSpinnerSnapshot.path("text").asText("");
        Assert.assertTrue(
                mucSpinnerTextMatches(text, expectedText),
                "Muc spinner text should contain \"" + expectedText + "\", was: " + text);
    }

    public void assertLastMucSpinnerKeptOrtVisible() {
        Assert.assertNotNull(lastMucSpinnerSnapshot, "Catch the appointment Muc spinner first");
        Assert.assertTrue(
                lastMucSpinnerSnapshot.path("ort").asBoolean(false),
                "Ort should stay visible with the Muc spinner: " + lastMucSpinnerSnapshot);
    }

    public void assertLastMucSpinnerKeptOrtAndCalendarVisible() {
        assertLastMucSpinnerKeptOrtVisible();
        Assert.assertTrue(
                lastMucSpinnerSnapshot.path("calendar").asBoolean(false),
                "Calendar should stay visible with the Muc spinner under Zeit: " + lastMucSpinnerSnapshot);
    }

    /**
     * Uncheck the first Ort checkbox and catch the Muc spinner during the refetch. Arm the watcher
     * before the click; the click script returns immediately so the observer/rAF can see the flash.
     */
    public void uncheckFirstOrtOfficeCatchingSpinner(String expectedText) {
        context.set();
        JsonNode offices = providerLocation.providerCheckboxes().path("offices");
        Assert.assertTrue(offices.size() >= 2, "Need several Ort checkboxes to uncheck one: " + offices);
        String checkboxId = null;
        for (JsonNode office : offices) {
            if (office.path("checked").asBoolean(false)) {
                checkboxId = office.path("id").asText(null);
                break;
            }
        }
        Assert.assertNotNull(checkboxId, "No checked Ort checkbox to clear: " + offices);
        Assert.assertTrue(
                checkboxId.startsWith("checkbox-provider-"),
                "Unexpected Ort checkbox id: " + checkboxId);
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: uncheck {} and catch Muc spinner (armed)", checkboxId);
        armMucSpinnerWatch(expectedText);
        try {
            Object inline =
                    ((JavascriptExecutor) DriverUtil.getDriver())
                            .executeScript(
                                    MUC_SPINNER_JS_HELPERS
                                            + "var id=arguments[0];"
                                            + "function find(root){if(!root)return null;"
                                            + "var q=root.querySelector('#'+id);if(q)return q;"
                                            + "var all=root.querySelectorAll('*');"
                                            + "for(var i=0;i<all.length;i++){if(all[i].shadowRoot){var f=find(all[i].shadowRoot);if(f)return f;}}"
                                            + "return null;}"
                                            + "var el=document.querySelector('#'+id)||find(document.body);"
                                            + "if(!el)return {clicked:false,snap:snap(true)};"
                                            + "try{el.click();}catch(e){return {clicked:false,snap:snap(true),err:String(e)};}"
                                            + "return {clicked:true,snap:window.__zmsMucSpinnerCatch||snap(true)};",
                                    checkboxId);
            rememberInlineSpinnerCatch(inline, expectedText);
            waitUntilMucSpinnerSeen(expectedText, 12);
        } finally {
            disarmMucSpinnerWatch();
        }
    }

    /**
     * Click the next free calendar day tile and catch the Muc spinner while slots reload.
     * On the last day of the month every later tile is off-month. The next-month chevron then jumps
     * to the next bookable day when one exists; otherwise the first free day of the new month is
     * clicked. The chevron click itself is not treated as success.
     */
    public void selectNextCalendarDayCatchingSpinner(String expectedText) {
        context.set();
        armMucSpinnerWatch(expectedText);
        try {
            Object inline = clickNextInMonthCalendarDay();
            rememberInlineSpinnerCatch(inline, expectedText);
            boolean clicked = scriptClicked(inline);
            if (!clicked) {
                ScenarioLogManager.getLogger()
                        .info("zmscitizenview: no later in-month day, opening the next month");
                clickCalendarNextMonthChevron();
                long deadline = System.currentTimeMillis() + 8_000L;
                while (System.currentTimeMillis() < deadline && !clicked) {
                    if (armedMucSpinnerMatches(expectedText)) {
                        clicked = true;
                        break;
                    }
                    Object rolled = clickFirstFreeUnselectedInMonthDay();
                    rememberInlineSpinnerCatch(rolled, expectedText);
                    clicked = scriptClicked(rolled);
                    if (!clicked) {
                        CitizenViewWaits.sleepQuiet(200L);
                    }
                }
            }
            Assert.assertTrue(clicked, "No next free calendar day to select for Muc spinner check");
            waitUntilMucSpinnerSeen(expectedText, 12);
        } finally {
            disarmMucSpinnerWatch();
        }
    }

    private static boolean scriptClicked(Object inline) {
        return inline instanceof java.util.Map<?, ?> map && Boolean.TRUE.equals(map.get("clicked"));
    }

    private boolean armedMucSpinnerMatches(String expectedText) {
        Object caught =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript("return window.__zmsMucSpinnerCatch||null;");
        if (!(caught instanceof java.util.Map<?, ?> map) || !Boolean.TRUE.equals(map.get("visible"))) {
            return false;
        }
        Object text = map.get("text");
        return mucSpinnerTextMatches(text == null ? "" : String.valueOf(text), expectedText);
    }

    private Object clickNextInMonthCalendarDay() {
        return ((JavascriptExecutor) DriverUtil.getDriver())
                .executeScript(
                        MUC_SPINNER_JS_HELPERS
                                + CALENDAR_DAY_TILES_JS
                                + "var wrap=calendarWrap();"
                                + "if(!wrap)return {clicked:false,snap:snap(true)};"
                                + "var days=dayTiles(wrap);"
                                + "var selectedDay=-1;"
                                + "for(var d=0;d<days.length;d++){if(days[d].classList.contains('selected'))selectedDay=d;}"
                                + "var clicked=false;"
                                + "if(selectedDay>=0){"
                                + "for(var n=selectedDay+1;n<days.length;n++){"
                                + "if(!freeDay(days[n]))continue;"
                                + "days[n].click();clicked=true;break;}}"
                                + "if(!clicked)return {clicked:false,snap:snap(true)};"
                                + "return {clicked:true,snap:window.__zmsMucSpinnerCatch||snap(true)};");
    }

    private void clickCalendarNextMonthChevron() {
        ((JavascriptExecutor) DriverUtil.getDriver())
                .executeScript(
                        CALENDAR_DAY_TILES_JS
                                + "var wrap=calendarWrap();"
                                + "if(!wrap)return false;"
                                + "var clicked=false;"
                                + "calWalk(wrap,function(el){"
                                + "if(clicked||el.tagName!=='BUTTON'||el.disabled||el.getAttribute('aria-disabled')==='true')return false;"
                                + "var useEl=el.querySelector('use');"
                                + "var href=(useEl&&(useEl.getAttribute('href')||useEl.getAttribute('xlink:href')))||'';"
                                + "if(href.indexOf('chevron-right')<0)return false;"
                                + "el.click();clicked=true;return true;});"
                                + "return clicked;");
    }

    private Object clickFirstFreeUnselectedInMonthDay() {
        return ((JavascriptExecutor) DriverUtil.getDriver())
                .executeScript(
                        MUC_SPINNER_JS_HELPERS
                                + CALENDAR_DAY_TILES_JS
                                + "var wrap=calendarWrap();"
                                + "if(!wrap)return {clicked:false,snap:snap(true)};"
                                + "var days=dayTiles(wrap);"
                                + "for(var n=0;n<days.length;n++){"
                                + "if(!freeDay(days[n]))continue;"
                                + "days[n].click();"
                                + "return {clicked:true,snap:window.__zmsMucSpinnerCatch||snap(true)};}"
                                + "return {clicked:false,snap:snap(true)};");
    }

    private void rememberInlineSpinnerCatch(Object inline, String expectedText) {
        if (!(inline instanceof java.util.Map<?, ?> map)) {
            return;
        }
        Object snap = map.get("snap");
        if (!(snap instanceof java.util.Map<?, ?> snapMap)) {
            return;
        }
        JsonNode node = new ObjectMapper().valueToTree(snapMap);
        if (node.path("visible").asBoolean(false)
                && mucSpinnerTextMatches(node.path("text").asText(""), expectedText)) {
            lastMucSpinnerSnapshot = node;
            ((JavascriptExecutor) DriverUtil.getDriver())
                    .executeScript("window.__zmsMucSpinnerCatch=arguments[0];", snapMap);
        }
    }

    /**
     * Slot API finished: no visible MucSpinner and at least one timeslot control (avoids clicking while day-change
     * spinner runs).
     */
    public boolean deepTimeslotReadyNoSpinner() {
        return deepTimeslotClickablePresent() && !deepMucSpinnerVisible();
    }

    /**
     * Clicks <strong>Später</strong> (later) next to the time slot grid when the earlier/later controls are shown —
     * only when {@code providersWithAppointments.length &gt; 1} (see {@code CalendarView.vue} / {@code ListView.vue}).
     * Moves to the next available hour or PM half-day so slots sit further in the future; no-op if absent/disabled.
     *
     * @return {@code true} if a click was performed
     */
    public boolean clickCitizenViewLaterOnceIfAvailable() {
        context.set();
        String findHighlight =
                "function findLaterBtn(root){"
                        + "if(!root)return null;"
                        + "try{"
                        + "var groups=root.querySelectorAll('.m-button-group');"
                        + "for(var g=0;g<groups.length;g++){"
                        + "var grp=groups[g];"
                        + "var later=grp.querySelector('muc-button.float-right[icon-shown-right]');"
                        + "if(!later)later=grp.querySelector('muc-button[icon-shown-right]');"
                        + "if(later&&later.shadowRoot){"
                        + "var btn=later.shadowRoot.querySelector('button:not([disabled])');"
                        + "if(btn&&btn.getAttribute('aria-disabled')!=='true')return btn;"
                        + "}"
                        + "var bs=grp.querySelectorAll('button.float-right.m-button--ghost');"
                        + "for(var b=0;b<bs.length;b++){"
                        + "var bb=bs[b];"
                        + "if(bb.disabled||bb.getAttribute('aria-disabled')==='true')continue;"
                        + "var tx=(bb.textContent||'').replace(/\\s+/g,' ').trim();"
                        + "if(tx.indexOf('Später')>=0||tx.indexOf('Later')>=0)return bb;"
                        + "}"
                        + "}"
                        + "}catch(e){}"
                        + "var all=root.querySelectorAll('*');"
                        + "for(var i=0;i<all.length;i++){"
                        + "if(all[i].shadowRoot){var f=findLaterBtn(all[i].shadowRoot);if(f)return f;}"
                        + "}"
                        + "return null;"
                        + "}"
                        + "function hl(el){"
                        + "if(!el)return false;"
                        + "el.scrollIntoView({block:'center'});"
                        + "try{"
                        + "el.style.outline='4px solid #ffbf00';"
                        + "el.style.outlineOffset='3px';"
                        + "el.style.backgroundColor='rgba(255,191,0,0.25)';"
                        + "}catch(e){}"
                        + "return true;"
                        + "}"
                        + "var btn=findLaterBtn(document.body);"
                        + "if(!btn)return false;"
                        + "hl(btn);"
                        + "window.__zmsCitizenViewLaterBtn=btn;"
                        + "return true;";
        String doClick =
                "var b=window.__zmsCitizenViewLaterBtn;"
                        + "if(!b)return false;"
                        + "try{b.click();}catch(e){return false;}"
                        + "try{window.__zmsCitizenViewLaterBtn=null;}catch(e2){}"
                        + "return true;";
        Object found = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(findHighlight);
        if (!Boolean.TRUE.equals(found)) {
            return false;
        }
        try {
            Thread.sleep(350L);
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
        }
        Object clicked = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(doClick);
        if (Boolean.TRUE.equals(clicked)) {
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: clicked Später in time slot grid (next hour / day-part)");
        }
        return Boolean.TRUE.equals(clicked);
    }

    /**
     * Wait until slot buttons exist and MucSpinner cleared (calendar day / office fetch).
     *
     * @return false when the current view stayed empty — callers may page the calendar
     */
    public boolean waitUntilAppointmentSlotsReadyQuiet(int maxSeconds) {
        context.set();
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: waiting up to {}s for slots (MucSpinner gone + timeslot in DOM)",
                        maxSeconds);
        long t0 = java.lang.System.currentTimeMillis();
        try {
            new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(maxSeconds))
                    .until(d -> deepTimeslotReadyNoSpinner());
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: slots ready (spinner cleared, timeslot clickable)");
            return true;
        } catch (org.openqa.selenium.TimeoutException e) {
            // Empty day/hour after Ort toggle is expected under parallel load — recover by paging.
            // Log a one-liner; do not dump the Selenium TimeoutException stack into WARNs.
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: no timeslot yet after {}ms (spinnerVisible={} timeslotInDom={})",
                            java.lang.System.currentTimeMillis() - t0,
                            deepMucSpinnerVisible(),
                            deepTimeslotClickablePresent());
            return false;
        }
    }

    /** Wait until slot buttons exist and MucSpinner cleared (calendar day / office fetch). */
    public void waitUntilAppointmentSlotsReady(int maxSeconds) {
        if (!waitUntilAppointmentSlotsReadyQuiet(maxSeconds)) {
            throw new org.openqa.selenium.TimeoutException(
                    "zmscitizenview: timeslot not ready within " + maxSeconds + "s");
        }
    }

    /**
     * Step 1 of slot booking: wait until MucSpinner is gone and at least one timeslot exists (see
     * {@link #waitUntilAppointmentSlotsReady(int)}).
     */
    public void waitUntilSlotsReadyForBooking() {
        context.set();
        int timeout = slotBookingWaitTimeoutSeconds();
        for (int day = 0; day < 8; day++) {
            int waitSec = day == 0 ? timeout : Math.min(45, timeout);
            if (waitUntilAppointmentSlotsReadyQuiet(waitSec)) {
                break;
            }
            if (deepMucSpinnerVisible()) {
                if (!finishInFlightCalendarLoad() || deepTimeslotClickablePresent()) {
                    break;
                }
            }
            if (deepTimeslotClickablePresent() || !openNextCalendarDayAndWaitForSlots()) {
                break;
            }
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: empty slot view; advanced calendar day ({}/7)", day + 1);
        }
        scrollTimeSlotGridIntoViewForScreenshots();
    }

    /**
     * After keep-only on a single office: wait for timeslots or the settled blue empty-state
     * callout. Does not page calendar days (that races empty-office asserts and can abort a
     * bookable Wohnsitzanmeldung calendar that briefly flashes the callout).
     *
     * <p>Mass Ort toggles can leave Termin blank (no spinner, no slots, no callout) or on the red
     * generic API error — re-toggle the kept office once to force available-calendar again.
     */
    public void waitUntilSlotsOrEmptyCallout(int maxSeconds) {
        context.set();
        if (settleSlotsOrEmptyCallout(maxSeconds)) {
            return;
        }
        int officeId = slotState.lastSlotBookingOfficeId;
        if (officeId > 0
                && providerLocation.deepProviderCheckboxChecked(officeId)
                && !deepMucSpinnerVisible()
                && !deepTimeslotClickablePresent()
                && !isNoAppointmentInfoCalloutPresent()) {
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: blank/generic Termin after keep-only; re-toggle provider {} (genericError={})",
                            officeId,
                            genericApiErrorCalloutVisible());
            shadow.deepClickRequired("#checkbox-provider-" + officeId);
            providerLocation.waitUntilProviderToggleSettled(15);
            shadow.deepClickRequired("#checkbox-provider-" + officeId);
            providerLocation.waitUntilProviderToggleSettled(30);
            if (settleSlotsOrEmptyCallout(Math.max(20, maxSeconds / 2))) {
                return;
            }
        }
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: keep-only settle timed out (spinnerVisible={} timeslot={} callout={} genericError={})",
                        deepMucSpinnerVisible(),
                        deepTimeslotClickablePresent(),
                        isNoAppointmentInfoCalloutPresent(),
                        genericApiErrorCalloutVisible());
    }

    private boolean settleSlotsOrEmptyCallout(int maxSeconds) {
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: waiting up to {}s for slots or blue empty-state callout",
                        maxSeconds);
        long deadline = System.currentTimeMillis() + Math.max(1, maxSeconds) * 1000L;
        while (System.currentTimeMillis() < deadline) {
            if (deepTimeslotReadyNoSpinner()) {
                ScenarioLogManager.getLogger()
                        .info("zmscitizenview: slots ready after keep-only (no day paging)");
                return true;
            }
            if (!deepMucSpinnerVisible() && isNoAppointmentInfoCalloutPresent()) {
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: blue empty-state callout after keep-only (no day paging)");
                return true;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        return false;
    }

    /**
     * After a taken/unfinished reserve, find another slot for {@code officeId}: Später, then up to
     * several calendar days at a shorter lead time.
     */
    private boolean recoverHighlightForOffice(int officeId) {
        return recoverHighlightForOffice(officeId, "");
    }

    /**
     * @param skippedTimestamps comma-separated epochs that must not be selected again. Clearing
     *     this set re-clicks the seat that just returned appointmentNotAvailable.
     */
    private boolean recoverHighlightForOffice(int officeId, String skippedTimestamps) {
        String skipped = skippedTimestamps == null ? "" : skippedTimestamps;
        clickSpäterIfAvailableAndReloadSlots();
        if (highlightPreferredTimeslotForOfficeOrAbsent(officeId, skipped)) {
            return true;
        }
        for (int day = 0; day < 7; day++) {
            if (!openNextCalendarDayAndWaitForSlots()) {
                break;
            }
            if (highlightPreferredTimeslotForOfficeOrAbsent(officeId, skipped, 20)) {
                return true;
            }
            clickSpäterIfAvailableAndReloadSlots();
            if (highlightPreferredTimeslotForOfficeOrAbsent(officeId, skipped, 20)) {
                return true;
            }
        }
        return highlightPreferredTimeslotForOfficeOrAbsent(officeId, skipped, 5);
    }

    /**
     * Step 2: click <strong>Später</strong> beside the time slot grid (hour/day-part navigation) when shown
     * (multi-provider), then wait for slots to reload. No-op if the button is absent or disabled.
     */
    public void clickSpäterIfAvailableAndReloadSlots() {
        context.set();
        int timeout = slotBookingWaitTimeoutSeconds();
        if (clickCitizenViewLaterOnceIfAvailable()) {
            CitizenViewWaits.sleepQuiet(1200L);
            waitUntilAppointmentSlotsReadyQuiet(Math.min(45, timeout));
        }
        scrollTimeSlotGridIntoViewForScreenshots();
    }

    /**
     * Step 3a: scroll to grid and highlight the preferred timeslot (no click). The next Cucumber step’s
     * {@code @AfterStep} screenshot then shows the orange outline before Vue updates.
     * <p>
     * For shared booking, {@code officeId} is the real slot owner ({@code data-provider-id}), which may differ
     * from the Ort display id. Retries with Später when no matching slot is in the current hour/day-part.
     */
    public void highlightPreferredTimeslotForOffice(int officeId) {
        Assert.assertTrue(
                highlightPreferredTimeslotForOfficeOrAbsent(officeId, ""),
                "zmscitizenview: could not find/highlight timeslot for provider " + officeId
                        + " (shared booking uses data-provider-id / provider-{id}-timeslot-*)");
    }

    /** Step 3b: click the slot stored by {@link #highlightPreferredTimeslotForOffice(int)}. */
    public void clickHighlightedTimeslotSelection() {
        Assert.assertTrue(
                clickHighlightedTimeslotSelectionOrGiveUp(),
                "zmscitizenview: timeslot selection did not register in Vue after click");
    }

    /**
     * Step 3 (combined): highlight + click — use split steps in features so {@code @AfterStep} captures the slot area.
     */
    public void selectPreferredTimeslotBelowCalendar(int officeId) {
        highlightPreferredTimeslotForOffice(officeId);
        clickHighlightedTimeslotSelection();
    }

    /**
     * Step 4: assert {@code Ausgewählter Termin} callout for the office, then <strong>Weiter</strong> to reserve (API).
     */
    public void assertCalloutAndReserveAfterSlotSelection(int officeId) {
        context.set();
        // The captcha banner means the slot is already chosen and the JWT has under a minute
        // left. Re-checking the callout here spends that minute and the reserve then dies
        // with "Ihre Sitzung ist abgelaufen."
        if (shadow.deepElementExists("[data-test='timeout-warning-banner']")) {
            long timestamp = readStoredSlotTimestamp();
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: timeout warning is showing; reserving timestamp={} before the captcha TTL ends",
                            timestamp);
            clickWeiterForReserve();
            ReserveOutcome outcome = waitForReserveOutcome();
            // Under shard load the first Weiter often does not start the reserve. A second
            // wait without another click sits until the captcha minute runs out.
            if (outcome == ReserveOutcome.UNFINISHED || outcome == ReserveOutcome.CAPTCHA_EXPIRED) {
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: timeout-warning Weiter did not reach Kontakt ({}); clicking again",
                                outcome);
                clickWeiterForReserve();
                outcome = waitForReserveOutcome(20);
            }
            if (outcome == ReserveOutcome.CONTACT || outcome == ReserveOutcome.REBOOKING_OVERVIEW) {
                keepReservedSlot(timestamp);
                finishReserveOnContactStep();
                return;
            }
            Assert.fail(
                    "zmscitizenview: Weiter during the timeout warning did not reach Kontakt (outcome="
                            + outcome
                            + ")");
        }
        Set<Long> skipped = new HashSet<>();
        Long pendingReserveTimestamp = null;
        int unfinishedReserves = 0;
        for (int attempt = 1; attempt <= 12; attempt++) {
            if (contactStepReached() || rebookingOverviewReached()) {
                keepReservedSlot(pendingReserveTimestamp);
                finishReserveOnContactStep();
                return;
            }
            if (attempt > 1) {
                String skippedTimestamps =
                        skipped.stream().map(String::valueOf).reduce((a, b) -> a + "," + b).orElse("");
                if (!highlightPreferredTimeslotForOfficeOrAbsent(officeId, skippedTimestamps)) {
                    if (contactStepReached() || rebookingOverviewReached()) {
                        keepReservedSlot(pendingReserveTimestamp);
                        finishReserveOnContactStep();
                        return;
                    }
                    // Page forward with the taken timestamps still excluded. Dropping the
                    // skip list re-selects the same Feuerwache 09:30 button.
                    if (!recoverHighlightForOffice(officeId, skippedTimestamps)) {
                        Assert.fail(
                                "zmscitizenview: could not find/highlight timeslot for provider "
                                        + officeId
                                        + " (shared booking uses data-provider-id / provider-{id}-timeslot-*)");
                    }
                }
                if (!clickHighlightedTimeslotSelectionOrGiveUp()) {
                    long missed = readStoredSlotTimestamp();
                    if (missed > 0) {
                        skipped.add(missed);
                    }
                    ScenarioLogManager.getLogger()
                            .info(
                                    "zmscitizenview: slot timestamp={} could not be selected; trying the next available slot",
                                    missed);
                    continue;
                }
            }
            if (!assertSelectedAppointmentCalloutShowsProvider(officeId)) {
                keepReservedSlot(pendingReserveTimestamp);
                finishReserveOnContactStep();
                return;
            }
            long timestamp = readStoredSlotTimestamp();
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: Weiter after slot callout → reserve appointment (then Kontakt form) timestamp={}",
                            timestamp);
            clickWeiterForReserve();
            if (timestamp > 0) {
                pendingReserveTimestamp = timestamp;
            }
            ReserveOutcome outcome = waitForReserveOutcome();
            // Rebooking keeps Weiter disabled until reserve and the following update both finish.
            // Clicking it again cannot succeed; wait for Kontakt or Übersicht instead.
            if (outcome == ReserveOutcome.UNFINISHED && !shadow.visibleButtonContaining("Weiter")) {
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: Weiter stays disabled after reserve timestamp={}; waiting for Kontakt or Übersicht",
                                timestamp);
                outcome = waitForReserveOutcome(90);
            }
            switch (outcome) {
                case MAIL_LIMIT -> {
                    return;
                }
                case CONTACT, REBOOKING_OVERVIEW -> {
                    keepReservedSlot(timestamp);
                    finishReserveOnContactStep();
                    return;
                }
                case SLOT_TAKEN -> {
                    if (timestamp > 0) {
                        skipped.add(timestamp);
                    }
                    pendingReserveTimestamp = null;
                    ScenarioLogManager.getLogger()
                            .info(
                                    "zmscitizenview: slot timestamp={} is no longer available; trying the next available slot",
                                    timestamp);
                }
                case RATE_LIMITED -> {
                    // Do not skip the slot — the hold never started. Wait past RATE_LIMIT_CACHE_TTL.
                    ScenarioLogManager.getLogger()
                            .warn(
                                    "zmscitizenview: rate limit during reserve timestamp={}; waiting 65s then retrying Weiter",
                                    timestamp);
                    CitizenViewWaits.sleepQuiet(65_000L);
                }
                case CAPTCHA_EXPIRED, UNFINISHED -> {
                    if (!shadow.visibleButtonContaining("Weiter")) {
                        Assert.fail(
                                "zmscitizenview: Weiter stayed disabled and reserve did not reach Kontakt or Übersicht for office "
                                        + officeId);
                    }
                    unfinishedReserves++;
                    ScenarioLogManager.getLogger()
                            .info(
                                    "zmscitizenview: reserve for timestamp={} did not finish (attempt {}); retrying",
                                    timestamp,
                                    unfinishedReserves);
                    // First retries keep the same timestamp (Weiter often missed under load).
                    // Only skip after repeated hangs so captcha TTL (5 min) is not burned on skips.
                    if (unfinishedReserves >= 3 && timestamp > 0) {
                        skipped.add(timestamp);
                    }
                    if (unfinishedReserves >= 8) {
                        Assert.fail(
                                "zmscitizenview: reserve did not reach Kontaktdaten and did not report a taken slot for office "
                                        + officeId);
                    }
                    waitUntilAppointmentSlotsReadyQuiet(Math.min(30, slotBookingWaitTimeoutSeconds()));
                }
            }
        }
        Assert.fail("zmscitizenview: no free slot remained for office " + officeId);
    }

    /**
     * Full slot booking sequence (single step); prefer the split steps in feature files for clearer reports and
     * per-step screenshots.
     *
     * @see #waitUntilSlotsReadyForBooking()
     * @see #clickSpäterIfAvailableAndReloadSlots()
     * @see #selectPreferredTimeslotBelowCalendar(int)
     * @see #assertCalloutAndReserveAfterSlotSelection(int)
     */
    public void scrollClickFirstSlotAssertCalloutWeiter(int officeId) {
        waitUntilSlotsReadyForBooking();
        clickSpäterIfAvailableAndReloadSlots();
        selectPreferredTimeslotBelowCalendar(officeId);
        assertCalloutAndReserveAfterSlotSelection(officeId);
    }

    /**
     * Info callout after slot pick: selected-appointment header + {@code #provider-{officeId}}.
     *
     * @return false when Kontakt or rebooking Übersicht is already showing, so the caller must not
     *     click Weiter again
     */
    public boolean assertSelectedAppointmentCalloutShowsProvider(int officeId) {
        context.set();
        String providerSelector = "#provider-" + officeId;
        for (int paintTry = 0; paintTry < 2; paintTry++) {
            CitizenViewWaits.waitWithThreeWindows(
                    () -> contactStepReached()
                            || rebookingOverviewReached()
                            || (selectedAppointmentCalloutVisible()
                                    && shadow.deepElementExists(providerSelector)),
                    "Selected appointment callout for office " + officeId);
            if (stopBecauseContactStepIsVisible(officeId) || stopBecauseRebookingOverview(officeId)) {
                return false;
            }
            try {
                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(Math.min(25, defaultWaitSeconds)))
                        .until(
                                d ->
                                        contactStepReached()
                                                || rebookingOverviewReached()
                                                || (selectedAppointmentCalloutVisible()
                                                        && shadow.deepElementExists(providerSelector)));
            } catch (TimeoutException e) {
                if (stopBecauseContactStepIsVisible(officeId) || stopBecauseRebookingOverview(officeId)) {
                    return false;
                }
                if (paintTry == 0 && clickHighlightedTimeslotSelectionOrGiveUp()) {
                    ScenarioLogManager.getLogger()
                            .warn(
                                    "zmscitizenview: Ausgewählter Termin missing for office {}; re-clicked timeslot",
                                    officeId);
                    continue;
                }
                throw e;
            }
            if (stopBecauseContactStepIsVisible(officeId) || stopBecauseRebookingOverview(officeId)) {
                return false;
            }
            // Callout can vanish between the wait and this check when reserve already opened Kontakt.
            if (!selectedAppointmentCalloutVisible()) {
                if (stopBecauseContactStepIsVisible(officeId) || stopBecauseRebookingOverview(officeId)) {
                    return false;
                }
                Assert.fail("Selected-appointment callout header missing after slot click");
            }
            if (!shadow.deepElementExists(providerSelector)) {
                if (stopBecauseContactStepIsVisible(officeId) || stopBecauseRebookingOverview(officeId)) {
                    return false;
                }
                Assert.fail("Expected #provider-" + officeId + " in selected-appointment callout");
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: callout OK — Ausgewählter Termin includes provider {}",
                            officeId);
            return true;
        }
        if (stopBecauseContactStepIsVisible(officeId) || stopBecauseRebookingOverview(officeId)) {
            return false;
        }
        Assert.fail("Selected-appointment callout for office " + officeId + " did not appear");
        return false;
    }

    public void assertSelectedAppointmentCalloutVisible() {
        shadow.assertShadowContains(
                "Ausgewählter Termin",
                "Selected-appointment info callout not found after choosing slot.");
    }

    /**
     * ZMSKVR-1051 / ZMSKVR-1309 / ZMSKVR-1530: Ausgewählter Termin shows a rendered ATAF scope
     * hint (HTML link, no raw tags) for the remembered WB03/WB04 code.
     */
    public void assertSelectedAppointmentCalloutShowsRenderedRuppertstrasseHint() {
        String code = slotState.rememberedWartezoneCode;
        Assert.assertNotNull(code, "Need a remembered Wartezone before asserting Ausgewählter Termin.");
        assertSelectedAppointmentCalloutShowsRenderedRuppertstrasseHint(code);
    }

    /**
     * Click a timeslot until Ausgewählter Termin shows the requested hint family
     * ({@code ATAF} or {@code PASSFOTO}). Concrete WB03/WB04 is pinned on Übersicht.
     */
    public void selectTimeslotWithRuppertstrasseWartezone(int officeId, String code) {
        context.set();
        boolean family = RuppertstrasseWartezoneHints.isSelectionFamily(code)
                || FuehrerscheinstelleScopeHints.isSelectionFamily(code);
        if (!family && !FuehrerscheinstelleScopeHints.isConcrete(code)) {
            RuppertstrasseWartezoneHints.hintFor(code); // validate concrete codes still supported
        }
        Set<Long> skipped = new HashSet<>();
        for (int attempt = 1; attempt <= 24; attempt++) {
            String skippedTimestamps =
                    skipped.stream().map(String::valueOf).reduce((a, b) -> a + "," + b).orElse("");
            if (!highlightPreferredTimeslotForOfficeOrAbsent(officeId, skippedTimestamps, 5)) {
                skipped.clear();
                if (!recoverHighlightForOffice(officeId)) {
                    Assert.fail(
                            "zmscitizenview: no more timeslots for office "
                                    + officeId
                                    + " while looking for "
                                    + code
                                    + " (skipped="
                                    + skippedTimestamps
                                    + ")");
                }
            }
            if (!clickHighlightedTimeslotSelectionOrGiveUp()) {
                long missed = readStoredSlotTimestamp();
                if (missed > 0) {
                    skipped.add(missed);
                }
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: slot timestamp={} could not be selected while seeking {}; try next",
                                missed,
                                code);
                continue;
            }
            CitizenViewWaits.waitWithThreeWindows(
                    () -> selectedAppointmentCalloutVisible() && calloutShowsHintFamily(code),
                    "Ausgewählter Termin scope hint after slot click");
            if (!calloutShowsHintFamily(code)) {
                Assert.fail(
                        "zmscitizenview: no Ruppertstraße scope hint after selecting a timeslot for "
                                + code
                                + " (office "
                                + officeId
                                + ")");
            }
            long timestamp = readStoredSlotTimestamp();
            slotState.rememberedWartezoneCode = code;
            if (timestamp > 0) {
                slotState.rememberedAppointmentEpoch = timestamp;
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: selected timeslot timestamp={} with hint family {}",
                            timestamp,
                            code);
            return;
        }
        Assert.fail(
                "zmscitizenview: could not find a timeslot for office "
                        + officeId
                        + " with Ausgewählter Termin "
                        + code
                        + " after trying "
                        + skipped.size()
                        + " slots");
    }

    private boolean calloutShowsHintFamily(String code) {
        if ("ATAF".equals(code)) {
            return shadow.shadowDomContainsText(RuppertstrasseWartezoneHints.HINT_WB03)
                    || shadow.shadowDomContainsText(RuppertstrasseWartezoneHints.HINT_WB04);
        }
        if ("PASSFOTO".equals(code) || RuppertstrasseWartezoneHints.isPassfotoHint(code)) {
            return shadow.shadowDomContainsText(RuppertstrasseWartezoneHints.HINT_PASSFOTO);
        }
        if ("FS".equals(code) || FuehrerscheinstelleScopeHints.isConcrete(code)) {
            if ("FS".equals(code)) {
                return shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.HINT_A)
                        || shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.HINT_B)
                        || shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.HINT_C);
            }
            if (!shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.hintFor(code))) {
                return false;
            }
            for (String other : FuehrerscheinstelleScopeHints.otherCodes(code)) {
                if (shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.hintFor(other))) {
                    return false;
                }
            }
            return true;
        }
        String hint = RuppertstrasseWartezoneHints.hintFor(code);
        boolean has = shadow.shadowDomContainsText(hint);
        if (!RuppertstrasseWartezoneHints.isAtafHtmlHint(code)) {
            return has;
        }
        return has
                && !shadow.shadowDomContainsText(
                        RuppertstrasseWartezoneHints.hintFor(RuppertstrasseWartezoneHints.otherCode(code)));
    }

    /**
     * ZMSKVR-924 / ZMSKVR-1019: click until Ausgewählter Termin shows a Führerscheinstelle
     * Schalter infoForAppointment marker. Concrete FS-A/FS-B is pinned on Übersicht.
     */
    public void selectTimeslotWithFuehrerscheinstelleSchalter(int officeId) {
        selectTimeslotWithRuppertstrasseWartezone(officeId, "FS");
    }

    public void assertSelectedAppointmentCalloutShowsFuehrerscheinstelleSchalterHint() {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> selectedAppointmentCalloutVisible() && calloutShowsHintFamily("FS"),
                "Ausgewählter Termin Führerscheinstelle Schalter hint");
        Assert.assertTrue(
                selectedAppointmentCalloutVisible(),
                "Selected-appointment callout header missing after slot click");
        Assert.assertTrue(
                calloutShowsHintFamily("FS"),
                "Ausgewählter Termin must show a Führerscheinstelle Schalter hint.");
        String resolved = resolvePaintedFuehrerscheinstelleSchalter();
        Assert.assertTrue(
                FuehrerscheinstelleScopeHints.isConcrete(resolved),
                "Ausgewählter Termin must show exactly one Führerscheinstelle Schalter hint.");
        Assert.assertTrue(
                shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.hintFor(resolved)),
                "Ausgewählter Termin must show " + FuehrerscheinstelleScopeHints.hintFor(resolved));
        for (String other : FuehrerscheinstelleScopeHints.otherCodes(resolved)) {
            Assert.assertFalse(
                    shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.hintFor(other)),
                    "Ausgewählter Termin must not mix Schalter hints (also saw " + other + ").");
        }
        slotState.rememberedCalloutWartezoneCode = resolved;
        slotState.rememberedWartezoneCode = "FS";
    }

    private String resolvePaintedFuehrerscheinstelleSchalter() {
        StringBuilder painted = new StringBuilder();
        if (shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.HINT_A)
                || shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.ZONE_A)) {
            painted.append(FuehrerscheinstelleScopeHints.HINT_A).append(' ');
        }
        if (shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.HINT_B)
                || shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.ZONE_B)) {
            painted.append(FuehrerscheinstelleScopeHints.HINT_B).append(' ');
        }
        if (shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.HINT_C)
                || shadow.shadowDomContainsText(FuehrerscheinstelleScopeHints.ZONE_C)) {
            painted.append(FuehrerscheinstelleScopeHints.HINT_C).append(' ');
        }
        return FuehrerscheinstelleScopeHints.detectCode(painted.toString());
    }

    public void assertSelectedAppointmentCalloutShowsRenderedRuppertstrasseHint(String code) {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> selectedAppointmentCalloutVisible() && calloutShowsHintFamily(code),
                "Ausgewählter Termin scope hint " + code);
        Assert.assertTrue(
                selectedAppointmentCalloutVisible(),
                "Selected-appointment callout header missing after slot click");
        Assert.assertTrue(
                calloutShowsHintFamily(code),
                "Ausgewählter Termin must show the " + code + " scope hint.");
        if ("ATAF".equals(code) || RuppertstrasseWartezoneHints.isAtafHtmlHint(code)) {
            String resolved =
                    shadow.shadowDomContainsText(RuppertstrasseWartezoneHints.HINT_WB03)
                            ? "WB03"
                            : "WB04";
            Assert.assertTrue(
                    shadow.shadowDomContainsText(RuppertstrasseWartezoneHints.hintFor(resolved)),
                    "Ausgewählter Termin must show " + RuppertstrasseWartezoneHints.hintFor(resolved));
            Assert.assertFalse(
                    shadow.shadowDomContainsText(
                            RuppertstrasseWartezoneHints.hintFor(
                                    RuppertstrasseWartezoneHints.otherCode(resolved))),
                    "Ausgewählter Termin must not mix both ATAF hints.");
            String linkLabel = RuppertstrasseWartezoneHints.linkLabelFor(resolved);
            Assert.assertTrue(
                    shadow.shadowDomContainsText(linkLabel),
                    "Ausgewählter Termin must render the ATAF hint link label " + linkLabel + ".");
            Assert.assertTrue(
                    shadow.shadowHrefContains(RuppertstrasseWartezoneHints.HINT_HREF),
                    "Ausgewählter Termin hint must expose href " + RuppertstrasseWartezoneHints.HINT_HREF);
            Assert.assertFalse(
                    shadow.shadowDomContainsText("<a href") || shadow.shadowDomContainsText("<br>"),
                    "Ausgewählter Termin must not show raw HTML tags for the scope hint.");
            slotState.rememberedCalloutWartezoneCode = resolved;
            // Keep family code until Übersicht pins WB03/WB04 from Ort + hint.
            slotState.rememberedWartezoneCode = "ATAF".equals(code) ? "ATAF" : resolved;
            return;
        }
        slotState.rememberedWartezoneCode = code;
    }

    /**
     * Highlight the previously remembered slot epoch for a provider (same-time WB switch).
     * Retries in the current view before Später — paging past the hour hides today's slot.
     */
    public void highlightRememberedTimeslotForOffice(int officeId) {
        context.set();
        Assert.assertNotNull(
                slotState.rememberedAppointmentEpoch,
                "No remembered timeslot epoch; call remember selected appointment time first.");
        String epoch = Long.toString(slotState.rememberedAppointmentEpoch);
        String script = CitizenViewScripts.buildHighlightTimeslotByEpochScript();
        JavascriptExecutor js = (JavascriptExecutor) DriverUtil.getDriver();
        try {
            waitUntilAppointmentSlotsReady(Math.min(45, slotBookingWaitTimeoutSeconds()));
        } catch (Exception e) {
            ScenarioLogManager.getLogger()
                    .warn("zmscitizenview slot wait before remembered highlight: {}", e.toString());
        }
        boolean highlighted = false;
        for (int settle = 1; settle <= 8 && !highlighted; settle++) {
            highlighted = Boolean.TRUE.equals(js.executeScript(script, officeId, epoch));
            if (!highlighted) {
                CitizenViewWaits.sleepQuiet(400L);
            }
        }
        int dayMoves = 0;
        for (int attempt = 1; attempt <= 10 && !highlighted; attempt++) {
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: remembered timeslot {} not in view (attempt {}); try Später",
                            epoch,
                            attempt);
            if (clickCitizenViewLaterOnceIfAvailable()) {
                CitizenViewWaits.sleepQuiet(1200L);
                try {
                    waitUntilAppointmentSlotsReady(Math.min(45, slotBookingWaitTimeoutSeconds()));
                } catch (Exception e) {
                    ScenarioLogManager.getLogger()
                            .warn("zmscitizenview slot wait after Später (remembered): {}", e.toString());
                }
                highlighted = Boolean.TRUE.equals(js.executeScript(script, officeId, epoch));
                continue;
            }
            if (dayMoves >= 3 || !openNextCalendarDayAndWaitForSlots()) {
                break;
            }
            dayMoves++;
            highlighted = Boolean.TRUE.equals(js.executeScript(script, officeId, epoch));
        }
        Assert.assertTrue(
                highlighted,
                "Could not highlight remembered timeslot "
                        + epoch
                        + " for provider "
                        + officeId
                        + " (same-time WB03/WB04 switch).");
    }

    /**
     * Like {@link #highlightPreferredTimeslotForOffice(int)} but requires the slot to be at least
     * {@code minLeadMinutes} ahead so a later same-timestamp rebook still sees it.
     */
    public void highlightPreferredTimeslotForOfficeWithMinLeadMinutes(int officeId, int minLeadMinutes) {
        Assert.assertTrue(
                highlightPreferredTimeslotForOfficeOrAbsent(officeId, "", minLeadMinutes),
                "zmscitizenview: could not find/highlight timeslot ≥"
                        + minLeadMinutes
                        + "min ahead for provider "
                        + officeId);
    }

    /**
     * ZMSKVR-88 / ZMSKVR-472: after reserve fails with appointmentNotAvailable, the error callout sits under the
     * selected-appointment summary. Weiter stays usable so the citizen can pick another slot.
     */
    public void assertAppointmentNoLongerAvailableCalloutVisible() {
        context.set();
        String header = CitizenViewPage.DE_APPOINTMENT_NOT_AVAILABLE_HEADER;
        String text = CitizenViewPage.DE_APPOINTMENT_NOT_AVAILABLE_TEXT;
        // Firefox can take ~45–60s for the API snatch; give the UI time to paint the callout.
        int sec = Math.max(60, defaultWaitSeconds);
        long deadline = System.currentTimeMillis() + sec * 1000L;
        while (System.currentTimeMillis() < deadline) {
            if (appointmentNotAvailableCalloutBelowSummary(header, text)
                    || appointmentNotAvailableCalloutAnywhere(header, text)) {
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: appointment-not-available error callout visible below Ausgewählter Termin");
                return;
            }
            if (contactStepReached()) {
                Assert.fail(
                        "Expected appointment-not-available callout but reached Kontaktdaten (slot was still free).");
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        Assert.assertTrue(
                appointmentNotAvailableCalloutBelowSummary(header, text)
                        || appointmentNotAvailableCalloutAnywhere(header, text),
                "Expected error callout \""
                        + header
                        + "\" / \""
                        + text
                        + "\" below the selected-appointment summary after the slot was taken.");
    }

    /** Fallback when the error callout is visible but not yet laid out below the summary (Firefox). */
    private boolean appointmentNotAvailableCalloutAnywhere(String header, String text) {
        return shadow.shadowDomContainsText(header) && shadow.shadowDomContainsText(text);
    }

    /** Soft check used by the one-shot Weiter retry before asserting. */
    public boolean appointmentNotAvailableCalloutLikelyVisible() {
        String header = CitizenViewPage.DE_APPOINTMENT_NOT_AVAILABLE_HEADER;
        String text = CitizenViewPage.DE_APPOINTMENT_NOT_AVAILABLE_TEXT;
        return appointmentNotAvailableCalloutBelowSummary(header, text)
                || appointmentNotAvailableCalloutAnywhere(header, text);
    }

    /**
     * True when a visible error muc-callout with header+body sits below the info callout that shows
     * {@code Ausgewählter Termin} / {@code Selected Appointment}.
     */
    private boolean appointmentNotAvailableCalloutBelowSummary(String header, String text) {
        Object result =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(
                                "var header=arguments[0], body=arguments[1];"
                                        + "function textOf(n){return ((n&&(n.innerText||n.textContent))||'').replace(/\\s+/g,' ').trim();}"
                                        + "function shown(el){"
                                        + "if(!el||!el.getBoundingClientRect)return false;"
                                        + "var r=el.getBoundingClientRect();"
                                        + "if(r.width<=0||r.height<=0)return false;"
                                        + "var st=window.getComputedStyle(el);"
                                        + "return st.visibility!=='hidden'&&st.display!=='none'&&st.opacity!=='0';"
                                        + "}"
                                        + "function isErrorCallout(node){"
                                        + "if(!node||!node.classList||!node.classList.contains('m-callout'))return false;"
                                        + "var type=(node.getAttribute('data-type')||'').toLowerCase();"
                                        + "if(type==='error'||type==='danger')return true;"
                                        + "return node.className.indexOf('m-callout--error')>=0"
                                        + "||node.className.indexOf('m-callout--danger')>=0;"
                                        + "}"
                                        + "function isInfoSummary(node){"
                                        + "if(!node||!node.classList||!node.classList.contains('m-callout'))return false;"
                                        + "var t=textOf(node);"
                                        + "return t.indexOf('Ausgewählter Termin')>=0||t.indexOf('Selected Appointment')>=0;"
                                        + "}"
                                        + "var summary=null, error=null;"
                                        + "function visit(node){"
                                        + "if(!node||node.nodeType!==1)return;"
                                        + "if(isInfoSummary(node)&&shown(node))summary=node;"
                                        + "if(isErrorCallout(node)&&shown(node)){"
                                        + "var t=textOf(node);"
                                        + "if(t.indexOf(header)>=0&&t.indexOf(body)>=0)error=node;"
                                        + "}"
                                        + "if(node.shadowRoot){var s=node.shadowRoot.children;for(var i=0;i<s.length;i++)visit(s[i]);}"
                                        + "var c=node.children;if(c)for(var j=0;j<c.length;j++)visit(c[j]);"
                                        + "}"
                                        + "visit(document.documentElement);"
                                        + "if(!summary||!error)return false;"
                                        + "var sr=summary.getBoundingClientRect(), er=error.getBoundingClientRect();"
                                        + "return er.top+0.5>=sr.bottom;",
                                header,
                                text);
        return Boolean.TRUE.equals(result);
    }

    /** ZMSKVR-472: race loser stays on Termin selection and can choose another slot. */
    public void assertStillOnAppointmentSelectionStep() {
        context.set();
        Assert.assertFalse(
                contactStepReached(),
                "Expected to stay on appointment selection after the slot was taken, not Kontaktdaten.");
        Assert.assertTrue(
                selectedAppointmentCalloutVisible()
                        || shadow.shadowDomContainsText(CitizenViewPage.DE_APPOINTMENT_NOT_AVAILABLE_HEADER),
                "Expected appointment selection (Ausgewählter Termin or not-available callout) after slot race.");
    }

    public JsonNode locationTitles() {
        return json.citizenJson(
                "(function(){var nodes=cssAll('h5.location-title');var seen={};var titles=[];"
                        + "for(var i=0;i<nodes.length;i++){var el=nodes[i];if(!shown(el))continue;"
                        + "var id=el.id||'';if(id&&seen[id])continue;if(id)seen[id]=true;"
                        + "var href='';var uses=el.querySelectorAll('use');"
                        + "for(var u=0;u<uses.length;u++){href+=' '+(uses[u].getAttribute('href')||'')"
                        + "+' '+(uses[u].getAttribute('xlink:href')||'');}"
                        + "titles.push({id:id,text:textOf(el),pin:href.indexOf('map-pin')>=0});}"
                        + "return {titles:titles};})()");
    }

    /**
     * ZMSKVR-608 / ZMSKVR-511 / ZMSKVR-509: office title, date-heading padding, timeslot button
     * spacing under Verfügbare Termine.
     */
    public void assertTimeslotChrome() {
        context.set();
        RemoteWebDriver driver = DriverUtil.getDriver();
        driver.manage().window().setSize(ViewportSizes.DESKTOP);
        CitizenViewWaits.sleepQuiet(400L);
        // The first list day loads its slots after the accordion opens. That fetch can take
        // as long as the calendar slot wait, so a short pause reports the day as empty.
        if (shadow.deepElementExists("#listViewAccordion")) {
            openListDateAtIndex(0);
            new WebDriverWait(driver, Duration.ofSeconds(90))
                    .until(d -> json.citizenJson(
                            "(function(){var slots=cssAll('.timeslot,muc-button.timeslot');"
                                    + "for(var s=0;s<slots.length;s++){if(shown(slots[s]))return {found:true};}"
                                    + "return {found:false};})()")
                            .path("found").asBoolean());
        }
        JsonNode chrome =
                json.citizenJson(
                        "(function(){"
                                + "function px(v){return Math.round(parseFloat(v)||0);}"
                                + "var titles=[];var nodes=cssAll('h5.location-title');"
                                + "for(var i=0;i<nodes.length;i++){var el=nodes[i];if(!shown(el))continue;"
                                + "var st=getComputedStyle(el);var text=textOf(el);"
                                + "var leading=text.length>0&&text.charAt(0)===' '; "
                                + "var align=st.alignItems||'';"
                                + "titles.push({tag:el.tagName,text:text,leadingSpace:leading,"
                                + "fontSize:st.fontSize,px:px(st.fontSize),alignItems:align,"
                                + "display:st.display});}"
                                + "var datePad=null;"
                                + "var dateBoxes=cssAll('h4');"
                                + "for(var d=0;d<dateBoxes.length;d++){var h=dateBoxes[d];if(!shown(h))continue;"
                                + "var label=textOf(h);"
                                + "if(!/(Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag)/.test(label))continue;"
                                // List: padding on the accordion button. Calendar: padding on the parent wrap.
                                + "var box=h;var btn=h.querySelector&&h.querySelector('button.m-accordion__section-button');"
                                + "if(btn)box=btn;"
                                + "else if(h.parentElement){var pst0=getComputedStyle(h);"
                                + "if(px(pst0.paddingLeft)<4)box=h.parentElement;}"
                                + "var pst=getComputedStyle(box);"
                                + "datePad={text:label,paddingTop:px(pst.paddingTop),paddingBottom:px(pst.paddingBottom),"
                                + "paddingLeft:px(pst.paddingLeft)};break;}"
                                + "var slot=null;var slots=cssAll('.timeslot,muc-button.timeslot');"
                                + "for(var s=0;s<slots.length;s++){var b=slots[s];if(!shown(b))continue;"
                                + "var target=b;if(b.shadowRoot){var inner=b.shadowRoot.querySelector('button,.m-button');if(inner)target=inner;}"
                                + "var bst=getComputedStyle(target);"
                                + "var grid=b.closest?b.closest('.grid'):null;var gst=grid?getComputedStyle(grid):null;"
                                + "slot={paddingTop:px(bst.paddingTop),paddingBottom:px(bst.paddingBottom),"
                                + "paddingLeft:px(bst.paddingLeft),paddingRight:px(bst.paddingRight),"
                                + "gap:gst?px(gst.gap||gst.columnGap||'0'):null};break;}"
                                + "return {titles:titles,datePad:datePad,slot:slot};})()");
        JsonNode titles = chrome.path("titles");
        boolean listView = shadow.deepElementExists("#listViewAccordion");
        // Multi-office days show h5.location-title (ZMSKVR-608). A single-office list day may omit them.
        if (!listView) {
            Assert.assertTrue(
                    titles.size() > 0,
                    "Calendar view should show office titles (h5.location-title): " + chrome);
        }
        for (JsonNode title : titles) {
            Assert.assertEquals(title.path("tag").asText(), "H5", "Office title should be H5: " + title);
            Assert.assertFalse(
                    title.path("leadingSpace").asBoolean(true),
                    "Office title must not start with a space: " + title);
            Assert.assertTrue(
                    Math.abs(title.path("px").asDouble() - 18.0) <= 1.0,
                    "Desktop office title should be 1.125rem (~18px): " + title);
            Assert.assertEquals(
                    title.path("alignItems").asText(""),
                    "center",
                    "Icon and title should use align-items:center: " + title);
        }
        JsonNode datePad = chrome.path("datePad");
        Assert.assertFalse(datePad.isMissingNode() || datePad.isNull(), "Date heading missing: " + chrome);
        Assert.assertEquals(datePad.path("paddingLeft").asInt(), 8, "Date heading left padding: " + datePad);
        Assert.assertEquals(datePad.path("paddingTop").asInt(), 12, "Date heading top padding: " + datePad);
        Assert.assertEquals(datePad.path("paddingBottom").asInt(), 12, "Date heading bottom padding: " + datePad);
        JsonNode slot = chrome.path("slot");
        Assert.assertFalse(slot.isMissingNode() || slot.isNull(), "Timeslot button missing: " + chrome);
        Assert.assertEquals(slot.path("paddingLeft").asInt(), 12, "Timeslot L padding: " + slot);
        Assert.assertEquals(slot.path("paddingRight").asInt(), 12, "Timeslot R padding: " + slot);
        Assert.assertEquals(slot.path("paddingTop").asInt(), 4, "Timeslot T padding: " + slot);
        Assert.assertEquals(slot.path("paddingBottom").asInt(), 4, "Timeslot B padding: " + slot);
        if (!slot.path("gap").isNull() && !slot.path("gap").isMissingNode()) {
            Assert.assertEquals(slot.path("gap").asInt(), 16, "Timeslot grid gap: " + slot);
        }
    }

    public JsonNode calendarGhostButtons() {
        return json.citizenJson(
                "(function(){function paint(word){var el=findButton(document.body,word);if(!el)return {present:false};"
                        + "var variant='';var icon='';var blob='';var cur=el;var guard=0;"
                        + "while(cur&&guard++<8){if(cur.getAttribute){var v=cur.getAttribute('variant')||'';"
                        + "var ic=cur.getAttribute('icon')||'';if(!variant&&v)variant=v;if(!icon&&ic)icon=ic;"
                        + "blob+=' '+(typeof cur.className==='string'?cur.className:'');}"
                        + "if(cur.querySelectorAll){var uses=cur.querySelectorAll('use');"
                        + "for(var u=0;u<uses.length;u++){blob+=' '+(uses[u].getAttribute('href')||'')"
                        + "+' '+(uses[u].getAttribute('xlink:href')||'');}}"
                        + "if(cur.shadowRoot){var suses=cur.shadowRoot.querySelectorAll('use');"
                        + "for(var s=0;s<suses.length;s++){blob+=' '+(suses[s].getAttribute('href')||'')"
                        + "+' '+(suses[s].getAttribute('xlink:href')||'');}}"
                        + "if(cur.parentElement)cur=cur.parentElement;else{var root=cur.getRootNode&&cur.getRootNode();"
                        + "cur=root&&root.host?root.host:null;}}"
                        + "return {present:true,disabled:isDisabled(el),variant:variant,icon:icon,blob:blob.toLowerCase()};}"
                        + "return {earlier:paint('Früher'),later:paint('Später')};})()");
    }

    public static void assertGhostButton(JsonNode button, String word, String icon, boolean disabled) {
        Assert.assertTrue(button.path("present").asBoolean(), word + " should be shown: " + button);
        Assert.assertEquals(button.path("disabled").asBoolean(), disabled, word + " disabled state: " + button);
        String variant = button.path("variant").asText();
        String blob = button.path("blob").asText();
        Assert.assertTrue(
                "ghost".equals(variant) || blob.contains("ghost"),
                word + " should be a ghost button: " + button);
        Assert.assertTrue(
                icon.equals(button.path("icon").asText()) || blob.contains(icon),
                word + " should use " + icon + ": " + button);
    }

    public static String hourLabelOrEmpty(JsonNode state) {
        if (state.path("list").asBoolean()) {
            return "";
        }
        for (JsonNode label : state.path("timeLabels")) {
            if (label.asText().matches("\\d{1,2}:00-\\d{1,2}:59")) {
                return label.asText();
            }
        }
        return "";
    }

    public static JsonNode hourLabel(JsonNode node) {
        if (node.path("list").asBoolean()) {
            return null;
        }
        for (JsonNode label : node.path("timeLabels")) {
            if (label.asText().matches("\\d{1,2}:00-\\d{1,2}:59")) {
                return node;
            }
        }
        return null;
    }

    public static JsonNode morningLabel(JsonNode node) {
        if (node.path("list").asBoolean()) {
            return null;
        }
        for (JsonNode label : node.path("timeLabels")) {
            if ("Vormittag".equals(label.asText())) {
                return node;
            }
        }
        return null;
    }

    public static void assertHourLabels(JsonNode state) {
        for (JsonNode label : state.path("timeLabels")) {
            String text = label.asText();
            Assert.assertFalse(
                    "Vormittag".equals(text) || "Nachmittag".equals(text),
                    "A busy day groups by hour, not " + text);
        }
    }

    public static void assertMorningLabels(JsonNode state) {
        for (JsonNode label : state.path("timeLabels")) {
            String text = label.asText();
            Assert.assertFalse(text.matches("\\d{1,2}:00-\\d{1,2}:59"), "A short day is not grouped by hour: " + text);
            if ("Nachmittag".equals(text)) {
                Assert.fail("10:00 is still the morning: " + state);
            }
        }
        Assert.assertTrue(
                state.path("earlier").path("present").asBoolean(),
                "Früher stays while several locations are offered: " + state.path("earlier"));
        Assert.assertTrue(
                state.path("later").path("present").asBoolean(),
                "Später stays while several locations are offered: " + state.path("later"));
        double labelLeft = state.path("labelLeft").asDouble();
        double headingLeft = state.path("headingLeft").asDouble();
        Assert.assertTrue(
                Math.abs(labelLeft - headingLeft) <= 32,
                "Vormittag should line up with Verfügbare Termine. label="
                        + labelLeft
                        + " heading="
                        + headingLeft);
    }

    public JsonNode waitForToggleLabels(String activeLabel) {
        // The list accordion and a viewport resize can remount the toggle before the active class settles.
        return new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(slotBookingWaitTimeoutSeconds()))
                .pollingEvery(Duration.ofMillis(250))
                .until(d -> {
                    JsonNode node = json.citizenJson(
                            "(function(){var labels=cssAll('.m-toggle-switch__label');var out=[];"
                                    + "for(var i=0;i<labels.length;i++){"
                                    + "out.push({text:textOf(labels[i]),active:labels[i].classList.contains('m-toggle-switch__label--active')});}"
                                    + "var heading=byId('viewToggleLabel');var toggle=cssAll('button.m-toggle-switch')[0];"
                                    + "var hr=heading?heading.getBoundingClientRect():null;var tr=toggle?toggle.getBoundingClientRect():null;"
                                    + "return {labels:out,heading:heading?textOf(heading):'',"
                                    + "headingBottom:hr?hr.bottom:0,headingRight:hr?hr.right:0,"
                                    + "toggleTop:tr?tr.top:0,toggleLeft:tr?tr.left:0};})()");
                    if (node.path("labels").size() != 2) {
                        return null;
                    }
                    if (activeLabel == null || activeLabel.isEmpty()) {
                        return node;
                    }
                    for (JsonNode label : node.path("labels")) {
                        boolean shouldBeActive = activeLabel.equals(label.path("text").asText());
                        if (label.path("active").asBoolean() != shouldBeActive) {
                            return null;
                        }
                    }
                    return node;
                });
    }

    public void assertToggleColor(JsonNode label, String text, boolean active) {
        Assert.assertEquals(label.path("text").asText(), text, "Toggle label: " + label);
        Assert.assertEquals(
                label.path("active").asBoolean(),
                active,
                text + " should " + (active ? "" : "not ") + "carry m-toggle-switch__label--active: " + label);
    }

    public JsonNode calendarSnapshot() {
        return json.citizenJson(
                "(function(){if(byId('listViewAccordion'))return {list:true,timeLabels:[]};"
                        + "var timeLabels=[];var labelLeft=0;var ps=[];function collect(n){if(!n)return;"
                        + "if(n.classList&&n.classList.contains('left-text'))ps.push(n);"
                        + "if(n.shadowRoot)collect(n.shadowRoot);var c=n.children;if(c)for(var k=0;k<c.length;k++)collect(c[k]);}"
                        + "collect(document.body);for(var p=0;p<ps.length;p++){if(!shown(ps[p]))continue;"
                        + "timeLabels.push(textOf(ps[p]));if(!labelLeft)labelLeft=ps[p].getBoundingClientRect().left;}"
                        + "var headingLeft=0;var h3s=cssAll('h3');for(var h=0;h<h3s.length;h++){"
                        + "if(textOf(h3s[h])==='Verfügbare Termine'&&shown(h3s[h])){headingLeft=h3s[h].getBoundingClientRect().left;break;}}"
                        + "return {list:false,timeLabels:timeLabels,labelLeft:labelLeft,headingLeft:headingLeft,"
                        + "earlier:btnState(document.body,'Früher'),later:btnState(document.body,'Später')};})()");
    }

    public JsonNode listSnapshot() {
        return json.citizenJson(
                "(function(){var headers=cssAll('#listViewAccordion h4.m-accordion__section-header');"
                        + "var expanded=[];var labels=[];"
                        + "for(var i=0;i<headers.length;i++){var b=headers[i].querySelector('button');"
                        + "expanded.push(b?b.getAttribute('aria-expanded'):'');labels.push(textOf(b||headers[i]));}"
                        + "var open=cssAll('#listViewAccordion section.m-accordion__section-content.show')[0]||null;"
                        + "var timeLabels=[];var labelLeft=0;if(open){var ps=[];function collect(n){if(!n)return;"
                        + "if(n.classList&&n.classList.contains('left-text'))ps.push(n);"
                        + "if(n.shadowRoot)collect(n.shadowRoot);var c=n.children;if(c)for(var k=0;k<c.length;k++)collect(c[k]);}"
                        + "collect(open);for(var p=0;p<ps.length;p++){if(!shown(ps[p]))continue;timeLabels.push(textOf(ps[p]));"
                        + "if(!labelLeft)labelLeft=ps[p].getBoundingClientRect().left;}}"
                        + "var headingLeft=0;var h3s=cssAll('h3');for(var h=0;h<h3s.length;h++){"
                        + "if(textOf(h3s[h])==='Verfügbare Termine'&&shown(h3s[h])){headingLeft=h3s[h].getBoundingClientRect().left;break;}}"
                        + "var root=open||document.body;"
                        + "return {count:headers.length,expanded:expanded,labels:labels,timeLabels:timeLabels,"
                        + "labelLeft:labelLeft,headingLeft:headingLeft,earlier:btnState(root,'Früher'),later:btnState(root,'Später')};})()");
    }

    public JsonNode waitForListAccordionCount(int expected) {
        return new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    JsonNode node = listSnapshot();
                    return node.path("count").asInt() == expected ? node : null;
                });
    }

    public static String firstHourLabel(JsonNode state) {
        for (JsonNode label : state.path("timeLabels")) {
            if (label.asText().matches("\\d{1,2}:00-\\d{1,2}:59")) {
                return label.asText();
            }
        }
        Assert.fail("No hour range in the open date: " + state);
        return "";
    }

    public JsonNode waitForPagerButtons() {
        return new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> {
                    JsonNode node = listSnapshot();
                    return node.path("earlier").path("present").asBoolean()
                            && node.path("later").path("present").asBoolean()
                            ? node
                            : null;
                });
    }

    public static void assertPagerButton(JsonNode button, String word, boolean disabled) {
        Assert.assertTrue(button.path("present").asBoolean(), word + " should be in the open date");
        Assert.assertEquals(button.path("disabled").asBoolean(), disabled, word + " disabled state: " + button);
        Assert.assertEquals(button.path("lines").asInt(), 1, word + " should stay on one line: " + button);
    }

    public JsonNode timeslotStyle(String slotId) {
        return json.citizenJson(
                "(function(){var id=__args[0]==null?'':String(__args[0]);var slots=cssAll('.timeslot');var target=null;"
                        + "for(var i=0;i<slots.length;i++){if(id&&slots[i].id===id){target=slots[i];break;}"
                        + "if(!id&&(slots[i].getAttribute('variant')||'')==='primary'){target=slots[i];break;}}"
                        + "if(!target)return {found:false,id:id};"
                        + "var inner=target.shadowRoot&&target.shadowRoot.querySelector('button');"
                        + "var innerSt=inner?getComputedStyle(inner):null;var hostSt=getComputedStyle(target);"
                        + "return {found:true,id:target.id||'',variant:isPrimary(target)?'primary':'secondary',"
                        + "background:innerSt?innerSt.backgroundColor:hostSt.backgroundColor,"
                        + "color:innerSt?innerSt.color:hostSt.color,"
                        + "hostBackground:hostSt.backgroundColor,hostColor:hostSt.color};})()",
                slotId == null ? "" : slotId);
    }

    public void waitUntilCalendarSettled(int officeId, boolean expectSlots) {
        long deadline = System.currentTimeMillis() + Math.max(30, defaultWaitSeconds) * 1000L;
        while (System.currentTimeMillis() < deadline) {
            if (!deepMucSpinnerVisible()) {
                boolean slots = deepTimeslotPresentForProvider(officeId);
                boolean callout = shadow.shadowDomContainsText(NO_APPOINTMENT_CALLOUT);
                boolean genericError = genericApiErrorCalloutVisible();
                if (expectSlots && slots && !genericError) {
                    return;
                }
                if (!expectSlots && callout && !slots) {
                    return;
                }
                // Generic error is a settled failure state; let the caller re-fetch.
                if (expectSlots && genericError && !slots) {
                    return;
                }
            }
            CitizenViewWaits.sleepQuiet(400L);
        }
    }

    private boolean genericApiErrorCalloutVisible() {
        return shadow.shadowDomContainsText(GENERIC_API_ERROR_CALLOUT);
    }

    public static boolean timeslotLooksWhiteOnBlue(JsonNode slot) {
        String background = slot.path("background").asText() + " " + slot.path("hostBackground").asText();
        String color = slot.path("color").asText() + " " + slot.path("hostColor").asText();
        boolean blue = background.contains("0, 90, 159") || background.contains("0,90,159");
        boolean white = color.contains("255, 255, 255") || color.contains("255,255,255");
        return blue && white;
    }

    /**
     * The Termin step fetches days and slots again after a stepper click. The first wait uses the
     * same budget as the initial calendar load. A spinner that is still up gets one more wait.
     */
    public void waitForSlotsAfterReturningToTermin() {
        int timeout = slotBookingWaitTimeoutSeconds();
        for (int attempt = 1; attempt <= 2; attempt++) {
            try {
                waitUntilAppointmentSlotsReady(timeout);
                return;
            } catch (Exception e) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: slots not ready before another timeslot (attempt {}): {}",
                                attempt,
                                e.toString());
            }
        }
    }

    /**
     * Opens the next bookable day on the citizen calendar. Später only moves within the open day,
     * so an empty evening grid uses the calendar's next-day control instead.
     */
    public boolean openNextCalendarDayAndWaitForSlots() {
        if (!clickNextBookableCalendarDay()) {
            return false;
        }
        CitizenViewWaits.sleepQuiet(1200L);
        // Shard load makes a multi-office day fetch take longer than 45s. Waiting
        // only 45s and then opening another day drops the response that is about to arrive.
        waitUntilAppointmentSlotsReadyQuiet(slotBookingWaitTimeoutSeconds());
        if (deepMucSpinnerVisible()) {
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: next calendar day still loading after {}s; not paging further",
                            slotBookingWaitTimeoutSeconds());
            return false;
        }
        return true;
    }

    /**
     * A visible MucSpinner is an in-flight available-calendar request, not an empty day.
     *
     * @return false when that request is still running after the full slot wait
     */
    private boolean finishInFlightCalendarLoad() {
        if (!deepMucSpinnerVisible()) {
            return true;
        }
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: calendar still loading; waiting out the in-flight request");
        waitUntilAppointmentSlotsReadyQuiet(slotBookingWaitTimeoutSeconds());
        if (!deepMucSpinnerVisible()) {
            return true;
        }
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: calendar request still in flight after {}s; not opening another day",
                        slotBookingWaitTimeoutSeconds());
        return false;
    }

    /**
     * ZMSKVR-88 / ZMSKVR-472: land on the single-seat Passkalender day (V43, day after V19 range)
     * so each UI grid time has only one internet seat behind it.
     */
    public void selectSingleSeatDayAfterV19RangeAndWaitForSlots() {
        context.set();
        java.time.LocalDate target = zms.ataf.helpers.BerlinTime.singleSeatDayAfterV19RuppertstrasseRange();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: select single-seat Passkalender day {} (after V19 range)", target);
        for (int attempt = 0; attempt < 16; attempt++) {
            java.time.LocalDate shown = readSelectedCalendarDayFromSlots();
            if (target.equals(shown)) {
                ScenarioLogManager.getLogger()
                        .info("zmscitizenview: calendar is on single-seat day {}", shown);
                return;
            }
            if (shown != null && shown.isAfter(target)) {
                Assert.fail(
                        "zmscitizenview: calendar day "
                                + shown
                                + " is after single-seat day "
                                + target
                                + " without landing on it");
            }
            if (!openNextCalendarDayAndWaitForSlots()) {
                Assert.fail(
                        "zmscitizenview: could not open next calendar day while seeking single-seat day "
                                + target
                                + " (last shown="
                                + shown
                                + ")");
            }
        }
        Assert.fail("zmscitizenview: did not reach single-seat day " + target + " within 16 day moves");
    }

    /**
     * Infer the open calendar day from any timeslot button id ({@code …-timeslot-{epoch}}).
     *
     * @return Berlin local date, or null when no slot id is present yet
     */
    public java.time.LocalDate readSelectedCalendarDayFromSlots() {
        Object raw =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(
                                "function walk(root,visit){if(!root||!root.querySelectorAll)return;"
                                        + "var nodes=root.querySelectorAll('*');"
                                        + "for(var i=0;i<nodes.length;i++){visit(nodes[i]);"
                                        + "if(nodes[i].shadowRoot)walk(nodes[i].shadowRoot,visit);}}"
                                        + "var found=null;"
                                        + "walk(document,function(el){"
                                        + "if(found||!el.id)return;"
                                        + "var m=String(el.id).match(/-timeslot-(\\d+)$/);"
                                        + "if(m)found=m[1];"
                                        + "});"
                                        + "return found;");
        if (raw == null) {
            return null;
        }
        try {
            long epoch = Long.parseLong(String.valueOf(raw));
            return java.time.Instant.ofEpochSecond(epoch)
                    .atZone(zms.ataf.helpers.BerlinTime.ZONE)
                    .toLocalDate();
        } catch (NumberFormatException e) {
            return null;
        }
    }

    /**
     * Jump-in must open the earliest bookable day of the selected office (ZMSKVR-730), not an
     * earlier day that only exists at another Feuerwache.
     */
    public void assertSelectedCalendarDayIsBerlinDaysFromToday(int daysFromToday) {
        context.set();
        java.time.LocalDate expected =
                java.time.LocalDate.now(zms.ataf.helpers.BerlinTime.ZONE).plusDays(daysFromToday);
        long deadline = System.currentTimeMillis() + Math.max(30, defaultWaitSeconds) * 1000L;
        java.time.LocalDate actual = null;
        while (System.currentTimeMillis() < deadline) {
            if (!deepMucSpinnerVisible()) {
                actual = readSelectedCalendarDayFromSlots();
                if (expected.equals(actual)) {
                    ScenarioLogManager.getLogger()
                            .info(
                                    "zmscitizenview: selected calendar day {} matches Berlin today+{}",
                                    actual,
                                    daysFromToday);
                    return;
                }
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        Assert.assertEquals(
                actual,
                expected,
                "Jump-in calendar day must be Berlin today+"
                        + daysFromToday
                        + " for the selected office");
    }

    public boolean clickNextBookableCalendarDay() {
        context.set();
        String script =
                "function walk(root, visit){"
                        + "if(!root||!root.querySelectorAll)return false;"
                        + "var nodes=root.querySelectorAll('*');"
                        + "for(var i=0;i<nodes.length;i++){"
                        + "if(visit(nodes[i]))return true;"
                        + "if(nodes[i].shadowRoot&&walk(nodes[i].shadowRoot,visit))return true;"
                        + "}"
                        + "return false;"
                        + "}"
                        + "function enabled(btn){"
                        + "return btn&&!btn.disabled&&btn.getAttribute('aria-disabled')!=='true';"
                        + "}"
                        + "var wrap=null;"
                        + "walk(document,function(el){"
                        + "if(el.matches&&el.matches('.muc-calendar-wrap')){wrap=el;return true;}"
                        + "return false;"
                        + "});"
                        + "if(!wrap)return false;"
                        + "var days=[];"
                        + "walk(wrap,function(el){"
                        + "if(el.classList&&el.classList.contains('muc-calendar-item')&&el.getAttribute('role')==='button')days.push(el);"
                        + "return false;"
                        + "});"
                        + "function tileSelected(tile){"
                        + "if(!tile)return false;"
                        + "if(tile.getAttribute('aria-selected')==='true'||tile.getAttribute('aria-current')==='date')return true;"
                        + "var cls=tile.className||'';"
                        + "return cls.indexOf('selected')>=0;"
                        + "}"
                        + "var selectedDay=-1;"
                        + "for(var d=0;d<days.length;d++){"
                        + "if(tileSelected(days[d]))selectedDay=d;"
                        + "}"
                        + "if(selectedDay>=0){"
                        + "for(var n=selectedDay+1;n<days.length;n++){"
                        + "var tile=days[n];"
                        + "if(tile.getAttribute('aria-disabled')==='true'||tile.classList.contains('disabled-tile')||tile.classList.contains('off-month'))continue;"
                        + "var dayLabel=(tile.textContent||'').replace(/\\s+/g,' ').trim();"
                        + "if(!/^\\d{1,2}$/.test(dayLabel))continue;"
                        + "tile.click();"
                        + "return true;"
                        + "}"
                        + "}"
                        + "function isNextMonth(el){"
                        + "var useEl=el.querySelector('use');"
                        + "var href=(useEl&&(useEl.getAttribute('href')||useEl.getAttribute('xlink:href')))||'';"
                        + "if(href.indexOf('chevron-right')>=0)return true;"
                        + "var label=((el.getAttribute('aria-label')||'')+' '+(el.textContent||'')).replace(/\\s+/g,' ').trim();"
                        + "return label.indexOf('Nächster Monat')>=0||label.indexOf('Next month')>=0||label==='Später';"
                        + "}"
                        + "var clicked=false;"
                        + "walk(wrap,function(el){"
                        + "if(clicked||el.tagName!=='BUTTON'||!enabled(el))return false;"
                        + "if(!isNextMonth(el))return false;"
                        + "el.click();"
                        + "clicked=true;"
                        + "return true;"
                        + "});"
                        + "if(clicked)return true;"
                        + "var buttons=[];"
                        + "walk(wrap,function(el){"
                        + "if(el.tagName==='BUTTON')buttons.push(el);"
                        + "return false;"
                        + "});"
                        + "var selected=-1;"
                        + "for(var i=0;i<buttons.length;i++){"
                        + "var b=buttons[i];"
                        + "var marked=b.getAttribute('aria-pressed')==='true'||b.getAttribute('aria-selected')==='true'"
                        + "||b.className.indexOf('selected')>=0;"
                        + "if(marked)selected=i;"
                        + "}"
                        + "if(selected<0)return false;"
                        + "for(var j=selected+1;j<buttons.length;j++){"
                        + "var day=buttons[j];"
                        + "if(!enabled(day))continue;"
                        + "var label=(day.textContent||'').replace(/\\s+/g,' ').trim();"
                        + "if(!/^\\d{1,2}$/.test(label))continue;"
                        + "day.click();"
                        + "return true;"
                        + "}"
                        + "return false;";
        Object clicked = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script);
        if (Boolean.TRUE.equals(clicked)) {
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: opened the next calendar day");
        }
        return Boolean.TRUE.equals(clicked);
    }

    /** Max wait for slot grid + spinner (calendar / office load). */
    public int slotBookingWaitTimeoutSeconds() {
        return Math.max(defaultWaitSeconds, 90);
    }

    /** @return false when the current calendar view has no highlightable slot for this office */
    public boolean highlightPreferredTimeslotForOfficeOrAbsent(int officeId, String skippedTimestamps) {
        return highlightPreferredTimeslotForOfficeOrAbsent(officeId, skippedTimestamps, 60);
    }

    /**
     * @param minLeadMinutes prefer slots at least this far ahead (fallback remains ≥5 minutes)
     * @return false when the current calendar view has no highlightable slot for this office
     */
    public boolean highlightPreferredTimeslotForOfficeOrAbsent(
            int officeId, String skippedTimestamps, int minLeadMinutes) {
        context.set();
        int leadMinutes = Math.max(5, minLeadMinutes);
        String scrollSlotHighlight = CitizenViewScripts.buildScrollSlotHighlightScript();
        ScenarioLogManager.getLogger().info(
                "zmscitizenview: highlight preferred slot (≥{}min ahead, else ≥5min ahead) office {} skip [{}]",
                leadMinutes,
                officeId,
                skippedTimestamps);
        boolean highlighted = false;
        int dayMoves = 0;
        int leadSeconds = leadMinutes * 60;
        for (int attempt = 1; attempt <= 12 && !highlighted; attempt++) {
            if (contactStepReached()) {
                return false;
            }
            try {
                highlighted =
                        Boolean.TRUE.equals(
                                ((JavascriptExecutor) DriverUtil.getDriver())
                                        .executeScript(
                                                scrollSlotHighlight, officeId, skippedTimestamps, leadSeconds));
            } catch (Exception e) {
                ScenarioLogManager.getLogger()
                        .warn("zmscitizenview: highlight script attempt {} failed: {}", attempt, e.toString());
            }
            if (highlighted) {
                break;
            }
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: no timeslot for provider {} in current view (attempt {}); try Später",
                            officeId,
                            attempt);
            if (deepMucSpinnerVisible()) {
                if (!finishInFlightCalendarLoad()) {
                    break;
                }
                continue;
            }
            if (clickCitizenViewLaterOnceIfAvailable()) {
                CitizenViewWaits.sleepQuiet(1200L);
                waitUntilAppointmentSlotsReadyQuiet(Math.min(45, slotBookingWaitTimeoutSeconds()));
                continue;
            }
            if (dayMoves >= 6 || !openNextCalendarDayAndWaitForSlots()) {
                break;
            }
            dayMoves++;
        }
        if (!highlighted) {
            return false;
        }
        CitizenViewWaits.sleepQuiet(200L);
        scrollTimeSlotGridIntoViewForScreenshots();
        CitizenViewWaits.sleepQuiet(250L);
        return true;
    }

    /**
     * Clicks the stored slot. Returns false when the slot is gone, so the reserve loop can skip it
     * and try the next timestamp instead of failing the 15s re-highlight wait.
     */
    public boolean clickHighlightedTimeslotSelectionOrGiveUp() {
        context.set();
        ScenarioLogManager.getLogger().info("zmscitizenview: click highlighted timeslot");
        JavascriptExecutor js = (JavascriptExecutor) DriverUtil.getDriver();
        int officeId = resolveStoredSlotOfficeId(js);
        if (officeId <= 0) {
            ScenarioLogManager.getLogger()
                    .warn("zmscitizenview: highlight step must run first (missing window.__zmsCitizenViewSlotOfficeId)");
            return false;
        }

        boolean selected = false;
        for (int attempt = 1; attempt <= 3 && !selected; attempt++) {
            if (attempt > 1) {
                ScenarioLogManager.getLogger()
                        .warn("zmscitizenview: slot selection not registered; retry click attempt {}", attempt);
                try {
                    new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(15))
                            .until(
                                    d ->
                                            Boolean.TRUE.equals(
                                                    ((JavascriptExecutor) d)
                                                            .executeScript(CitizenViewScripts.buildScrollSlotHighlightScript(), officeId)));
                } catch (TimeoutException e) {
                    ScenarioLogManager.getLogger()
                            .info(
                                    "zmscitizenview: re-highlight found no slot for office {}; trying the next available slot",
                                    officeId);
                    return false;
                }
                CitizenViewWaits.sleepQuiet(250L);
            }
            if (!performStoredTimeslotClick(js)) {
                ScenarioLogManager.getLogger()
                        .info("zmscitizenview: could not click highlighted timeslot (attempt {})", attempt);
                return false;
            }
            selected = waitForSlotSelectionVisible(officeId, attempt == 1 ? 12 : 20);
        }
        if (selected) {
            CitizenViewWaits.sleepQuiet(400L);
        }
        return selected;
    }

    public static int resolveStoredSlotOfficeId(JavascriptExecutor js) {
        Object officeIdObj = js.executeScript("return window.__zmsCitizenViewSlotOfficeId;");
        if (officeIdObj instanceof Number number) {
            return number.intValue();
        }
        return 0;
    }

    public boolean performStoredTimeslotClick(JavascriptExecutor js) {
        if (Boolean.TRUE.equals(js.executeScript(CitizenViewScripts.CLICK_STORED_TIMESLOT_SCRIPT))) {
            return true;
        }
        Object sid = js.executeScript("return window.__zmsCitizenViewSlotId||'';");
        if (sid instanceof String slotId && !slotId.isEmpty()) {
            return shadow.deepClick("#" + slotId);
        }
        return false;
    }

    /**
     * True when a timeslot for {@code officeId} shows primary (selected) styling or the selected-appointment callout
     * is visible — i.e. Vue received {@code selectTimeSlot}.
     */
    public boolean isSlotSelectionVisibleForOffice(int officeId) {
        if (isTimeslotPrimarySelectedForOffice(officeId)) {
            return true;
        }
        String providerSelector = "#provider-" + officeId;
        return (shadow.shadowDomContainsText("Ausgewählter Termin") || shadow.shadowDomContainsText("Selected Appointment"))
                && shadow.deepElementExists(providerSelector);
    }

    /** {@code muc-button} with {@code data-variant="primary"} for {@code provider-{officeId}-timeslot-*}. */
    public boolean isTimeslotPrimarySelectedForOffice(int officeId) {
        context.set();
        String script =
                "var oid=String(arguments[0]);"
                        + "var prefix='provider-'+oid+'-timeslot-';"
                        + "function isPrimaryHost(n){"
                        + " if(!n||!n.id||n.id.indexOf(prefix)!==0)return false;"
                        + " if(n.getAttribute&&n.getAttribute('data-variant')==='primary')return true;"
                        + " if(n.shadowRoot){"
                        + "  var b=n.shadowRoot.querySelector('button.m-button--primary,[data-variant=primary]');"
                        + "  if(b)return true;"
                        + " }"
                        + " return false;"
                        + "}"
                        + "function walk(root){"
                        + " if(!root)return false;"
                        + " var hosts=root.querySelectorAll('[id^=\"'+prefix+'\"]');"
                        + " for(var i=0;i<hosts.length;i++){if(isPrimaryHost(hosts[i]))return true;}"
                        + " var all=root.querySelectorAll('*');"
                        + " for(var j=0;j<all.length;j++){"
                        + "  if(all[j].shadowRoot&&walk(all[j].shadowRoot))return true;"
                        + " }"
                        + " return false;"
                        + "}"
                        + "return walk(document.body);";
        Object o = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, officeId);
        return Boolean.TRUE.equals(o);
    }

    public boolean waitForSlotSelectionVisible(int officeId, int timeoutSeconds) {
        try {
            new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(timeoutSeconds))
                    .pollingEvery(Duration.ofMillis(500))
                    .until(d -> isSlotSelectionVisibleForOffice(officeId));
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: slot selection registered for office {}", officeId);
            return true;
        } catch (TimeoutException e) {
            return false;
        }
    }

    /**
     * Kontakt step is up: heading, voluntary-login box, or the Vorname field.
     * A slow reserve paints this page without a taken-slot error.
     */
    public boolean contactStepReached() {
        return shadow.shadowDomContainsText("Kontaktdaten")
                || shadow.shadowDomContainsText("Freiwillige Anmeldung")
                || shadow.deepElementExists("#firstname");
    }

    public boolean selectedAppointmentCalloutVisible() {
        return shadow.visibleTextContains("Ausgewählter Termin") || shadow.visibleTextContains("Selected Appointment");
    }

    /**
     * Firefox can land on Kontaktdaten before the callout assert. A leftover callout node must not fail the
     * scenario; the caller continues on the contact form and must not click Weiter again.
     */
    public boolean stopBecauseContactStepIsVisible(int officeId) {
        if (!contactStepReached()) {
            return false;
        }
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: Kontakt step visible for office {}; slot callout wait stopped", officeId);
        return true;
    }

    /** ZMSKVR-1553 / ZMSKVR-1500: reschedule Weiter can land on Übersicht before the callout assert. */
    public boolean stopBecauseRebookingOverview(int officeId) {
        if (!rebookingOverviewReached()) {
            return false;
        }
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: rebooking Übersicht visible for office {}; slot callout wait stopped",
                        officeId);
        return true;
    }

    /**
     * Umbuchen Übersicht: Verschieben abbrechen without Kontakt — and not still on Termin.
     * During rebooking the slot callout already shows Verschieben abbrechen next to Weiter;
     * treating that alone as Übersicht made reserve Weiter pass while stuck on Ausgewählter Termin.
     */
    public boolean rebookingOverviewReached() {
        return shadow.visibleTextContains("Verschieben abbrechen")
                && !shadow.deepElementExists("#firstname")
                && !selectedAppointmentCalloutVisible();
    }

    /**
     * Clicks Weiter when it is enabled. If the rebook reserve is already in flight, Weiter stays
     * disabled until update-appointment finishes and this returns without a second click.
     */
    private void clickWeiterForReserve() {
        long deadline = System.currentTimeMillis() + 20_000L;
        while (System.currentTimeMillis() < deadline) {
            if (rebookingOverviewReached() || contactStepReached() || shadow.visibleTextContains("Termin verschieben")) {
                ScenarioLogManager.getLogger()
                        .info("zmscitizenview: reserve already left the slot step; not clicking Weiter");
                return;
            }
            if (shadow.clickButtonContaining("Weiter")) {
                return;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: Weiter stayed disabled; waiting for the in-flight reserve to finish");
    }

    public void finishReserveOnContactStep() {
        waitForReserveToSettle();
        page.trySetBookingProcessFromPage();
        // Teaser / ICS must use the reserved process time, not the highlight id.
        page.syncRememberedAppointmentTimeFromBookingProcess();
    }

    public ReserveOutcome waitForReserveOutcome() {
        // A missed click settles in 25s. A rebook reserve stays on a disabled Weiter until
        // reserve-appointment copies the email and returns 406, which took ~30s on a full shard.
        // Clicking again at 25s clears that callout the moment it paints.
        captchaExpirySeenAt = 0L;
        long start = System.currentTimeMillis();
        long idleDeadline = start + 25_000L;
        long hardDeadline = start + 75_000L;
        while (System.currentTimeMillis() < hardDeadline) {
            ReserveOutcome outcome = currentReserveOutcome();
            if (outcome != null) {
                return outcome;
            }
            long now = System.currentTimeMillis();
            if (reserveWeiterDisabled()) {
                idleDeadline = Math.min(hardDeadline, now + 25_000L);
            } else if (now >= idleDeadline) {
                break;
            }
            CitizenViewWaits.sleepQuiet(400L);
        }
        return unfinishedReserveOutcome();
    }

    /**
     * Longer poll for a reschedule whose update keeps Weiter disabled after the first wait.
     * Keep under captcha JWT TTL (CAPTCHA_TOKEN_TTL=300) when retries stack.
     */
    public ReserveOutcome waitForReserveOutcome(int timeoutSeconds) {
        captchaExpirySeenAt = 0L;
        long deadline = System.currentTimeMillis() + timeoutSeconds * 1000L;
        while (System.currentTimeMillis() < deadline) {
            ReserveOutcome outcome = currentReserveOutcome();
            if (outcome != null) {
                return outcome;
            }
            CitizenViewWaits.sleepQuiet(400L);
        }
        return unfinishedReserveOutcome();
    }

    private ReserveOutcome unfinishedReserveOutcome() {
        ReserveOutcome outcome = currentReserveOutcome();
        if (outcome != null) {
            return outcome;
        }
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: reserve did not reach Kontaktdaten and did not report a taken slot");
        return ReserveOutcome.UNFINISHED;
    }

    /**
     * True when reserve-appointment already stored this slot's process. The expiry callout can
     * paint in the same second, before Kontaktdaten is in the DOM.
     */
    private boolean reserveForCurrentSlotLanded() {
        page.trySetBookingProcessFromPage();
        ThinnedProcess booked = CitizenApiSteps.getBookingProcess();
        if (booked == null || booked.getTimestamp() == null) {
            return false;
        }
        long slot = readStoredSlotTimestamp();
        return slot > 0 && booked.getTimestamp().longValue() == slot;
    }

    /**
     * @return the painted reserve result, or null while Weiter is still in flight or the page has not settled
     */
    private ReserveOutcome currentReserveOutcome() {
        if (rebookingOverviewReached()) {
            return ReserveOutcome.REBOOKING_OVERVIEW;
        }
        if (contactStepReached() || shadow.visibleTextContains("Termin verschieben")) {
            return ReserveOutcome.CONTACT;
        }
        if (shadow.shadowDomContainsText("Zu viele Anfragen")
                || shadow.shadowDomContainsText("maximale Anzahl an Anfragen")) {
            return ReserveOutcome.RATE_LIMITED;
        }
        if (shadow.shadowDomContainsText("Ihre Sitzung ist abgelaufen.")) {
            // The reserve response and the captcha-expiry callout can land together.
            // The appointment is already stored for this slot; Kontakt paints just after.
            if (reserveForCurrentSlotLanded()) {
                captchaExpirySeenAt = 0L;
                return null;
            }
            if (captchaExpirySeenAt == 0L) {
                captchaExpirySeenAt = System.currentTimeMillis();
            }
            if (System.currentTimeMillis() - captchaExpirySeenAt < 12_000L) {
                return null;
            }
            return ReserveOutcome.CAPTCHA_EXPIRED;
        }
        captchaExpirySeenAt = 0L;
        if (shadow.shadowDomContainsText(CitizenViewPage.DE_TOO_MANY_APPOINTMENTS_HEADER)) {
            return ReserveOutcome.MAIL_LIMIT;
        }
        if (shadow.shadowDomContainsText("Ihr gewählter Termin ist nicht mehr verfügbar.")
                || shadow.shadowDomContainsText("Ein unbekannter Fehler ist aufgetreten.")
                || shadow.shadowDomContainsText(CitizenViewPage.DE_APPOINTMENT_NOT_AVAILABLE_HEADER)) {
            return ReserveOutcome.SLOT_TAKEN;
        }
        return null;
    }

    /** True while the Termin Weiter button is disabled because reserve-appointment is in flight. */
    private boolean reserveWeiterDisabled() {
        Object disabled =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(
                                "function norm(s){return (s||'').replace(/\\s+/g,' ').trim();}"
                                        + "function isOff(el){if(!el)return false;"
                                        + "if(el.disabled||(el.hasAttribute&&el.hasAttribute('disabled')))return true;"
                                        + "if(el.getAttribute&&el.getAttribute('aria-disabled')==='true')return true;"
                                        + "var inner=el.shadowRoot&&el.shadowRoot.querySelector('button');"
                                        + "return !!(inner&&(inner.disabled||inner.hasAttribute('disabled')"
                                        + "||inner.getAttribute('aria-disabled')==='true'));}"
                                        + "function walk(n){if(!n)return null;"
                                        + "var tag=(n.tagName||'').toUpperCase();"
                                        + "if((tag==='BUTTON'||tag==='MUC-BUTTON')&&norm(n.textContent).indexOf('Weiter')>=0"
                                        + "&&norm(n.textContent).indexOf('Zurück')<0)return isOff(n);"
                                        + "if(n.shadowRoot){var s=walk(n.shadowRoot);if(s!==null)return s;}"
                                        + "var c=n.children;if(c)for(var i=0;i<c.length;i++){var r=walk(c[i]);if(r!==null)return r;}"
                                        + "return null;}"
                                        + "return walk(document.body)===true;");
        return Boolean.TRUE.equals(disabled);
    }

    /**
     * Provisional remember from the highlight id until {@link #finishReserveOnContactStep()} replaces it
     * with the reserved process timestamp.
     */
    public void keepReservedSlot(Long timestamp) {
        if (timestamp != null && timestamp > 0) {
            slotState.rememberedAppointmentEpoch = timestamp;
        }
    }

    public long readStoredSlotTimestamp() {
        Object slotId =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript("return window.__zmsCitizenViewSlotId || '';");
        if (slotId == null) {
            return 0L;
        }
        String id = String.valueOf(slotId);
        int marker = id.lastIndexOf("-timeslot-");
        if (marker < 0) {
            return 0L;
        }
        try {
            return Long.parseLong(id.substring(marker + "-timeslot-".length()));
        } catch (NumberFormatException e) {
            return 0L;
        }
    }

    /**
     * After reserve-Weiter: give the reserve API time to persist so update-appointment (Kontakt submit) does not get
     * 404 appointmentNotFound.
     * <p>
     * Update payload comes from: (1) {@code processId}/{@code authKey}/{@code scope} from the reserve response
     * (stored in {@code appointment.value}); (2) contact fields from the form’s Vue state ({@code customerData}),
     * copied onto {@code appointment} in {@code nextUpdateAppointment} before POST. If the backend returns 404
     * despite a 200 reserve, increase this delay or check backend persistence (e.g. commit/replication).
     */
    public void waitForReserveToSettle() {
        try {
            Thread.sleep(4500L);
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
        }
        ScenarioLogManager.getLogger().info("zmscitizenview: reserve settle delay done");
    }

}
