package zms.ataf.ui.pages.admin.workview.counterprocessingstation;

import java.security.SecureRandom;
import java.time.Duration;
import java.time.LocalDate;
import java.time.LocalTime;
import java.time.format.DateTimeFormatter;
import java.util.HashSet;
import java.util.List;
import java.util.Set;
import java.util.Locale;
import java.util.concurrent.atomic.AtomicBoolean;
import java.util.concurrent.atomic.AtomicReference;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import java.util.stream.Collectors;

import org.openqa.selenium.Alert;
import org.openqa.selenium.By;
import org.openqa.selenium.ElementClickInterceptedException;
import org.openqa.selenium.JavascriptExecutor;
import org.openqa.selenium.Keys;
import org.openqa.selenium.StaleElementReferenceException;
import org.openqa.selenium.TimeoutException;
import org.openqa.selenium.WebElement;
import org.openqa.selenium.remote.RemoteWebDriver;
import org.openqa.selenium.support.ui.ExpectedCondition;
import org.openqa.selenium.support.ui.ExpectedConditions;
import org.openqa.selenium.support.ui.Select;
import org.openqa.selenium.support.ui.WebDriverWait;
import org.testng.Assert;
import org.testng.SkipException;

import ataf.core.helpers.TestDataHelper;
import zms.ataf.helpers.PlainTextLengthSample;
import ataf.core.helpers.TestPropertiesHelper;
import ataf.core.logging.ScenarioLogManager;
import ataf.core.properties.DefaultValues;
import ataf.web.model.LocatorType;
import zms.ataf.helpers.AppointmentCountHelper;
import zms.ataf.helpers.BerlinTime;
import zms.ataf.helpers.FixtureHolidays;
import zms.ataf.ui.pages.admin.AdminPage;
import zms.ataf.ui.pages.admin.AdminPageContext;

public class CounterProcessingStationPage extends AdminPage {
    private final String FINISH_BUTTON_LOCATOR_XPATH = "//a[contains(@class,'button-finish')]";
    private final String APPOINTMENT_QUEUE_TABLE_LOCATOR_ID = "table-queued-appointments";
    private final String APPOINTMENT_PARKED_TABLE_LOCATOR_ID = "table-parked-appointments";
    private final String APPOINTMENT_MISSED_TABLE_LOCATOR_ID = "table-missed-appointments";
    private final String APPOINTMENT_FINISHED_TABLE_LOCATOR_ID = "table-finished-appointments";
    private final String APPOINTMENT_TIME_LOCATOR_ID = "process_time";

    public CounterProcessingStationPage(RemoteWebDriver driver, AdminPageContext adminPageContext) {
        super(driver, adminPageContext);
    }

    public void clickOnWeeklyCalendarLink() {
        ScenarioLogManager.getLogger().info("Trying to click on \"weekly calendar\" link...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//a[text()='Wochenkalender']", LocatorType.XPATH, false, CONTEXT);
    }

    public void checkIfWeeklyCalendarIsVisible() {
        ScenarioLogManager.getLogger().info("Checking if \"weekly calendar\" is visible...");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//h1[@class='main-title']", LocatorType.XPATH, false, CONTEXT),
                "Main title is not visible!");
        Assert.assertEquals(getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "//h1[@class='main-title']", LocatorType.XPATH, CONTEXT), "Wochenkalender",
                "Main title does not match expected text!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//section[contains(@class,'calendar-weektable')]", LocatorType.XPATH, false, CONTEXT),
                "Weekly calendar table is not visible!");
    }

    public void checkIfAllBookedAndFreeSlotsAreVisible() {
        CONTEXT.set();
        ScenarioLogManager.getLogger().info("Checking if all booked and free slots are visible...");
        Assert.assertFalse(
                findElementsByLocatorType(TestPropertiesHelper.getPropertyAsLong("defaultImplicitWaitTime", true, DefaultValues.DEFAULT_IMPLICIT_WAIT_TIME),
                        "//td/div[contains(@class,'timeslot')]", LocatorType.XPATH).isEmpty());
    }

    public void clickOnWorkstationLink() {
        //TODO: gehört es nicht in der adminPage ?
        ScenarioLogManager.getLogger().info("Trying to click on \"workstation\" link...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//a[@href='/terminvereinbarung/admin/workstation/']", LocatorType.XPATH, false, CONTEXT);
    }

    public void clickOnAppointmentNumberLink(String appointmentNumber) {
        ScenarioLogManager.getLogger().info("Trying to click on \"appointment number\" link...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//a[@data-process='" + appointmentNumber + "' and contains(text(),'" + appointmentNumber + "')]",
                LocatorType.XPATH, false, CONTEXT);
    }

    public void clickOnCustomerAppearedButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"customer appeared\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(@class,'client-called_button-success')]", LocatorType.XPATH, false, CONTEXT);
    }

    public void clickOnNoCallNextCustomerButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"Nein, nächster Kunde bitte\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(text(), 'Nein, nächster Kunde bitte')]", LocatorType.XPATH, false, CONTEXT);
    }

    public void clickOnCustomerDidNotAppearButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"customer didn't appear\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(@class,'client-called_button-abort left')]", LocatorType.XPATH, false, CONTEXT);
    }

    public void checkCustomerInformation() {
        ScenarioLogManager.getLogger().info("Checking if customer name and appointment number match...");
        String customerName = getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "//following-sibling::dt[contains(text(),'Name')]/following-sibling::dd[1]",
                LocatorType.XPATH, CONTEXT);
        Assert.assertTrue(customerName.contains(TestDataHelper.getTestData("customer_name")),
                "Customer name is not correct! Expected: [" + TestDataHelper.getTestData("customer_name") + "] but found [" + customerName.replaceAll(
                        "[\\r\\n]", "") + "]");
        Assert.assertTrue(customerName.contains(TestDataHelper.getTestData("appointment_number")),
                "Appointment number is not correct! Expected: " + TestDataHelper.getTestData("appointment_number") + "] but found [" + customerName.replaceAll(
                        "[\\r\\n]", "") + "]");

        ScenarioLogManager.getLogger().info("Checking if service match...");
        Assert.assertEquals(getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "//following-sibling::dt[contains(text(),'Anliegen')]/following-sibling::dd[1]/ul/li",
                LocatorType.XPATH, CONTEXT), TestDataHelper.getTestData("service"), "Service does not match expected value!");

        if (TestDataHelper.getTestData("customer_email") != null) {
            ScenarioLogManager.getLogger().info("Checking if email match...");
            Assert.assertEquals(getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "//following-sibling::dt[contains(text(),'E-Mail')]/following-sibling::dd[1]",
                    LocatorType.XPATH, CONTEXT).trim(), TestDataHelper.getTestData("customer_email"), "Email does not match expected value!");
        }

        if (TestDataHelper.getTestData("customer_phone_number") != null) {
            ScenarioLogManager.getLogger().info("Checking if telephone number match...");
            Assert.assertEquals(getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "//following-sibling::dt[contains(text(),'Telefon')]/following-sibling::dd[1]",
                    LocatorType.XPATH, CONTEXT).trim(), TestDataHelper.getTestData("customer_phone_number"), "Telephone number does not match expected value!");
        }

        if (TestDataHelper.getTestData("custom_field_name") != null && TestDataHelper.getTestData("custom_field_text") != null) {
            ScenarioLogManager.getLogger().info("Checking if custom field text match...");
            Assert.assertEquals(getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME,
                            "//following-sibling::dt[contains(text(),'" + TestDataHelper.getTestData("custom_field_name") + "')]/following-sibling::dd[1]",
                            LocatorType.XPATH, CONTEXT).trim(), TestDataHelper.getTestData("custom_field_text"),
                    TestDataHelper.getTestData("custom_field_name") + " does not match expected value!");
        }

        ScenarioLogManager.getLogger().info("Checking if finish button is visible...");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, FINISH_BUTTON_LOCATOR_XPATH, LocatorType.XPATH, true, CONTEXT),
                "Finish button ist not visible!");

        ScenarioLogManager.getLogger().info("Checking if cancel button is visible...");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(@class,'button-cancel')]", LocatorType.XPATH, true, CONTEXT),
                "Cancel button ist not visible!");
    }

    public void showSpontaneousCustomers(boolean shouldSelect) {
        WebElement spontaneousCustomersCheckbox = findElementByLocatorType("//input[@name='appointmentsOnly' and @type!='hidden']", LocatorType.XPATH, true);
        if (shouldSelect && !spontaneousCustomersCheckbox.isSelected()) {
            ScenarioLogManager.getLogger().info("Trying to click on \"Show spontaneous customers\" button...");
            selectWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//input[@name='appointmentsOnly' and @type!='hidden']", LocatorType.XPATH);
        } else if (!shouldSelect && spontaneousCustomersCheckbox.isSelected()) {
            ScenarioLogManager.getLogger().info("Trying to deselect \"Show spontaneous customers\" button...");
            selectWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//input[@name='appointmentsOnly' and @type!='hidden']", LocatorType.XPATH);
        }
    }

    public void isCustomerVisibleInQueue(String transactionNumber, boolean isSpontaneousCustomer) {

        String numOnly = transactionNumber == null
                ? ""
                : transactionNumber.replaceAll("\\D+", "");
    
        ScenarioLogManager.getLogger().info(
                "Checking for "
                        + (isSpontaneousCustomer ? "spontaneous " : "")
                        + "customer with Transaction number: ("
                        + numOnly + ") in waiting list..."
        );
    
        CONTEXT.waitForSpinners();
    
        showSpontaneousCustomers(isSpontaneousCustomer);
    
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(20));
    
        // Wait for at least one row in queue table
        By firstRow = By.cssSelector(
                "#table-queued-appointments tbody tr"
        );
    
        wait.until(ExpectedConditions.presenceOfElementLocated(firstRow));
    
        // Now scroll safely
        WebElement table = DRIVER.findElement(
                By.id("table-queued-appointments")
        );
    
        scrollToCenterByVisibleElement(table);
    
        // The queue shows the display number. Briefbüro prints a prefix (X0723);
        // other scopes print the process id. Match either form.
        String shown = transactionNumber == null ? "" : transactionNumber.trim();
        By rowByNumber = By.xpath(
                "//table[@id='table-queued-appointments']" +
                "//tbody/tr[.//td[normalize-space()='" + shown + "'" +
                " or normalize-space()='" + numOnly + "']]"
        );
    
        WebElement row = wait.until(
                ExpectedConditions.visibilityOfElementLocated(rowByNumber)
        );
    
        Assert.assertTrue(
                row.isDisplayed(),
                "Customer with transaction number "
                        + numOnly
                        + " is not visible in queue!"
        );
    }

    /**
     * After an API walk-in the Warteschlange can stay empty until the queue table is
     * reloaded. Match the name cell (not digits stripped from "Zmskvr1341…").
     */
    public void assertCustomerVisibleInQueueByName(String familyName) {
        skipWhenAppointmentIsNotToday();
        ScenarioLogManager.getLogger().info(
                "Checking for customer \"{}\" by name in waiting list...", familyName);
        CONTEXT.waitForSpinners();
        showSpontaneousCustomers(true);
        // Name may sit in an <a> with a sibling call-count <small>; match the cell text flexibly.
        By nameCell = By.xpath(
                "//table[@id='table-queued-appointments']"
                        + "//td[contains(@class,'callnextclient')]"
                        + "[contains(normalize-space(.)," + xpathLiteral(familyName) + ")]");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class);
        long[] lastReload = { 0L };
        // Return boolean only — a held WebElement goes stale when the queue reloads under us.
        wait.withMessage("Customer \"" + familyName + "\" did not appear in the waiting list.")
                .until(driver -> {
                    List<WebElement> found = driver.findElements(nameCell);
                    for (WebElement element : found) {
                        try {
                            if (element.isDisplayed()) {
                                return true;
                            }
                        } catch (StaleElementReferenceException ignored) {
                            // row replaced mid-poll
                        }
                    }
                    long now = System.currentTimeMillis();
                    if (now - lastReload[0] >= 2000L) {
                        lastReload[0] = now;
                        try {
                            reloadQueueLists();
                        } catch (RuntimeException ignored) {
                            // loader or missing reload link — next poll retries
                        }
                        showSpontaneousCustomers(true);
                    }
                    return false;
                });
    }

    public void assertQueueRowHasNoCallCount(String familyName) {
        String text = waitForQueueNameCellText(familyName);
        Assert.assertFalse(text.matches("(?s).*\\(\\d+\\).*"),
                "Expected no call count for " + familyName + " but the row was: " + text);
        Assert.assertFalse(text.contains("nicht anwesend"),
                "Expected no no-show lockout for " + familyName + " but the row was: " + text);
    }

    public void assertQueueRowShowsMissedCallCountdown(String familyName) {
        String text = waitForQueueNameCellText(familyName);
        Assert.assertTrue(text.contains("(1)"),
                "Expected call count (1) for " + familyName + " but the row was: " + text);
        Matcher countdown = Pattern.compile("kann in\\s+(\\d{2}):(\\d{2})\\s+Minuten wieder aufgerufen werden")
                .matcher(text);
        Assert.assertTrue(countdown.find(),
                "Expected a five-minute countdown for " + familyName + " but the row was: " + text);
        int remainingSeconds = Integer.parseInt(countdown.group(1)) * 60 + Integer.parseInt(countdown.group(2));
        Assert.assertTrue(remainingSeconds <= 300 && remainingSeconds >= 180,
                "Expected the countdown to be near five minutes for " + familyName
                        + ", was " + countdown.group(1) + ":" + countdown.group(2) + ".");
    }

    private String waitForQueueNameCellText(String familyName) {
        CONTEXT.waitForSpinners();
        showSpontaneousCustomers(true);
        By nameCell = By.xpath(
                "//table[@id='table-queued-appointments']"
                        + "//td[contains(@class,'callnextclient')]"
                        + "[contains(normalize-space(.)," + xpathLiteral(familyName) + ")]");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class);
        long[] lastReload = {0L};
        AtomicReference<String> text = new AtomicReference<>();
        wait.withMessage("Customer \"" + familyName + "\" did not appear in the waiting list.")
                .until(driver -> {
                    for (WebElement element : driver.findElements(nameCell)) {
                        try {
                            if (element.isDisplayed()) {
                                text.set(element.getText().replace('\u00a0', ' ').trim());
                                return true;
                            }
                        } catch (StaleElementReferenceException ignored) {
                            // row replaced mid-poll
                        }
                    }
                    long now = System.currentTimeMillis();
                    if (now - lastReload[0] >= 2000L) {
                        lastReload[0] = now;
                        try {
                            reloadQueueLists();
                        } catch (RuntimeException ignored) {
                            // loader or missing reload link — next poll retries
                        }
                        showSpontaneousCustomers(true);
                    }
                    return false;
                });
        return text.get();
    }

    /**
     * ZMSKVR-467 / ZMSKVR-545: queue must show the full plain-text snippets (including {@code <})
     * without cutting off at angle brackets or interpreting markup.
     */
    public void assertQueueRowShowsPlainTextSnippets(String familyName, String... snippets) {
        WebElement row = queueRowForScenarioWalkIn(familyName);
        String visible = row.getText().replace('\u00a0', ' ');
        for (String snippet : snippets) {
            if (snippet == null || snippet.isBlank()) {
                continue;
            }
            Assert.assertTrue(
                    visible.contains(snippet),
                    "Queue row for \"" + familyName + "\" should contain plain text \"" + snippet
                            + "\", but was: " + visible);
        }
    }

    /** ZMSKVR-467: no live {@code <script>} nodes inside the customer's queue row. */
    public void assertQueueRowHasNoScriptElements(String familyName) {
        WebElement row = queueRowForScenarioWalkIn(familyName);
        List<WebElement> scripts = row.findElements(By.tagName("script"));
        Assert.assertTrue(
                scripts.isEmpty(),
                "Queue row for \"" + familyName + "\" must not contain <script> elements, found "
                        + scripts.size());
    }

    /**
     * ZMSKVR-467: after ProcessPlainText normalization / Twig {@code |e}, the row HTML must not
     * contain an unescaped script open-tag (which the old bug would interpret).
     */
    public void assertQueueRowDoesNotContainRawMarkup(String familyName, String rawMarkup) {
        WebElement row = queueRowForScenarioWalkIn(familyName);
        String html = row.getAttribute("innerHTML");
        Assert.assertNotNull(html, "Queue row innerHTML");
        Assert.assertFalse(
                html.toLowerCase(Locale.ROOT).contains(rawMarkup.toLowerCase(Locale.ROOT)),
                "Queue row for \"" + familyName + "\" must not contain raw markup \"" + rawMarkup
                        + "\", innerHTML=" + html);
    }

    /**
     * ZMSKVR-467: freitext must not become a live link (queue UI has legitimate {@code <a>}
     * controls, so check href targets only).
     */
    public void assertQueueRowHasNoLinksTo(String familyName, String hrefFragment) {
        WebElement row = queueRowForScenarioWalkIn(familyName);
        List<WebElement> links = row.findElements(By.cssSelector("a[href]"));
        for (WebElement link : links) {
            String href = link.getAttribute("href");
            Assert.assertFalse(
                    href != null && href.toLowerCase(Locale.ROOT).contains(hrefFragment.toLowerCase(Locale.ROOT)),
                    "Queue row for \"" + familyName + "\" must not link to \"" + hrefFragment
                            + "\", found href=" + href);
        }
    }

    /**
     * Prefer the waiting number from {@link #clickOnAddSpontaneousCustomer()} so repeated runs
     * with the same family name do not assert against an older walk-in row.
     */
    private WebElement queueRowForScenarioWalkIn(String familyName) {
        String waitingNumber = TestDataHelper.getTestData("new_waiting_number");
        if (waitingNumber != null && !waitingNumber.isBlank()) {
            isCustomerVisibleInQueue(waitingNumber, true);
            return queueRowForWaitingNumber(waitingNumber);
        }
        assertCustomerVisibleInQueueByName(familyName);
        return queueRowForFamilyName(familyName);
    }

    private WebElement queueRowForWaitingNumber(String waitingNumber) {
        String shown = waitingNumber.trim();
        String numOnly = shown.replaceAll("\\D+", "");
        By row = By.xpath(
                "//table[@id='table-queued-appointments']/tbody/tr["
                        + ".//td[normalize-space()=" + xpathLiteral(shown)
                        + " or normalize-space()=" + xpathLiteral(numOnly) + "]]");
        return new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .ignoring(StaleElementReferenceException.class)
                .until(ExpectedConditions.visibilityOfElementLocated(row));
    }

    private WebElement queueRowForFamilyName(String familyName) {
        By row = By.xpath(
                "//table[@id='table-queued-appointments']/tbody/tr["
                        + ".//td[contains(@class,'callnextclient') and contains(normalize-space(.),"
                        + xpathLiteral(familyName) + ")]]");
        return new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .ignoring(StaleElementReferenceException.class)
                .until(ExpectedConditions.visibilityOfElementLocated(row));
    }

    /** XPath 1.0 string literal safe for values that may contain {@code '} or {@code "}. */
    private static String xpathLiteral(String value) {
        if (value == null) {
            return "''";
        }
        if (!value.contains("'")) {
            return "'" + value + "'";
        }
        if (!value.contains("\"")) {
            return "\"" + value + "\"";
        }
        StringBuilder sb = new StringBuilder("concat(");
        boolean first = true;
        for (String part : value.split("'", -1)) {
            if (!first) {
                sb.append(", \"'\", ");
            }
            first = false;
            sb.append("'").append(part).append("'");
        }
        sb.append(")");
        return sb.toString();
    }

    public void isCustomerVisibleInParkingTableByNumber(String number) {
        String shown = number == null ? "" : number.trim();
        String numOnly = shown.replaceAll("\\D+", "");
        ScenarioLogManager.getLogger().info("Checking parked list by Nr. (" + shown + ")...");
    
        CONTEXT.waitForSpinners();
    
        By parkedTable = By.id(APPOINTMENT_PARKED_TABLE_LOCATOR_ID); // "table-parked-appointments"
        WebDriverWait wait = new WebDriverWait(DRIVER, java.time.Duration.ofSeconds(20));
        wait.until(org.openqa.selenium.support.ui.ExpectedConditions.visibilityOfElementLocated(parkedTable));
    
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_PARKED_TABLE_LOCATOR_ID, LocatorType.ID, false));
    
        // Prefer the full display number (prefix scopes e.g. N3); digits-only as fallback.
        String nrMatch = shown.matches(".*\\p{L}.*")
                ? "normalize-space(.)='" + shown + "'"
                : "(normalize-space(.)='" + shown + "' or normalize-space(.)='" + numOnly + "')";
        By rowByNr = By.xpath(
            "//table[@id='" + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + "']" +
            "//tbody/tr[td[count(preceding-sibling::td)=2][" + nrMatch + "]]");
        org.openqa.selenium.WebElement row =
            wait.until(org.openqa.selenium.support.ui.ExpectedConditions.presenceOfElementLocated(rowByNr));
    
        org.testng.Assert.assertTrue(row.isDisplayed(),
            "Parked row with Nr. '" + shown + "' not visible in " + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + "!");
    }

    public void isCustomerVisibleInParkingTableByName(String customerName) {
        ScenarioLogManager.getLogger().info("Checking parked list by Name (" + customerName + ")...");
    
        CONTEXT.waitForSpinners();
    
        By parkedTable = By.id(APPOINTMENT_PARKED_TABLE_LOCATOR_ID);
        WebDriverWait wait = new WebDriverWait(DRIVER, java.time.Duration.ofSeconds(20));
        wait.until(org.openqa.selenium.support.ui.ExpectedConditions.visibilityOfElementLocated(parkedTable));
    
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_PARKED_TABLE_LOCATOR_ID, LocatorType.ID, false));
    
        // 5th column (Name) = td with 4 preceding siblings
        By rowByName = By.xpath(
            "//table[@id='" + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + "']" +
            "//tbody/tr[td[count(preceding-sibling::td)=4][normalize-space(.)='" + customerName + "']]");
        org.openqa.selenium.WebElement row =
            wait.until(org.openqa.selenium.support.ui.ExpectedConditions.presenceOfElementLocated(rowByName));
    
        org.testng.Assert.assertTrue(row.isDisplayed(),
            "Parked row with Name '" + customerName + "' not visible in " + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + "!");
    }

    public void isCustomerVisibleInParkingTable(String numberOrName) {
        String numOnly = numberOrName == null ? "" : numberOrName.replaceAll("\\D+", "");
        if (!numOnly.isBlank()) {
            try {
                isCustomerVisibleInParkingTableByNumber(numOnly);
                return;
            } catch (org.openqa.selenium.TimeoutException ignore) {
                ScenarioLogManager.getLogger().warn("No parked row found by Nr. '" + numOnly + "', falling back to Name: " + numberOrName);
            }
        }
        isCustomerVisibleInParkingTableByName(numberOrName);
    }

    public void isCustomerVisibleInMissedTable(String transactionNumber, boolean isSpontaneousCustomer) {
        ScenarioLogManager.getLogger().info("Checking for " + (isSpontaneousCustomer ?
                "spontaneous " :
                "") + "customer with Transaction number: (" + transactionNumber + ") to be visible in missed list...");
        CONTEXT.waitForSpinners();
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_MISSED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        showSpontaneousCustomers(isSpontaneousCustomer);
        // Use the transaction number to verify its presence in the 'Nr.' column
        checkForValuesInMissedTableColumn("Nr.", transactionNumber);
    }

    /**
     * "wieder aufnehmen" has no OK button, so the success lightbox stays open.
     * The status change is already saved; a reload shows the queue without that dialog.
     */
    public void resumeMissedAppointment(String displayNumber, String familyName) {
        ScenarioLogManager.getLogger().info("Resuming missed appointment \"" + displayNumber + "\"...");
        CONTEXT.waitForSpinners();
        By resumeLink = By.xpath(appointmentRow(APPOINTMENT_MISSED_TABLE_LOCATOR_ID, displayNumber, familyName)
                + "//a[contains(@class,'process-reset')]");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement link = wait.until(ExpectedConditions.elementToBeClickable(resumeLink));
        scrollToCenterByVisibleElement(link);
        link.click();
        WebElement heading = wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.xpath("//*[contains(@class,'message__heading') and contains(., 'Erfolgreiche Wiederaufnahme')]")));
        Assert.assertTrue(heading.isDisplayed(), "The resume success message is not visible.");
        String body = DRIVER.findElement(By.cssSelector(".message--success .message__body")).getText();
        Assert.assertTrue(body.contains("erfolgreich zum Aufruf zurückgesetzt"),
                "The resume message does not confirm the appointment is back in the queue: " + body);
        DRIVER.navigate().refresh();
        CONTEXT.waitForSpinners();
        wait.until(ExpectedConditions.visibilityOfElementLocated(By.id(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID)));
    }

    /**
     * Load the workstation again. An ajax queue reload that started before the lockout
     * was ended can still replace the table, so this step does not use that reload.
     * Edge can restore the previous document on a plain refresh, which keeps the
     * no-show sentence, so the address is opened with a new query.
     */
    public void reloadWorkstationPage() {
        String current = DRIVER.getCurrentUrl();
        if (current == null || current.isBlank()) {
            DRIVER.navigate().refresh();
        } else {
            String fragment = "";
            int hash = current.indexOf('#');
            if (hash >= 0) {
                fragment = current.substring(hash);
                current = current.substring(0, hash);
            }
            current = current.replaceAll("([?&])atafReload=\\d+", "");
            if (current.endsWith("?") || current.endsWith("&")) {
                current = current.substring(0, current.length() - 1);
            }
            String separator = current.contains("?") ? "&" : "?";
            DRIVER.navigate().to(current + separator + "atafReload=" + System.currentTimeMillis() + fragment);
        }
        CONTEXT.waitForSpinners();
        new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.visibilityOfElementLocated(By.id(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID)));
    }

    /** The queue replaces this link while a row comes back, and a loader can cover it, so the click is retried. */
    public void reloadQueueLists() {
        By reloadLink = By.cssSelector(".queue-table a.reload");
        By loader = By.cssSelector("div.loader");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class, ElementClickInterceptedException.class);
        wait.until(driver -> {
            if (driver.findElements(loader).stream().anyMatch(WebElement::isDisplayed)) {
                return false;
            }
            List<WebElement> links = driver.findElements(reloadLink);
            if (links.isEmpty() || !links.get(0).isDisplayed()) {
                return false;
            }
            scrollToCenterByVisibleElement(links.get(0));
            links.get(0).click();
            return true;
        });
        CONTEXT.waitForSpinners();
    }

    /** After a no-show the row returns without a call link until the lockout ends. */
    public void waitUntilCustomerIsBackInQueue(String familyName) {
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class);
        wait.until(driver -> {
            List<WebElement> tables = driver.findElements(By.id(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID));
            return !tables.isEmpty() && tables.get(0).getText().contains(familyName);
        });
    }

    public void assertResumedAppointmentShowsOnlyItsTime(String displayNumber, String familyName) {
        String text = queueTimeText(displayNumber, familyName);
        Assert.assertTrue(text.matches("\\d{2}:\\d{2}"),
                "In the first minute Uhrzeit should be only the appointment time, but was: " + text);
        Assert.assertFalse(text.contains("+00:00"),
                "Uhrzeit shows a zero waiting time: " + text);
    }

    public void assertResumedAppointmentShowsWholeMinutes(String displayNumber, String familyName) {
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class);
        String[] seen = {""};
        wait.withMessage(() -> "Uhrzeit does not show the waiting time as whole minutes, but was: " + seen[0]);
        String text = wait.until(driver -> {
            String value = queueTimeText(displayNumber, familyName);
            seen[0] = value;
            if (value.matches("\\d{2}:\\d{2} \\+[1-9]\\d* Min\\.")) {
                return value;
            }
            return null;
        });
        Assert.assertNotNull(text, "Uhrzeit does not show the waiting time as whole minutes.");
    }

    private String queueTimeText(String displayNumber, String familyName) {
        By cell = By.xpath(appointmentRow(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, displayNumber, familyName) + "/td[2]");
        WebElement time = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .ignoring(StaleElementReferenceException.class)
                .until(ExpectedConditions.visibilityOfElementLocated(cell));
        return time.getText().replace('\u00a0', ' ').replaceAll("\\s+", " ").trim();
    }

    private static String appointmentRow(String tableId, String displayNumber, String familyName) {
        return "//table[@id='" + tableId + "']//tr[td[normalize-space(.)='" + displayNumber
                + "'] and td[contains(normalize-space(.), \"" + familyName + "\")]]";
    }

    public void isCustomerVisibleInFinishedTable(String customer) {
        ScenarioLogManager.getLogger().info("Checking for customer(" + customer + ") under finished appointments...");
        showTheFinishedAppointmentTable();
        CONTEXT.waitForSpinners();
    
        By finishedTable = By.id(APPOINTMENT_FINISHED_TABLE_LOCATOR_ID);
        WebDriverWait w = new WebDriverWait(DRIVER, Duration.ofSeconds(15));
    
        try {
            w.until(ExpectedConditions.visibilityOfElementLocated(finishedTable));
        } catch (TimeoutException first) {
            ScenarioLogManager.getLogger().warn("Finished table not visible on first attempt, retrying...");
            showTheFinishedAppointmentTable();
            CONTEXT.waitForSpinners();
            try {
                w.until(ExpectedConditions.visibilityOfElementLocated(finishedTable));
            } catch (TimeoutException second) {
                Assert.fail("Finished appointments table did not become visible after retry.");
            }
        }
    
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_FINISHED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        checkForValuesInFinishedTableColumn("Name", customer);
    }

    public void clickOnFinishButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"finish\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, FINISH_BUTTON_LOCATOR_XPATH, LocatorType.XPATH, false, CONTEXT);
    }

    public void clickOnAppointmentNumberEditLink(String appointmentNumber) {
        ScenarioLogManager.getLogger().info("Trying to click on \"appointment number edit\" link...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//a[@data-id='" + appointmentNumber + "' and contains(@class,'process-edit')]", LocatorType.XPATH, false,
                CONTEXT);
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.withMessage("Appointment date does not match expected value!");
        wait.until(ExpectedConditions.textToBePresentInElementValue(By.id("process_date"),
                TestDataHelper.getTestData("day") + "." + TestDataHelper.getTestData("month") + "." + TestDataHelper.getTestData("year")));
        wait.withMessage("Customer name does not match expected value!");
        wait.until(ExpectedConditions.textToBePresentInElementValue(By.xpath("//input[@name='familyName']"), TestDataHelper.getTestData("customer_name")));
        if (TestDataHelper.getTestData("customer_phone_number") != null) {
            wait.withMessage("Customer telephone number does not match expected value!");
            wait.until(ExpectedConditions.textToBePresentInElementValue(By.xpath("//input[@name='telephone']"),
                    TestDataHelper.getTestData("customer_phone_number")));
        }
        if (TestDataHelper.getTestData("customer_email") != null) {
            wait.withMessage("Customer email address does not match expected value!");
            wait.until(ExpectedConditions.textToBePresentInElementValue(By.xpath("//input[@name='email']"), TestDataHelper.getTestData("customer_email")));
        }
    }

    public void selectTimeSlot(String timeSlot) {
        WebElement processTimeDropDownList = findElementByLocatorType(APPOINTMENT_TIME_LOCATOR_ID, LocatorType.ID, true);
        if (timeSlot.equals("<nächste>")) {
            List<WebElement> timeSlotOptions = new Select(processTimeDropDownList).getOptions();
            for (WebElement timeSlotOption : timeSlotOptions) {
                if (!timeSlotOption.isSelected() && !timeSlotOption.getText().equals("Spontankunde")) {
                    timeSlot = timeSlotOption.getAttribute("value");
                }
            }
        }
        ScenarioLogManager.getLogger().info("Trying to select time slot \"" + timeSlot + "\"...");
        selectDropDownListValueByValue(processTimeDropDownList, timeSlot);
        Assert.assertEquals(processTimeDropDownList.getAttribute("value"), timeSlot);
        TestDataHelper.setTestData("time", timeSlot.replaceFirst("-", ":"));
    }

    public void clickOnChangeAppointmentButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"change appointment\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(@class,'button-submit process-change')]", LocatorType.XPATH, false, CONTEXT);
        WebElement messageTitleElement = findElementByLocatorType("h2.message__heading.title", LocatorType.CSSSELECTOR, false);
        Assert.assertEquals(messageTitleElement.getText(), "Vorgang wurde geändert.",
                "Click on \"change appointment\" button has failed! Message title does not match expected text!");
        Assert.assertEquals(
                getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "div.message__body", LocatorType.CSSSELECTOR, CONTEXT).trim().replaceAll("[\n\t]", ""),
                "Die Terminzeit des Vorgangs mit der Nummer " + TestDataHelper.getTestData("appointment_number") + " wurde erfolgreich geändert.OK",
                "Click on \"change appointment\" button has failed! Message text does not match expected text!");
        ScenarioLogManager.getLogger().info("Trying to click on \"ok\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "button.button-ok", LocatorType.CSSSELECTOR, false);
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.withMessage("Click on \"change appointment\" button has failed! Appointment time slot was not updated!");
        wait.until(ExpectedConditions.textToBePresentInElementLocated(
                By.xpath("//a[@data-process='" + TestDataHelper.getTestData("appointment_number") + "']/../../td[2]"), TestDataHelper.getTestData("time")));
        AppointmentCountHelper.incrementAppointmentCount();
        AppointmentCountHelper.incrementAppointmentCanceledCount();
    }

    public void clickOnDeleteAppointmentLink(String appointmentNumber) {
        ScenarioLogManager.getLogger().info("Trying to click on \"appointment number delete\" link...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//a[@data-id='" + appointmentNumber + "' and contains(@class,'process-delete')]", LocatorType.XPATH,
                false, CONTEXT);
        WebElement messageTitleElement = findElementByLocatorType("section.board.dialog > div > h2.board__heading", LocatorType.CSSSELECTOR, false);
        Assert.assertEquals(messageTitleElement.getText().trim(), "Eintrag löschen",
                "Click on \"delete appointment\" link has failed! Message title does not match expected text!");
        Assert.assertEquals(getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "section.board.dialog > div > p", LocatorType.CSSSELECTOR, CONTEXT).trim()
                        .replaceAll("[\n\t]", ""),
                "Wenn Sie den Vorgang mit der Nummer " + TestDataHelper.getTestData("appointment_number") + " (" + TestDataHelper.getTestData(
                        "customer_name") + ") löschen wollen, klicken Sie auf \"Eintrag löschen\".(Der Kunde wird darüber per E-Mail informiert.)",
                "Click on \"delete appointment\" link has failed! Message text does not match expected text!");
        ScenarioLogManager.getLogger().info("Trying to click on \"delete\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "a.button.button--destructive.button-ok", LocatorType.CSSSELECTOR, false, CONTEXT);
        messageTitleElement = findElementByLocatorType("h2.message__heading.title", LocatorType.CSSSELECTOR, false);
        Assert.assertEquals(messageTitleElement.getText(), "Vorgang gelöscht",
                "Click on \"delete appointment\" link has failed! Message title does not match expected text!");
        Assert.assertEquals(getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME, "div.message__body", LocatorType.CSSSELECTOR).trim().replaceAll("[\n\t]", ""),
                "Der Vorgang mit der Nummer " + TestDataHelper.getTestData("appointment_number") + " wurde erfolgreich entfernt.OK",
                "Click on \"delete appointment\" link has failed! Message text does not match expected text!");
        ScenarioLogManager.getLogger().info("Trying to click on \"ok\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "button.button-ok", LocatorType.CSSSELECTOR, false);
        Assert.assertTrue(isWebElementInvisible(DEFAULT_EXPLICIT_WAIT_TIME,
                        "//a[@data-process='" + appointmentNumber + "' and contains(text(),'" + appointmentNumber + "')]", LocatorType.XPATH, CONTEXT),
                "Click on \"delete appointment\" link has failed! Appointment with number \"" + appointmentNumber + "\" is still visible!");
        AppointmentCountHelper.incrementAppointmentCanceledCount();
    }

    /**
     * Deletes the queue row for a customer just booked in this scenario.
     * The trash icon uses the internal process id, which is not the number shown as Termin-Nr.
     */
    /**
     * A forwarded Terminkunde is queued without an appointment time, so the Prio field is visible.
     * Mittel is the selected option when the stored priority is 2.
     */
    public void assertQueuedCustomerPriority(String familyName, String priorityLabel) {
        CONTEXT.set();
        showSpontaneousCustomers(true);
        CONTEXT.waitForSpinners();
        String editLink = "//table[@id='table-queued-appointments']//tr["
                + "td[contains(@class,'callnextclient') and normalize-space(.)='" + familyName + "']]"
                + "//a[contains(@class,'process-edit')]";
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, editLink, LocatorType.XPATH, false, CONTEXT);
        WebElement priority = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.visibilityOfElementLocated(By.cssSelector("select[name='priority']")));
        String selected = new Select(priority).getFirstSelectedOption().getText().trim();
        Assert.assertEquals(selected, priorityLabel,
                "Expected priority \"" + priorityLabel + "\" for " + familyName + ", but found \"" + selected + "\".");
    }

    /**
     * ZMS-3507 / ZMSALT-3541: after Weiterleiten the target queue keeps the source waiting number
     * and shows the forward note in the Anmerkung column.
     */
    public void assertQueuedCustomerHasNote(String displayNumber, String expectedNote) {
        CONTEXT.set();
        showSpontaneousCustomers(true);
        CONTEXT.waitForSpinners();
        String shown = displayNumber == null ? "" : displayNumber.trim();
        String numOnly = shown.replaceAll("\\D+", "");
        By rowByNumber = By.xpath(
                "//table[@id='table-queued-appointments']"
                        + "//tbody/tr[.//td[normalize-space()='" + shown + "'"
                        + " or normalize-space()='" + numOnly + "']]");
        WebElement row = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.visibilityOfElementLocated(rowByNumber));
        String rowText = row.getText().replaceAll("[\\r\\n]+", " ").trim();
        Assert.assertTrue(
                rowText.contains(expectedNote),
                "Queue row for waiting number \"" + shown + "\" should contain note \""
                        + expectedNote + "\", but was: " + rowText);
    }

    public void deleteQueuedAppointmentByFamilyName(String familyName) {
        CONTEXT.set();
        if ("true".equals(TestDataHelper.getTestData("appointment_booked_as_walk_in"))) {
            showSpontaneousCustomers(true);
            CONTEXT.waitForSpinners();
        }
        openQueueOnBookedDay();
        ScenarioLogManager.getLogger().info("Deleting queued appointment for {}", familyName);
        // The name cell is the family name, or that name plus a call count or the no-show
        // sentence. new_waiting_number is only the last walk-in, so it must not select the row.
        String name = xpathLiteral(familyName);
        String deleteLink = "//table[@id='table-queued-appointments']//tr["
                + "td[contains(@class,'callnextclient') and ("
                + "normalize-space(.)=" + name
                + " or starts-with(normalize-space(.), concat(" + name + ", ' ('))"
                + " or starts-with(normalize-space(.), concat(" + name + ", '('))"
                + " or starts-with(normalize-space(.), concat(" + name + ", ' war um'))"
                + ")]]//a[contains(@class,'process-delete')]";
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, deleteLink, LocatorType.XPATH, false, CONTEXT);
        WebElement messageTitleElement = findElementByLocatorType("section.board.dialog h2.board__heading", LocatorType.CSSSELECTOR, false);
        Assert.assertTrue(
                messageTitleElement.getText().contains("Eintrag löschen"),
                "Delete confirmation did not open for " + familyName);
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "a.button.button--destructive.button-ok", LocatorType.CSSSELECTOR, false, CONTEXT);
        messageTitleElement = findElementByLocatorType("h2.message__heading.title", LocatorType.CSSSELECTOR, false);
        Assert.assertEquals(messageTitleElement.getText(), "Vorgang gelöscht",
                "Deleting the appointment for " + familyName + " did not succeed.");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "button.button-ok", LocatorType.CSSSELECTOR, false);
    }

    public void enterDateInNewAppointmentTextField(String date) {
        ScenarioLogManager.getLogger().info("Trying to enter date \"" + date + "\" in new appointment text field...");

        // process_date is a React datepicker. The old calendar tile (div[data-date]) is not on this form.
        LocalDate dateDesired = LocalDate.parse(date, DateTimeFormatter.ofPattern("dd.MM.yyyy", Locale.GERMAN));
        int maxDays = TestPropertiesHelper.getPropertyAsInteger("numberOfRetries", true, 3) * 3;
        for (int count = 0; count <= maxDays; count++) {
            if (count > 0) {
                dateDesired = dateDesired.plusDays(1L);
                date = dateDesired.format(DateTimeFormatter.ofPattern("dd.MM.yyyy", Locale.GERMAN));
                ScenarioLogManager.getLogger().info("The day is not selectable. Trying {}", date);
            }
            if (chooseDateInAppointmentPicker(dateDesired, date)) {
                TestDataHelper.setTestData("new_appointment_date", date);
                return;
            }
        }
        Assert.fail("No selectable appointment day found from " + date);
    }

    /** @return false when the day is shown but disabled, so the caller can try the next day. */
    private boolean chooseDateInAppointmentPicker(LocalDate target, String date) {
        WebElement dateField = findElementByLocatorType("process_date", LocatorType.ID, true);
        dateField.sendKeys(Keys.ESCAPE);
        WebElement opener = findElementByLocatorType("#appointment-datepicker a.calendar-placement", LocatorType.CSSSELECTOR, true);
        ((JavascriptExecutor) DRIVER).executeScript("arguments[0].click();", opener);

        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        By monthHeader = By.cssSelector(".react-datepicker__current-month");
        wait.until(ExpectedConditions.visibilityOfElementLocated(monthHeader));

        DateTimeFormatter monthYear = DateTimeFormatter.ofPattern("MMMM yyyy", Locale.GERMAN);
        String targetMonth = target.format(monthYear);
        DateTimeFormatter shownMonth = DateTimeFormatter.ofPattern("d MMMM yyyy", Locale.GERMAN);
        String shown = "";
        boolean reachedMonth = false;
        for (int step = 0; step < 14; step++) {
            shown = DRIVER.findElement(monthHeader).getText().replace('\u00a0', ' ').trim();
            if (shown.equalsIgnoreCase(targetMonth)) {
                reachedMonth = true;
                break;
            }
            LocalDate shownDate = LocalDate.parse("1 " + shown, shownMonth);
            String navigation = shownDate.isBefore(target.withDayOfMonth(1))
                    ? ".react-datepicker__navigation--next"
                    : ".react-datepicker__navigation--previous";
            DRIVER.findElement(By.cssSelector(navigation)).click();
        }
        if (!reachedMonth) {
            Assert.fail("Appointment calendar did not reach " + targetMonth + ". It still shows " + shown + ".");
        }

        String dayText = Integer.toString(target.getDayOfMonth());
        By day = By.xpath("//div[contains(@class,'react-datepicker__day')"
                + " and not(contains(@class,'outside-month'))"
                + " and normalize-space(.)='" + dayText + "']");
        WebElement dayElement = wait.until(ExpectedConditions.presenceOfElementLocated(day));
        String dayClass = dayElement.getAttribute("class");
        if (dayClass != null && dayClass.contains("disabled")) {
            dateField.sendKeys(Keys.ESCAPE);
            return false;
        }
        wait.until(ExpectedConditions.elementToBeClickable(dayElement)).click();
        wait.until(ExpectedConditions.attributeToBe(By.id("process_date"), "value", date));
        CONTEXT.waitForSpinners();
        return true;
    }

    /**
     * Today's time list always offers Spontankunde ({@code 00-00}) even when no appointment slot is left.
     */
    private boolean selectWalkInOption(Select timeList, WebElement select) {
        boolean hasWalkIn = timeList.getOptions().stream().anyMatch(option -> option.getText().contains("Spontankunde"));
        if (!hasWalkIn) {
            return false;
        }
        timeList.selectByValue("00-00");
        fireProcessTimeChange(select);
        TestDataHelper.setTestData("new_appointment_time", "00:00");
        TestDataHelper.setTestData("appointment_booked_as_walk_in", "true");
        ScenarioLogManager.getLogger().info("No appointment slot left; selected Spontankunde.");
        return true;
    }

    public boolean hasBookAppointmentButton() {
        // Edge rebuilds the appointment form under us; a found button can go stale before isDisplayed.
        for (int attempt = 0; attempt < 5; attempt++) {
            try {
                List<WebElement> buttons = DRIVER.findElements(By.cssSelector("button.process-reserve"));
                for (WebElement button : buttons) {
                    if (button.isDisplayed()) {
                        return true;
                    }
                }
                return false;
            } catch (StaleElementReferenceException ignored) {
                // retry with a fresh find
            }
        }
        return false;
    }

    public void selectWalkInCustomer() {
        WebElement select = findElementByLocatorType(APPOINTMENT_TIME_LOCATOR_ID, LocatorType.ID, true);
        Assert.assertTrue(selectWalkInOption(new Select(select), select), "Spontankunde is not in the time list.");
        new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.elementToBeClickable(By.cssSelector("button.process-queue")));
    }

    /**
     * Firefox applies {@code selectByValue} without the {@code change} event jQuery uses to load
     * {@code button.process-reserve}. Without that event the form stays on Spontankunden hinzufügen.
     */
    private void fireProcessTimeChange(WebElement select) {
        ((JavascriptExecutor) DRIVER).executeScript(
                "var select = arguments[0];"
                        + "select.dispatchEvent(new Event('change', {bubbles: true}));"
                        + "var jq = window.jQuery || window.$;"
                        + "if (jq) { jq(select).trigger('change'); }",
                select);
    }

    /** A late button reload can drop Termin buchen after the slot is already selected. */
    private WebElement waitForBookAppointmentButton(WebDriverWait wait) {
        long[] lastRefresh = { 0L };
        return wait.ignoring(StaleElementReferenceException.class).until(driver -> {
            List<WebElement> buttons = driver.findElements(By.cssSelector("button.process-reserve"));
            for (WebElement button : buttons) {
                if (button.isDisplayed() && button.isEnabled()) {
                    return button;
                }
            }
            refreshAppointmentButtonsIfSlotSelected(lastRefresh);
            return null;
        });
    }

    private void refreshAppointmentButtonsIfSlotSelected(long[] lastRefresh) {
        long now = System.currentTimeMillis();
        if (now - lastRefresh[0] < 2000L) {
            return;
        }
        List<WebElement> selects = DRIVER.findElements(By.id(APPOINTMENT_TIME_LOCATOR_ID));
        if (selects.isEmpty()) {
            return;
        }
        String value = selects.get(0).getAttribute("value");
        if (value == null || value.isBlank() || "00-00".equals(value)) {
            return;
        }
        lastRefresh[0] = now;
        ScenarioLogManager.getLogger()
                .warn("Termin buchen is missing while slot {} is selected; loading the booking button again.", value);
        fireProcessTimeChange(selects.get(0));
    }

    public void selectTimeInNewAppointmentDropDownList(String time) {
        selectTimeInNewAppointmentDropDownList(time, Set.of(), false);
    }

    public void selectTimeInNewAppointmentDropDownList(String time, Set<String> excludedTimes) {
        selectTimeInNewAppointmentDropDownList(time, excludedTimes, false);
    }

    public void selectTimeInNewAppointmentDropDownList(String time, Set<String> excludedTimes, boolean fallBackToWalkIn) {
        selectTimeInNewAppointmentDropDownList(time, excludedTimes, fallBackToWalkIn, true);
    }

    public void selectTimeInNewAppointmentDropDownList(
            String time, Set<String> excludedTimes, boolean fallBackToWalkIn, boolean allowNextDay) {
        TestDataHelper.setTestData("appointment_booked_as_walk_in", "false");
        TestDataHelper.setTestData("booked_queue_date", "");
        ScenarioLogManager.getLogger().info("Trying to select time \"" + time + "\" in new appointment drop down list...");
        Pattern timeSlotPattern = Pattern.compile("([0-9][0-9]:[0-9][0-9]) \\(noch ([0-9]) frei\\)");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class, ElementClickInterceptedException.class);
        wait.pollingEvery(Duration.ofMillis(1000L));
        wait.withMessage("Could not locate any time slot elements in time!");
        int[] daysAhead = { 0 };
        try {
            wait.until((ExpectedCondition<Boolean>) waitDriver -> {
                TestDataHelper.setTestData("appointment_booked_as_walk_in", "false");
                CONTEXT.waitForSpinners();
                WebElement newAppointmentTimeDropDownList = findElementByLocatorType(APPOINTMENT_TIME_LOCATOR_ID, LocatorType.ID, true);
                scrollToCenterByVisibleElement(newAppointmentTimeDropDownList);
                Select newAppointmentTimeDropDownListSelections = new Select(newAppointmentTimeDropDownList);
                List<WebElement> options = newAppointmentTimeDropDownListSelections.getOptions();
                if (!options.isEmpty()) {
                    switch (time) {
                    case "<beliebig>":
                    case "<nächste>":
                        List<WebElement> bookableTimeSlots = options.stream()
                                .filter(option -> !option.getText().contains("Spontankunde"))
                                .filter(option -> {
                                    Matcher matcher = timeSlotPattern.matcher(option.getText());
                                    return matcher.find() && !excludedTimes.contains(matcher.group(1));
                                })
                                .collect(Collectors.toList());
                        if (bookableTimeSlots.isEmpty()) {
                            LocalDate viewed = BerlinTime.today().plusDays(daysAhead[0]);
                            // A holiday has no Terminkunde slots. A walk-in is not that appointment.
                            if (!FixtureHolidays.isClosed(viewed)
                                    && fallBackToWalkIn
                                    && selectWalkInOption(
                                            newAppointmentTimeDropDownListSelections,
                                            newAppointmentTimeDropDownList)) {
                                break;
                            }
                            return nextDayOrFail(daysAhead, allowNextDay);
                        }
                        WebElement webElement;
                        if (time.equals("<beliebig>")) {
                            final SecureRandom SECURE_RANDOM = new SecureRandom();
                            webElement = bookableTimeSlots.get(SECURE_RANDOM.nextInt(bookableTimeSlots.size()));
                        } else {
                            webElement = bookableTimeSlots.get(0);
                        }
                        Matcher timeSlotMatcher = timeSlotPattern.matcher(webElement.getText());
                        timeSlotMatcher.find();
                        newAppointmentTimeDropDownListSelections.selectByValue(webElement.getAttribute("value"));
                        fireProcessTimeChange(newAppointmentTimeDropDownList);
                        ScenarioLogManager.getLogger().info("Time \"" + timeSlotMatcher.group(1) + "\" selected!");
                        TestDataHelper.setTestData("new_appointment_time", timeSlotMatcher.group(1));
                        break;
                    default:
                        for (WebElement webElementInList : options) {
                            if (webElementInList.getText().contains(time)) {
                                newAppointmentTimeDropDownListSelections.selectByValue(time.replaceFirst(":", "-"));
                                fireProcessTimeChange(newAppointmentTimeDropDownList);
                                break;
                            }
                        }
                        TestDataHelper.setTestData("new_appointment_time", time);
                    }
                    CONTEXT.waitForSpinners();
                    // shifting focus away from the dropdown
                    clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "h2.board__heading", LocatorType.CSSSELECTOR, false);
                    // on false it will retry
                    String expectedTime = TestDataHelper.getTestData("new_appointment_time").replaceFirst(":", "-");
                    if (!findElementByLocatorType(APPOINTMENT_TIME_LOCATOR_ID, LocatorType.ID, true).getAttribute("value")
                            .equals(expectedTime)) {
                        ScenarioLogManager.getLogger().warn("Time not selected! Retrying...");
                        return false;
                    }
                    boolean bookedAsWalkIn = "true".equals(TestDataHelper.getTestData("appointment_booked_as_walk_in"));
                    String submitButton = bookedAsWalkIn ? "button.process-queue" : "button.process-reserve";
                    if (DRIVER.findElements(By.cssSelector(submitButton)).isEmpty()) {
                        ScenarioLogManager.getLogger().warn(
                                "Time \"" + expectedTime + "\" is set, the booking button is not in the form yet. Retrying...");
                        return false;
                    }
                    return true;
                } else {
                    return nextDayOrFail(daysAhead, allowNextDay);
                }
            });
        } catch (SkipException closedDay) {
            throw closedDay;
        } catch (Exception e) {
            Assert.fail("Selecting time \"" + TestDataHelper.getTestData("new_appointment_time") + "\" in new appointment drop down list has failed,", e);
        }
    }

    /**
     * Today's Terminkunde list is empty once fewer than three hours remain until 23:55.
     * The next day is opened for the whole day, so the form moves there and the time list is read again.
     */
    private boolean nextDayOrFail(int[] daysAhead, boolean allowNextDay) {
        LocalDate viewed = BerlinTime.today().plusDays(daysAhead[0]);
        if (!allowNextDay) {
            throw new SkipException("No appointment slot is left on " + viewed
                    + ", so this scenario cannot book a same-day appointment.");
        }
        return moveToNextDayWithSlots(daysAhead);
    }

    /**
     * A call uses today's queue. A future appointment returns ProcessNotCurrentDate,
     * and {@code ?date=} does not make it callable.
     */
    protected void skipWhenAppointmentIsNotToday() {
        LocalDate today = BerlinTime.today();
        String iso = TestDataHelper.getTestData("booked_queue_date");
        if (iso != null && !iso.isBlank()) {
            LocalDate booked = LocalDate.parse(iso);
            if (!booked.equals(today)) {
                throw new SkipException("Admin can call an appointment only on today. This one is on " + booked + ".");
            }
        }
        String epoch = TestDataHelper.getTestData("appointment_epoch");
        if (epoch == null || epoch.isBlank()) {
            return;
        }
        try {
            long timestamp = Long.parseLong(epoch.trim());
            long start = today.atStartOfDay(java.time.ZoneId.of("Europe/Berlin")).toEpochSecond();
            if (timestamp < start || timestamp >= start + 86_400L) {
                throw new SkipException("Admin can call an appointment only on today (" + today + ").");
            }
        } catch (NumberFormatException ignored) {
            // Not an epoch.
        }
    }

    /** The queue lists the selected day. Cleanup of a later booking opens that day. */
    protected void openQueueOnBookedDay() {
        String iso = TestDataHelper.getTestData("booked_queue_date");
        if (iso == null || iso.isBlank()) {
            return;
        }
        LocalDate booked = LocalDate.parse(iso);
        if (!booked.isAfter(BerlinTime.today())) {
            return;
        }
        String base = DRIVER.getCurrentUrl().replaceAll("[?#].*$", "");
        ScenarioLogManager.getLogger().info("Opening the queue on booked day {}", iso);
        DRIVER.navigate().to(base + "?date=" + iso);
        CONTEXT.waitForSpinners();
    }

    private boolean moveToNextDayWithSlots(int[] daysAhead) {
        LocalDate today = BerlinTime.today();
        while (daysAhead[0] < 14) {
            daysAhead[0]++;
            LocalDate day = today.plusDays(daysAhead[0]);
            if (FixtureHolidays.isClosed(day)) {
                continue;
            }
            String date = day.format(DateTimeFormatter.ofPattern("dd.MM.yyyy", Locale.GERMAN));
            TestDataHelper.setTestData("booked_queue_date", day.toString());
            ScenarioLogManager.getLogger().info("No Terminkunde slot left; opening {}", date);
            enterDateInNewAppointmentTextField(date);
            return false;
        }
        return false;
    }

    public void enterNameInNewAppointmentTextField(String name) {
        ScenarioLogManager.getLogger().info("Trying to enter name \"" + name + "\" in new appointment text field...");
        WebElement newAppointmentNameTextField = findElementByLocatorType("familyName", LocatorType.NAME, true);
        enterTextInWebElement(DEFAULT_EXPLICIT_WAIT_TIME, name, newAppointmentNameTextField);
        Assert.assertEquals(newAppointmentNameTextField.getAttribute("value"), name,
                "Entering name \"" + name + "\" in new appointment text field has failed...");
        TestDataHelper.setTestData("new_appointment_customer_name", name);
    }

    public void enterPhoneNumberInNewAppointmentTextField(String phoneNumber) {
        ScenarioLogManager.getLogger().info("Trying to enter phone number \"" + phoneNumber + "\" in new appointment text field...");
        WebElement newAppointmentTelephoneTextField = findElementByLocatorType("telephone", LocatorType.NAME, true);
        enterTextInWebElement(DEFAULT_EXPLICIT_WAIT_TIME, phoneNumber, newAppointmentTelephoneTextField);
        Assert.assertEquals(newAppointmentTelephoneTextField.getAttribute("value"), phoneNumber,
                "Entering phone number \"" + phoneNumber + "\" in new appointment text field has failed...");
        TestDataHelper.setTestData("new_appointment_customer_phone_number", phoneNumber);
    }

    public void enterEmailInNewAppointmentTextField(String email) {
        ScenarioLogManager.getLogger().info("Trying to enter email \"" + email + "\" in new appointment text field...");
        WebElement newAppointmentEmailTextField = findElementByLocatorType("email", LocatorType.NAME, true);
        enterTextInWebElement(DEFAULT_EXPLICIT_WAIT_TIME, email, newAppointmentEmailTextField);
        Assert.assertEquals(newAppointmentEmailTextField.getAttribute("value"), email,
                "Entering email \"" + email + "\" in new appointment text field has failed...");
        TestDataHelper.setTestData("new_appointment_customer_email", email);
    }

    /** ZMSKVR-1396 / ZMSKVR-1687: appointment form E-Mail must expose browser autofill hints. */
    public void assertNewAppointmentEmailFieldSupportsAutofill() {
        ScenarioLogManager.getLogger().info("Asserting new-appointment email input type and autocomplete");
        WebElement emailField = findElementByLocatorType("email", LocatorType.NAME, true);
        Assert.assertEquals(
                emailField.getAttribute("type"),
                "email",
                "Appointment E-Mail field must use type=\"email\"");
        Assert.assertEquals(
                emailField.getAttribute("autocomplete"),
                "email",
                "Appointment E-Mail field must use autocomplete=\"email\"");
    }

    public void enterNoteInNewAppointmentTextField(String note) {
        ScenarioLogManager.getLogger().info("Trying to enter note \"" + note + "\" in new appointment text area...");
        WebElement newAppointmentNoteTextArea = findElementByLocatorType("amendment", LocatorType.NAME, true);
        enterTextInWebElement(DEFAULT_EXPLICIT_WAIT_TIME, note, newAppointmentNoteTextArea);
        Assert.assertEquals(newAppointmentNoteTextArea.getAttribute("value"), note,
                "Entering email \"" + note + "\" in new appointment text are has failed...");
        TestDataHelper.setTestData("new_appointment_note", note);
    }

    public void selectServiceInNewAppointmentMultiList(String service) {
        ScenarioLogManager.getLogger().info("Trying to select service \"" + service + "\" in new appointment multi list...");
        CONTEXT.set();
        String resolvedService = service;
        if (service.equals("<beliebig>")) {
            WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
            wait.until(ExpectedConditions.numberOfElementsToBeMoreThan(By.xpath("//div[@id='select-requests']/ul/li/div/label/span"), 1));
            List<WebElement> availableServices = findElementsByLocatorType(
                    TestPropertiesHelper.getPropertyAsLong("defaultImplicitWaitTime", true, DefaultValues.DEFAULT_IMPLICIT_WAIT_TIME),
                    "//div[@id='select-requests']/ul/li/div/label/span", LocatorType.XPATH);
            final SecureRandom SECURE_RANDOM = new SecureRandom();
            resolvedService = availableServices.get(SECURE_RANDOM.nextInt(availableServices.size() - 1)).getText().replaceAll(" \\([0-9]+ min\\)$", "");
            ScenarioLogManager.getLogger().info("Randomly found service \"" + resolvedService + "\"");
        }
        final String serviceName = resolvedService;
        By serviceLabels = By.cssSelector("#select-requests ul li label span");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class);
        WebElement chosen = wait.until(driver -> closestServiceLabel(driver.findElements(serviceLabels), serviceName));
        String chosenText = normalizedText(chosen);
        ScenarioLogManager.getLogger().info("Selecting closest service label \"{}\"", chosenText);
        WebElement serviceCheckbox = chosen.findElement(By.xpath("./../input[contains(@class,'form-check-input')]"));
        scrollToCenterByVisibleElement(serviceCheckbox);
        ((JavascriptExecutor) DRIVER).executeScript("arguments[0].click();", serviceCheckbox);
        // Abwahlliste keeps a hidden row for every service. "Personalausweis" is also contained in
        // "Verlust oder Diebstahl Personalausweis", so the first match stays hidden after the short name is selected.
        final String selectedName = chosenText.replaceFirst(" \\(\\d+ min\\)$", "");
        By selectedNames = By.cssSelector("#deselect-requests li span:not(.request-count)");
        wait.withMessage("Selected service \"" + chosenText + "\" did not appear in Ausgewählte Dienstleistungen.");
        wait.until(driver -> {
            for (WebElement span : driver.findElements(selectedNames)) {
                try {
                    if (!span.isDisplayed()) {
                        continue;
                    }
                    String text = normalizedText(span);
                    if (selectedName.equals(text) || chosenText.equals(text)) {
                        return true;
                    }
                } catch (StaleElementReferenceException ignored) {
                    return null;
                }
            }
            return null;
        });
        TestDataHelper.setTestData("new_appointment_service", serviceName);
    }

    /**
     * A prefix such as "Einsicht in Bauakten für Finanz" also matches the longer
     * Zentralregistratur service. The shortest label is the service the step named.
     */
    private WebElement closestServiceLabel(List<WebElement> labels, String service) {
        WebElement best = null;
        int bestLength = Integer.MAX_VALUE;
        for (WebElement label : labels) {
            String text;
            try {
                text = normalizedText(label);
            } catch (StaleElementReferenceException ignored) {
                return null;
            }
            if (!text.contains(service) || text.length() >= bestLength) {
                continue;
            }
            best = label;
            bestLength = text.length();
        }
        return best;
    }

    /**
     * The duration select follows the selected services. Wait until it shows their slot sum
     * before a time is picked, so a later service is not booked against the previous duration.
     */
    public void waitUntilSlotCountMatchesSelectedServices() {
        By boxes = By.cssSelector("#deselect-requests li input[data-slots]");
        By slotCount = By.id("appointmentForm_slotCount");
        new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .ignoring(StaleElementReferenceException.class)
                .withMessage("Termindauer did not follow the selected services.")
                .until(driver -> {
                    int sum = 0;
                    int visible = 0;
                    for (WebElement box : driver.findElements(boxes)) {
                        WebElement row = box.findElement(By.xpath("./ancestor::li[1]"));
                        if (!row.isDisplayed()) {
                            continue;
                        }
                        String slots = box.getAttribute("data-slots");
                        if (slots == null || !slots.matches("\\d+")) {
                            return false;
                        }
                        visible++;
                        sum += Integer.parseInt(slots);
                    }
                    if (visible == 0) {
                        return false;
                    }
                    if (sum < 1) {
                        sum = 1;
                    }
                    List<WebElement> duration = driver.findElements(slotCount);
                    if (duration.isEmpty()) {
                        return true;
                    }
                    return Integer.toString(sum).equals(duration.get(0).getAttribute("value"));
                });
    }

    public void increaseSelectedServiceCount(String service, int times) {
        ScenarioLogManager.getLogger().info("Increasing the count of selected service \"{}\" by {}", service, times);
        By plus = By.xpath(selectedServiceRow(service) + "//input[@class='plus']");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        for (int i = 0; i < times; i++) {
            wait.until(ExpectedConditions.elementToBeClickable(plus)).click();
            CONTEXT.waitForSpinners();
        }
    }

    public void clearSelectedServiceList() {
        ScenarioLogManager.getLogger().info("Clearing the selected service list...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "button.clear-list", LocatorType.CSSSELECTOR, false);
        CONTEXT.waitForSpinners();
    }

    public void assertSelectedServiceCount(String service, int expectedCount) {
        By count = By.xpath(selectedServiceRow(service) + "//span[@class='request-count']");
        WebElement countElement = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.visibilityOfElementLocated(count));
        Assert.assertEquals(countElement.getText().trim(), Integer.toString(expectedCount),
                "Selected service \"" + service + "\" has the wrong count.");
    }

    public void assertSelectedServiceHidden(String service) {
        By row = By.xpath(selectedServiceRow(service));
        new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .withMessage("Service \"" + service + "\" is still in the selected list.")
                .until(driver -> driver.findElements(row).stream().noneMatch(WebElement::isDisplayed));
    }

    private String selectedServiceRow(String service) {
        return "//ul[@aria-label='Dienstleistungen Abwahlliste']//li[.//span[normalize-space(.)='" + service + "']]";
    }

    public void clickOnBookAppointmentButton(boolean assertErrors) {
        ScenarioLogManager.getLogger().info("Trying to click on \"book appointment\" button...");
    
        // Always reset context to avoid iframe / window leakage from previous tests
        DRIVER.switchTo().defaultContent();
    
        // Wait for loading spinners to disappear BEFORE interacting
        CONTEXT.waitForSpinners();
    
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME * 2L));
        // Cap each Termin-buchen poll so a vanished slot can reselect instead of burning 120s.
        WebDriverWait bookButtonWait = new WebDriverWait(DRIVER, Duration.ofSeconds(20));
        AtomicReference<String> newAppointmentNumber = new AtomicReference<>("");
        AtomicBoolean validationErrorsVisible = new AtomicBoolean(false);
        Set<String> skippedTimes = new HashSet<>();
        final int maxBookingAttempts = 6;
        fillCustomTextfieldsForSpontaneousCustomerIfNeeded();
    
        for (int attempt = 1; attempt <= maxBookingAttempts; attempt++) {
            if (attempt > 1) {
                String previousTime = TestDataHelper.getTestData("new_appointment_time");
                if (previousTime != null && !previousTime.isBlank()) {
                    skippedTimes.add(previousTime);
                }
                ScenarioLogManager.getLogger().warn(
                        "Slot \"" + previousTime + "\" was not booked; trying the next available slot (attempt "
                                + attempt + "/" + maxBookingAttempts + ")...");
                CONTEXT.waitForSpinners();
                selectTimeInNewAppointmentDropDownList("<nächste>", skippedTimes);
                fillCustomTextfieldsForSpontaneousCustomerIfNeeded();
            }
    
            WebElement bookButton;
            try {
                bookButton = waitForBookAppointmentButton(bookButtonWait);
            } catch (TimeoutException e) {
                ScenarioLogManager.getLogger().warn(
                        "Termin buchen not ready (attempt " + attempt + "/" + maxBookingAttempts
                                + "); will try another slot.");
                continue;
            }
    
            try {
                ((JavascriptExecutor) DRIVER).executeScript("arguments[0].scrollIntoView({block:'center'});", bookButton);
                ((JavascriptExecutor) DRIVER).executeScript("arguments[0].click();", bookButton);
            } catch (StaleElementReferenceException | ElementClickInterceptedException | TimeoutException e) {
                ScenarioLogManager.getLogger().warn(
                        "Book click did not complete (attempt " + attempt + "/" + maxBookingAttempts + ").");
                continue;
            }
    
            CONTEXT.waitForSpinners();
    
            try {
                wait.until(driver -> {
                    CONTEXT.waitForSpinners();
    
                    List<WebElement> errorElements = driver.findElements(By.cssSelector("ul.error-list li[data-key]"));
    
                    if (!errorElements.isEmpty()) {
                        for (WebElement element : errorElements) {
                            String key = element.getAttribute("data-key");
                            ScenarioLogManager.getLogger()
                                    .error("Booking rejected ({}): {}", key, element.getText());
                            switch (key) {
                            case "familyName":
                                TestDataHelper.setTestData(
                                        "Fehler-Name",
                                        "Fehler: Es muss ein aussagekräftiger Name eingegeben werden."
                                );
                                break;
                            case "email":
                                TestDataHelper.setTestData(
                                        "Fehler-Email",
                                        "Fehler: Für den Email-Versand muss eine gültige E-Mail Adresse angegeben werden."
                                );
                                break;
                            case "requests":
                                TestDataHelper.setTestData(
                                        "Fehler-Dienstleistung",
                                        "Fehler: Es muss mindestens eine Dienstleistung ausgewählt werden!"
                                );
                                break;
                            case "customTextfield":
                            case "customTextfield2":
                                TestDataHelper.setTestData(
                                        "Fehler-Bemerkung",
                                        "Fehler: Die zusätzliche Bemerkung fehlt."
                                );
                                break;
                            default:
                                break;
                            }
                        }
                        validationErrorsVisible.set(true);
                        return true;
                    }
    
                    List<WebElement> successHeader = driver.findElements(
                            By.xpath("//h2[normalize-space()='Termin wurde erfolgreich eingetragen']")
                    );
    
                    if (!successHeader.isEmpty()) {
                        WebElement dtElement = driver.findElement(
                                By.xpath("//dt[starts-with(normalize-space(), 'Termin-Nr.')]")
                        );
                        Matcher matcher = Pattern.compile("Termin-Nr\\.\\s*([A-Za-z]*[0-9]+)").matcher(dtElement.getText());
                        if (matcher.find()) {
                            newAppointmentNumber.set(matcher.group(1));
                            return true;
                        }
                    }
    
                    return false;
                });
            } catch (TimeoutException e) {
                ScenarioLogManager.getLogger().error(
                        "Timeout while waiting for success or error message after booking click (attempt "
                                + attempt + "/" + maxBookingAttempts + ").");
            }
    
            if (validationErrorsVisible.get() || !newAppointmentNumber.get().isEmpty()) {
                break;
            }
        }
    
        // -----------------------------
        // Assertions
        // -----------------------------
        if (assertErrors) {
            Assert.assertNotEquals(
                    newAppointmentNumber.get(),
                    "",
                    "Click on \"book appointment\" button has failed! Appointment number is not displayed."
            );
    
            Assert.assertNull(
                    TestDataHelper.getTestData("Fehler-Name"),
                    TestDataHelper.getTestData("Fehler-Name") + ","
            );
    
            Assert.assertNull(
                    TestDataHelper.getTestData("Fehler-Email"),
                    TestDataHelper.getTestData("Fehler-Email") + ","
            );
    
            Assert.assertNull(
                    TestDataHelper.getTestData("Fehler-Dienstleistung"),
                    TestDataHelper.getTestData("Fehler-Dienstleistung") + ","
            );
        }
    
        if (!newAppointmentNumber.get().isEmpty()) {
            TestDataHelper.setTestData("new_appointment_number", newAppointmentNumber.get());
        }
    }

    /**
     * Fills {@code customTextfield} / {@code customTextfield2} when the location enables them
     * (e.g. required "Zusätzliche Bemerkungen" on Ruppertstraße). No-op if those text areas are absent.
     */
    public void fillCustomTextfieldsForSpontaneousCustomerIfNeeded() {
        ScenarioLogManager.getLogger().info("Filling scope custom text fields on spontaneous customer form if present...");
        CONTEXT.set();
        CONTEXT.waitForSpinners();
        for (String fieldName : new String[] { "customTextfield", "customTextfield2" }) {
            List<WebElement> found = DRIVER.findElements(By.xpath("//textarea[@name='" + fieldName + "']"));
            if (found.isEmpty()) {
                continue;
            }
            WebElement textarea = found.get(0);
            if (!textarea.isDisplayed()) {
                continue;
            }
            String current = textarea.getAttribute("value");
            if (current == null || current.isBlank()) {
                current = textarea.getText();
            }
            if (current != null && !current.isBlank()) {
                continue;
            }
            String text = "ATAF UI-Test " + fieldName;
            enterTextInWebElement(DEFAULT_EXPLICIT_WAIT_TIME, text, textarea);
            TestDataHelper.setTestData("spontaneous_" + fieldName, text);
        }
    }

    public void fillCustomTextfield(String fieldName, String value) {
        if (value == null || value.isBlank()) {
            return;
        }
        CONTEXT.set();
        WebElement textarea = findElementByLocatorType("//textarea[@name='" + fieldName + "']", LocatorType.XPATH, true);
        enterTextInWebElement(DEFAULT_EXPLICIT_WAIT_TIME, value, textarea);
    }

    public String clickOnAddSpontaneousCustomer() {
        ScenarioLogManager.getLogger().info("Trying to click on \"Add spontaneous customer\"  button...");
        fillCustomTextfieldsForSpontaneousCustomerIfNeeded();
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME * 2, "//button[text()='Spontankunden hinzufügen']", LocatorType.XPATH, false, CONTEXT);
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME * 2, "//h2[text()='Spontankunde wurde erfolgreich eingetragen']", LocatorType.XPATH, false, CONTEXT),
                "Click on \"Add spontaneous customer\"  button has failed! Success message is not displayed!");
        Pattern appointmentNumberPattern = Pattern.compile("^Termin-Nr\\.\\s*([A-Za-z]*[0-9]+).*");
        Matcher appointmentNumberMatcher = appointmentNumberPattern.matcher(
                getWebElementText(DEFAULT_EXPLICIT_WAIT_TIME * 2, "//dt[starts-with(normalize-space(), 'Termin-Nr.')]", LocatorType.XPATH, CONTEXT));
        Assert.assertTrue(appointmentNumberMatcher.find(), "Click on \"Add spontaneous customer\"  button has failed! Waiting number is not displayed!");
        TestDataHelper.setTestData("new_waiting_number", appointmentNumberMatcher.group(1));
        return appointmentNumberMatcher.group(1);
    }

    public void saveAppointmentWithOneMoreSlot() {
        CONTEXT.set();
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement slotCount = wait.until(ExpectedConditions.visibilityOfElementLocated(By.id("appointmentForm_slotCount")));
        new Select(slotCount).selectByValue("2");
        WebElement note = DRIVER.findElement(By.name("amendment"));
        note.clear();
        note.sendKeys("Muster Hinweis");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(@class,'process-save')]", LocatorType.XPATH, false, CONTEXT);
        WebElement dialog = wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.xpath("//*[contains(@class,'dialog')][contains(.,'erfolgreich aktualisiert')]")));
        dialog.findElement(By.cssSelector("button.button-ok")).click();
        wait.until(ExpectedConditions.invisibilityOf(dialog));
    }

    public void clickOnEditProcessButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"edit process\" button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(text(),'Termin bearbeiten')]", LocatorType.XPATH, false, CONTEXT);
    }

    public void checkProcessEditFormIsVisible() {
        ScenarioLogManager.getLogger().info("Checking if process edit form is visible...");
        CONTEXT.waitForSpinners();

        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//input[@id='process_date']", LocatorType.XPATH, false, CONTEXT), "Process edit form is not visible!");

        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.withMessage("The expected walk-in customer was not loaded into the edit form!");

        wait.until(ExpectedConditions.textToBePresentInElementValue(By.xpath("//input[@name='familyName']"), TestDataHelper.getTestData("customer_name")));
    }

    public void checkAppointmentEditFormIsVisible() {
        ScenarioLogManager.getLogger().info("Checking if appointment edit form is visible...");
        CONTEXT.waitForSpinners();

        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//input[@id='process_date']", LocatorType.XPATH, false, CONTEXT), "Appointment edit form is not visible!");

        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.withMessage("The expected appointment customer was not loaded into the edit form!");

        wait.until(ExpectedConditions.textToBePresentInElementValue(By.xpath("//input[@name='familyName']"), TestDataHelper.getTestData("new_appointment_customer_name"))); 
    }

    public void clickOnCloseButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"Close\"  button...");
        CONTEXT.set();
        // text() misses the button when Firefox splits the label. The success dialog's
        // Schließen is the button-ok; the mail form uses button-abort.
        By close = By.xpath("//button[contains(@class,'button-ok') and normalize-space(.)='Schließen']");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement button = wait.ignoring(StaleElementReferenceException.class).until(driver -> {
            for (WebElement candidate : driver.findElements(close)) {
                try {
                    if (candidate.isDisplayed()) {
                        return candidate;
                    }
                } catch (StaleElementReferenceException ignored) {
                    // dialog re-rendered
                }
            }
            return null;
        });
        ((JavascriptExecutor) DRIVER).executeScript("arguments[0].scrollIntoView({block:'center'});", button);
        try {
            button.click();
        } catch (StaleElementReferenceException | ElementClickInterceptedException e) {
            button = wait.ignoring(StaleElementReferenceException.class).until(driver -> {
                for (WebElement candidate : driver.findElements(close)) {
                    if (candidate.isDisplayed()) {
                        return candidate;
                    }
                }
                return null;
            });
            ((JavascriptExecutor) DRIVER).executeScript("arguments[0].click();", button);
        }
    }

    public void clickOnOkButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"Ok\"  button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(text(),'Ok')]", LocatorType.XPATH, false);
    }

    public void clickOnPrintAppointmentNumberButton() {
        ScenarioLogManager.getLogger().info("Trying to click on \"print appointment number\"  button...");
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(text(),'Wartenummer drucken')]", LocatorType.XPATH, false, CONTEXT);
    }

    public void checkAppointmentConfirmationPrint() {
        ScenarioLogManager.getLogger().info("Checking appointment confirmation print...");
        WebElement title = waitForElementByXpath(DEFAULT_EXPLICIT_WAIT_TIME, "//h1[@class='main-title']", false, false);
        Assert.assertEquals(title.getText(), "Vorgangsnummer drucken", "Title \"Vorgangsnummer drucken\" is not visible!");
        WebElement appointmentNumber = waitForElementByXpath(DEFAULT_EXPLICIT_WAIT_TIME, "//div[@class='print-number']", false, false);
        Assert.assertEquals(appointmentNumber.getText(), TestDataHelper.getTestData("new_appointment_number"),
                "Appointment number \"" + TestDataHelper.getTestData("new_appointment_number") + "\" is not visible!");
        String reservationDateString = LocalDate.parse(TestDataHelper.getTestData("new_appointment_date"), DateTimeFormatter.ofPattern("dd.MM.yyyy"))
                .format(DateTimeFormatter.ofPattern("eee dd.MM.yyyy", Locale.GERMANY));
        WebElement reservationDateAndTime = waitForElementByXpath(DEFAULT_EXPLICIT_WAIT_TIME, "//div[@class='print-content']/span/span", false, false);
        Assert.assertEquals(reservationDateAndTime.getText().trim(),
                "Ihr Termin ist am " + reservationDateString + " um " + TestDataHelper.getTestData("new_appointment_time") + " Uhr.",
                "Appointment date \"" + reservationDateString + "\" and time \"" + TestDataHelper.getTestData("new_appointment_time") + "\" are not visible!");
        WebElement location = waitForElementByXpath(DEFAULT_EXPLICIT_WAIT_TIME, "//div[@class='print-content']/span[2]", false, false);
        Assert.assertEquals(location.getText().split("\n")[2].trim(), "Standort: " + TestDataHelper.getTestData("location"),
                "Appointment location \"" + TestDataHelper.getTestData("location") + "\" is not visible!");
    }

    public void clickOnDeleteIcon() {
        ScenarioLogManager.getLogger().info("Trying to click on \"delete\" icon...");
        final String TRASH_BIN_ICON_LOCATOR_XPATH = "//i[contains(@class,'fa-trash-alt')]";
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, TRASH_BIN_ICON_LOCATOR_XPATH, LocatorType.XPATH, false);
        Alert alert = waitForAlertIsPresent(DEFAULT_EXPLICIT_WAIT_TIME);
        alert.accept();
        Assert.assertTrue(isWebElementInvisible(DEFAULT_EXPLICIT_WAIT_TIME, TRASH_BIN_ICON_LOCATOR_XPATH, LocatorType.XPATH),
                "Click on \"delete\" icon has failed! It is still visible!");
    }

    public void clickOnDeleteOpeningHoursWithNote(String note) {
        ScenarioLogManager.getLogger().info("Trying to click on \"delete\" opening hour with note...");
        final String TRASH_BIN_ICON_LOCATOR_XPATH = "(//tr[td[contains(text(), '" + note + "')]]//i[contains(@class, 'fa-trash-alt')])[last()]";
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, TRASH_BIN_ICON_LOCATOR_XPATH, LocatorType.XPATH, false);
        Alert alert = waitForAlertIsPresent(DEFAULT_EXPLICIT_WAIT_TIME);
        alert.accept();
        Assert.assertTrue(isWebElementInvisible(DEFAULT_EXPLICIT_WAIT_TIME, TRASH_BIN_ICON_LOCATOR_XPATH, LocatorType.XPATH),
                "Click on \"delete\" icon has failed! It is still visible!");

    }

    public void checkQueueElementsVisible() {
        ScenarioLogManager.getLogger().info("Checking if queue table is visible...");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, LocatorType.ID, false, CONTEXT),
                "Queue table is not visible!");
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, LocatorType.ID, false));

        ScenarioLogManager.getLogger().info("Checking if table header elements are visible...");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[1 and text() = 'Lfdnr.']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Lfdnr.\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[2 and text() = 'Uhrzeit']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Uhrzeit\" is not visible!");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[3 and text() = 'Nr.']",
                LocatorType.XPATH, false, CONTEXT), "Column head \"Nr.\" is not visible!");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME,
                "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[contains(text(), 'Name') and .//small[contains(text(), '(Aufrufe)')]]",
                LocatorType.XPATH, false, CONTEXT), "Column head \"Name (Aufrufe)\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[5 and text() = 'Telefon']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Telefon\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[6 and text() = 'Mail']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Mail\" is not visible!");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME,
                        "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[7 and text() = 'Dienstleistung']", LocatorType.XPATH, false, CONTEXT),
                "Column head \"Dienstleistung\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[8 and text() = 'Anmerkung']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Anmerkung\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[9 and text() = 'Wartezeit']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Wartezeit\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[10]", LocatorType.XPATH, false,
                        CONTEXT), "Column head for delete buttons is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[11]", LocatorType.XPATH, false,
                        CONTEXT), "Column head for edit buttons is not visible!");
    }

    public void checkQueueElementsVisibleWithoutSMS() {
        ScenarioLogManager.getLogger().info("Checking if queue table is visible...");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, LocatorType.ID, false, CONTEXT),
                "Queue table is not visible!");
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, LocatorType.ID, false));

        ScenarioLogManager.getLogger().info("Checking if table header elements are visible...");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[1 and text() = 'Lfdnr.']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Lfdnr.\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[2 and text() = 'Uhrzeit']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Uhrzeit\" is not visible!");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[3 and text() = 'Nr.']",
                LocatorType.XPATH, false, CONTEXT), "Column head \"Nr.\" is not visible!");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME,
                        "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[4 and string() = 'Name (Aufrufe)']", LocatorType.XPATH, false, CONTEXT),
                "Column head \"Name (Aufrufe)\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[5 and text() = 'Telefon']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Telefon\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[6 and text() = 'Mail']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Mail\" is not visible!");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME,
                        "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[7 and text() = 'Dienstleistung']", LocatorType.XPATH, false, CONTEXT),
                "Column head \"Dienstleistung\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[8 and text() = 'Anmerkung']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Anmerkung\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[9 and text() = 'Wartezeit']",
                        LocatorType.XPATH, false, CONTEXT), "Column head \"Wartezeit\" is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[10]", LocatorType.XPATH, false,
                        CONTEXT), "Column head for delete buttons is not visible!");
        Assert.assertTrue(
                isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, "//table[@id='" + APPOINTMENT_QUEUE_TABLE_LOCATOR_ID + "']//th[11]", LocatorType.XPATH, false,
                        CONTEXT), "Column head for edit buttons is not visible!");
    }

    public void showTheFinishedAppointmentTable() {
        ScenarioLogManager.getLogger().info("Trying to show the finished appointments table...");
    
        CONTEXT.waitForSpinners();
    
        final By headerToggle = By.id("finished-appointments-control");          // <h2 id="finished-appointments-control">
        final By finishedTable = By.id(APPOINTMENT_FINISHED_TABLE_LOCATOR_ID);   // "table-finished-appointments"
    
        WebDriverWait wait = new WebDriverWait(DRIVER, java.time.Duration.ofSeconds(20));
    
        wait.ignoring(StaleElementReferenceException.class, ElementClickInterceptedException.class);
        wait.until(ExpectedConditions.visibilityOfElementLocated(headerToggle));

        // If table is already visible, nothing to do
        if (isElementVisible(finishedTable, 2)) {
            return;
        }

        // The queue refresh replaces this header between find and click. The click
        // toggles, so it runs only while the section is collapsed. Stale and
        // intercepted clicks stay inside this wait and retry until it times out.
        final By finishedSection = By.id("finished-appointments-content");
        try {
            wait.until(driver -> {
                List<WebElement> tables = driver.findElements(finishedTable);
                if (!tables.isEmpty() && tables.get(0).isDisplayed()) {
                    return true;
                }
                List<WebElement> sections = driver.findElements(finishedSection);
                boolean collapsed = sections.isEmpty()
                        || String.valueOf(sections.get(0).getAttribute("class")).contains("hidden");
                if (!collapsed) {
                    return false;
                }
                List<WebElement> headers = driver.findElements(headerToggle);
                if (headers.isEmpty() || !headers.get(0).isDisplayed()) {
                    return false;
                }
                scrollToCenterByVisibleElement(headers.get(0));
                driver.findElement(headerToggle).click();
                return false;
            });
        } catch (TimeoutException e) {
            Assert.fail("Finished appointments table did not become visible after toggling.");
        }
    }

    private boolean isElementVisible(By locator, int timeoutSeconds) {
        try {
            new org.openqa.selenium.support.ui.WebDriverWait(DRIVER, java.time.Duration.ofSeconds(timeoutSeconds))
                .until(org.openqa.selenium.support.ui.ExpectedConditions.visibilityOfElementLocated(locator));
            return true;
        } catch (org.openqa.selenium.TimeoutException e) {
            return false;
        }
    }

    public Duration getFinishedAppointmentWaitingTime(String customer) {
        ScenarioLogManager.getLogger().info("Trying to get waiting time for " + customer + "  under the finished appointments table...");
        isCustomerVisibleInFinishedTable(customer);
        String xpath = "//table[@id='table-finished-appointments']//tr[td[position() = 3 and contains(., '" + customer + "')]]/td[6]";
        WebElement waitingTimeElement = DRIVER.findElement(By.xpath(xpath));

        String waitingTimeText = waitingTimeElement.getText();

        DateTimeFormatter formatter = DateTimeFormatter.ofPattern("H:mm:ss");
        LocalTime time = LocalTime.parse(waitingTimeText, formatter);
        Duration waitingTime = Duration.ofHours(time.getHour()).plusMinutes(time.getMinute()).plusSeconds(time.getSecond());

        return waitingTime;
    }

    public Duration getFinishedAppointmentProcessingTime(String customer) {
        ScenarioLogManager.getLogger().info("Trying to get processing time for " + customer + " under the finished appointments table...");
        // Columns: 6=Wartezeit, 7=Wegezeit, 8=Bearbeitungszeit (Wegezeit added in ZMSKVR-1250)
        String xpath = "//table[@id='table-finished-appointments']//tr[td[position() = 3 and contains(., '" + customer + "')]]/td[8]";
        WebElement processingTimeElement = DRIVER.findElement(By.xpath(xpath));
        Assert.assertTrue(processingTimeElement.isDisplayed(), "Customer '" + customer + "' not found in finished appointments!");
        String processingTimeText = processingTimeElement.getText();
        Assert.assertFalse(processingTimeText.isEmpty(), "Processing time for customer '" + customer + "' is empty!");
        DateTimeFormatter formatter = DateTimeFormatter.ofPattern("H:mm:ss");
        LocalTime time = LocalTime.parse(processingTimeText, formatter);
        Duration processingTime = Duration.ofHours(time.getHour()).plusMinutes(time.getMinute()).plusSeconds(time.getSecond());

        return processingTime;
    }

    public void SelectClusterLocation(String location) {
        String xpath = "//form[@action='/terminvereinbarung/admin/workstation/select/']//select[@name='scope']";
        WebElement clusterLocations = findElementByLocatorType(xpath, LocatorType.XPATH, true);
        Assert.assertNotNull(clusterLocations, "Cluster location dropdown element not found!");
        scrollToCenterByVisibleElement(clusterLocations);
        Select clusterLocationSelections = new Select(clusterLocations);
        List<WebElement> options = clusterLocationSelections.getOptions();
        boolean locationFound = false;
        for (WebElement option : options) {
            if (option.getText().equals(location)) {
                locationFound = true;
                break;
            }
        }
        Assert.assertTrue(locationFound, "Cluster location '" + location + "' not found in dropdown!");

        clusterLocationSelections.selectByVisibleText(location);
    }

    public void confirmClusterLocationSelection() {
        ScenarioLogManager.getLogger().info("Trying to confirm selection of cluster location...");
        Assert.assertTrue(isWebElementVisible(DEFAULT_EXPLICIT_WAIT_TIME, ".button.button--default.button-ok", LocatorType.CSSSELECTOR, true));
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, ".button.button--default.button-ok", LocatorType.CSSSELECTOR, false);
    }

    public void checkForValuesInQueueColumn(String column, String... searchStrings) {
        ScenarioLogManager.getLogger().info("Checking for values to be visible in '{}' column of the waiting list...", column);
        CONTEXT.waitForSpinners();
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, LocatorType.ID, false));
        areValuesVisibleInTableColumn(APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, LocatorType.ID, column, searchStrings);
    }

    public void isQueueEmpty() {
        ScenarioLogManager.getLogger().info("Checking for the queue to be empty...");
        CONTEXT.waitForSpinners();
        boolean isQueueInvisible = isWebElementInvisible(DEFAULT_EXPLICIT_WAIT_TIME, APPOINTMENT_QUEUE_TABLE_LOCATOR_ID, LocatorType.ID);
        Assert.assertTrue(isQueueInvisible, "Queue is not empty: The appointment queue table is still visible.");
    }

    public void checkForValuesInParkingTableColumn(String column, String... searchStrings) {
        ScenarioLogManager.getLogger().info("Checking for values to be visible in '{}' column of the parking table...", column);
        CONTEXT.waitForSpinners();
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_PARKED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        areValuesVisibleInTableColumn(APPOINTMENT_PARKED_TABLE_LOCATOR_ID, LocatorType.ID, column, searchStrings);
    }

    /** ZMSKVR-1113 / ZMSKVR-1182: Zimmernummer sits between Nr. and Name in Geparkte Termine. */
    public void assertParkedTableZimmernummerColumnBetweenNrAndName() {
        ScenarioLogManager.getLogger()
                .info("Asserting Zimmernummer column sits between Nr. and Name in parked appointments");
        CONTEXT.waitForSpinners();
        By parkedTable = By.id(APPOINTMENT_PARKED_TABLE_LOCATOR_ID);
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.until(ExpectedConditions.visibilityOfElementLocated(parkedTable));
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_PARKED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        List<WebElement> headers = DRIVER.findElements(
                By.cssSelector("#" + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + " thead th"));
        // Keep empty <th> labels so indexes match physical columns (Zimmernummer adjacency).
        List<String> labels = headers.stream()
                .map(header -> header.getText().replace('\u00a0', ' ').trim())
                .toList();
        int nr = indexOfHeader(labels, "Nr.");
        int room = indexOfHeader(labels, "Zimmernummer");
        int name = indexOfHeaderStartsWith(labels, "Name");
        Assert.assertTrue(nr >= 0, "Parked table missing Nr. column. Headers: " + labels);
        Assert.assertTrue(room >= 0, "Parked table missing Zimmernummer column. Headers: " + labels);
        Assert.assertTrue(name >= 0, "Parked table missing Name column. Headers: " + labels);
        Assert.assertEquals(room, nr + 1, "Zimmernummer must follow Nr. Headers: " + labels);
        Assert.assertEquals(name, room + 1, "Name must follow Zimmernummer. Headers: " + labels);
    }

    /**
     * ZMSKVR-1113 / ZMSKVR-1182: parked row shows the Platz-Nr. from the call that parked it.
     * Match Nr. by the full display number first (prefix scopes like N3). Digits-only matching
     * alone can hit a leftover row when another process shares the numeric suffix.
     */
    public void assertParkedAppointmentShowsRoomNumber(String token, String roomNumber) {
        String shown = token == null ? "" : token.trim();
        String numOnly = shown.replaceAll("\\D+", "");
        ScenarioLogManager.getLogger()
                .info("Asserting parked appointment shows expected Zimmernummer");
        CONTEXT.waitForSpinners();
        By parkedTable = By.id(APPOINTMENT_PARKED_TABLE_LOCATOR_ID);
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.until(ExpectedConditions.visibilityOfElementLocated(parkedTable));
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_PARKED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        List<WebElement> headers = DRIVER.findElements(
                By.cssSelector("#" + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + " thead th"));
        List<String> labels = headers.stream()
                .map(header -> header.getText().replace('\u00a0', ' ').trim())
                .toList();
        int nr = indexOfHeader(labels, "Nr.");
        int room = indexOfHeader(labels, "Zimmernummer");
        Assert.assertTrue(nr >= 0, "Parked table missing Nr. column. Headers: " + labels);
        Assert.assertTrue(room >= 0, "Parked table missing Zimmernummer column. Headers: " + labels);
        String nrMatch = shown.matches(".*\\p{L}.*")
                ? "normalize-space(.)='" + shown + "'"
                : "(normalize-space(.)='" + shown + "' or normalize-space(.)='" + numOnly + "')";
        By roomCell = By.xpath(
                "//table[@id='" + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + "']"
                        + "//tbody/tr[td[count(preceding-sibling::td)=" + nr + "][" + nrMatch + "]]"
                        + "/td[count(preceding-sibling::td)=" + room + "]");
        WebElement cell = wait.until(ExpectedConditions.visibilityOfElementLocated(roomCell));
        Assert.assertEquals(
                cell.getText().trim(),
                roomNumber,
                "Parked appointment " + shown + " must show Zimmernummer " + roomNumber);
    }

    /**
     * Same Zimmernummer check, keyed by the unique customer name (avoids Nr. collisions).
     */
    public void assertParkedAppointmentForCustomerShowsRoomNumber(String customerName, String roomNumber) {
        ScenarioLogManager.getLogger()
                .info("Asserting parked appointment for customer shows expected Zimmernummer");
        CONTEXT.waitForSpinners();
        By parkedTable = By.id(APPOINTMENT_PARKED_TABLE_LOCATOR_ID);
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.until(ExpectedConditions.visibilityOfElementLocated(parkedTable));
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_PARKED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        List<WebElement> headers = DRIVER.findElements(
                By.cssSelector("#" + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + " thead th"));
        List<String> labels = headers.stream()
                .map(header -> header.getText().replace('\u00a0', ' ').trim())
                .toList();
        int room = indexOfHeader(labels, "Zimmernummer");
        int name = indexOfHeaderStartsWith(labels, "Name");
        Assert.assertTrue(room >= 0, "Parked table missing Zimmernummer column. Headers: " + labels);
        Assert.assertTrue(name >= 0, "Parked table missing Name column. Headers: " + labels);
        By roomCell = By.xpath(
                "//table[@id='" + APPOINTMENT_PARKED_TABLE_LOCATOR_ID + "']"
                        + "//tbody/tr[td[count(preceding-sibling::td)=" + name + "]"
                        + "[starts-with(normalize-space(.),'" + customerName + "')]]"
                        + "/td[count(preceding-sibling::td)=" + room + "]");
        WebElement cell = wait.until(ExpectedConditions.visibilityOfElementLocated(roomCell));
        Assert.assertEquals(
                cell.getText().trim(),
                roomNumber,
                "Parked appointment for " + customerName + " must show Zimmernummer " + roomNumber);
    }

    private static int indexOfHeader(List<String> labels, String expected) {
        for (int i = 0; i < labels.size(); i++) {
            if (expected.equals(labels.get(i))) {
                return i;
            }
        }
        return -1;
    }

    private static int indexOfHeaderStartsWith(List<String> labels, String prefix) {
        for (int i = 0; i < labels.size(); i++) {
            if (labels.get(i).startsWith(prefix)) {
                return i;
            }
        }
        return -1;
    }

    public void checkForValuesInFinishedTableColumn(String column, String... searchStrings) {
        ScenarioLogManager.getLogger().info("Checking for values to be visible in '{}' column of the finished table...", column);
        CONTEXT.waitForSpinners();
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_FINISHED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        areValuesVisibleInTableColumn(APPOINTMENT_FINISHED_TABLE_LOCATOR_ID, LocatorType.ID, column, searchStrings);
    }

    private static final By WAITING_CLIENTS_EFFECTIVE =
            By.cssSelector("span.waiting-count[data-waiting-clients-effective]");

    /** Visible Wartende count. Does not reload the page. */
    public int readWaitingClientsEffective() {
        CONTEXT.set();
        WebElement count = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.visibilityOfElementLocated(WAITING_CLIENTS_EFFECTIVE));
        String text = count.getText().trim();
        try {
            return Integer.parseInt(text);
        } catch (NumberFormatException e) {
            throw new AssertionError("Wartende count is not a number: \"" + text + "\"", e);
        }
    }

    /**
     * The workstation reloads the queue itself every 60 seconds and copies the new count into Wartende.
     * Poll the number already on the page. Do not call refresh.
     */
    public void waitUntilWaitingClientsEffectiveAtLeast(int expected, int timeoutSeconds) {
        CONTEXT.set();
        long deadline = System.currentTimeMillis() + timeoutSeconds * 1000L;
        int latest = -1;
        while (System.currentTimeMillis() < deadline) {
            try {
                latest = Integer.parseInt(DRIVER.findElement(WAITING_CLIENTS_EFFECTIVE).getText().trim());
                if (latest >= expected) {
                    ScenarioLogManager.getLogger()
                            .info("Wartende reached {} (expected at least {}) without a page reload", latest, expected);
                    return;
                }
            } catch (StaleElementReferenceException | NumberFormatException ignored) {
                // The queue partial is being replaced by its own reload.
            }
            try {
                Thread.sleep(1000L);
            } catch (InterruptedException e) {
                Thread.currentThread().interrupt();
                break;
            }
        }
        Assert.fail("Wartende stayed at " + latest + ". Expected at least " + expected
                + " within " + timeoutSeconds + " seconds, without reloading the page.");
    }

    public void checkForValuesInMissedTableColumn(String column, String... searchStrings) {
        ScenarioLogManager.getLogger().info("Checking for values to be visible in '{}' column of the missed table...", column);
        CONTEXT.waitForSpinners();
        scrollToCenterByVisibleElement(findElementByLocatorType(APPOINTMENT_MISSED_TABLE_LOCATOR_ID, LocatorType.ID, false));
        areValuesVisibleInTableColumn(APPOINTMENT_MISSED_TABLE_LOCATOR_ID, LocatorType.ID, column, searchStrings);

    }

    private WebElement queueBoard() {
        CONTEXT.set();
        return new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.visibilityOfElementLocated(By.cssSelector(".queue-table")));
    }

    /** Blue Terminübersicht bar above the tables. */
    private WebElement queueBar() {
        return queueBoard().findElement(By.cssSelector(".board__actions"));
    }

    public void assertQueueBarDateVisible() {
        WebElement date = queueBar().findElement(By.cssSelector("strong.date"));
        Assert.assertTrue(date.isDisplayed(), "Das Datum in der blauen Warteschlangenleiste ist nicht sichtbar.");
        Assert.assertFalse(date.getText().trim().isEmpty(), "Das Datum in der blauen Warteschlangenleiste ist leer.");
    }

    public void assertListenNeuLadenVisible() {
        WebElement reload = queueBar().findElement(By.cssSelector("a.reload"));
        Assert.assertTrue(reload.isDisplayed(), "Listen neu laden in der blauen Leiste ist nicht sichtbar.");
        Assert.assertEquals(
                reload.getAttribute("title"),
                "Listen neu laden",
                "Die Schaltfläche in der blauen Leiste ist nicht mit Listen neu laden beschriftet.");
    }

    /** The button under the queue tables, not the reload control in the blue bar. */
    public void assertWarteschlangeAktualisierenHidden() {
        Assert.assertTrue(
                queueBoard().findElements(By.cssSelector("button.button-reload")).isEmpty(),
                "Der Button Warteschlange aktualisieren unter der Warteschlange ist sichtbar.");
    }

    public void assertQueueBarDayNavigationHidden() {
        Assert.assertTrue(
                queueBar().findElements(By.cssSelector(".calendar-navigation")).isEmpty(),
                "Heute einschließlich Zurück- und Weiter-Pfeile ist in der Warteschlangenleiste sichtbar.");
    }

    public void assertSpontankundenEinblendenHidden() {
        Assert.assertTrue(
                queueBar().findElements(By.xpath(".//label[contains(.,'Spontankunden einblenden')]")).isEmpty(),
                "Spontankunden einblenden ist in der Warteschlangenleiste sichtbar.");
    }

    public void assertQueueDownloadHidden() {
        Assert.assertTrue(
                queueBar().findElements(By.cssSelector("a.download")).isEmpty(),
                "Der Download der Warteschlange ist sichtbar.");
    }

    public void assertQueuePrintHidden() {
        Assert.assertTrue(
                queueBar().findElements(By.cssSelector("a.print")).isEmpty(),
                "Die Druckfunktion der Warteschlange ist sichtbar.");
    }

    public void assertClusterScopeDropdownVisible() {
        WebElement dropdown = queueBar().findElement(By.cssSelector(".switchcluster select[name='scope']"));
        Assert.assertTrue(dropdown.isDisplayed(), "Das Standort-Dropdown in der blauen Leiste ist nicht sichtbar.");
    }

    /**
     * The create form shows each service as "name (N min)". Editing a walk-in used to double N
     * in that list and in Termindauer. The values are stored here and checked again on the edit form.
     */
    public void noteServiceAndAnotherDuration(String serviceFragment) {
        CONTEXT.set();
        CONTEXT.waitForSpinners();
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        By spans = By.cssSelector("ul[aria-label='Dienstleistungen Auswahlliste'] span");
        wait.until(ExpectedConditions.numberOfElementsToBeMoreThan(spans, 1));
        String serviceText = shortestDurationLabel(serviceFragment, true);
        String otherText = shortestDurationLabel(serviceFragment, false);
        Assert.assertNotNull(serviceText, "Service \"" + serviceFragment + "\" has no duration on the form.");
        Assert.assertNotNull(otherText, "No second service duration is visible on the form.");
        Matcher matcher = Pattern.compile("\\((\\d+) min\\)").matcher(serviceText);
        Assert.assertTrue(matcher.find(), "No minute count on \"" + serviceText + "\".");
        TestDataHelper.setTestData("noted_service_minutes", matcher.group(1));
        TestDataHelper.setTestData("noted_service_fragment", serviceFragment);
        TestDataHelper.setTestData("noted_other_service_text", otherText);
    }

    public void assertNotedDurationsStillShown() {
        CONTEXT.set();
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.until(ExpectedConditions.textToBePresentInElementValue(
                By.name("familyName"), TestDataHelper.getTestData("customer_name")));
        wait.until(ExpectedConditions.elementToBeClickable(By.cssSelector("button.process-save")));
        String minutes = TestDataHelper.getTestData("noted_service_minutes");
        String fragment = TestDataHelper.getTestData("noted_service_fragment");
        String serviceText = shortestDurationLabel(fragment, true);
        Assert.assertNotNull(serviceText, "Service \"" + fragment + "\" is missing on the edit form.");
        Assert.assertTrue(serviceText.contains("(" + minutes + " min)"),
                "Service duration changed. expected (" + minutes + " min). actual=" + serviceText);
        int doubled;
        try {
            doubled = Integer.parseInt(minutes) * 2;
        } catch (NumberFormatException e) {
            Assert.fail("Noted service minutes are not a number: " + minutes, e);
            return;
        }
        Assert.assertFalse(serviceText.contains("(" + doubled + " min)"),
                "Service duration was doubled. actual=" + serviceText);
        WebElement slotCount = wait.until(ExpectedConditions.visibilityOfElementLocated(By.id("appointmentForm_slotCount")));
        String selected = new Select(slotCount).getFirstSelectedOption().getText().trim();
        Assert.assertEquals(selected, minutes,
                "Termindauer was " + selected + " minutes instead of " + minutes + ".");
        String other = TestDataHelper.getTestData("noted_other_service_text");
        boolean otherUnchanged = durationLabels().stream().anyMatch(other::equals);
        Assert.assertTrue(otherUnchanged, "Another service duration changed. expected \"" + other + "\".");
    }

    /**
     * ZMSKVR-1018 / ZMSKVR-1388: set a textarea without sendKeys, so a tab stays in the value
     * instead of moving focus. Dispatches input so the maxlength guard sees the real length.
     */
    public void setNamedTextarea(String fieldName, String value) {
        CONTEXT.set();
        WebElement textarea = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME))
                .until(ExpectedConditions.visibilityOfElementLocated(By.name(fieldName)));
        ((JavascriptExecutor) DRIVER).executeScript(
                "arguments[0].focus(); arguments[0].value = arguments[1];"
                        + "arguments[0].dispatchEvent(new Event('input', {bubbles:true}));"
                        + "arguments[0].dispatchEvent(new Event('change', {bubbles:true}));",
                textarea,
                value);
        Assert.assertEquals(
                textarea.getAttribute("value"),
                value,
                "textarea " + fieldName + " did not keep the newline and tab");
    }

    public void assertEditFormKeepsFreeTextSample() {
        CONTEXT.set();
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement custom = wait.until(ExpectedConditions.visibilityOfElementLocated(By.name("customTextfield")));
        Assert.assertEquals(
                custom.getAttribute("value"),
                PlainTextLengthSample.customTextAtLimit(),
                "Edit form must reload the 250-character Freitext with its newline and tab, not break tags");
        WebElement amendment = wait.until(ExpectedConditions.visibilityOfElementLocated(By.name("amendment")));
        Assert.assertEquals(
                amendment.getAttribute("value"),
                PlainTextLengthSample.amendmentWithBreak(),
                "Edit form must reload the Anmerkung newline and tab");
    }

    public void saveAppointmentForm() {
        CONTEXT.set();
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        clickOnWebElement(
                DEFAULT_EXPLICIT_WAIT_TIME,
                "//button[contains(@class,'process-save')]",
                LocatorType.XPATH,
                false,
                CONTEXT);
        WebElement dialog = wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.xpath("//*[contains(@class,'dialog')][contains(.,'erfolgreich aktualisiert')]")));
        dialog.findElement(By.cssSelector("button.button-ok")).click();
        wait.until(ExpectedConditions.invisibilityOf(dialog));
    }

    public void assertQueueShowsFreeTextLineBreaks(String familyName) {
        WebElement row = queueRowForScenarioWalkIn(familyName);
        assertFreeTextCellBreaks(row, ".queue-table-free-text", "ATAF Anmerkung", "zweite Zeile");
        assertFreeTextCellBreaks(row, ".queue-table-free-text", "ATAF Hinweis Zeile", "Folge");
    }

    private void assertFreeTextCellBreaks(WebElement root, String css, String line1, String line2) {
        WebElement match = null;
        for (WebElement cell : root.findElements(By.cssSelector(css))) {
            String text = cell.getText();
            if (text.contains(line1) && text.contains(line2)) {
                match = cell;
                break;
            }
        }
        Assert.assertNotNull(
                match,
                "Expected a free-text cell containing \"" + line1 + "\" and \"" + line2 + "\"");
        String text = match.getText();
        Assert.assertFalse(
                text.contains("<br"),
                "Free-text cell must show a line break, not the characters <br. text=" + text);
        assertBreakSitsBetween(match.getAttribute("innerHTML"), line1, line2);
    }

    private static void assertBreakSitsBetween(String html, String line1, String line2) {
        Assert.assertNotNull(html, "free-text innerHTML");
        int start = html.indexOf(line1);
        int end = start < 0 ? -1 : html.indexOf(line2, start + line1.length());
        Assert.assertTrue(
                start >= 0 && end > start,
                "Free-text html should contain \"" + line1 + "\" before \"" + line2 + "\". html=" + html);
        String between = html.substring(start + line1.length(), end);
        Assert.assertTrue(
                between.contains("<br"),
                "The rendered break must sit between \"" + line1 + "\" and \"" + line2 + "\". between=" + between);
        Assert.assertFalse(
                between.toLowerCase(Locale.ROOT).contains("&lt;br"),
                "The break between the lines must not be escaped text. between=" + between);
    }

    public void saveWalkInAppointmentWithNote(String note) {
        CONTEXT.set();
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement amendment = wait.until(ExpectedConditions.visibilityOfElementLocated(By.name("amendment")));
        amendment.clear();
        amendment.sendKeys(note);
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, "//button[contains(@class,'process-save')]", LocatorType.XPATH, false, CONTEXT);
        WebElement dialog = wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.xpath("//*[contains(@class,'dialog')][contains(.,'erfolgreich aktualisiert')]")));
        dialog.findElement(By.cssSelector("button.button-ok")).click();
        wait.until(ExpectedConditions.invisibilityOf(dialog));
    }

    private String shortestDurationLabel(String serviceFragment, boolean matchingFragment) {
        String best = null;
        for (String text : durationLabels()) {
            boolean matches = text.contains(serviceFragment);
            if (matches != matchingFragment) {
                continue;
            }
            if (best == null || text.length() < best.length()) {
                best = text;
            }
        }
        return best;
    }

    private List<String> durationLabels() {
        return DRIVER.findElements(By.cssSelector("ul[aria-label='Dienstleistungen Auswahlliste'] span")).stream()
                .map(this::normalizedText)
                .filter(text -> text.matches(".*\\(\\d+ min\\).*"))
                .collect(Collectors.toList());
    }

    private String normalizedText(WebElement element) {
        return String.valueOf(((JavascriptExecutor) DRIVER).executeScript(
                "return (arguments[0].textContent || '').replace(/\\s+/g, ' ').trim();", element));
    }

    /**
     * ZMSKVR-230: "Termindauer in Minuten" on the create/edit appointment form after services are selected.
     */
    public void assertTermindauerMinutes(int minutes) {
        CONTEXT.set();
        CONTEXT.waitForSpinners();
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement slotCount = wait.until(
                ExpectedConditions.visibilityOfElementLocated(By.id("appointmentForm_slotCount")));
        String selected = new Select(slotCount).getFirstSelectedOption().getText().trim();
        Assert.assertEquals(
                selected,
                String.valueOf(minutes),
                "Termindauer in Minuten was " + selected + " instead of " + minutes + ".");
    }

    /**
     * The Auswahlliste label is "name (45 min)". Selecting the service hides that row and moves
     * the plain name to the Abwahlliste, so the label is read from text content.
     * Termindauer then shows the same number. The broken mapping showed 135.
     */
    public void assertAppointmentFormDuration(String serviceFragment, int minutes, int wrongMinutes) {
        CONTEXT.set();
        CONTEXT.waitForSpinners();
        By labels = By.cssSelector("#select-requests ul li label span");
        By selectedNames = By.cssSelector("#deselect-requests li span:not(.request-count)");
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.ignoring(StaleElementReferenceException.class);
        AtomicReference<String> seen = new AtomicReference<>("");
        wait.withMessage(() -> "Expected (" + minutes + " min) on the selected service. actual=" + seen.get());
        WebElement span = wait.until(driver -> {
            StringBuilder actual = new StringBuilder();
            WebElement expected = null;
            WebElement checked = null;
            for (WebElement candidate : driver.findElements(labels)) {
                String candidateText;
                try {
                    candidateText = normalizedText(candidate);
                } catch (StaleElementReferenceException ignored) {
                    return null;
                }
                if (!candidateText.contains(serviceFragment)) {
                    continue;
                }
                if (actual.length() > 0) {
                    actual.append("; ");
                }
                actual.append(candidateText);
                if (!candidateText.contains("(" + minutes + " min)")) {
                    continue;
                }
                expected = candidate;
                try {
                    WebElement input = candidate.findElement(
                            By.xpath("./../input[contains(@class,'form-check-input')]"));
                    if (input.isSelected()) {
                        checked = candidate;
                    }
                } catch (org.openqa.selenium.NoSuchElementException ignored) {
                    // A label without a checkbox is not the selected service.
                }
            }
            seen.set(actual.toString());
            if (checked != null) {
                return checked;
            }
            if (expected == null) {
                return null;
            }
            String plainName = normalizedText(expected).replaceFirst(" \\(\\d+ min\\)$", "");
            for (WebElement selected : driver.findElements(selectedNames)) {
                try {
                    if (selected.isDisplayed() && plainName.equals(normalizedText(selected))) {
                        return expected;
                    }
                } catch (StaleElementReferenceException ignored) {
                    return null;
                }
            }
            return null;
        });
        String text = normalizedText(span);
        Assert.assertTrue(
                text.contains("(" + minutes + " min)"),
                "Expected (" + minutes + " min) on the selected service. actual=" + seen.get());
        Assert.assertFalse(
                text.contains("(" + wrongMinutes + " min)"),
                "Service duration must not be (" + wrongMinutes + " min). actual=" + text);
        assertTermindauerMinutes(minutes);
        List<WebElement> dates = DRIVER.findElements(By.id("process_selected_date"));
        if (!dates.isEmpty()) {
            String iso = dates.get(0).getAttribute("value");
            if (iso != null && !iso.isBlank()) {
                TestDataHelper.setTestData("new_appointment_iso_date", iso);
            }
        }
    }

    /**
     * Opens the queue envelope dialog for a Terminkunde row matched by family name.
     * Subject defaults use {@code process.displayNumber} (prefix scopes and plain process id).
     */
    public void openCustomMailForQueuedCustomer(String familyName) {
        CONTEXT.set();
        CONTEXT.waitForSpinners();
        ScenarioLogManager.getLogger().info("Opening queue custom-mail dialog for {}", familyName);
        String mailLink = "//table[@id='table-queued-appointments']//tr["
                + "td[contains(@class,'callnextclient') and normalize-space(.)='" + familyName + "']]"
                + "//a[contains(@class,'process-custom-mail-send')]";
        clickOnWebElement(DEFAULT_EXPLICIT_WAIT_TIME, mailLink, LocatorType.XPATH, false, CONTEXT);
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.cssSelector(".dialog form[name='mail'] input[name='subject']")));
    }

    public String getCustomMailSubject() {
        WebElement subject = findElementByLocatorType(
                ".dialog form[name='mail'] input[name='subject']", LocatorType.CSSSELECTOR, false);
        return subject.getAttribute("value");
    }

    public void assertCustomMailSubjectContainsDisplayNumber() {
        String displayNumber = TestDataHelper.getTestData("new_appointment_number");
        Assert.assertNotNull(displayNumber, "new_appointment_number was not set after booking");
        Assert.assertFalse(displayNumber.isBlank(), "new_appointment_number is blank");
        String subject = getCustomMailSubject();
        ScenarioLogManager.getLogger().info(
                "Custom-mail subject=\"{}\" expected displayNumber=\"{}\"", subject, displayNumber);
        Assert.assertTrue(
                subject.contains(displayNumber),
                "Mail subject must contain display number " + displayNumber + ", was: " + subject);
        Assert.assertFalse(
                subject.matches("(?s).*\\b(Termin|Wartenummer)\\s+0\\b.*"),
                "Mail subject must not fall back to display number 0, was: " + subject);
        Assert.assertTrue(
                subject.startsWith("Information zu Ihrem Termin " + displayNumber + " am ")
                        || subject.startsWith("Information zu Ihrer Wartenummer " + displayNumber + " am "),
                "Mail subject must lead with the appointment/waiting number, was: " + subject);
    }

    public void setCustomMailSubject(String subject) {
        WebElement field = findElementByLocatorType(
                ".dialog form[name='mail'] input[name='subject']", LocatorType.CSSSELECTOR, false);
        field.click();
        field.clear();
        if (subject != null && !subject.isEmpty()) {
            field.sendKeys(subject);
        }
        Assert.assertEquals(
                field.getAttribute("value"),
                subject == null ? "" : subject,
                "Setting custom-mail subject failed");
    }

    public void submitCustomMailForm() {
        ScenarioLogManager.getLogger().info("Submitting queue custom-mail form");
        clickOnWebElement(
                DEFAULT_EXPLICIT_WAIT_TIME,
                ".dialog form[name='mail'] button.button-submit",
                LocatorType.CSSSELECTOR,
                false,
                CONTEXT);
        CONTEXT.waitForSpinners();
    }

    public void assertCustomMailFormError(String expectedMessage) {
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement error = wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.xpath("//div[contains(@class,'dialog')]//div[contains(@class,'message--error')]"
                        + "[contains(.,'" + expectedMessage + "')]")));
        Assert.assertTrue(
                error.isDisplayed(),
                "Expected custom-mail form error: " + expectedMessage);
    }

    public void assertCustomMailSentSuccess() {
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        WebElement heading = wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.xpath("//*[contains(@class,'message__heading') and contains(.,'E-Mail versendet')]")));
        Assert.assertTrue(heading.isDisplayed(), "Custom-mail success heading missing");
        WebElement body = wait.until(ExpectedConditions.visibilityOfElementLocated(
                By.xpath("//*[contains(@class,'message__body')]"
                        + "[contains(.,'Der Versand der E-Mail war erfolgreich.')]")));
        Assert.assertTrue(body.isDisplayed(), "Custom-mail success body missing");
        clickOnWebElement(
                DEFAULT_EXPLICIT_WAIT_TIME,
                "//*[contains(@class,'message--success')]//button[contains(@class,'button-ok')]",
                LocatorType.XPATH,
                false,
                CONTEXT);
        wait.until(ExpectedConditions.invisibilityOf(heading));
    }

    public void closeCustomMailDialog() {
        ScenarioLogManager.getLogger().info("Closing queue custom-mail dialog");
        clickOnWebElement(
                DEFAULT_EXPLICIT_WAIT_TIME,
                ".dialog form[name='mail'] button.button-abort",
                LocatorType.CSSSELECTOR,
                false,
                CONTEXT);
        WebDriverWait wait = new WebDriverWait(DRIVER, Duration.ofSeconds(DEFAULT_EXPLICIT_WAIT_TIME));
        wait.until(ExpectedConditions.invisibilityOfElementLocated(
                By.cssSelector(".dialog form[name='mail']")));
    }

}
