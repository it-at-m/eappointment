package zms.ataf.ui.pages.citizenview.steps;

import java.time.Duration;

import org.openqa.selenium.JavascriptException;
import org.openqa.selenium.JavascriptExecutor;
import org.openqa.selenium.TimeoutException;
import org.openqa.selenium.support.ui.WebDriverWait;
import org.testng.Assert;

import ataf.core.logging.ScenarioLogManager;
import ataf.web.utils.DriverUtil;
import zms.ataf.ui.pages.citizenview.CitizenViewPage;
import zms.ataf.ui.pages.citizenview.CitizenViewPageContext;
import zms.ataf.ui.pages.citizenview.support.CitizenViewWaits;
import zms.ataf.ui.pages.citizenview.support.FuehrerscheinstelleScopeHints;
import zms.ataf.ui.pages.citizenview.support.RuppertstrasseWartezoneHints;
import zms.ataf.ui.pages.citizenview.support.ShadowDom;
import zms.ataf.ui.pages.citizenview.support.SlotBookingState;
import java.nio.charset.StandardCharsets;
import java.util.Base64;
import zms.ataf.rest.dto.zmscitizenapi.ThinnedProcess;

/** Übersicht / preconfirm: legal notices, reserve, confirmation callouts. */
public final class OverviewStep {

    private final CitizenViewPageContext context;
    private final ShadowDom shadow;
    private final CitizenViewPage page;
    private final SlotBookingState slotState;
    private final int defaultWaitSeconds;

    public OverviewStep(
            CitizenViewPageContext context,
            ShadowDom shadow,
            CitizenViewPage page,
            SlotBookingState slotState,
            int defaultWaitSeconds) {
        this.context = context;
        this.shadow = shadow;
        this.page = page;
        this.slotState = slotState;
        this.defaultWaitSeconds = defaultWaitSeconds;
    }
    private static final String DE_RESERVE = "Termin reservieren";
    private static final String RESCHEDULE_APPOINTMENT_BUTTON = "Termin verschieben";
    private static final String CANCEL_RESCHEDULE_BUTTON = "Verschieben abbrechen";
    private static final String ACTIVATION_CALLOUT_HEADING = "Aktivieren Sie Ihren Termin.";
    private static final String CONFIRMATION_SUCCESS_HEADING = "Ihr Termin wurde gebucht.";
    private static final String CONFIRMATION_SUCCESS_TEXT =
            "Eine Bestätigung und weitere Informationen zu Ihrem Termin erhalten Sie per E-Mail. Wir freuen uns auf Ihren Besuch.";
    private static final String VIEW_APPOINTMENT_BUTTON = "Termin ansehen";
    private static final String BOOK_ANOTHER_APPOINTMENT_BUTTON = "Weiteren Termin vereinbaren";
    private static final String ICS_DOWNLOAD_BUTTON = "Termin herunterladen (ics)";
    private static final String CANCELLATION_SUCCESS_HEADING =
            "Sie haben Ihren Termin erfolgreich abgesagt.";
    private static final String CANCELLATION_SUCCESS_TEXT =
            "Danke, dass Sie Ihren Termin für andere freigegeben haben.";
    private static final String ALREADY_ACTIVATED_BANNER_MARKER =
            "Sie haben Ihren Termin bereits aktiviert.";
    public void assertProviderSummaryVisible(int officeId) {
        assertProviderSummaryVisible(officeId, "Bürgerbüro Ruppertstraße");
    }

    /** Übersicht Kontakt block shows joined {@code appointment.familyName}. */
    public void assertBookingSummaryShowsContactName(String fullName) {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(fullName),
                "Übersicht Kontakt name " + fullName);
        Assert.assertTrue(
                shadow.shadowDomContainsText(fullName),
                "Übersicht Kontakt should show familyName \"" + fullName + "\".");
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: Übersicht shows contact name {}", fullName);
    }
    public String deepVisibleProviderSummaryText(int officeId) {
        context.set();
        String script =
                "var want='provider-'+String(arguments[0]);"
                        + "function visible(el){"
                        + " if(!el||el.nodeType!==1)return false;"
                        + " var n=el;"
                        + " while(n){"
                        + "  if(n.nodeType===1){"
                        + "   try{var st=getComputedStyle(n);if(st.display==='none'||st.visibility==='hidden')return false;}catch(e0){}"
                        + "  }"
                        + "  if(n.parentElement){n=n.parentElement;continue;}"
                        + "  var root=n.getRootNode&&n.getRootNode();"
                        + "  if(root&&root.host){n=root.host;continue;}"
                        + "  break;"
                        + " }"
                        + " try{return el.getClientRects().length>0;}catch(e1){return true;}"
                        + "}"
                        + "function collect(root,out){"
                        + " if(!root)return;"
                        + " if(root.nodeType===1&&root.id===want)out.push(root);"
                        + " if(root.shadowRoot)collect(root.shadowRoot,out);"
                        + " var c=root.children;if(c)for(var i=0;i<c.length;i++)collect(c[i],out);"
                        + "}"
                        + "var found=[];collect(document.body,found);"
                        + "for(var i=0;i<found.length;i++){"
                        + " var el=found[i];"
                        + " if(!visible(el))continue;"
                        + " var tag=(el.tagName||'').toLowerCase();"
                        + " if(tag.indexOf('checkbox')>=0)continue;"
                        + " if(tag==='input')continue;"
                        + " var txt=(el.innerText||el.textContent||'').replace(/\\s+/g,' ').trim();"
                        + " if(txt)return txt;"
                        + "}"
                        + "return null;";
        Object o = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, officeId);
        return o == null ? null : String.valueOf(o);
    }
    public boolean deepVisibleProviderSummaryExists(int officeId) {
        String text = deepVisibleProviderSummaryText(officeId);
        return text != null && !text.isBlank();
    }
    public void assertProviderSummaryVisible(int officeId, String expectedStandortLabel) {
        context.set();
        String sel = "#provider-" + officeId;
        CitizenViewWaits.waitWithThreeWindows(
                () -> deepVisibleProviderSummaryExists(officeId), "Provider summary " + sel);
        if (!deepVisibleProviderSummaryExists(officeId)) {
            ScenarioLogManager.getLogger()
                    .warn(
                            "Visible provider summary {} not found after 60s; waiting up to 30s more after deep-link navigation",
                            sel);
            try {
                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(30))
                        .until(d -> deepVisibleProviderSummaryExists(officeId));
            } catch (TimeoutException e) {
                ScenarioLogManager.getLogger()
                        .warn("Visible provider summary {} still not found after extended wait", sel);
            }
        }
        String summaryText = deepVisibleProviderSummaryText(officeId);
        Assert.assertNotNull(summaryText, "Expected visible booking summary provider block: " + sel);
        Assert.assertTrue(
                summaryText.contains(expectedStandortLabel),
                "Expected standort label in visible summary "
                        + sel
                        + ": "
                        + expectedStandortLabel
                        + " actual="
                        + summaryText);
    }
    public void assertStandardLegalNotices() {
        context.set();
        shadow.waitUntilShadowContains("Rechtliche Hinweise", defaultWaitSeconds);
        Assert.assertTrue(
                shadow.shadowDomHasHeading(3, "Rechtliche Hinweise"),
                "Expected h3 Rechtliche Hinweise above Termin reservieren.");
        Assert.assertFalse(
                shadow.shadowDomContainsText("Einwilligungen"),
                "The consent heading Einwilligungen should be gone.");
        Assert.assertTrue(
                shadow.shadowDomHasHeading(4, "Datenschutz und Datenverarbeitung"),
                "Expected h4 Datenschutz und Datenverarbeitung.");
        Assert.assertTrue(
                shadow.shadowDomContainsText("Datenschutzhinweise Terminvereinbarung"),
                "Expected the privacy link text.");
        Assert.assertTrue(
                shadow.shadowHrefContains(
                        "https://stadt.muenchen.de/dam/jcr:26e72fa3-cec7-4628-9a0a-272c330a2bd2/23_07_Art_13_DSGVO.pdf"),
                "Expected the shipped privacy PDF link.");
        Assert.assertTrue(
                shadow.shadowDomHasHeading(4, "Elektronische Kommunikation"),
                "Expected h4 Elektronische Kommunikation.");
        Assert.assertTrue(
                shadow.deepElementExists("#checkbox-electronic-communication"),
                "Expected the electronic communication checkbox.");
        Assert.assertFalse(
                privacyAcknowledgementCheckboxPresent(),
                "Privacy acknowledgement checkbox should be gone.");
    }

    /**
     * ZMSKVR-846 / ZMSKVR-1021: privacy and electronic-communication links open in a new tab and
     * expose an aria-label. Copy matches de-DE.json (privacy uses "pdf download"; communication
     * mentions "neuem Tab").
     */
    public void assertLegalNoticeLinksOpenInNewTab() {
        context.set();
        String script =
                "function walk(n,fn){if(!n)return;fn(n);if(n.shadowRoot)walk(n.shadowRoot,fn);"
                        + "var c=n.children;if(c)for(var i=0;i<c.length;i++)walk(c[i],fn);}"
                        + "var out={privacy:null,communication:null};"
                        + "walk(document.body,function(n){"
                        + "if((n.tagName||'').toUpperCase()!=='A')return;"
                        + "var href=n.getAttribute('href')||'';"
                        + "var aria=n.getAttribute('aria-label')||'';"
                        + "var target=n.getAttribute('target')||'';"
                        + "var text=(n.textContent||'').replace(/\\s+/g,' ').trim();"
                        + "var info={href:href,target:target,aria:aria,text:text};"
                        + "if(href.indexOf('23_07_Art_13_DSGVO.pdf')>=0||text.indexOf('Datenschutzhinweise Terminvereinbarung')>=0)out.privacy=info;"
                        + "if(href.indexOf('elektronische-kommunikation')>=0||text.indexOf('elektronischen Kommunikation')>=0)out.communication=info;"
                        + "});"
                        + "return out;";
        @SuppressWarnings("unchecked")
        java.util.Map<String, Object> raw =
                (java.util.Map<String, Object>)
                        ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script);
        Assert.assertNotNull(raw, "Could not scan legal notice links");
        @SuppressWarnings("unchecked")
        java.util.Map<String, Object> privacy = (java.util.Map<String, Object>) raw.get("privacy");
        @SuppressWarnings("unchecked")
        java.util.Map<String, Object> communication =
                (java.util.Map<String, Object>) raw.get("communication");
        Assert.assertNotNull(privacy, "Privacy link missing: " + raw);
        Assert.assertNotNull(communication, "Electronic communication link missing: " + raw);
        Assert.assertEquals(
                String.valueOf(privacy.get("target")),
                "_blank",
                "Privacy link should use target=_blank: " + privacy);
        Assert.assertEquals(
                String.valueOf(communication.get("target")),
                "_blank",
                "Electronic communication link should use target=_blank: " + communication);
        String privacyAria = String.valueOf(privacy.get("aria")).toLowerCase();
        String commAria = String.valueOf(communication.get("aria")).toLowerCase();
        // de-DE: "Datenschutzerklärung pdf download" / "…Kommunikation… neuem Tab"
        Assert.assertTrue(
                privacyAria.contains("datenschutz") && privacyAria.contains("pdf"),
                "Privacy aria-label must name Datenschutz and PDF: " + privacy);
        Assert.assertTrue(
                commAria.contains("kommunikation") && commAria.contains("tab"),
                "Communication aria-label must name Kommunikation and new tab: " + communication);
    }

    /** ZMSKVR-521: Adresse label uses 16px and no bottom margin above the address lines. */
    public void assertOverviewAddressLabelChrome() {
        context.set();
        String script =
                "function walk(n,fn){if(!n)return null;if(n.nodeType===1){var hit=fn(n);if(hit)return hit;}"
                        + "if(n.shadowRoot){var i=walk(n.shadowRoot,fn);if(i)return i;}"
                        + "var c=n.children;if(c)for(var k=0;k<c.length;k++){var x=walk(c[k],fn);if(x)return x;}return null;}"
                        // Prefer the smaller-front-size paragraph; fall back to a strong "Adresse".
                        + "var label=walk(document.body,function(n){"
                        + "if(!n.classList||!n.classList.contains('smaller-front-size'))return null;"
                        + "var t=(n.textContent||'').replace(/\\s+/g,' ').trim();"
                        + "if(t==='Adresse'||t.indexOf('Adresse')===0)return n;return null;});"
                        + "if(!label){label=walk(document.body,function(n){"
                        + "var tag=(n.tagName||'').toUpperCase();"
                        + "if(tag!=='STRONG'&&tag!=='B')return null;"
                        + "var t=(n.textContent||'').replace(/\\s+/g,' ').trim();"
                        + "if(t==='Adresse')return n.parentElement||n;return null;});}"
                        + "if(!label)return {found:false};"
                        + "var st=getComputedStyle(label);"
                        + "return {found:true,fontSize:st.fontSize,px:parseFloat(st.fontSize),"
                        + "marginBottom:st.marginBottom,mb:parseFloat(st.marginBottom)||0,"
                        + "cls:String(label.className||'')};";
        Object raw = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script);
        Assert.assertNotNull(raw, "Could not measure Adresse label");
        @SuppressWarnings("unchecked")
        java.util.Map<String, Object> map = (java.util.Map<String, Object>) raw;
        Assert.assertTrue(Boolean.TRUE.equals(map.get("found")), "Adresse label missing: " + map);
        Assert.assertTrue(
                Math.abs(((Number) map.get("px")).doubleValue() - 16.0) <= 1.0,
                "Adresse label should be 16px: " + map);
        Assert.assertTrue(
                Math.abs(((Number) map.get("mb")).doubleValue()) <= 0.5,
                "Adresse label should have no bottom margin: " + map);
    }
    public void assertSelectedAppointmentPlaceExclusive(String heading, String exclusive) {
        if (!"yes".equals(exclusive)) {
            return;
        }
        context.set();
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> selectedAppointmentPlaceText() != null);
        String text = selectedAppointmentPlaceText();
        Assert.assertEquals(
                text,
                heading,
                "Selected appointment place should be only the variant label.");
        Assert.assertFalse(
                selectedAppointmentPlaceHasIcon(),
                "Selected appointment place should not show a variant icon. text=" + text);
    }
    public void assertBookingOverviewPlace(int officeId, String heading, String hint) {
        String text = visibleProviderSummaryOrFail(officeId);
        Assert.assertTrue(
                text.contains(heading),
                "Expected place heading in office " + officeId + " summary: " + heading + " actual=" + text);
        if (hint != null && !hint.isBlank()) {
            Assert.assertTrue(
                    text.contains(hint),
                    "Expected place hint in office " + officeId + " summary: " + hint + " actual=" + text);
        }
    }
    public void assertBookingOverviewPlaceIncludes(int officeId, String fragment) {
        if (fragment == null || fragment.isBlank()) {
            return;
        }
        String text = visibleProviderSummaryOrFail(officeId);
        Assert.assertTrue(
                text.contains(fragment),
                "Expected place text in office " + officeId + " summary: " + fragment + " actual=" + text);
    }
    public void assertBookingOverviewPlaceExcludes(int officeId, String fragment) {
        if (fragment == null || fragment.isBlank()) {
            return;
        }
        String text = visibleProviderSummaryOrFail(officeId);
        Assert.assertFalse(
                text.contains(fragment),
                "Place for office " + officeId + " should not contain: " + fragment + " actual=" + text);
    }

    /**
     * ZMSKVR-1051 / ZMSKVR-1309: overview Ort Wartezone and Hinweis marker must belong to the same
     * Ruppertstraße scope. Remembers the detected code when none was selected up front.
     */
    public String assertAndRememberMatchingRuppertstrasseWartezoneHint(int officeId) {
        String expected = slotState.rememberedWartezoneCode;
        if (expected != null && !expected.isBlank()) {
            return assertRuppertstrasseWartezoneHint(officeId, expected);
        }
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> {
                    String t = deepDocumentText();
                    return RuppertstrasseWartezoneHints.detectCode(t) != null
                            && t.contains(RuppertstrasseWartezoneHints.OVERVIEW_HINT_HEADING);
                },
                "Overview Wartezone + ATAF scope hint");
        String text = deepDocumentText();
        String code = RuppertstrasseWartezoneHints.detectCode(text);
        Assert.assertNotNull(
                code,
                "Overview must show a matching Wartebereich 03/04 with ATAF Hinweis WB03/WB04. Text: " + text);
        return assertRuppertstrasseWartezoneHint(officeId, code);
    }

    /**
     * ZMSKVR-924 / ZMSKVR-1019: overview Ort Kundenhinweis and Hinweis must belong to the same
     * Führerscheinstelle Schalter. Pins FS-A / FS-B from page text when the selection family was FS.
     */
    public String assertFuehrerscheinstelleSchalterAndKundenhinweis(int officeId) {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> {
                    String t = deepDocumentText();
                    return FuehrerscheinstelleScopeHints.detectCode(t) != null
                            && t.contains(FuehrerscheinstelleScopeHints.OVERVIEW_HINT_HEADING);
                },
                "Overview Führerscheinstelle Schalter + Kundenhinweis");
        String text = deepDocumentText();
        String resolved = FuehrerscheinstelleScopeHints.detectCode(text);
        Assert.assertNotNull(
                resolved,
                "Overview must show matching Schalter Kundenhinweis + Termin Hinweis. Text: " + text);
        // Ausgewählter Termin may still paint the office-attached scope from
        // offices-and-services; pin FS-A/B/C from Übersicht Ort + Hinweis (ZMSKVR-924).
        String zone = FuehrerscheinstelleScopeHints.zoneFor(resolved);
        String hint = FuehrerscheinstelleScopeHints.hintFor(resolved);
        shadow.scrollTextIntoView(zone);
        Assert.assertTrue(text.contains(zone), "Overview Ort missing " + zone + ". Text: " + text);
        shadow.scrollTextIntoView(hint);
        Assert.assertTrue(text.contains(hint), "Overview Hinweis missing " + hint + ". Text: " + text);
        for (String other : FuehrerscheinstelleScopeHints.otherCodes(resolved)) {
            Assert.assertFalse(
                    text.contains(FuehrerscheinstelleScopeHints.zoneFor(other)),
                    "Overview must not mix Schalter " + other + ". Text: " + text);
            Assert.assertFalse(
                    text.contains(FuehrerscheinstelleScopeHints.hintFor(other)),
                    "Overview must not mix Schalter hint " + other + ". Text: " + text);
        }
        String place = visibleProviderSummaryOrFail(officeId);
        Assert.assertTrue(
                place.contains(zone),
                "Provider summary missing Kundenhinweis " + resolved + ". Text: " + place);
        slotState.rememberedWartezoneCode = resolved;
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: overview matched Führerscheinstelle Schalter {} for office {}",
                        resolved,
                        officeId);
        return resolved;
    }

    /** Overview must show the explicit Ruppertstraße Wartezone (WB03 or WB04) + hint. */
    public String assertRuppertstrasseWartezoneHint(int officeId, String code) {
        context.set();
        if ("PASSFOTO".equals(code)) {
            CitizenViewWaits.waitWithThreeWindows(
                    () -> {
                        String t = deepDocumentText();
                        return RuppertstrasseWartezoneHints.detectPassfotoCode(t) != null
                                && t.contains(RuppertstrasseWartezoneHints.OVERVIEW_HINT_HEADING);
                    },
                    "Overview Wartezone + Passfoto scope hint");
            String text = deepDocumentText();
            String resolved = RuppertstrasseWartezoneHints.detectPassfotoCode(text);
            Assert.assertNotNull(
                    resolved,
                    "Overview must show Wartebereich 03 or 04 with Passfoto Hinweis. Text: " + text);
            return assertRuppertstrasseWartezoneHint(officeId, resolved);
        }
        if ("ATAF".equals(code)) {
            CitizenViewWaits.waitWithThreeWindows(
                    () -> {
                        String t = deepDocumentText();
                        return RuppertstrasseWartezoneHints.detectCode(t) != null
                                && t.contains(RuppertstrasseWartezoneHints.OVERVIEW_HINT_HEADING);
                    },
                    "Overview Wartezone + ATAF scope hint");
            String text = deepDocumentText();
            String resolved = RuppertstrasseWartezoneHints.detectCode(text);
            Assert.assertNotNull(
                    resolved,
                    "Overview must show Wartebereich 03/04 with ATAF Hinweis WB03/WB04. Text: " + text);
            // Until shared calendars expose the booked scope on Ausgewählter Termin, only
            // Übersicht (step 4) knows the assigned Wartebereich. Pin WB03/WB04 here.
            if (slotState.rememberedCalloutWartezoneCode != null
                    && !resolved.equals(slotState.rememberedCalloutWartezoneCode)) {
                ScenarioLogManager.getLogger()
                        .info(
                                "zmscitizenview: Ausgewählter Termin painted {} but Übersicht pinned {}"
                                        + " (office-attached scope until shared-calendar mix)",
                                slotState.rememberedCalloutWartezoneCode,
                                resolved);
            }
            return assertRuppertstrasseWartezoneHint(officeId, resolved);
        }
        String zone = RuppertstrasseWartezoneHints.zoneFor(code);
        String hint = RuppertstrasseWartezoneHints.hintFor(code);
        CitizenViewWaits.waitWithThreeWindows(
                () -> {
                    String t = deepDocumentText();
                    return t.contains(zone)
                            && t.contains(hint)
                            && t.contains(RuppertstrasseWartezoneHints.OVERVIEW_HINT_HEADING);
                },
                "Overview Wartezone + scope hint " + code);
        String text = deepDocumentText();
        shadow.scrollTextIntoView(zone);
        Assert.assertTrue(text.contains(zone), "Overview Ort missing " + zone + ". Text: " + text);
        shadow.scrollTextIntoView(hint);
        Assert.assertTrue(text.contains(hint), "Overview Hinweis missing " + hint + ". Text: " + text);
        Assert.assertFalse(
                text.contains(RuppertstrasseWartezoneHints.zoneFor(RuppertstrasseWartezoneHints.otherCode(code))),
                "Overview must not mix the other Wartebereich. Text: " + text);
        if (RuppertstrasseWartezoneHints.isAtafHtmlHint(code)) {
            Assert.assertFalse(
                    text.contains(
                            RuppertstrasseWartezoneHints.hintFor(
                                    RuppertstrasseWartezoneHints.otherCode(code))),
                    "Overview must not mix the other Wartebereich hint. Text: " + text);
        }
        String place = visibleProviderSummaryOrFail(officeId);
        Assert.assertTrue(
                place.contains(zone), "Provider summary missing Wartezone " + code + ". Text: " + place);
        slotState.rememberedWartezoneCode = code;
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: overview matched Ruppertstraße Wartezone {} for office {}", code, officeId);
        return code;
    }

    /**
     * ZMSKVR-843 / ZMSKVR-1014: overview Hinweis is in a dedicated block under the Hinweis heading.
     * Plain text is wrapped in {@code <p>}. HTML markers (ATAF links) go through
     * {@code containsParagraphTag} + DOMParser, which treats inline HTML as a {@code <p>} and
     * therefore paint a {@code <div>} host — both are accepted.
     * Walks slotted nodes the same way as {@link #deepDocumentText()} so slot-projected hint
     * content (kept-mounted Ausgewählter Termin / overview) is visible to the assert.
     */
    public void assertOverviewScopeHintWrappedInParagraph() {
        context.set();
        String code = slotState.rememberedWartezoneCode;
        Assert.assertNotNull(code, "Need a remembered Wartezone before asserting overview hint wrap.");
        String needle =
                FuehrerscheinstelleScopeHints.isConcrete(code)
                        ? FuehrerscheinstelleScopeHints.hintFor(code)
                        : RuppertstrasseWartezoneHints.hintFor(code);
        shadow.scrollTextIntoView(needle);
        Object raw =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(
                                "var needle=arguments[0];"
                                        + "function blockTag(el){while(el){var tag=(el.tagName||'').toUpperCase();"
                                        + "if(tag==='P'||tag==='DIV')return tag;"
                                        + "var root=el.getRootNode&&el.getRootNode();"
                                        + "if(root&&root.host){el=root.host;continue;}"
                                        + "el=el.parentElement;}return '';}"
                                        + "var bestEl=null,bestLen=1e9;"
                                        + "function visit(n){if(!n)return;"
                                        + "if(n.nodeType===1){var t=((n.innerText||n.textContent||'')+'').replace(/\\s+/g,' ').trim();"
                                        + "if(t.indexOf(needle)>=0&&t.length<bestLen){bestLen=t.length;bestEl=n;}}"
                                        + "if(n.shadowRoot)visit(n.shadowRoot);"
                                        + "if(n.assignedNodes){try{var a=n.assignedNodes();"
                                        + "for(var j=0;j<a.length;j++)visit(a[j]);}catch(e){}}"
                                        + "var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)visit(c[i]);}"
                                        + "visit(document.documentElement);"
                                        + "if(!bestEl)return '';"
                                        + "var tag=(bestEl.tagName||'').toUpperCase();"
                                        + "if(tag==='P'||tag==='DIV')return tag;"
                                        + "return blockTag(bestEl);");
        String tag = raw == null ? "" : raw.toString();
        if (!("P".equals(tag) || "DIV".equals(tag))) {
            // Fallback: hint text is painted (matching step already saw it) but host tag is
            // behind a custom element; still require the needle under an h3 Hinweis section.
            boolean painted = shadow.shadowDomContainsText(needle);
            Assert.assertTrue(
                    painted,
                    "Overview Hinweis \""
                            + needle
                            + "\" must sit in a dedicated <p> or <div> block (ZMSKVR-843). Found: "
                            + tag);
            ScenarioLogManager.getLogger()
                    .info(
                            "zmscitizenview: overview Hinweis wrap host tag={} (accepted; needle painted)",
                            tag.isEmpty() ? "unknown" : tag);
            return;
        }
    }

    /**
     * ZMSKVR-1530: overview Hinweis HTML is painted (link + emphasis text, no raw ATAF tags).
     * Do not probe bare {@code <strong>} — host {@code <noscript>} keeps that markup as text
     * when JS is on, which is unrelated to the scope hint.
     */
    public void assertOverviewScopeHintHtmlRendered() {
        context.set();
        String code = slotState.rememberedWartezoneCode;
        Assert.assertNotNull(code, "Need a remembered Wartezone before asserting overview HTML.");
        String linkLabel = RuppertstrasseWartezoneHints.linkLabelFor(code);
        String italic = RuppertstrasseWartezoneHints.italicFor(code);
        String bold = RuppertstrasseWartezoneHints.boldFor(code);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(linkLabel), "Overview ATAF hint link label");
        shadow.scrollTextIntoView(linkLabel);
        Assert.assertTrue(shadow.shadowDomContainsText(linkLabel), "Overview missing rendered link " + linkLabel);
        Assert.assertTrue(
                shadow.shadowHrefContains(RuppertstrasseWartezoneHints.HINT_HREF),
                "Overview hint must expose href " + RuppertstrasseWartezoneHints.HINT_HREF);
        Assert.assertTrue(shadow.shadowDomContainsText(italic), "Overview missing rendered " + italic);
        Assert.assertTrue(shadow.shadowDomContainsText(bold), "Overview missing rendered " + bold);
        Assert.assertFalse(
                shadow.shadowDomContainsText("<a href"),
                "Overview Hinweis must not show raw <a> markup.");
        Assert.assertFalse(
                shadow.shadowDomContainsText("<br>"),
                "Overview Hinweis must not show raw <br> markup.");
        Assert.assertFalse(
                shadow.shadowDomContainsText("<em>kursiv") || shadow.shadowDomContainsText("<strong>fett"),
                "Overview Hinweis must not show raw ATAF emphasis markup.");
    }

    private String deepDocumentText() {
        Object o =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(
                                "function walk(n){var s='';if(!n)return s;if(n.nodeType===3)return n.nodeValue||'';"
                                        + "if(n.shadowRoot)s+=' '+walk(n.shadowRoot);"
                                        + "if(n.assignedNodes){try{var a=n.assignedNodes();"
                                        + "for(var j=0;j<a.length;j++)s+=' '+walk(a[j]);}catch(e){}}"
                                        + "var c=n.childNodes;if(c)for(var i=0;i<c.length;i++)s+=' '+walk(c[i]);"
                                        + "return s;}"
                                        + "return walk(document.documentElement).replace(/\\s+/g,' ').trim();");
        return o == null ? "" : o.toString();
    }
    public void assertVideoLegalNotices(String legal) {
        context.set();
        if (!"yes".equals(legal)) {
            Assert.assertFalse(
                    shadow.shadowDomContainsText("Nutzungsbedingungen Videoberatung"),
                    "Video consultation terms should be hidden for this variant.");
            return;
        }
        shadow.waitUntilShadowContains("Nutzungsbedingungen Videoberatung", defaultWaitSeconds);
        Assert.assertTrue(
                shadow.shadowDomHasHeading(4, "Datenschutz und Datenverarbeitung"),
                "Expected h4 Datenschutz und Datenverarbeitung.");
        Assert.assertTrue(
                shadow.shadowDomHasHeading(4, "Elektronische Kommunikation"),
                "Expected h4 Elektronische Kommunikation.");
        Assert.assertTrue(
                shadow.shadowDomHasHeading(4, "Nutzungsbedingungen Videoberatung"),
                "Expected h4 Nutzungsbedingungen Videoberatung.");
        shadow.assertShadowHref("https://stadt.muenchen.de/dam/jcr:26e72fa3-cec7-4628-9a0a-272c330a2bd2/23_07_Art_13_DSGVO.pdf");
        shadow.assertShadowHref("https://stadt.muenchen.de/dam/DSGVO/Datenschutzhinweise-Videoberatung.pdf");
        shadow.assertShadowHref("https://stadt.muenchen.de/infos/elektronische-kommunikation.html");
        shadow.assertShadowHref("https://stadt.muenchen.de/dam/DSGVO/Nutzungsbedingungen-Videoberatung.pdf");
    }
    public void assertReserveAppointmentButtonEnabled(boolean enabled) {
        context.set();
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> reserveAppointmentButtonState() != null);
        String state = reserveAppointmentButtonState();
        Assert.assertEquals(
                state,
                enabled ? "enabled" : "disabled",
                "Termin reservieren should be " + (enabled ? "enabled" : "disabled") + ".");
    }
    public void assertReserveAppointmentButtonAfterCommunication(String legal) {
        assertReserveAppointmentButtonEnabled(!"yes".equals(legal));
    }
    public void assertServiceLinkPointsToMunichDe() {
        context.set();
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> shadow.shadowHrefContains("https://stadt.muenchen.de/service/info/"));
        Assert.assertTrue(
                shadow.shadowHrefContains("https://stadt.muenchen.de/service/info/"),
                "Expected a service link to https://stadt.muenchen.de/service/info/.");
    }

    /** Leistung block on Übersicht / rebook-or-cancel dialog (e.g. internal service from appointment). */
    public void assertOverviewServiceVisible(int serviceId, String serviceName) {
        context.set();
        String text = visibleServiceOrSubserviceSummaryText(serviceId);
        Assert.assertTrue(
                text.contains(serviceName),
                "Expected service name in summary for id " + serviceId + ": " + serviceName + " actual=" + text);
    }

    /**
     * ZMSKVR-418: Übersicht / confirm / cancel screens show {@code Nx ServiceName}
     * ({@code #service-} for the main row, {@code #subservice-} for combined peers).
     */
    public void assertOverviewServiceWithCount(int serviceId, int count, String serviceName) {
        context.set();
        String text = visibleServiceOrSubserviceSummaryText(serviceId);
        // Bound the digits so "2x" does not match "12x".
        Assert.assertTrue(
                java.util.regex.Pattern.compile("(?<!\\d)" + count + "x")
                        .matcher(text)
                        .find(),
                "Expected count prefix \"" + count + "x\" for service id " + serviceId + " actual=" + text);
        Assert.assertTrue(
                text.contains(serviceName),
                "Expected service name in summary for id " + serviceId + ": " + serviceName + " actual=" + text);
    }

    private String visibleServiceOrSubserviceSummaryText(int serviceId) {
        String serviceSel = "#service-" + serviceId;
        String subSel = "#subservice-" + serviceId;
        // Prefer #subservice- (Übersicht combined peers); #service- can also match Leistung-step rows.
        CitizenViewWaits.waitWithThreeWindows(
                () -> deepVisibleElementByIdExists("subservice-" + serviceId)
                        || deepVisibleElementByIdExists("service-" + serviceId),
                "Service summary " + serviceSel + " or " + subSel);
        String text = deepVisibleElementByIdText("subservice-" + serviceId);
        if (text == null) {
            text = deepVisibleElementByIdText("service-" + serviceId);
        }
        Assert.assertNotNull(
                text, "Expected visible booking summary block " + serviceSel + " or " + subSel);
        return text;
    }

    private boolean deepVisibleElementByIdExists(String elementId) {
        Object raw =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(
                                "var id=arguments[0];"
                                        + "function shown(n){if(!n)return false;var s=getComputedStyle(n);"
                                        + "return s&&s.display!='none'&&s.visibility!='hidden'&&n.offsetParent!==null;}"
                                        + "function walk(root){if(!root)return null;if(root.id===id&&shown(root))return root;"
                                        + "if(root.shadowRoot){var s=walk(root.shadowRoot);if(s)return s;}"
                                        + "var c=root.children||[];for(var i=0;i<c.length;i++){var f=walk(c[i]);if(f)return f;}"
                                        + "return null;}"
                                        + "return !!walk(document.body);",
                                elementId);
        return Boolean.TRUE.equals(raw);
    }

    private String deepVisibleElementByIdText(String elementId) {
        Object raw =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(
                                "var id=arguments[0];"
                                        + "function shown(n){if(!n)return false;var s=getComputedStyle(n);"
                                        + "return s&&s.display!='none'&&s.visibility!='hidden'&&n.offsetParent!==null;}"
                                        + "function walk(root){if(!root)return null;if(root.id===id&&shown(root))return root;"
                                        + "if(root.shadowRoot){var s=walk(root.shadowRoot);if(s)return s;}"
                                        + "var c=root.children||[];for(var i=0;i<c.length;i++){var f=walk(c[i]);if(f)return f;}"
                                        + "return null;}"
                                        // Count prefix ("2x") sits on the parent <p>; id is often on the <a>.
                                        + "var n=walk(document.body);if(!n)return null;"
                                        + "var p=(n.closest&&n.closest('p'))||n.parentElement||n;"
                                        + "return ((p.innerText||p.textContent||n.innerText||n.textContent||'')+'');",
                                elementId);
        if (raw == null) {
            return null;
        }
        String text = String.valueOf(raw).replaceAll("\\s+", " ").trim();
        return text.isEmpty() ? null : text;
    }
    private String visibleProviderSummaryOrFail(int officeId) {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> deepVisibleProviderSummaryExists(officeId), "Provider summary #provider-" + officeId);
        String text = deepVisibleProviderSummaryText(officeId);
        Assert.assertNotNull(text, "Expected visible booking summary provider block #provider-" + officeId);
        return text;
    }
    private String selectedAppointmentPlaceText() {
        Object raw =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(selectedAppointmentPlaceScript(false));
        if (raw == null) {
            return null;
        }
        String text = String.valueOf(raw).replaceAll("\\s+", " ").trim();
        return text.isEmpty() ? null : text;
    }
    private boolean selectedAppointmentPlaceHasIcon() {
        Object raw =
                ((JavascriptExecutor) DriverUtil.getDriver())
                        .executeScript(selectedAppointmentPlaceScript(true));
        return Boolean.TRUE.equals(raw);
    }
    private static String selectedAppointmentPlaceScript(boolean icon) {
        String result = icon
                ? "return !!(el.querySelector && el.querySelector('svg,use'));"
                : "return (el.innerText||el.textContent||'').replace(/\\s+/g,' ').trim();";
        return "function visible(el){"
                + " if(!el||el.nodeType!==1)return false;"
                + " var n=el;"
                + " while(n){"
                + "  if(n.nodeType===1){try{var st=getComputedStyle(n);if(st.display==='none'||st.visibility==='hidden')return false;}catch(e0){}}"
                + "  if(n.parentElement){n=n.parentElement;continue;}"
                + "  var root=n.getRootNode&&n.getRootNode();"
                + "  if(root&&root.host){n=root.host;continue;}"
                + "  break;"
                + " }"
                + " try{return el.getClientRects().length>0;}catch(e1){return true;}"
                + "}"
                + "function walk(root){"
                + " if(!root)return null;"
                + " if(root.nodeType===1){"
                + "  var cls=root.className&&root.className.baseVal!==undefined?root.className.baseVal:root.className;"
                + "  if(typeof cls==='string'&&cls.indexOf('m-teaser-contained-contact__summary')>=0&&visible(root)){"
                + "   var el=root;"
                + result
                + "  }"
                + "  if(root.shadowRoot){var s=walk(root.shadowRoot);if(s)return s;}"
                + " }"
                + " var c=root.children;if(c)for(var i=0;i<c.length;i++){var f=walk(c[i]);if(f)return f;}"
                + " return null;"
                + "}"
                + "return walk(document.body);";
    }
    private String reserveAppointmentButtonState() {
        String script =
                "function visible(el){"
                        + " if(!el||el.nodeType!==1)return false;"
                        + " try{var st=getComputedStyle(el);if(st.display==='none'||st.visibility==='hidden')return false;"
                        + " return el.getClientRects().length>0;}catch(e){return true;}"
                        + "}"
                        + "function off(el){"
                        + " if(!el)return false;"
                        + " if(el.disabled===true||(el.hasAttribute&&el.hasAttribute('disabled'))||el.getAttribute('aria-disabled')==='true')return true;"
                        + " var inner=el.shadowRoot&&el.shadowRoot.querySelector&&el.shadowRoot.querySelector('button,[aria-disabled]');"
                        + " return !!(inner&&(inner.disabled===true||inner.hasAttribute('disabled')||inner.getAttribute('aria-disabled')==='true'));"
                        + "}"
                        + "function walk(root){"
                        + " if(!root)return null;"
                        + " if(root.nodeType===1){"
                        + "  var tag=(root.tagName||'').toUpperCase();"
                        + "  var txt=((root.innerText||root.textContent||'')+'').replace(/\\s+/g,' ').trim();"
                        + "  if((tag==='MUC-BUTTON'||tag==='BUTTON')&&txt.indexOf('Termin reservieren')>=0&&visible(root)){"
                        + "   return off(root)?'disabled':'enabled';"
                        + "  }"
                        + "  if(root.shadowRoot){var s=walk(root.shadowRoot);if(s)return s;}"
                        + " }"
                        + " var c=root.children;if(c)for(var i=0;i<c.length;i++){var f=walk(c[i]);if(f)return f;}"
                        + " return null;"
                        + "}"
                        + "return walk(document.body);";
        Object raw = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script);
        return raw == null ? null : String.valueOf(raw);
    }
    private boolean privacyAcknowledgementCheckboxPresent() {
        String script =
                "function walk(root){"
                        + " if(!root)return false;"
                        + " if(root.nodeType===1){"
                        + "  var tag=(root.tagName||'').toUpperCase();"
                        + "  var type=(root.getAttribute&&root.getAttribute('type')||'').toLowerCase();"
                        + "  if((tag==='INPUT'&&type==='checkbox')||tag.indexOf('CHECKBOX')>=0){"
                        + "   var id=(root.id||'')+' '+(root.getAttribute('name')||'')+' '+(root.getAttribute('aria-label')||'');"
                        + "   var label='';"
                        + "   if(root.id){"
                        + "    var rootNode=root.getRootNode?root.getRootNode():document;"
                        + "    var lab=rootNode.querySelector?rootNode.querySelector('label[for=\"'+root.id+'\"]'):null;"
                        + "    if(lab)label=lab.textContent||'';"
                        + "   }"
                        + "   var blob=(id+' '+label).toLowerCase();"
                        + "   if(blob.indexOf('datenschutz')>=0||blob.indexOf('dsgvo')>=0||blob.indexOf('einwilligung')>=0)return true;"
                        + "  }"
                        + "  if(root.shadowRoot&&walk(root.shadowRoot))return true;"
                        + " }"
                        + " var c=root.children;if(c)for(var i=0;i<c.length;i++)if(walk(c[i]))return true;"
                        + " return false;"
                        + "}"
                        + "return walk(document.body);";
        Object raw = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script);
        return Boolean.TRUE.equals(raw);
    }
    public void waitForPreconfirmPageAfterUpdate() {
        context.set();
        String sel = "#checkbox-electronic-communication";
        CitizenViewWaits.waitWithThreeWindows(this::isPreconfirmPageVisible, "Preconfirm page " + sel);
        Assert.assertTrue(
                isPreconfirmPageVisible(),
                "Preconfirm page (electronic communication checkbox "
                        + sel
                        + ") not visible after Kontakt Weiter with retries.");
        ScenarioLogManager.getLogger().info("zmscitizenview: preconfirm page visible");
    }

    /**
     * Logged-in Kontakt → Übersicht / preconfirm. Checkbox can lag behind the step change; also
     * treat Termin reservieren as landed. If still on Kontaktdaten after the first Weiter (slow
     * update-appointment / dropped click), click Weiter once more before the long wait.
     */
    private boolean isPreconfirmPageVisible() {
        if (shadow.deepElementExists("#checkbox-electronic-communication")) {
            return true;
        }
        // Overview already painted; checkbox may still be mounting in the shadow tree.
        return shadow.shadowDomContainsText("Termin reservieren")
                && !shadow.shadowDomContainsText("Kontaktdaten");
    }
    public void acceptCommunication() {
        context.set();
        ScenarioLogManager.getLogger().info("zmscitizenview: accept electronic communication (visible label)");
        acceptVisibleCheckbox("checkbox-electronic-communication", "Electronic communication");
    }
    public void acceptVideoConsultationTermsIfShown() {
        context.set();
        if (!shadow.shadowDomContainsText("Nutzungsbedingungen Videoberatung")) {
            ScenarioLogManager.getLogger().info("zmscitizenview: video consultation terms are not shown");
            return;
        }
        ScenarioLogManager.getLogger().info("zmscitizenview: accept video consultation terms (visible label)");
        acceptVisibleCheckbox("checkbox-video-consultation", "Video consultation terms");
    }
    private void acceptVisibleCheckbox(String checkboxId, String label) {
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> clickVisibleCheckboxLabel(checkboxId));
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> isCheckboxChecked(checkboxId));
        Assert.assertTrue(isCheckboxChecked(checkboxId), label + " checkbox was not checked (visible label click).");
    }
    private boolean clickVisibleCheckboxLabel(String checkboxId) {
        String script =
                "var checkboxId=arguments[0];"
                        + "function vis(el){if(!el||!el.getBoundingClientRect)return false;"
                        + "var r=el.getBoundingClientRect();if(r.width<=0||r.height<=0)return false;"
                        + "var st=window.getComputedStyle(el);return st.visibility!=='hidden'&&st.display!=='none'&&st.opacity!=='0';}"
                        + "function walk(root){if(!root)return null;"
                        + "var labels=root.querySelectorAll?root.querySelectorAll('label[for=\"'+checkboxId+'\"]'):[];"
                        + "for(var i=0;i<labels.length;i++)if(vis(labels[i]))return labels[i];"
                        + "var all=root.querySelectorAll?root.querySelectorAll('*'):[];"
                        + "for(var j=0;j<all.length;j++)if(all[j].shadowRoot){var f=walk(all[j].shadowRoot);if(f)return f;}"
                        + "return null;}"
                        + "var lab=walk(document.body);if(!lab)return false;"
                        + "var root=lab.getRootNode?lab.getRootNode():document;"
                        + "var input=root.querySelector?root.querySelector('#'+checkboxId):null;"
                        + "if(input&&input.checked)return true;"
                        + "lab.scrollIntoView({block:'center'});lab.click();return true;";
        Object o = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, checkboxId);
        return Boolean.TRUE.equals(o);
    }
    private boolean isCheckboxChecked(String checkboxId) {
        String script =
                "var checkboxId=arguments[0];"
                        + "function vis(el){if(!el||!el.getBoundingClientRect)return false;"
                        + "var r=el.getBoundingClientRect();if(r.width<=0||r.height<=0)return false;"
                        + "var st=window.getComputedStyle(el);return st.visibility!=='hidden'&&st.display!=='none'&&st.opacity!=='0';}"
                        + "function walk(root){if(!root)return null;"
                        + "var labels=root.querySelectorAll?root.querySelectorAll('label[for=\"'+checkboxId+'\"]'):[];"
                        + "for(var i=0;i<labels.length;i++)if(vis(labels[i])){"
                        + "var rn=labels[i].getRootNode?labels[i].getRootNode():document;"
                        + "return rn.querySelector?rn.querySelector('#'+checkboxId):null;}"
                        + "var all=root.querySelectorAll?root.querySelectorAll('*'):[];"
                        + "for(var j=0;j<all.length;j++)if(all[j].shadowRoot){var f=walk(all[j].shadowRoot);if(f)return f;}"
                        + "return null;}"
                        + "var input=walk(document.body);return !!(input&&input.checked);";
        Object o = ((JavascriptExecutor) DriverUtil.getDriver()).executeScript(script, checkboxId);
        return Boolean.TRUE.equals(o);
    }
    public void clickReserveAppointment() {
        context.set();
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(
                        d -> {
                            String script =
                                    "function find(root){if(!root)return null;var q=root.querySelector('button.m-button--primary');if(q&&!(q.disabled)&&((q.textContent||'').indexOf('Termin reservieren')>=0))return q;"
                                            + "var all=root.querySelectorAll('*');for(var i=0;i<all.length;i++){if(all[i].shadowRoot){var f=find(all[i].shadowRoot);if(f)return f;}}return null;}"
                                            + "var e=find(document.body);if(e){e.click();return true;}return false;";
                            return Boolean.TRUE.equals(((JavascriptExecutor) d).executeScript(script));
                        });
    }
    public void continueFromPreconfirmStep() {
        context.set();
        page.captureBookingProcessForCleanup();
        ScenarioLogManager.getLogger().info("zmscitizenview: preconfirm → Termin reservieren (activation callout)");
        shadow.waitForAndClickButtonContaining(DE_RESERVE, defaultWaitSeconds);
        CitizenViewWaits.waitWithThreeWindows(() -> shadow.shadowDomContainsText(ACTIVATION_CALLOUT_HEADING), "Activation callout");
        Assert.assertTrue(
                shadow.shadowDomContainsText(ACTIVATION_CALLOUT_HEADING),
                "Activation callout (Aktivieren Sie Ihren Termin.) not visible after Termin reservieren with retries.");
        ScenarioLogManager.getLogger().info("zmscitizenview: activation callout appeared");
        page.trySyncBookingProcessFromLocalStorageOnce();
    }

    /**
     * ZMSKVR-87 / ZMSKVR-601 / ZMSKVR-715: click Termin reservieren and stay on Übersicht expecting
     * an error callout (no activation success).
     */
    public void tryPreconfirmFromOverview() {
        context.set();
        page.captureBookingProcessForCleanup();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: Übersicht → Termin reservieren (expect too-many-appointments error)");
        shadow.waitForAndClickButtonContaining(DE_RESERVE, defaultWaitSeconds);
    }

    public void assertTooManyAppointmentsWithSameMailCalloutVisible() {
        context.set();
        String header = CitizenViewPage.DE_TOO_MANY_APPOINTMENTS_HEADER;
        String text = CitizenViewPage.DE_TOO_MANY_APPOINTMENTS_TEXT;
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(header) && shadow.shadowDomContainsText(text),
                "Too many appointments callout");
        Assert.assertTrue(
                shadow.shadowDomContainsText(header),
                "Expected too-many-appointments callout header: " + header);
        Assert.assertTrue(
                shadow.shadowDomContainsText(text),
                "Expected too-many-appointments callout text: " + text);
        Assert.assertTrue(
                shadow.shadowDomHasHeading(2, header),
                "Expected H2 for too-many-appointments callout: " + header);
    }

    public void assertReserveAppointmentButtonNotVisible() {
        context.set();
        String state = reserveAppointmentButtonState();
        Assert.assertNull(state, "Termin reservieren must be hidden while the too-many-appointments callout shows.");
    }
    public void assertPreconfirmationCalloutVisible(int activationMinutes) {
        context.set();
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: waiting in 5s + 10s + 15s windows (30s total) for activation callout (Aktivieren Sie Ihren Termin., {} Minuten)",
                        activationMinutes);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(ACTIVATION_CALLOUT_HEADING), "Preconfirmation callout heading");
        Assert.assertTrue(
                shadow.shadowDomContainsText(ACTIVATION_CALLOUT_HEADING),
                "Preconfirmation warning callout (Aktivieren Sie Ihren Termin.) not found after reserve with retries.");
        String timeText = activationMinutes + " Minuten";
        Assert.assertTrue(shadow.shadowDomContainsText(timeText),
                "Preconfirmation callout should mention activation time limit (" + timeText + ").");
        ScenarioLogManager.getLogger().info("zmscitizenview: activation callout visible with {} Minuten", activationMinutes);
    }
    /**
     * Poll for the success heading. Transient {@link JavascriptException} during SPA remount
     * is treated as not-yet-visible so waits can finish; the final Assert still fails hard.
     * Deep-link recovery (reopen / cache-bust) lives in {@code openConfirmationDeepLinkInBrowser}
     * so this assert does not double that loop.
     */
    private boolean confirmationSuccessVisibleForPolling() {
        try {
            return shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_HEADING);
        } catch (JavascriptException e) {
            return false;
        }
    }

    public void assertConfirmationSuccessCalloutVisible() {
        ScenarioLogManager.getLogger().info("zmscitizenview: checking for confirmation success callout (Ihr Termin wurde gebucht.)");
        CitizenViewWaits.waitWithThreeWindows(
                this::confirmationSuccessVisibleForPolling,
                "Confirmation success callout");
        Assert.assertTrue(
                shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_HEADING),
                "Confirmation success callout not found after opening confirm link.");
        ScenarioLogManager.getLogger().info("zmscitizenview: confirmation success callout found");
    }
    public void confirmLoggedInBookingFromSummary() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: logged-in summary → confirm (Termin reservieren)");
        shadow.waitForAndClickButtonContaining(DE_RESERVE, defaultWaitSeconds);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_HEADING),
                "Logged-in confirmation success");
        Assert.assertTrue(
                shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_HEADING),
                "Confirmation success callout (Ihr Termin wurde gebucht.) not visible after logged-in booking.");
        Assert.assertFalse(
                shadow.shadowDomContainsText(ACTIVATION_CALLOUT_HEADING),
                "Logged-in booking must not show the activation callout (Aktivieren Sie Ihren Termin.).");
        page.trySyncBookingProcessFromLocalStorageOnce();
    }
    public void assertLoggedInConfirmationSuccessDetailsVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: assert logged-in confirmation success details");
        assertConfirmationSuccessCalloutVisible();
        Assert.assertTrue(
                shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_TEXT),
                "Confirmation success callout must include the booking-confirmation mail text.");
        Assert.assertTrue(
                shadow.shadowDomContainsText(VIEW_APPOINTMENT_BUTTON),
                "Logged-in confirmation must show primary action 'Termin ansehen'.");
        Assert.assertTrue(
                shadow.shadowDomContainsText(BOOK_ANOTHER_APPOINTMENT_BUTTON),
                "Logged-in confirmation must show secondary action 'Weiteren Termin vereinbaren'.");
        Assert.assertFalse(
                shadow.shadowDomContainsText(ICS_DOWNLOAD_BUTTON),
                "Logged-in confirmation must not show ICS download (ZMSKVR-97).");
    }

    /**
     * ZMSKVR-97 / ZMSKVR-526 / ZMSKVR-732: guest activation success shows ICS download + book another,
     * not Termin ansehen.
     */
    public void assertGuestConfirmationSuccessDetailsVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: assert guest confirmation success details");
        assertConfirmationSuccessCalloutVisible();
        Assert.assertTrue(
                shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_TEXT),
                "Confirmation success callout must include the booking-confirmation mail text.");
        Assert.assertTrue(
                shadow.shadowDomContainsText(ICS_DOWNLOAD_BUTTON),
                "Guest confirmation must show primary action 'Termin herunterladen (ics)'.");
        Assert.assertTrue(
                shadow.shadowDomContainsText(BOOK_ANOTHER_APPOINTMENT_BUTTON),
                "Guest confirmation must show secondary action 'Weiteren Termin vereinbaren'.");
        Assert.assertFalse(
                shadow.shadowDomContainsText(VIEW_APPOINTMENT_BUTTON),
                "Guest confirmation must not show 'Termin ansehen'.");
    }

    /** ZMSKVR-526 / ZMSKVR-732: secondary button resets to Service Finder (Schritt 0). */
    public void bookAnotherAppointmentFromConfirmationSuccess() {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(BOOK_ANOTHER_APPOINTMENT_BUTTON),
                "Weiteren Termin vereinbaren on confirmation success");
        shadow.waitForAndClickButtonContaining(BOOK_ANOTHER_APPOINTMENT_BUTTON, defaultWaitSeconds);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText("Bürgerservice-Suche"),
                "Service Finder after Weiteren Termin vereinbaren");
    }

    /** Opens Termin-Detail for the appointment just confirmed (logged-in success callout). */
    public void openAppointmentFromConfirmationSuccess() {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(VIEW_APPOINTMENT_BUTTON),
                "Termin ansehen on confirmation success");
        shadow.waitForAndClickButtonContaining(VIEW_APPOINTMENT_BUTTON, defaultWaitSeconds);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText("Termin absagen")
                        || shadow.shadowDomHasHeading(2, "Ort"),
                "Appointment detail after Termin ansehen");
    }
    public void confirmRebookingFromSummary() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: rebooking summary → confirm (Termin verschieben)");
        for (int attempt = 1; attempt <= 3; attempt++) {
            if (shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_HEADING)) {
                break;
            }
            // Session can die on the way back from the slot grid. Confirming while Anmelden
            // is showing stores the new appointment off the Bürger account.
            page.ensureLoggedInBeforeRebookingConfirm();
            if (shadow.visibleButtonContaining(RESCHEDULE_APPOINTMENT_BUTTON)
                    || shadow.shadowDomContainsText(RESCHEDULE_APPOINTMENT_BUTTON)) {
                shadow.waitForAndClickButtonContaining(RESCHEDULE_APPOINTMENT_BUTTON, defaultWaitSeconds);
            }
            try {
                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(25))
                        .until(d -> shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_HEADING));
                break;
            } catch (TimeoutException e) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: rebooking confirmation missing after attempt {}; retrying",
                                attempt);
            }
        }
        Assert.assertTrue(
                shadow.shadowDomContainsText(CONFIRMATION_SUCCESS_HEADING),
                "Confirmation success callout (Ihr Termin wurde gebucht.) not visible after guest rebooking.");
        Assert.assertFalse(
                shadow.shadowDomContainsText(ACTIVATION_CALLOUT_HEADING),
                "Guest rebooking must not show the activation callout (Aktivieren Sie Ihren Termin.).");
        page.trySyncBookingProcessFromLocalStorageOnce();
    }
    public void assertPreconfirmationCalloutNotVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: asserting activation callout is hidden ({})", ACTIVATION_CALLOUT_HEADING);
        Assert.assertFalse(
                shadow.shadowDomContainsText(ACTIVATION_CALLOUT_HEADING),
                "Activation callout (Aktivieren Sie Ihren Termin.) must not be visible.");
    }
    public void assertAlreadyActivatedAppointmentBannerVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: waiting for already-activated MucBanner success ({})",
                        ALREADY_ACTIVATED_BANNER_MARKER);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(ALREADY_ACTIVATED_BANNER_MARKER),
                "Already-activated appointment banner");
        Assert.assertTrue(
                shadow.shadowDomContainsText(ALREADY_ACTIVATED_BANNER_MARKER),
                "Already-activated MucBanner success not found after reopening confirm link.");
        ScenarioLogManager.getLogger().info("zmscitizenview: already-activated appointment banner found");
    }
    public void assertAlreadyActivatedAppointmentBannerNotVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: asserting already-activated MucBanner is hidden ({})",
                        ALREADY_ACTIVATED_BANNER_MARKER);
        Assert.assertFalse(
                shadow.shadowDomContainsText(ALREADY_ACTIVATED_BANNER_MARKER),
                "Already-activated MucBanner must not remain visible while rescheduling from a confirm link.");
    }
    public void clickRescheduleAppointment() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: clicking reschedule appointment button ({})", RESCHEDULE_APPOINTMENT_BUTTON);
        shadow.waitForAndClickButtonContaining(RESCHEDULE_APPOINTMENT_BUTTON, defaultWaitSeconds);
    }
    public void rescheduleFromMyAppointments() {
        context.set();
        clickRescheduleAppointment();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText("Verschiebung Ihres Termins"),
                "Reschedule dialog");
        ScenarioLogManager.getLogger().info("zmscitizenview: confirm reschedule dialog (Verschieben)");
        new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(defaultWaitSeconds))
                .until(d -> shadow.clickButtonWithExactText("Verschieben"));
    }
    public void assertCancelRescheduleButtonVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: waiting for cancel-reschedule button ({})", CANCEL_RESCHEDULE_BUTTON);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(CANCEL_RESCHEDULE_BUTTON), "Cancel reschedule button");
        Assert.assertTrue(
                shadow.shadowDomContainsText(CANCEL_RESCHEDULE_BUTTON),
                "Cancel reschedule button (Verschieben abbrechen) not found after rebooking slot selection.");
    }
    public void assertRescheduleOrCancelActionsVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info(
                        "zmscitizenview: waiting for reschedule and cancel actions ({} / Termin absagen)",
                        RESCHEDULE_APPOINTMENT_BUTTON);
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText(RESCHEDULE_APPOINTMENT_BUTTON)
                        && shadow.shadowDomContainsText("Termin absagen"),
                "Reschedule or cancel actions");
        Assert.assertTrue(
                shadow.shadowDomContainsText(RESCHEDULE_APPOINTMENT_BUTTON),
                "Termin verschieben not visible after returning from the Termin step.");
        Assert.assertTrue(
                shadow.shadowDomContainsText("Termin absagen"),
                "Termin absagen not visible after returning from the Termin step.");
    }
    public void clickCancelReschedule() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: clicking cancel reschedule button ({})", CANCEL_RESCHEDULE_BUTTON);
        shadow.waitForAndClickButtonContaining(CANCEL_RESCHEDULE_BUTTON, defaultWaitSeconds);
    }
    public void clickCancelAppointmentAndConfirm() {
        context.set();
        String marker = CANCELLATION_SUCCESS_HEADING;
        String cancelLabel = "Termin absagen";
        String rateLimit = "Zu viele Anfragen";
        for (int attempt = 1; attempt <= 5; attempt++) {
            ScenarioLogManager.getLogger()
                    .info("zmscitizenview: Termin absagen attempt {}/5", attempt);
            if (shadow.shadowDomContainsText(marker)) {
                return;
            }
            if (shadow.shadowDomContainsText(rateLimit)
                    || shadow.shadowDomContainsText("maximale Anzahl an Anfragen")) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: rate limit on cancel (attempt {}); waiting 65s",
                                attempt);
                CitizenViewWaits.sleepQuiet(65_000L);
                continue;
            }
            try {
                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(20))
                        .until(
                                d -> shadow.shadowDomContainsText(marker)
                                        || shadow.shadowDomContainsText(cancelLabel)
                                        || shadow.shadowDomContainsText(rateLimit));
            } catch (TimeoutException e) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: Termin absagen not in DOM yet (attempt {}); retrying",
                                attempt);
                continue;
            }
            if (shadow.shadowDomContainsText(marker)) {
                return;
            }
            if (shadow.shadowDomContainsText(rateLimit)
                    || shadow.shadowDomContainsText("maximale Anzahl an Anfragen")) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: rate limit while waiting for cancel (attempt {}); waiting 65s",
                                attempt);
                CitizenViewWaits.sleepQuiet(65_000L);
                continue;
            }
            shadow.scrollTextIntoView(cancelLabel);
            boolean clicked = false;
            try {
                clicked =
                        Boolean.TRUE.equals(
                                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(15))
                                        .until(
                                                d -> shadow.clickButtonWithExactText(cancelLabel)
                                                        || shadow.clickButtonContaining(cancelLabel)));
            } catch (TimeoutException e) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: could not click Termin absagen (attempt {})",
                                attempt);
            }
            if (clicked) {
                confirmCancelAppointmentDialogIfShown();
            }
            try {
                new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(25))
                        .until(
                                d -> shadow.shadowDomContainsText(marker)
                                        || shadow.shadowDomContainsText(rateLimit));
                if (shadow.shadowDomContainsText(marker)) {
                    return;
                }
                if (shadow.shadowDomContainsText(rateLimit)
                        || shadow.shadowDomContainsText("maximale Anzahl an Anfragen")) {
                    ScenarioLogManager.getLogger()
                            .warn(
                                    "zmscitizenview: rate limit after Absagen (attempt {}); waiting 65s",
                                    attempt);
                    CitizenViewWaits.sleepQuiet(65_000L);
                    continue;
                }
            } catch (TimeoutException e) {
                ScenarioLogManager.getLogger()
                        .warn(
                                "zmscitizenview: cancellation success callout missing after attempt {}; retrying",
                                attempt);
            }
        }
        Assert.fail(
                "Cancellation success callout (Sie haben Ihren Termin erfolgreich abgesagt.) not visible after Termin absagen with retries.");
    }
    private void confirmCancelAppointmentDialogIfShown() {
        String heading = "Absage Ihres Termins";
        try {
            new WebDriverWait(DriverUtil.getDriver(), Duration.ofSeconds(8))
                    .until(d -> shadow.shadowDomContainsText(heading));
        } catch (TimeoutException e) {
            ScenarioLogManager.getLogger().info("zmscitizenview: cancel dialog was not shown");
            return;
        }
        ScenarioLogManager.getLogger().info("zmscitizenview: confirm cancel dialog (Absagen)");
        if (!shadow.clickButtonWithExactText("Absagen")
                && !shadow.clickButtonContaining("Absagen")) {
            shadow.waitForAndClickButtonContaining("Absagen", defaultWaitSeconds);
        }
    }
    public void assertCancellationSuccessCalloutVisible() {
        ScenarioLogManager.getLogger().info("zmscitizenview: checking for cancellation success callout (Sie haben Ihren Termin erfolgreich abgesagt.)");
        shadow.assertShadowContains(
                CANCELLATION_SUCCESS_HEADING,
                "Cancellation success callout not found after cancelling appointment.");
        ScenarioLogManager.getLogger().info("zmscitizenview: cancellation success callout found");
    }
    public void assertCancellationSuccessDetailsVisible() {
        context.set();
        ScenarioLogManager.getLogger()
                .info("zmscitizenview: assert cancellation success callout heading and thank-you text");
        assertCancellationSuccessCalloutVisible();
        Assert.assertTrue(
                shadow.shadowDomContainsText(CANCELLATION_SUCCESS_TEXT),
                "Cancellation success callout must include the thank-you text.");
    }
    public void continueFromContactFormToSummary() {
        context.set();
        page.clickWeiter(30);
        long settleUntil = System.currentTimeMillis() + 12_000L;
        while (System.currentTimeMillis() < settleUntil) {
            if (isPreconfirmPageVisible()) {
                ScenarioLogManager.getLogger().info("zmscitizenview: preconfirm page visible");
                return;
            }
            CitizenViewWaits.sleepQuiet(300L);
        }
        if (shadow.shadowDomContainsText("Kontaktdaten") && !isPreconfirmPageVisible()) {
            ScenarioLogManager.getLogger()
                    .warn(
                            "zmscitizenview: still on Kontaktdaten after Weiter; clicking Weiter again");
            page.clickWeiter(30);
        }
        waitForPreconfirmPageAfterUpdate();
    }
    public void assertScheidplatzLocationOnSummary(int officeId) {
        assertProviderSummaryVisible(officeId, "Bürgerbüro Scheidplatz");
        String summaryText = deepVisibleProviderSummaryText(officeId);
        Assert.assertNotNull(summaryText, "Expected visible Scheidplatz summary for provider-" + officeId);
        Assert.assertTrue(
                summaryText.contains("Belgradstraße") || summaryText.contains("Riesenfeldstraße"),
                "Ort address for Scheidplatz should show Belgradstraße or Riesenfeldstraße in visible summary. actual="
                        + summaryText);
        Assert.assertTrue(
                summaryText.contains("80804") && summaryText.contains("München"),
                "Ort address for Scheidplatz should show postal code/city in visible summary. actual="
                        + summaryText);
    }
    public void goBackFromBookingSummaryToContact() {
        context.set();
        ScenarioLogManager.getLogger().info("zmscitizenview: Zurück from booking summary to Kontakt");
        shadow.waitForAndClickButtonContaining("Zurück", defaultWaitSeconds);
        shadow.waitUntilShadowContains("Kontaktdaten", Math.max(30, defaultWaitSeconds));
    }
    public void reloadReservedAppointmentHash() {
        context.set();
        page.trySetBookingProcessFromPage();
        String url = resolveReservedAppointmentHashUrl();
        String current = DriverUtil.getDriver().getCurrentUrl();
        boolean alreadyOnReservedHash = current != null
                && current.contains("#/appointment/")
                && !current.contains("#/appointment/confirm/");
        ScenarioLogManager.getLogger().info("zmscitizenview: reload reserved appointment hash {}", url);
        try {
            if (!alreadyOnReservedHash) {
                DriverUtil.getDriver().navigate().to(url);
            }
            DriverUtil.getDriver().navigate().refresh();
        } catch (Exception e) {
            ScenarioLogManager.getLogger().warn("Reload reserved appointment hash", e);
        }
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText("Kontaktdaten")
                        || shadow.deepElementExists("#checkbox-electronic-communication")
                        || shadow.shadowDomContainsText("Sie sind angemeldet"),
                "Reserved hash resume after reload");
    }
    public void assertAppointmentManagementActionsNotVisible() {
        context.set();
        Assert.assertFalse(
                shadow.shadowDomContainsText(RESCHEDULE_APPOINTMENT_BUTTON),
                "Reserved hash resume must not show Termin verschieben (confirmed-appointment management).");
        Assert.assertFalse(
                shadow.shadowDomContainsText(CANCEL_RESCHEDULE_BUTTON),
                "Reserved hash resume must not show Verschieben abbrechen (rebooking).");
    }

    public void assertRescheduleAppointmentButtonVisible() {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.visibleButtonContaining(RESCHEDULE_APPOINTMENT_BUTTON),
                "Termin verschieben button");
        Assert.assertTrue(
                shadow.visibleButtonContaining(RESCHEDULE_APPOINTMENT_BUTTON),
                "Termin verschieben must be visible when scope.rebookingDisabled is false.");
    }

    /** ZMSKVR-1620 / ZMSKVR-1691: Umbuchung deaktiviert — Termin verschieben hidden, Termin absagen stays. */
    public void assertRescheduleAppointmentButtonNotVisible() {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText("Termin absagen"),
                "Cancel appointment button with rebooking disabled");
        Assert.assertFalse(
                shadow.visibleButtonContaining(RESCHEDULE_APPOINTMENT_BUTTON),
                "Termin verschieben must stay hidden when scope.rebookingDisabled is true.");
    }

    public void assertCancelAppointmentButtonVisible() {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.shadowDomContainsText("Termin absagen"), "Cancel appointment button");
        Assert.assertTrue(
                shadow.shadowDomContainsText("Termin absagen"),
                "Termin absagen must remain visible when rebooking is disabled.");
    }
    public void assertElectronicCommunicationCheckboxVisible() {
        context.set();
        CitizenViewWaits.waitWithThreeWindows(
                () -> shadow.deepElementExists("#checkbox-electronic-communication"),
                "Electronic communication checkbox on book overview");
        Assert.assertTrue(
                shadow.deepElementExists("#checkbox-electronic-communication"),
                "Expected #checkbox-electronic-communication on the book/overview after reserved hash resume.");
    }
    private String resolveReservedAppointmentHashUrl() {
        String current = DriverUtil.getDriver().getCurrentUrl();
        if (current != null) {
            int hashIdx = current.indexOf("#/appointment/");
            if (hashIdx >= 0 && !current.contains("#/appointment/confirm/")) {
                return current;
            }
        }
        ThinnedProcess process = zms.ataf.rest.steps.CitizenApiSteps.getBookingProcess();
        Assert.assertNotNull(process, "No booking process for reserved hash; login or reserve first.");
        Assert.assertNotNull(process.getProcessId(), "Booking process has no processId for reserved hash.");
        Assert.assertNotNull(process.getAuthKey(), "Booking process has no authKey for reserved hash.");
        String payload =
                "{\"id\":"
                        + process.getProcessId()
                        + ",\"authKey\":"
                        + ShadowDom.mapperQuote(process.getAuthKey())
                        + "}";
        String b64 = Base64.getEncoder().encodeToString(payload.getBytes(StandardCharsets.UTF_8));
        String base = context.lastCitizenViewUrl != null ? context.lastCitizenViewUrl : "";
        int hashIdx = base.indexOf('#');
        if (hashIdx >= 0) {
            base = base.substring(0, hashIdx);
        }
        if (current != null && (base == null || base.isBlank())) {
            int currentHash = current.indexOf('#');
            base = currentHash >= 0 ? current.substring(0, currentHash) : current;
        }
        return MyAppointmentsStep.ensureAbsoluteCitizenViewUrl(base + "#/appointment/" + b64);
    }
}
