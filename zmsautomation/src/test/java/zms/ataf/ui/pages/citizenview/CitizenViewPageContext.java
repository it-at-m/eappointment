package zms.ataf.ui.pages.citizenview;

import java.time.Duration;
import java.util.Objects;

import org.openqa.selenium.JavascriptExecutor;
import org.openqa.selenium.TimeoutException;
import org.openqa.selenium.remote.RemoteWebDriver;
import org.openqa.selenium.support.ui.WebDriverWait;

import ataf.core.context.TestExecutionContext;
import ataf.core.data.Environment;
import ataf.core.data.System;
import ataf.core.logging.ScenarioLogManager;
import ataf.core.properties.TestProperties;
import ataf.core.utils.RunnerUtils;
import ataf.web.controls.FrameControls;
import ataf.web.controls.WindowControls;
import ataf.web.model.WindowType;
import ataf.web.pages.Context;
import ataf.web.utils.DriverUtil;

public class CitizenViewPageContext extends Context {

    public static final String NAME = "zmscitizenview";
    public static final String TITLE = "Terminvereinbarung Bürgeransicht Webcomponent";
    /** Firefox can report the previous document title for a moment after a same-tab jump-in. */
    private static final int TITLE_SETTLE_SECONDS = 15;
    /**
     * Firefox has aborted a jump-in at 30s while the Vite page was still loading, then left the
     * shell half painted. Give that first load longer, and reload if the combination step never appears.
     */
    private static final int JUMP_IN_PAGE_LOAD_SECONDS = 90;
    private static final int JUMP_IN_LOAD_ATTEMPTS = 3;

    private WindowType windowType;
    public String lastCitizenViewUrl;
    /** Keycloak username last assigned for Bürger-Login; Meine Termine re-login reuses it. */
    public String lastCitizenLoginUsername;

    CitizenViewPageContext(RemoteWebDriver driver) {
        super(driver);
    }

    public void navigateToPage() {
        String citizenViewUrl;
        if (RunnerUtils.isJiraBasedTestExecution()) {
            citizenViewUrl = Objects.requireNonNull(Environment.contains(TestExecutionContext.get().ENVIRONMENT))
                    .getSystemUrl("zmscitizenview");
        } else {
            citizenViewUrl = Objects.requireNonNull(
                    Environment.contains(TestProperties.getProperty("test.execution.test.environment", true)
                            .map(String.class::cast)
                            .orElse("")))
                    .getSystemUrl("zmscitizenview");
        }

        lastCitizenViewUrl = citizenViewUrl;
        windowType = new WindowType(NAME, new System(NAME, citizenViewUrl));
        try {
            // For the Vite-powered zmscitizenview dev server we don't enforce a full
            // page-load; if the dev client keeps the page "loading", Selenium may fire a
            // TimeoutException even though the app is usable. In that case we log and
            // continue, letting the UI assertions verify the page instead.
            DRIVER.navigate().to(citizenViewUrl);
        } catch (TimeoutException e) {
            ScenarioLogManager.getLogger().warn(
                    "Navigation to zmscitizenview timed out in WebDriver, continuing to UI assertions anyway.", e);
        }
        WindowControls.updateWindowList(DriverUtil.getDriver(), windowType);
        FrameControls.setCurrentFrame(FrameControls.DEFAULT_CONTENT);

        // Give the webcomponent a brief moment to bootstrap before we start
        // asserting on its DOM state.
        try {
            Thread.sleep(3000L);
        } catch (InterruptedException ie) {
            Thread.currentThread().interrupt();
        }
    }

    /**
     * Opens zmscitizenview on a service-only jump-in ({@code #/services/{id}}). Lands on the
     * combination step with that service selected.
     */
    public void navigateWithJumpInService(String serviceId) {
        navigateWithJumpInRoute("#/services/" + serviceId);
    }

    /**
     * Opens zmscitizenview on the jump-in route: service and location preselected; UI shows the
     * service combination (quantity) step, not the service finder.
     */
    public void navigateWithJumpIn(String serviceId, String locationId) {
        navigateWithJumpIn(serviceId, locationId, false);
    }

    /**
     * Jump-in with {@code ?exclusiveLocation=1} (ZMSKVR-852): only the preselected Ort is offered.
     */
    public void navigateWithExclusiveJumpIn(String serviceId, String locationId) {
        navigateWithJumpIn(serviceId, locationId, true);
    }

    public void navigateWithJumpIn(String serviceId, String locationId, boolean exclusiveLocation) {
        navigateWithJumpInRoute(
                "#/services/" + serviceId + "/locations/" + locationId, exclusiveLocation);
    }

    private void navigateWithJumpInRoute(String route) {
        navigateWithJumpInRoute(route, false);
    }

    private void navigateWithJumpInRoute(String route, boolean exclusiveLocation) {
        String citizenViewUrl;
        if (RunnerUtils.isJiraBasedTestExecution()) {
            citizenViewUrl = Objects.requireNonNull(Environment.contains(TestExecutionContext.get().ENVIRONMENT))
                    .getSystemUrl("zmscitizenview");
        } else {
            citizenViewUrl = Objects.requireNonNull(
                    Environment.contains(TestProperties.getProperty("test.execution.test.environment", true)
                            .map(String.class::cast)
                            .orElse("")))
                    .getSystemUrl("zmscitizenview");
        }
        lastCitizenViewUrl = citizenViewUrl;
        windowType = new WindowType(NAME, new System(NAME, citizenViewUrl));
        int hashIdx = citizenViewUrl.indexOf('#');
        String base = hashIdx >= 0 ? citizenViewUrl.substring(0, hashIdx) : citizenViewUrl;
        // A hash change on the open page does not remount the widget, so a second booking
        // stays on the confirmation of the first. A new query loads the jump-in from scratch.
        boolean alreadyOpen = false;
        try {
            String currentUrl = DRIVER.getCurrentUrl();
            alreadyOpen = currentUrl != null && currentUrl.startsWith(base.split("\\?")[0]);
        } catch (RuntimeException ignored) {
            ScenarioLogManager.getLogger().debug("Jump-in has no current page yet.");
        }
        String jumpInUrl = appendJumpInQuery(base, exclusiveLocation, alreadyOpen) + route;
        boolean settled = false;
        for (int attempt = 1; attempt <= JUMP_IN_LOAD_ATTEMPTS; attempt++) {
            if (attempt > 1) {
                jumpInUrl = appendJumpInQuery(base, exclusiveLocation, true) + route;
                ScenarioLogManager.getLogger().warn(
                        "Jump-in page stayed half blank, reloading {} (attempt {}/{}).",
                        jumpInUrl, attempt, JUMP_IN_LOAD_ATTEMPTS);
            }
            openJumpIn(jumpInUrl);
            // Snapshot the title only after the new document's <title> is in place. A stale
            // title leaves this tab registered under the previous page, and the next
            // assertion then waits for a second window that never opens.
            waitForCitizenViewTitle();
            WindowControls.updateWindowList(DriverUtil.getDriver(), windowType);
            FrameControls.setCurrentFrame(FrameControls.DEFAULT_CONTENT);
            // Vue + offices-and-services fetch: wait until error callout or combination UI is present
            settled = waitJumpInDomSettled();
            if (settled) {
                break;
            }
        }
        ScenarioLogManager.getLogger().info("Jump-in loaded: {}", jumpInUrl);
        rememberAppointmentCredentialsFromLaterResponses();
        if (!settled) {
            ScenarioLogManager.getLogger().warn(
                    "Jump-in DOM still unsettled after {} loads (half-blank risk).", JUMP_IN_LOAD_ATTEMPTS);
        }
    }

    private void openJumpIn(String jumpInUrl) {
        Duration previous = DRIVER.manage().timeouts().getPageLoadTimeout();
        DRIVER.manage().timeouts().pageLoadTimeout(Duration.ofSeconds(JUMP_IN_PAGE_LOAD_SECONDS));
        try {
            DRIVER.navigate().to(jumpInUrl);
        } catch (TimeoutException e) {
            ScenarioLogManager.getLogger().warn("Jump-in navigation timed out, stopping the load.", e);
            try {
                ((JavascriptExecutor) DRIVER).executeScript("window.stop();");
            } catch (RuntimeException ignored) {
                // The browser may already have aborted the load.
            }
        } finally {
            DRIVER.manage().timeouts().pageLoadTimeout(previous);
        }
    }

    /**
     * Query before the hash so {@code zms-appointment.ce.vue} reads {@code exclusiveLocation} from
     * {@code URLSearchParams}. {@code zmsjump} forces a remount when the page is already open.
     */
    private static String appendJumpInQuery(String base, boolean exclusiveLocation, boolean forceRemount) {
        StringBuilder q = new StringBuilder();
        int qIdx = base.indexOf('?');
        String path = qIdx >= 0 ? base.substring(0, qIdx) : base;
        String existing = qIdx >= 0 ? base.substring(qIdx + 1) : "";
        if (!existing.isBlank()) {
            q.append(existing);
        }
        if (forceRemount) {
            if (q.length() > 0) {
                q.append('&');
            }
            q.append("zmsjump=").append(java.lang.System.nanoTime());
        }
        if (exclusiveLocation) {
            if (q.length() > 0) {
                q.append('&');
            }
            q.append("exclusiveLocation=1");
        }
        return q.length() == 0 ? path : path + "?" + q;
    }

    /**
     * Guest bookings keep the auth key in the reserve response, not in localStorage.
     * Record it before the slot is reserved so cancel can free the process.
     *
     * <p>Call the saved fetch with the window as {@code this}. A bare {@code fetch()} from the page
     * has {@code this === undefined}, and Firefox then throws instead of sending the request. The
     * calendar call never reaches the server and the page stays on "kein Termin".
     */
    private void rememberAppointmentCredentialsFromLaterResponses() {
        String script =
                "if(window.__zmsCaptureBookingInstalled)return;"
                        + "window.__zmsCaptureBookingInstalled=true;"
                        + "window.__zmsCapturedBooking=null;"
                        + "function note(text){var data;try{data=JSON.parse(text);}catch(e){return;}"
                        + "var list=[data,data&&data.data,data&&data.appointment];"
                        + "for(var i=0;i<list.length;i++){var body=list[i];"
                        + "if(body&&body.processId&&body.authKey){"
                        + "window.__zmsCapturedBooking=String(body.processId)+'|'+String(body.authKey);}}"
                        + "}"
                        + "var orig=window.fetch;"
                        + "if(typeof orig!=='function')return;"
                        + "var bound=orig.bind(window);"
                        + "window.fetch=function(){return bound.apply(window,arguments).then(function(res){"
                        + "try{res.clone().text().then(note).catch(function(){});}catch(e){}"
                        + "return res;});};";
        try {
            ((JavascriptExecutor) DRIVER).executeScript(script);
        } catch (RuntimeException e) {
            ScenarioLogManager.getLogger().warn("Could not record later appointment responses.", e);
        }
    }

    /**
     * Poll visible shadow DOM until invalid jump-in, Weiter, or the service search appears.
     * A jump-in hides the search block while the preselected service is still loading.
     * That hidden label must not count as settled, or a half-blank page skips the reload.
     */
    boolean waitJumpInDomSettled() {
        String script =
                "function hidden(n){var el=n&&n.nodeType===1?n:n&&n.parentElement;"
                        + "while(el){if(el.hidden)return true;"
                        + "try{var st=getComputedStyle(el);if(st.display==='none'||st.visibility==='hidden')return true;}catch(e){}"
                        + "if(el.parentElement){el=el.parentElement;continue;}"
                        + "var root=el.getRootNode&&el.getRootNode();el=(root&&root.host)?root.host:null;}"
                        + "return false;}"
                        + "function walk(n){var s='';if(!n||hidden(n))return s;"
                        + "if(n.nodeType===3)return n.nodeValue||'';"
                        + "if(n.shadowRoot)s+=walk(n.shadowRoot);var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)s+=walk(c[i]);return s;}"
                        + "var t=walk(document.body);"
                        + "return t.indexOf('Diese Ansicht kann nicht geladen werden')>=0||t.indexOf('This view cannot be loaded')>=0"
                        + "||t.indexOf('Weiter')>=0||t.indexOf('Kombinierbare Leistungen')>=0"
                        + "||t.indexOf('Bürgerservice-Suche')>=0;";
        long deadline = java.lang.System.currentTimeMillis() + 25_000L;
        while (java.lang.System.currentTimeMillis() < deadline) {
            try {
                Object o = ((org.openqa.selenium.JavascriptExecutor) DRIVER).executeScript(script);
                if (Boolean.TRUE.equals(o)) {
                    return true;
                }
            } catch (Exception e) {
                ScenarioLogManager.getLogger().debug("waitJumpInDomSettled: {}", e.toString());
            }
            try {
                Thread.sleep(400L);
            } catch (InterruptedException ie) {
                Thread.currentThread().interrupt();
                return false;
            }
        }
        return false;
    }

    /** A mail link can be the first citizen page. Open it when no window is registered, otherwise switch to the open one. */
    public void openCitizenViewIfNotAlreadyOpen() {
        if (windowType == null) {
            navigateToPage();
        } else {
            set();
        }
    }

    @Override
    public void set() {
        if (onCitizenViewDocument()) {
            // switchToOpenedWindow only considers unknown handles. This tab is already
            // registered, so a stale title burns 3× the explicit wait and still fails.
            waitForCitizenViewTitle();
            if (windowType != null) {
                WindowControls.updateWindowList(DRIVER, windowType);
            }
            return;
        }
        if (!WindowControls.getActiveWindow().getWindowTitle().equals(TITLE)) {
            if (WindowControls.isWindowWithTitleInList(TITLE)) {
                WindowControls.switchToWindow(DRIVER, TITLE);
            } else {
                WindowControls.switchToOpenedWindow(DRIVER, DEFAULT_EXPLICIT_WAIT_TIME, windowType, TITLE);
            }
        }
    }

    private void waitForCitizenViewTitle() {
        try {
            // Appointment detail keeps its own title ("Termin: …"). Waiting out the shell
            // title there costs 15s on every shadow probe and can push a near slot into the past.
            new WebDriverWait(DRIVER, Duration.ofSeconds(TITLE_SETTLE_SECONDS))
                    .until(d -> citizenViewTitleSettled(d.getTitle()));
        } catch (TimeoutException e) {
            ScenarioLogManager.getLogger().warn(
                    "zmscitizenview: document title is \"{}\" (expected \"{}\")",
                    currentDocumentTitle(), TITLE);
        } catch (RuntimeException e) {
            ScenarioLogManager.getLogger().debug(
                    "zmscitizenview: document title not readable: {}", e.toString());
        }
    }

    private boolean onCitizenViewDocument() {
        try {
            String url = DRIVER.getCurrentUrl();
            if (url == null || url.startsWith("about:") || url.startsWith("data:")) {
                return false;
            }
            String base = citizenViewBase();
            if (base != null && url.startsWith(base)) {
                return true;
            }
            return url.contains("buergeransicht");
        } catch (RuntimeException e) {
            return false;
        }
    }

    private String citizenViewBase() {
        String base = lastCitizenViewUrl;
        if (base == null || base.isBlank()) {
            return null;
        }
        int hash = base.indexOf('#');
        if (hash >= 0) {
            base = base.substring(0, hash);
        }
        int query = base.indexOf('?');
        if (query >= 0) {
            base = base.substring(0, query);
        }
        return base;
    }

    private static boolean citizenViewTitleSettled(String title) {
        return TITLE.equals(title) || (title != null && title.startsWith("Termin:"));
    }

    private String currentDocumentTitle() {
        try {
            String title = DRIVER.getTitle();
            return title == null ? "" : title;
        } catch (RuntimeException e) {
            return "";
        }
    }
}
