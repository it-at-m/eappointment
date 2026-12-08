<template>
  <div class="m-component m-component-form">
    <!-- Maintenance Page -->
    <div
      role="status"
      aria-live="polite"
      aria-atomic="true"
    >
      <div
        v-if="isInMaintenanceModeComputed"
        class="container"
      >
        <div class="m-component__grid">
          <div class="m-component__column">
            <error-alert
              :message="t('maintenancePageText')"
              :header="t('maintenancePageHeader')"
              type="warning"
              :live="false"
            />
          </div>
        </div>
      </div>
    </div>

    <!-- System Failure Page -->
    <div
      v-if="isInSystemFailureModeComputed"
      class="container"
    >
      <div class="m-component__grid">
        <div class="m-component__column">
          <error-alert
            :message="t('systemFailurePageText')"
            :header="t('systemFailurePageHeader')"
            type="error"
          />
        </div>
      </div>
    </div>

    <!-- Error Alert (for rate limit, etc.) -->
    <div
      v-if="
        !isInMaintenanceModeComputed &&
        !isInSystemFailureModeComputed &&
        errorStates.errorStateMap.apiErrorRateLimitExceeded.value
      "
      class="container"
    >
      <div class="m-component__grid">
        <div class="m-component__column">
          <error-alert
            :message="t(apiErrorTranslation.textKey)"
            :header="t(apiErrorTranslation.headerKey)"
            :type="apiErrorTranslation.errorType"
          />
        </div>
      </div>
    </div>

    <!-- ServiceFinder-specific rate limit alert removed; centralized via errorStates -->

    <!-- Normal Application Content -->
    <div
      v-if="
        !isInMaintenanceModeComputed &&
        !isInSystemFailureModeComputed &&
        !errorStates.errorStateMap.apiErrorRateLimitExceeded.value &&
        (!confirmAppointmentHash || appointmentAlreadyActivated) &&
        !apiErrorAppointmentNotFound &&
        !apiErrorInvalidJumpinLink &&
        currentView < 4
      "
    >
      <!-- ZMSKVR-501: last 60s of captcha (Termin) or reservation (Kontakt/Übersicht) -->
      <div
        v-if="showTimeoutWarning && !isAppointmentInPast"
        ref="timeoutBannerSlot"
        class="timeout-warning-banner-slot"
        :style="
          timeoutBannerPinned
            ? { minHeight: timeoutBannerSlotHeight }
            : undefined
        "
      >
        <muc-banner
          variant="header"
          type="warning"
          class="timeout-warning-banner"
          :class="{ 'timeout-warning-banner--pinned': timeoutBannerPinned }"
          data-test="timeout-warning-banner"
          :style="timeoutBannerPinStyle"
          role="status"
          aria-live="polite"
        >
          {{ t("timeoutWarningLabel") }}
          <strong>{{
            t("timeoutWarningSeconds", { seconds: remainingTimeoutSeconds })
          }}</strong>
        </muc-banner>
      </div>
      <muc-stepper
        v-if="!isAppointmentInPast"
        ref="stepperRef"
        :step-items="STEPPER_ITEMS"
        :active-item="activeStep"
        :disable-previous-steps="
          isExistingAppointmentDeepLink || appointmentAlreadyActivated
        "
        @change-step="changeStep"
      />
      <div class="container">
        <div class="m-component__grid">
          <div class="m-component__column">
            <div
              v-if="
                currentView === 0 &&
                !isExistingAppointmentDeepLink &&
                !appointmentAlreadyActivated
              "
            >
              <service-finder
                :global-state="globalState"
                :preselected-service-id="serviceId"
                :preselected-office-id="locationId"
                :exclusive-location="exclusiveLocation"
                :t="t"
                @next="setServices"
                @captchaTokenChanged="handleCaptchaTokenChanged"
                @invalidJumpinLink="handleInvalidJumpinLink"
                @rateLimitError="handleServiceFinderRateLimitError"
              />
            </div>

            <!-- Keep mounted through overview so Zurück does not remount and wipe selectedProvider.
                 Skip existing-appointment deep links and reserved login resume: leftover
                 selectedServiceMap would remount the calendar and overwrite the real officeId. -->
            <div v-show="currentView === 1">
              <AppointmentSelection
                v-if="
                  currentView === 1 ||
                  ((currentView === 2 || currentView === 3) &&
                    selectedServiceMap.size > 0 &&
                    !appointmentHash &&
                    !isReservedBookingInProgress)
                "
                :key="appointmentSelectionKey"
                :global-state="globalState"
                :is-rebooking="isRebooking"
                :exclusive-location="exclusiveLocation"
                :preselected-office-id="preselectedLocationId"
                :selected-service-map="selectedServiceMap"
                :captcha-token="captchaToken ?? null"
                :t="t"
                :booking-error="
                  captchaError ||
                  apiErrorAppointmentNotAvailable ||
                  errorStates.errorStateMap.apiErrorCaptchaExpired.value ||
                  errorStates.errorStateMap.apiErrorCaptchaMissing.value ||
                  errorStates.errorStateMap.apiErrorCaptchaInvalid.value
                "
                :booking-error-key="bookingErrorKey"
                :mail-limit-reached="
                  currentView === 1 &&
                  errorStates.errorStateMap
                    .apiErrorTooManyAppointmentsWithSameMail.value
                "
                @back="decreaseCurrentView"
                @cancel-reschedule="nextCancelReschedule"
                @clearBookingError="clearBookingError"
                @next="nextReserveAppointment"
                @restart-booking="restartBookingToServices"
              />
            </div>
            <div v-if="currentView === 2">
              <customer-info
                :global-state="globalState"
                :show-login-option="showLoginOption && !isRebooking"
                :is-rebooking="isRebooking"
                :source-appointment="
                  isRebooking ? rebookedAppointment : undefined
                "
                :login-failed="loginFailed"
                :mail-limit-reached="
                  errorStates.errorStateMap
                    .apiErrorTooManyAppointmentsWithSameMail.value
                "
                :t="t"
                @back="decreaseCurrentView"
                @next="nextUpdateAppointment"
                @login="requestLogin"
                @restart-booking="restartBookingToServices"
              />
            </div>
            <div v-if="currentView === 3">
              <appointment-summary
                v-if="
                  !hasUpdateAppointmentError &&
                  !hasPreconfirmAppointmentError &&
                  !isAppointmentInPast
                "
                :appointment-already-activated="appointmentAlreadyActivated"
                :is-rebooking="isRebooking"
                :rebook-or-cancel-dialog="rebookOrCancelDialog"
                :t="t"
                @back="decreaseCurrentView"
                @book-appointment="nextBookAppointment"
                @restart-booking="restartBookingToServices"
                @cancel-appointment="nextCancelAppointment"
                @cancel-reschedule="nextCancelReschedule"
                @reschedule-appointment="nextRescheduleAppointment"
              />
              <div v-if="isAppointmentInPast">
                <muc-callout type="error">
                  <template #content>
                    <p>{{ t("rescheduleErrorText") }}</p>
                  </template>

                  <template #header>
                    {{ t("rescheduleErrorHeader") }}
                  </template>
                </muc-callout>
                <muc-button
                  icon="arrow-right"
                  @click="redirectToAppointmentStart"
                >
                  {{ t("newAppointmentButton") }}
                </muc-button>
              </div>
              <div v-if="hasUpdateAppointmentError">
                <muc-callout
                  :type="toCalloutType(apiErrorTranslation.errorType)"
                >
                  <template #content>
                    <p>{{ t(apiErrorTranslation.textKey) }}</p>
                    <div
                      v-if="canRestartFromError"
                      class="m-button-group"
                      style="margin-top: 1rem"
                    >
                      <muc-button
                        icon="arrow-right"
                        @click="restartBookingToServices"
                      >
                        <template #default>{{ t("restartBooking") }}</template>
                      </muc-button>
                    </div>
                  </template>

                  <template #header>
                    {{ t(apiErrorTranslation.headerKey) }}
                  </template>
                </muc-callout>
              </div>
              <div v-if="hasPreconfirmAppointmentError">
                <muc-callout
                  :type="toCalloutType(apiErrorTranslation.errorType)"
                >
                  <template #content>
                    <p>{{ t(apiErrorTranslation.textKey) }}</p>
                    <div
                      v-if="canRestartFromError"
                      class="m-button-group"
                      style="margin-top: 1rem"
                    >
                      <muc-button
                        icon="arrow-right"
                        @click="restartBookingToServices"
                      >
                        <template #default>{{ t("restartBooking") }}</template>
                      </muc-button>
                    </div>
                  </template>

                  <template #header>
                    {{ t(apiErrorTranslation.headerKey) }}
                  </template>
                </muc-callout>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div
      v-if="
        !isInMaintenanceModeComputed &&
        !isInSystemFailureModeComputed &&
        !errorStates.errorStateMap.apiErrorRateLimitExceeded.value
      "
    >
      <div class="container">
        <div class="m-component__grid">
          <div class="m-component__column">
            <div
              role="status"
              aria-live="polite"
              aria-atomic="true"
            >
              <muc-callout
                v-if="currentView === 4 && cancelAppointmentSuccess"
                type="success"
              >
                <template #content>
                  <p>{{ t("appointmentSuccessfullyCanceledText") }}</p>
                </template>
                <template #header>
                  {{ t("appointmentSuccessfullyCanceledHeader") }}
                </template>
              </muc-callout>
            </div>

            <div
              role="status"
              aria-live="polite"
              aria-atomic="true"
            >
              <muc-callout
                v-if="currentView !== 4 && confirmAppointmentSuccess"
                type="success"
              >
                <template #content>
                  <p>{{ t("appointmentSuccessfullyBookedText") }}</p>
                </template>
                <template #header>
                  {{ t("appointmentSuccessfullyBookedHeader") }}
                </template>
              </muc-callout>
            </div>

            <div
              ref="activationRequestRef"
              tabindex="-1"
              role="status"
              aria-live="polite"
              aria-atomic="true"
              :aria-labelledby="
                currentView === 4 && !cancelAppointmentSuccess
                  ? 'activation-request-header'
                  : undefined
              "
              :aria-describedby="
                currentView === 4 && !cancelAppointmentSuccess
                  ? 'activation-request-text'
                  : undefined
              "
            >
              <muc-callout
                v-if="currentView === 4 && !cancelAppointmentSuccess"
                type="warning"
              >
                <template #content>
                  <p id="activation-request-text">
                    {{ confirmText }}
                  </p>
                </template>
                <template #header>
                  <span id="activation-request-header">
                    {{ t("confirmAppointmentHeader") }}
                  </span>
                </template>
              </muc-callout>
            </div>

            <template v-if="currentView === 4">
              <div
                v-if="hasCancelAppointmentError"
                role="alert"
                aria-live="assertive"
                aria-atomic="true"
              >
                <muc-callout
                  :type="toCalloutType(apiErrorTranslation.errorType)"
                >
                  <template #content>
                    <p>{{ t(apiErrorTranslation.textKey) }}</p>
                  </template>
                  <template #header>
                    {{ t(apiErrorTranslation.headerKey) }}
                  </template>
                </muc-callout>
              </div>
            </template>

            <template v-else>
              <div
                v-if="confirmAppointmentSuccess"
                class="m-button-group"
              >
                <div v-if="globalState.isLoggedIn && appointmentDetailUrl">
                  <muc-button
                    icon="arrow-right"
                    @click="viewAppointment"
                  >
                    {{ t("viewAppointment") }}
                  </muc-button>
                </div>
                <muc-button
                  v-if="!globalState.isLoggedIn && appointment?.icsContent"
                  icon="download"
                  @click="downloadIcsAppointment"
                >
                  {{ t("downloadAppointment") }}
                </muc-button>
                <muc-button
                  @click="redirectToAppointmentStart"
                  variant="secondary"
                >
                  {{ t("bookAnotherAppointment") }}
                </muc-button>
              </div>

              <div
                v-if="
                  !confirmAppointmentSuccess &&
                  (hasConfirmAppointmentError || hasCancelAppointmentError) &&
                  (!appointmentAlreadyActivated ||
                    currentView >= 4 ||
                    currentContext === 'cancel')
                "
                role="alert"
                aria-live="assertive"
                aria-atomic="true"
              >
                <muc-callout
                  :type="toCalloutType(apiErrorTranslation.errorType)"
                >
                  <template #content>
                    <p>{{ t(apiErrorTranslation.textKey) }}</p>
                  </template>
                  <template #header>
                    {{ t(apiErrorTranslation.headerKey) }}
                  </template>
                </muc-callout>
              </div>

              <muc-callout
                v-if="hasInitializationError"
                :type="toCalloutType(apiErrorTranslation.errorType)"
              >
                <template #content>
                  <p>{{ t(apiErrorTranslation.textKey) }}</p>
                </template>
                <template #header>
                  {{ t(apiErrorTranslation.headerKey) }}
                </template>
              </muc-callout>

              <muc-callout
                v-if="apiErrorInvalidJumpinLink"
                type="error"
              >
                <template #content>
                  <p>{{ t("apiErrorInvalidJumpinLinkText") }}</p>
                  <div
                    class="m-button-group"
                    style="margin-top: 1rem"
                  >
                    <p>
                      <muc-button
                        icon="arrow-right"
                        @click="redirectToAppointmentStart"
                        style="margin-bottom: 0; margin-right: 0"
                      >
                        {{ t("bookAppointmentStart") }}
                      </muc-button>
                    </p>
                  </div>
                </template>
                <template #header>
                  {{ t("apiErrorInvalidJumpinLinkHeader") }}
                </template>
              </muc-callout>
            </template>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import type { ApiErrorTranslation, ErrorStateMap } from "@/utils/errorHandler";
import type { AppointmentTrackSlotUi } from "@/utils/trackAppointmentEvent";

import {
  MucBanner,
  MucButton,
  MucCallout,
  MucStepper,
} from "@muenchen/muc-patternlab-vue";
import {
  ComponentPublicInstance,
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  provide,
  ref,
  watch,
} from "vue";

import { AppointmentDTO } from "@/api/models/AppointmentDTO";
import { Combinable } from "@/api/models/Combinable";
import { Office } from "@/api/models/Office";
import { Relation } from "@/api/models/Relation";
import { Service } from "@/api/models/Service";
import {
  cancelAppointment,
  confirmAppointment,
  fetchAppointment,
  fetchServicesAndProviders,
  preconfirmAppointment,
  reserveAppointment,
  updateAppointment,
} from "@/api/ZMSAppointmentAPI";
import AppointmentSelection from "@/components/Appointment/AppointmentSelection.vue";
import AppointmentSummary from "@/components/Appointment/AppointmentSummary.vue";
import CustomerInfo from "@/components/Appointment/CustomerInfo.vue";
import ServiceFinder from "@/components/Appointment/ServiceFinder.vue";
import ErrorAlert from "@/components/Common/ErrorAlert.vue";
import { AppointmentHash } from "@/types/AppointmentHashTypes";
import { CustomerData } from "@/types/CustomerData";
import { GlobalState } from "@/types/GlobalState";
import { LocalStorageUiData } from "@/types/LocalStorageAppointmentData";
import { OfficeImpl } from "@/types/OfficeImpl";
import {
  CustomerDataProvider,
  SelectedAppointmentProvider,
  SelectedServiceProvider,
  SelectedTimeslotProvider,
  ServiceLinkProvider,
} from "@/types/ProvideInjectTypes";
import { ServiceImpl } from "@/types/ServiceImpl";
import { StepperItem } from "@/types/StepperTypes";
import { SubService } from "@/types/SubService";
import {
  getApiStatusState,
  handleApiResponseForDownTime,
  isInMaintenanceMode,
  isInSystemFailureMode,
} from "@/utils/apiStatusService";
import {
  clearAppointmentAuthHashSession,
  clearAppointmentLocalStorage,
  getFreshLocalStorageUiData,
  parseAppointmentHash,
  resolveAppointmentAuthHash,
  saveUiToLocalStorage,
  setAppointmentAuthHashForLogin,
} from "@/utils/appointmentLoginStorage";
import { getTokenData } from "@/utils/auth";
import { toCalloutType } from "@/utils/callout";
import { captchaTokenExpiryMs } from "@/utils/captchaTokenExpiry";
import {
  APPOINTMENT_ACTION_TYPE,
  QUERY_PARAM_APPOINTMENT_DISPLAY_NUMBER,
  QUERY_PARAM_APPOINTMENT_ID,
  resolveAgainstCurrentPage,
} from "@/utils/Constants";
import { downloadIcsFile } from "@/utils/downloadIcsFile";
import {
  clearContextErrors,
  createErrorStates,
  getApiErrorTranslation,
  handleApiError,
  handleApiResponse as handleErrorApiResponse,
  hasCancelContextError,
  hasConfirmContextError,
  hasInitializationContextError,
  hasPreconfirmContextError,
  hasUpdateContextError,
} from "@/utils/errorHandler";
import { hostFixedHeaderInsetPx } from "@/utils/hostFixedHeaderInset";
import {
  applyAppointmentContactToCustomerData,
  hasMissingRequiredContact,
  isReservedProcessStatus,
  joinFamilyName,
  setPlaceholderReserveEmail,
} from "@/utils/rebookingContact";
import { resolveOfficeById, toOfficeImpl } from "@/utils/resolveOfficeById";
import { serviceFromAppointment } from "@/utils/serviceFromAppointment";
import { isExpired } from "@/utils/timestampInPast";
import {
  bookingFlow,
  trackAppointmentEvent,
  trackAppointmentScreenFromView,
} from "@/utils/trackAppointmentEvent";
import { useTimeoutWarning } from "@/utils/useTimeoutWarning";

const props = defineProps<{
  globalState: GlobalState;
  serviceId?: string;
  locationId?: string;
  exclusiveLocation?: string;
  appointmentHash?: string;
  confirmAppointmentHash?: string;
  appointmentDetailUrl?: string;
  showLoginOption: boolean;
  t: (key: string, values?: Record<string, unknown>) => string;
}>();

const STEPPER_ITEMS: StepperItem[] = [
  {
    id: "0",
    label: props.t("service"),
    icon: "shopping-cart",
  },
  {
    id: "1",
    label: props.t("appointment"),
    icon: "calendar",
  },
  {
    id: "2",
    label: props.t("contact"),
    icon: "mail",
  },
  {
    id: "3",
    label: props.t("overview"),
    icon: "information",
  },
];

const activeStep = ref<string>("0");

const activationRequestRef = ref<HTMLElement | null>(null);

const currentView = ref<number>(0);

const selectedService = ref<ServiceImpl>();
const updateSelectedService = (newService: ServiceImpl): void => {
  selectedService.value = newService;
};

const selectedServiceMap = ref<Map<string, number>>(new Map<string, number>());

/** Remount AppointmentSelection only when the chosen services change. */
const appointmentSelectionKey = computed(() => {
  const entries = Array.from(selectedServiceMap.value.entries())
    .map(([id, count]) => `${id}:${count}`)
    .sort();
  return entries.length > 0 ? entries.join("|") : "none";
});

const selectedProvider = ref<OfficeImpl>();
const selectedTimeslot = ref<number>(0);

const customerData = ref<CustomerData>(
  new CustomerData("", "", "", "", "", "")
);

const serviceLinkId = ref<string | null>(null);
const updateServiceLinkId = (id: string | null) => {
  serviceLinkId.value = id;
};

const loginFailed = ref(false);

watch(
  () => props.globalState.accessToken,
  (newAccessToken) => {
    if (!newAccessToken) {
      loginFailed.value = false;
      return;
    }

    try {
      const tokenData = getTokenData(newAccessToken);
      loginFailed.value = false;
      customerData.value.firstName =
        customerData.value.firstName || tokenData.given_name || "";
      customerData.value.lastName =
        customerData.value.lastName || tokenData.family_name || "";
      customerData.value.mailAddress =
        customerData.value.mailAddress || tokenData.email || "";
    } catch {
      loginFailed.value = true;
    }
  },
  { immediate: true }
);

const appointment = ref<AppointmentDTO>();
const rebookedAppointment = ref<AppointmentDTO>();

const services = ref<Service[]>([]);
const relations = ref<Relation[]>([]);
const offices = ref<Office[]>([]);

const rebookOrCancelDialog = ref<boolean>(false);
const isRebooking = ref<boolean>(false);
const reservedHashResumeApplied = ref<boolean>(false);

const isReservedBookingInProgress = computed(
  () =>
    isReservedProcessStatus(appointment.value?.status) &&
    !rebookOrCancelDialog.value
);

const isExistingAppointmentDeepLink = computed(
  () => !!props.appointmentHash && !isReservedBookingInProgress.value
);
const captchaToken = ref<string | undefined>(undefined);
const captchaError = ref<boolean>(false);
const forcedPast = ref(false);
const isAppointmentInPast = computed(() => {
  return forcedPast.value || isExpired((appointment.value as any)?.timestamp);
});

const bookingErrorKey = computed(() => {
  if (captchaError.value) return "altcha.invalidCaptcha";
  if (apiErrorAppointmentNotAvailable.value)
    return "apiErrorAppointmentNotAvailable";
  if (errorStateMap.value.apiErrorCaptchaExpired.value)
    return "apiErrorCaptchaExpired";
  if (errorStateMap.value.apiErrorCaptchaMissing.value)
    return "apiErrorCaptchaMissing";
  if (errorStateMap.value.apiErrorCaptchaInvalid.value)
    return "apiErrorCaptchaInvalid";
  return "";
});

const confirmAppointmentSuccess = ref<boolean>(false);
const appointmentAlreadyActivated = ref<boolean>(false);
const confirmedAppointmentHash = ref<string | null>(null);
const loadedAppointmentHash = ref<string | null>(null);
const isLoadingAppointmentFromHash = ref<boolean>(false);
const cancelAppointmentSuccess = ref<boolean>(false);
const cancelAppointmentError = ref<boolean>(false);

// Create centralized error states
const errorStates = createErrorStates();
const errorStateMap = computed<ErrorStateMap>(() => errorStates.errorStateMap);
const currentErrorData = computed(() => errorStates.currentErrorData);

// API status state
const apiStatusState = getApiStatusState();
const isInMaintenanceModeComputed = computed(() => isInMaintenanceMode());
const isInSystemFailureModeComputed = computed(() => isInSystemFailureMode());

// Access individual error refs from the error state map
const apiErrorAppointmentNotAvailable =
  errorStateMap.value.apiErrorAppointmentNotAvailable;
const apiErrorAppointmentNotFound =
  errorStateMap.value.apiErrorAppointmentNotFound;
const apiErrorInvalidJumpinLink = errorStateMap.value.apiErrorInvalidJumpinLink;

const isReservingAppointment = ref<boolean>(false);
const isUpdatingAppointment = ref<boolean>(false);
const isBookingAppointment = ref<boolean>(false);
const isCancelingAppointment = ref<boolean>(false);

const preselectedLocationId = ref<string | undefined>(props.locationId);

const reservationStartMs = ref<number | null>(null);

const captchaDeadlineMs = computed<number | null>(() =>
  captchaTokenExpiryMs(captchaToken.value)
);

const reservationDeadlineMs = computed<number | null>(() => {
  if (reservationStartMs.value == null) return null;
  const raw: unknown = (appointment.value as any)?.scope?.reservationDuration;
  const minutes = typeof raw === "number" ? raw : Number(raw);
  if (!Number.isFinite(minutes)) return null;
  return reservationStartMs.value + minutes * 60_000;
});

const { showTimeoutWarning, remainingSeconds: remainingTimeoutSeconds } =
  useTimeoutWarning({
    currentView,
    captchaDeadlineMs,
    reservationDeadlineMs,
  });

const timeoutBannerSlot = ref<HTMLElement | null>(null);
const timeoutBannerPinned = ref(false);
const timeoutBannerSlotHeight = ref("0px");
const timeoutBannerPinStyle = ref<Record<string, string>>({});
let timeoutBannerFrame = 0;

function syncTimeoutBannerTop() {
  const slot = timeoutBannerSlot.value;
  if (!slot) return;

  const inset = hostFixedHeaderInsetPx();
  const slotRect = slot.getBoundingClientRect();
  const banner = slot.querySelector<HTMLElement>(
    "[data-test='timeout-warning-banner']"
  );
  const bannerHeight =
    banner?.getBoundingClientRect().height ?? slotRect.height;
  const root = slot.getRootNode();
  const boundary = root instanceof ShadowRoot ? root.host : slot;
  const boundaryBottom = boundary.getBoundingClientRect().bottom;
  const pin = slotRect.top < inset && boundaryBottom > inset + bannerHeight;

  if (!pin) {
    timeoutBannerPinned.value = false;
    timeoutBannerPinStyle.value = {};
    return;
  }

  timeoutBannerSlotHeight.value = `${Math.round(bannerHeight)}px`;
  timeoutBannerPinned.value = true;
  timeoutBannerPinStyle.value = {
    top: `${inset}px`,
    left: `${Math.round(slotRect.left)}px`,
    width: `${Math.round(slotRect.width)}px`,
  };
}

function onTimeoutBannerViewportChange() {
  if (timeoutBannerFrame) return;
  timeoutBannerFrame = window.requestAnimationFrame(() => {
    timeoutBannerFrame = 0;
    syncTimeoutBannerTop();
  });
}

function bindTimeoutBannerInset() {
  syncTimeoutBannerTop();
  window.addEventListener("scroll", onTimeoutBannerViewportChange, {
    passive: true,
  });
  window.addEventListener("resize", onTimeoutBannerViewportChange);
}

function unbindTimeoutBannerInset() {
  window.removeEventListener("scroll", onTimeoutBannerViewportChange);
  window.removeEventListener("resize", onTimeoutBannerViewportChange);
  if (timeoutBannerFrame) {
    window.cancelAnimationFrame(timeoutBannerFrame);
    timeoutBannerFrame = 0;
  }
  timeoutBannerPinned.value = false;
  timeoutBannerPinStyle.value = {};
}

watch(
  () => showTimeoutWarning.value && !isAppointmentInPast.value,
  (visible) => {
    if (visible) bindTimeoutBannerInset();
    else unbindTimeoutBannerInset();
  },
  { flush: "post" }
);

onBeforeUnmount(unbindTimeoutBannerInset);

const activationMinutes = computed<number | undefined>(() => {
  const fromAppt = (appointment.value as any)?.scope?.activationDuration;
  const fromProv = (selectedProvider.value as any)?.scope?.activationDuration;
  const raw = fromAppt ?? fromProv;
  const n = typeof raw === "string" ? Number.parseInt(raw, 10) : raw;
  return Number.isFinite(n as number) ? (n as number) : undefined;
});

const confirmText = computed<string>(() => {
  const minutes = String(activationMinutes.value ?? 30);
  return props.t("confirmAppointmentText", {
    activationMinutes: minutes,
  });
});

const apiErrorTranslation = computed<ApiErrorTranslation>(() => {
  return getApiErrorTranslation(
    errorStates.errorStateMap,
    currentErrorData.value
  );
});

const canRestartFromError = computed(() =>
  [
    "apiErrorSessionTimeoutText",
    "apiErrorProcessNotReservedAnymoreText",
    "apiErrorCaptchaExpiredText",
    "apiErrorCaptchaInvalidText",
    "apiErrorCaptchaMissingText",
    "altcha.invalidCaptchaText",
  ].includes(apiErrorTranslation.value.textKey)
);

type StepperInstance = ComponentPublicInstance | HTMLElement | null;
const stepperRef = ref<StepperInstance>(null);

const focusActiveStepperItem = async () => {
  await nextTick();

  // Zugriff auf das gerenderte DOM des Steppers
  const rootEl =
    (stepperRef.value as ComponentPublicInstance | null)?.$el ??
    (stepperRef.value as HTMLElement | null);

  if (!rootEl) return;

  const activeIcon = rootEl.querySelector<HTMLElement>(
    ".m-form-step__icon[aria-current='step']"
  );

  activeIcon?.focus();
};

// Track the current context based on API calls and props
const currentContext = ref<string>("update");

// Computed property to determine the active context
const activeContext = computed<string>(() => {
  if (props.confirmAppointmentHash) {
    return "confirm";
  }
  if (
    props.appointmentHash &&
    !isReservedBookingInProgress.value &&
    !isRebooking.value
  ) {
    return "initialization";
  }
  return currentContext.value;
});

// Computed property to check if any update appointment error is active
const hasUpdateAppointmentError = computed<boolean>(() => {
  return hasUpdateContextError(errorStateMap.value, activeContext.value);
});

// Computed property to check if any confirm appointment error is active
const hasConfirmAppointmentError = computed<boolean>(() => {
  return hasConfirmContextError(errorStateMap.value, activeContext.value);
});

// Computed property to check if any initialization error is active
const hasInitializationError = computed<boolean>(() => {
  return hasInitializationContextError(
    errorStateMap.value,
    activeContext.value
  );
});

// Computed property to check if any preconfirm appointment error is active
const hasPreconfirmAppointmentError = computed<boolean>(() => {
  return hasPreconfirmContextError(errorStateMap.value, activeContext.value);
});

// Computed property to check if any cancel appointment error is active
const hasCancelAppointmentError = computed<boolean>(() => {
  return hasCancelContextError(errorStateMap.value, activeContext.value);
});

provide<SelectedServiceProvider>("selectedServiceProvider", {
  selectedService,
  updateSelectedService,
} as SelectedServiceProvider);

provide<SelectedTimeslotProvider>("selectedTimeslot", {
  selectedProvider,
  selectedTimeslot,
} as SelectedTimeslotProvider);

provide<CustomerDataProvider>("customerData", {
  customerData: customerData,
} as CustomerDataProvider);

provide<SelectedAppointmentProvider>("appointment", {
  appointment,
} as SelectedAppointmentProvider);

provide<ServiceLinkProvider>("serviceLinkProvider", {
  serviceLinkId,
  updateServiceLinkId,
} as ServiceLinkProvider);

provide("reservationStartMs", reservationStartMs);

provide("loadingStates", {
  isReservingAppointment,
  isUpdatingAppointment,
  isBookingAppointment,
  isCancelingAppointment,
});

const increaseCurrentView = () => currentView.value++;

const decreaseCurrentView = (): void => {
  clearAllErrors();
  currentView.value--;
};

const restartBookingToServices = (): void => {
  clearAllErrors();
  // Reschedule / appointment deep links cannot show Leistung at view 0.
  // Captcha-session and reservation callouts must return to the appointment
  // jump-in so GET /appointment/ mints a fresh captchaToken.
  if (isRebooking.value || isExistingAppointmentDeepLink.value) {
    redirectToAppointmentJumpIn();
    return;
  }
  captchaToken.value = undefined;
  reservationStartMs.value = null;
  currentView.value = 0;
};

/**
 * Adjusts the current view to the active step in the stepper
 */
const changeStep = (step: string) => {
  if (rebookOrCancelDialog.value && !isRebooking.value) {
    return;
  }
  if (parseInt(step) < parseInt(activeStep.value)) {
    clearAllErrors();
    currentView.value = parseInt(step);
  }
};

/**
 * Creation of a map that prepares the services and their counts for the backend call.
 */
const setServices = () => {
  clearAllErrors();
  selectedServiceMap.value = new Map<string, number>();
  if (selectedService.value) {
    if (selectedService.value.count) {
      selectedServiceMap.value.set(
        selectedService.value.id,
        selectedService.value.count
      );
    }

    const subs = selectedService.value.subServices ?? [];
    const order = selectedService.value.subServiceSelectionOrder ?? [];
    const added = new Set<string>();
    for (const id of order) {
      const sub = subs.find((s) => String(s.id) === String(id));
      if (sub && sub.count > 0) {
        selectedServiceMap.value.set(String(sub.id), sub.count);
        added.add(String(sub.id));
      }
    }
    for (const sub of subs) {
      if (sub.count > 0 && !added.has(String(sub.id))) {
        selectedServiceMap.value.set(String(sub.id), sub.count);
      }
    }
    increaseCurrentView();
  }
};

const copyRebookedContactOntoAppointment = () => {
  if (!appointment.value || !rebookedAppointment.value) {
    return;
  }
  appointment.value.familyName = rebookedAppointment.value.familyName;
  appointment.value.email = rebookedAppointment.value.email;
  appointment.value.telephone = rebookedAppointment.value.telephone;
  appointment.value.customTextfield = rebookedAppointment.value.customTextfield;
  appointment.value.customTextfield2 =
    rebookedAppointment.value.customTextfield2;
};

const rebuildSelectedServiceMapFromAppointment = (): void => {
  selectedServiceMap.value = new Map();
  const loaded = appointment.value;
  if (!loaded) {
    return;
  }
  if (loaded.serviceId && loaded.serviceCount) {
    selectedServiceMap.value.set(String(loaded.serviceId), loaded.serviceCount);
  }
  (loaded.subRequestCounts ?? []).forEach((subRequestCount) => {
    if (subRequestCount.count > 0) {
      selectedServiceMap.value.set(
        String(subRequestCount.id),
        subRequestCount.count
      );
    }
  });
};

const rememberConfiguredPlaceholder = (
  loaded?: AppointmentDTO | null
): void => {
  const configured = loaded?.placeholderEmail?.trim();
  if (configured) {
    setPlaceholderReserveEmail(configured);
  }
};

const resumeReservedBookingFromHash = (options?: {
  /** LS already restored the step; do not clobber a Zurück the citizen already clicked. */
  fromLoginResume?: boolean;
}): void => {
  rebookOrCancelDialog.value = false;
  currentContext.value = "update";
  if (!appointment.value) {
    if (!reservedHashResumeApplied.value) {
      currentView.value = 2;
      reservedHashResumeApplied.value = true;
    }
    return;
  }
  rememberConfiguredPlaceholder(appointment.value);
  applyAppointmentContactToCustomerData(customerData.value, appointment.value);
  selectedTimeslot.value = Number(appointment.value.timestamp) || 0;
  rebuildSelectedServiceMapFromAppointment();
  if (reservedHashResumeApplied.value) {
    return;
  }
  reservedHashResumeApplied.value = true;
  if (isAppointmentInPast.value) {
    currentView.value = 3;
    return;
  }
  const scope = selectedProvider.value?.scope ?? appointment.value.scope;
  const needsContact = hasMissingRequiredContact(appointment.value, scope);
  if (options?.fromLoginResume) {
    // Only pull back to Kontakt when LS left them on Übersicht without required fields.
    if (needsContact && currentView.value > 2) {
      currentView.value = 2;
    }
    return;
  }
  currentView.value = needsContact ? 2 : 3;
};

const fillCustomerDataFromRebookedAppointment = () => {
  if (!rebookedAppointment.value) {
    return;
  }
  rememberConfiguredPlaceholder(rebookedAppointment.value);
  applyAppointmentContactToCustomerData(
    customerData.value,
    rebookedAppointment.value
  );
};

const targetScopeForRebooking = () =>
  selectedProvider.value?.scope ?? appointment.value?.scope;

const continueRebookingAfterReserve = () => {
  fillCustomerDataFromRebookedAppointment();
  copyRebookedContactOntoAppointment();
  if (
    rebookedAppointment.value &&
    hasMissingRequiredContact(
      rebookedAppointment.value,
      targetScopeForRebooking()
    )
  ) {
    currentView.value = 2;
    return;
  }
  return setRebookData();
};

const setRebookData = () => {
  if (appointment.value && rebookedAppointment.value) {
    copyRebookedContactOntoAppointment();
    clearContextErrors(errorStateMap.value);
    currentContext.value = "update";
    isUpdatingAppointment.value = true;
    return updateAppointment(
      props.globalState,
      appointment.value,
      rebookedAppointment.value
    )
      .then((data) => {
        if ((data as AppointmentDTO).processId != undefined) {
          appointment.value = data as AppointmentDTO;
          currentView.value = 3;
        } else {
          handleErrorApiResponse(
            data,
            errorStates.errorStateMap,
            currentErrorData.value
          );
          currentView.value = 2;
        }
      })
      .finally(() => {
        isUpdatingAppointment.value = false;
      });
  }
};

const nextReserveAppointment = (
  slotUi: AppointmentTrackSlotUi = "calendar"
) => {
  if (isReservingAppointment.value || isUpdatingAppointment.value) {
    return;
  }

  isReservingAppointment.value = true;
  clearAllErrors();
  rebookOrCancelDialog.value = false;

  return reserveAppointment(
    props.globalState,
    selectedTimeslot.value,
    Array.from(selectedServiceMap.value.keys()),
    Array.from(selectedServiceMap.value.values()),
    selectedProvider.value?.id ?? "",
    captchaToken.value ?? undefined,
    isRebooking.value ? rebookedAppointment.value : undefined
  )
    .then((data) => {
      if ((data as AppointmentDTO).processId !== undefined) {
        if (appointment.value && !isRebooking.value) {
          currentContext.value = "cancel";
          cancelAppointment(props.globalState, appointment.value);
        }
        appointment.value = data as AppointmentDTO;
        reservationStartMs.value = Date.now();
        trackAppointmentEvent({
          object: "reserved",
          action: "success",
          flow: bookingFlow(isRebooking.value),
          slot_ui: slotUi,
        });
        if (isRebooking.value) {
          return continueRebookingAfterReserve();
        }
        increaseCurrentView();
      } else {
        handleErrorApiResponse(
          data,
          errorStates.errorStateMap,
          currentErrorData.value
        );
      }
    })
    .finally(() => {
      isReservingAppointment.value = false;
    });
};

const nextUpdateAppointment = () => {
  if (isUpdatingAppointment.value) {
    return;
  }

  if (appointment.value) {
    isUpdatingAppointment.value = true;
    clearContextErrors(errorStateMap.value);
    if (isRebooking.value && rebookedAppointment.value) {
      rememberConfiguredPlaceholder(rebookedAppointment.value);
      applyAppointmentContactToCustomerData(
        customerData.value,
        rebookedAppointment.value
      );
    }
    appointment.value.familyName =
      joinFamilyName(
        customerData.value.firstName,
        customerData.value.lastName
      ) || appointment.value.familyName;
    appointment.value.email = customerData.value.mailAddress;
    appointment.value.telephone = customerData.value.telephoneNumber
      ? customerData.value.telephoneNumber
      : undefined;
    appointment.value.customTextfield = customerData.value.customTextfield
      ? customerData.value.customTextfield
      : undefined;
    appointment.value.customTextfield2 = customerData.value.customTextfield2
      ? customerData.value.customTextfield2
      : undefined;

    currentContext.value = "update";
    return updateAppointment(
      props.globalState,
      appointment.value,
      isRebooking.value ? rebookedAppointment.value : undefined
    )
      .then((data) => {
        if ((data as AppointmentDTO).processId != undefined) {
          const updated = data as AppointmentDTO;
          appointment.value = {
            ...updated,
            status: updated.status ?? appointment.value?.status,
          };
          trackAppointmentEvent({
            object: "updated",
            action: "success",
            flow: bookingFlow(isRebooking.value),
          });
          increaseCurrentView();
        } else {
          handleErrorApiResponse(
            data,
            errorStates.errorStateMap,
            currentErrorData.value
          );
        }
      })
      .finally(() => {
        isUpdatingAppointment.value = false;
      });
  }
};

const nextBookAppointment = () => {
  if (isBookingAppointment.value || isCancelingAppointment.value) {
    return;
  }

  if (appointment.value) {
    isBookingAppointment.value = true;
    clearContextErrors(errorStateMap.value);

    const canDirectConfirm =
      !!appointment.value?.processId && !!appointment.value?.authKey;

    if (
      canDirectConfirm &&
      (isRebooking.value || props.globalState.isLoggedIn)
    ) {
      nextConfirmAppointment({
        id: appointment.value.processId,
        authKey: appointment.value.authKey,
      });
      return;
    }

    currentContext.value = "preconfirm";
    preconfirmAppointment(props.globalState, appointment.value)
      .then((data) => {
        if ((data as any)?.errors?.length > 0) {
          handleErrorApiResponse(
            data,
            errorStates.errorStateMap,
            currentErrorData.value
          );
          return;
        }

        if ((data as AppointmentDTO).processId != undefined) {
          appointment.value = data as AppointmentDTO;
          if (isRebooking.value && rebookedAppointment.value) {
            currentContext.value = "cancel";
            cancelAppointment(props.globalState, rebookedAppointment.value);
          }
          trackAppointmentEvent({
            object: "preconfirmed",
            action: "success",
            flow: bookingFlow(isRebooking.value),
          });
          increaseCurrentView();
        }
      })
      .finally(() => {
        isBookingAppointment.value = false;
      });
  }
};

const nextCancelAppointment = () => {
  if (isCancelingAppointment.value) {
    return;
  }

  if (appointment.value) {
    isCancelingAppointment.value = true;
    clearContextErrors(errorStateMap.value);
    currentContext.value = "cancel";
    cancelAppointment(props.globalState, appointment.value)
      .then((data) => {
        if ((data as any)?.errors?.length > 0) {
          handleErrorApiResponse(
            data,
            errorStates.errorStateMap,
            currentErrorData.value
          );
          return;
        }

        if ((data as AppointmentDTO).processId != undefined) {
          cancelAppointmentSuccess.value = true;
          trackAppointmentEvent({
            object: "cancelled",
            action: "success",
            flow: bookingFlow(isRebooking.value),
          });
        } else {
          cancelAppointmentError.value = true;
        }
        currentView.value = 4;
      })
      .finally(() => {
        isCancelingAppointment.value = false;
      });
  }
};

const nextRescheduleAppointment = () => {
  clearContextErrors(errorStateMap.value);

  if (appointment.value?.scope?.rebookingDisabled === true) {
    handleApiError(
      "rebookingDisabled",
      errorStateMap.value,
      currentErrorData.value
    );
    rebookOrCancelDialog.value = true;
    currentView.value = 3;
    return;
  }

  if (isExpired((appointment.value as any)?.timestamp)) {
    forcedPast.value = true;
    currentView.value = 3;
    goToTop();
    return;
  }

  // normal rebooking flow
  isRebooking.value = true;
  rebookedAppointment.value = appointment.value;
  trackAppointmentEvent({ object: "rebooking", action: "started" });
  setServices();
  currentView.value = 1;
};

const isSameProcess = (
  left?: AppointmentDTO | null,
  right?: AppointmentDTO | null
): boolean =>
  !!left?.processId &&
  !!right?.processId &&
  String(left.processId) === String(right.processId);

const leaveReschedule = () => {
  isRebooking.value = false;
  rebookOrCancelDialog.value = true;
  trackAppointmentEvent({ object: "rebooking", action: "abandoned" });
  currentView.value = 3;
};

const nextCancelReschedule = async () => {
  clearContextErrors(errorStateMap.value);

  if (
    isCancelingAppointment.value ||
    isReservingAppointment.value ||
    isUpdatingAppointment.value ||
    isBookingAppointment.value
  ) {
    return;
  }

  const original = rebookedAppointment.value;
  const inProgress = appointment.value;
  if (!original || isSameProcess(original, inProgress)) {
    leaveReschedule();
    return;
  }

  currentContext.value = "cancel";
  if (!inProgress?.processId || !inProgress.authKey) {
    handleApiError(
      "appointmentCanNotBeCanceled",
      errorStateMap.value,
      currentErrorData.value
    );
    return;
  }

  isCancelingAppointment.value = true;
  try {
    const data = await cancelAppointment(props.globalState, inProgress);
    const failed =
      !data ||
      ((data as { errors?: unknown[] }).errors?.length ?? 0) > 0 ||
      (data as AppointmentDTO).processId == undefined;
    if (failed) {
      handleErrorApiResponse(
        data,
        errorStates.errorStateMap,
        currentErrorData.value
      );
      return;
    }
    appointment.value = original;
    selectedTimeslot.value = Number(original.timestamp) || 0;
    reservationStartMs.value = null;
    leaveReschedule();
  } catch {
    handleApiError(
      "genericFallback",
      errorStateMap.value,
      currentErrorData.value
    );
  } finally {
    isCancelingAppointment.value = false;
  }
};

/**
 * Adjusts the active step in the stepper to the current view
 */
watch(currentView, async (newCurrentView) => {
  activeStep.value = newCurrentView.toString();
  goToTop();

  if (newCurrentView === 4 && !cancelAppointmentSuccess.value) {
    await nextTick();
    activationRequestRef.value?.focus();
  } else {
    focusActiveStepperItem();
  }

  trackAppointmentScreenFromView(newCurrentView);
});

/**
 * Sets the view to the top of the page after change the current view
 */
const goToTop = async () => {
  await nextTick();
  window.scrollTo({ top: 0, behavior: "instant" });
};

const requestLogin = () => {
  if (selectedService.value && selectedProvider.value) {
    saveUiToLocalStorage({
      timestamp: Date.now(),
      currentView: currentView.value,
      selectedServiceId: String(selectedService.value.id),
      selectedServiceMap: Object.fromEntries(selectedServiceMap.value),
      selectedProviderId: String(selectedProvider.value.id),
      selectedTimeslot: selectedTimeslot.value,
    });
  }
  setAppointmentAuthHashForLogin(
    appointment.value?.processId,
    appointment.value?.authKey
  );
  trackAppointmentEvent({
    object: "login",
    action: "click",
    widget: "appointment",
  });
  document.dispatchEvent(
    new CustomEvent("authorization-request", {
      detail: {
        loginProvider: undefined,
        authLevel: undefined,
      },
    })
  );
};

const viewAppointment = () => {
  const url = resolveAgainstCurrentPage(
    props.appointmentDetailUrl || "appointment-detail.html"
  );
  url.searchParams.set(
    QUERY_PARAM_APPOINTMENT_ID,
    appointment.value?.processId || ""
  );
  if (appointment.value?.displayNumber) {
    url.searchParams.set(
      QUERY_PARAM_APPOINTMENT_DISPLAY_NUMBER,
      appointment.value.displayNumber
    );
  }
  location.href = url.toString();
};

const getProviders = (serviceId: string, providers: string[] | null) => {
  const officesAtService = new Array<OfficeImpl>();
  relations.value.forEach((relation) => {
    if (String(relation.serviceId) !== String(serviceId)) {
      return;
    }
    const office = offices.value.find(
      (candidate) => String(candidate.id) === String(relation.officeId)
    );
    if (office) {
      const foundOffice: OfficeImpl = toOfficeImpl(office);

      if (!providers || providers.includes(foundOffice.id.toString())) {
        foundOffice.slots = relation.slots;
        officesAtService.push(foundOffice);
      }
    }
  });

  return officesAtService;
};

const applyLocalStorageUiData = (uiData: LocalStorageUiData) => {
  selectedServiceMap.value = new Map(
    Object.entries(uiData.selectedServiceMap ?? {})
  );

  const foundService = services.value.find(
    (service) => String(service.id) === String(uiData.selectedServiceId)
  );
  if (foundService) {
    const mainId = String(foundService.id);
    // Map survives OAuth; catalog is already loaded — expand peers here so
    // Leistung is not empty until ServiceFinder re-fetches.
    const combinable = foundService.combinable
      ? (JSON.parse(JSON.stringify(foundService.combinable)) as Combinable)
      : undefined;
    const subServices: SubService[] = [];
    if (combinable) {
      for (const key of Object.keys(combinable)) {
        if (Object.keys(combinable[key])[0] === mainId) {
          delete combinable[key];
        }
      }
      for (const serviceObj of Object.values(combinable)) {
        const subId = Object.keys(serviceObj)[0];
        const sub = services.value.find(
          (service) => String(service.id) === String(subId)
        );
        if (!sub) {
          continue;
        }
        subServices.push(
          new SubService(
            String(subId),
            sub.name,
            sub.maxQuantity,
            getProviders(String(subId), serviceObj[subId]?.map(String) ?? null),
            selectedServiceMap.value.get(String(subId)) ?? 0
          )
        );
      }
    }
    selectedService.value = new ServiceImpl(
      mainId,
      foundService.name,
      foundService.maxQuantity,
      combinable,
      getProviders(mainId, null),
      subServices,
      selectedServiceMap.value.get(mainId) ?? 1,
      foundService.parentId ?? null,
      foundService.variantId ?? null,
      foundService.showOnStartPage,
      foundService.variantOverwrite
    );
    selectedService.value.rootParentId =
      foundService.rootParentId ?? foundService.id;
    selectedService.value.subServiceSelectionOrder = Array.from(
      selectedServiceMap.value.entries()
    )
      .filter(([id, count]) => id !== mainId && count > 0)
      .map(([id]) => String(id));
  }

  // Keep jump-in location only — do not pin Ort to the booked office.
  const restoredProvider = resolveOfficeById(uiData.selectedProviderId, {
    offices: offices.value,
    providers: selectedService.value?.providers,
  });
  if (restoredProvider) {
    selectedProvider.value = restoredProvider;
  }

  selectedTimeslot.value = uiData.selectedTimeslot;
  currentView.value = isAppointmentInPast.value ? 3 : uiData.currentView;
};

const runLoginResumeFromHashAndLocalStorage = (
  hash: string,
  uiData: LocalStorageUiData
): void => {
  const appointmentData = parseAppointmentHash(hash);
  if (!appointmentData) {
    handleApiError(
      "appointmentNotFound",
      errorStateMap.value,
      currentErrorData.value
    );
    clearAppointmentLocalStorage();
    clearAppointmentAuthHashSession();
    return;
  }

  loadedAppointmentHash.value = hash;
  clearContextErrors(errorStateMap.value);

  fetchServicesAndProviders(
    props.serviceId ?? undefined,
    props.locationId ?? undefined,
    props.globalState?.baseUrl ?? undefined
  )
    .then((data) => {
      handleErrorApiResponse(
        data,
        errorStates.errorStateMap,
        currentErrorData.value
      );

      if (handleApiResponseForDownTime(data, props.globalState?.baseUrl)) {
        return;
      }

      if ((data as any)?.errors?.length) {
        return;
      }

      services.value = (data as any).services;
      relations.value = (data as any).relations;
      offices.value = (data as any).offices;

      applyLocalStorageUiData(uiData);

      return fetchAppointment(props.globalState, appointmentData).then(
        (response) => {
          if ((response as AppointmentDTO).processId != undefined) {
            appointment.value = response as AppointmentDTO;
            if ("captchaToken" in response && (response as any).captchaToken) {
              captchaToken.value =
                captchaToken.value ||
                ((response as any).captchaToken as string);
            }
            const appointmentOffice = resolveOfficeById(
              appointment.value.officeId,
              {
                offices: offices.value,
                providers: selectedService.value?.providers,
                appointment: appointment.value,
              }
            );
            if (appointmentOffice) {
              selectedProvider.value = appointmentOffice;
            }
            if (isReservedProcessStatus(appointment.value.status)) {
              resumeReservedBookingFromHash({ fromLoginResume: true });
            } else {
              // Keep stepper step from UI localStorage (do not open reschedule/cancel dialog).
              currentView.value = isAppointmentInPast.value
                ? 3
                : uiData.currentView;
            }
            clearAppointmentLocalStorage();
            clearAppointmentAuthHashSession();
          } else {
            handleErrorApiResponse(
              response,
              errorStates.errorStateMap,
              currentErrorData.value
            );
          }
        }
      );
    })
    .catch(() => {
      handleApiError(
        "appointmentNotFound",
        errorStateMap.value,
        currentErrorData.value
      );
    });
};

const handleInvalidJumpinLink = () => {
  handleApiError(
    "invalidJumpinLink",
    errorStateMap.value,
    currentErrorData.value
  );
};

const handleServiceFinderRateLimitError = () => {
  handleApiError(
    "rateLimitExceeded",
    errorStateMap.value,
    currentErrorData.value,
    "warning"
  );
};

const clearBookingError = (): void => {
  captchaError.value = false;

  errorStateMap.value.apiErrorAppointmentNotAvailable.value = false;
  errorStateMap.value.apiErrorCaptchaExpired.value = false;
  errorStateMap.value.apiErrorCaptchaMissing.value = false;
  errorStateMap.value.apiErrorCaptchaInvalid.value = false;

  errorStates.currentErrorData.value = null;
};

const clearAllErrors = (): void => {
  clearContextErrors(errorStateMap.value);
  clearBookingError();
};

const handleCaptchaTokenChanged = (token?: string | null): void => {
  captchaToken.value = token ?? undefined;
  clearBookingError();
};

const redirectToAppointmentStart = () => {
  // Clear jump-in link parameters and reset to clean start state
  // This keeps users within our application instead of redirecting to external site
  const baseUrl = window.location.origin + window.location.pathname;
  window.location.href = baseUrl;
};

const redirectToAppointmentJumpIn = (): void => {
  const hash =
    props.appointmentHash ?? loadedAppointmentHash.value ?? undefined;
  if (!hash) {
    redirectToAppointmentStart();
    return;
  }

  const targetHash = `#/appointment/${hash}`;
  if (window.location.hash !== targetHash) {
    const baseUrl = window.location.origin + window.location.pathname;
    history.replaceState(null, "", `${baseUrl}${targetHash}`);
  }

  // Stay on Übersicht — no full reload (that flashes Leistung at currentView 0).
  // Re-fetch so AppointmentById mints a fresh captchaToken for the next attempt.
  isRebooking.value = false;
  rebookedAppointment.value = undefined;
  captchaToken.value = undefined;
  reservationStartMs.value = null;
  rebookOrCancelDialog.value = true;
  currentView.value = 3;

  const appointmentData = parseAppointmentHash(hash);
  if (!appointmentData) {
    handleApiError(
      "appointmentNotFound",
      errorStateMap.value,
      currentErrorData.value
    );
    return;
  }

  fetchAppointment(props.globalState, appointmentData).then((data) => {
    if ((data as AppointmentDTO).processId == undefined) {
      handleApiError(
        "appointmentNotFound",
        errorStateMap.value,
        currentErrorData.value
      );
      return;
    }
    if ("captchaToken" in data && (data as any).captchaToken) {
      captchaToken.value = (data as any).captchaToken as string;
    }
    appointment.value = data as AppointmentDTO;
  });
};

const downloadIcsAppointment = () => {
  downloadIcsFile(appointment.value?.icsContent);
};

const resetConfirmRouteState = (): void => {
  confirmAppointmentSuccess.value = false;
  appointmentAlreadyActivated.value = false;
  confirmedAppointmentHash.value = null;
  isBookingAppointment.value = false;
};

const runAppointmentFromHash = (hash: string | undefined): void => {
  if (
    !hash ||
    hash === loadedAppointmentHash.value ||
    isLoadingAppointmentFromHash.value
  ) {
    return;
  }

  const appointmentData = parseAppointmentHash(hash);
  if (!appointmentData) {
    handleApiError(
      "appointmentNotFound",
      errorStateMap.value,
      currentErrorData.value
    );
    return;
  }

  resetConfirmRouteState();
  reservedHashResumeApplied.value = false;
  loadedAppointmentHash.value = hash;
  isLoadingAppointmentFromHash.value = true;
  clearContextErrors(errorStateMap.value);

  fetchServicesAndProviders(
    props.serviceId ?? undefined,
    props.locationId ?? undefined,
    props.globalState?.baseUrl ?? undefined
  )
    .then((data) => {
      handleErrorApiResponse(
        data,
        errorStates.errorStateMap,
        currentErrorData.value
      );

      if (handleApiResponseForDownTime(data, props.globalState?.baseUrl)) {
        return;
      }

      services.value = (data as any).services;
      relations.value = (data as any).relations;
      offices.value = (data as any).offices;

      fetchAppointment(props.globalState, appointmentData).then((data) => {
        if ((data as AppointmentDTO).processId != undefined) {
          if ("captchaToken" in data && data.captchaToken) {
            captchaToken.value = data.captchaToken as string;
          }
          appointment.value = data as AppointmentDTO;
          selectedServiceMap.value = new Map();

          preselectedLocationId.value = String(appointment.value.officeId);
          const resolvedOffice = resolveOfficeById(appointment.value.officeId, {
            offices: offices.value,
            appointment: appointment.value,
          });
          if (resolvedOffice) {
            selectedProvider.value = resolvedOffice;
          }

          selectedService.value = serviceFromAppointment(
            appointment.value,
            services.value,
            (serviceId) => getProviders(serviceId, null),
            resolvedOffice
          );
          if (selectedService.value) {
            updateServiceLinkId(
              String(
                selectedService.value.rootParentId ??
                  selectedService.value.id ??
                  ""
              )
            );
            if (selectedService.value.providers?.length) {
              const officeFromProviders = resolveOfficeById(
                appointment.value.officeId,
                {
                  offices: offices.value,
                  providers: selectedService.value.providers,
                  appointment: appointment.value,
                }
              );
              if (officeFromProviders) {
                selectedProvider.value = officeFromProviders;
              }
            }
          }

          if (
            isReservedProcessStatus(appointment.value.status) &&
            !props.confirmAppointmentHash
          ) {
            resumeReservedBookingFromHash();
          } else {
            rebookOrCancelDialog.value = true;
            if (!appointmentData.action || isAppointmentInPast.value) {
              currentView.value = 3;
            } else if (
              appointmentData.action === APPOINTMENT_ACTION_TYPE.RESCHEDULE
            ) {
              nextRescheduleAppointment();
            } else {
              nextCancelAppointment();
            }
          }
        } else {
          handleApiError(
            "appointmentNotFound",
            errorStateMap.value,
            currentErrorData.value
          );
        }
      });
    })
    .finally(() => {
      isLoadingAppointmentFromHash.value = false;
    });
};

const runConfirmFromHash = (hash: string | undefined): void => {
  if (!hash || isBookingAppointment.value) {
    return;
  }

  // Already showing the activated overview for this confirm link.
  if (
    appointmentAlreadyActivated.value &&
    hash === confirmedAppointmentHash.value
  ) {
    return;
  }

  // Same confirm link opened again after a successful activation in this session
  // (hash watch re-fired without a full remount — e.g. leave route then reopen).
  if (
    confirmAppointmentSuccess.value &&
    hash === confirmedAppointmentHash.value
  ) {
    showAlreadyActivatedAppointment(hash);
    return;
  }

  // Duplicate in-flight confirm for the same hash.
  if (hash === confirmedAppointmentHash.value) {
    return;
  }

  const appointmentData = parseAppointmentHash(hash);
  if (!appointmentData) {
    handleApiError(
      "appointmentNotFound",
      errorStateMap.value,
      currentErrorData.value
    );
    return;
  }

  confirmedAppointmentHash.value = hash;
  loadedAppointmentHash.value = null;
  clearAllErrors();
  currentView.value = 5;
  isBookingAppointment.value = true;
  nextConfirmAppointment(appointmentData, hash);
};

function showAlreadyActivatedAppointment(hash: string): void {
  clearContextErrors(errorStateMap.value);
  // runAppointmentFromHash resets confirm route state; re-apply afterwards.
  runAppointmentFromHash(hash);
  appointmentAlreadyActivated.value = true;
  confirmedAppointmentHash.value = hash;
}

function nextConfirmAppointment(
  appointmentData: AppointmentHash,
  hash?: string
) {
  const sourceAppointment =
    isRebooking.value && rebookedAppointment.value
      ? rebookedAppointment.value
      : undefined;
  const confirmPromise = sourceAppointment
    ? confirmAppointment(props.globalState, appointmentData, sourceAppointment)
    : confirmAppointment(props.globalState, appointmentData);

  confirmPromise
    .then((data) => {
      currentView.value = 5;

      if ((data as AppointmentDTO).processId != undefined) {
        confirmAppointmentSuccess.value = true;
        appointment.value = data as AppointmentDTO;
        trackAppointmentEvent({
          object: "confirmed",
          action: "success",
          flow: bookingFlow(isRebooking.value),
        });
        clearContextErrors(errorStateMap.value);
        if (isRebooking.value && rebookedAppointment.value) {
          currentContext.value = "cancel";
          cancelAppointment(props.globalState, rebookedAppointment.value);
        }
      } else {
        const firstErrorCode = (data as any).errors?.[0]?.errorCode ?? "";

        if (firstErrorCode === "processNotPreconfirmedAnymore") {
          Promise.resolve(
            fetchAppointment(props.globalState, appointmentData)
          ).then((fetched) => {
            if (hash && (fetched as AppointmentDTO)?.processId != undefined) {
              showAlreadyActivatedAppointment(hash);
              return;
            }
            handleApiError(
              "preconfirmationExpired",
              errorStateMap.value,
              currentErrorData.value
            );
          });
        } else if (firstErrorCode === "appointmentNotFound") {
          handleApiError(
            "preconfirmationExpired",
            errorStateMap.value,
            currentErrorData.value
          );
        } else {
          handleErrorApiResponse(
            data,
            errorStates.errorStateMap,
            currentErrorData.value
          );
        }
      }
    })
    .finally(() => {
      isBookingAppointment.value = false;
    });
}

watch(
  () => props.confirmAppointmentHash,
  (hash) => {
    runConfirmFromHash(hash);
  }
);

watch(
  () => props.appointmentHash,
  (hash) => {
    if (!hash) {
      if (!isReservedBookingInProgress.value) {
        loadedAppointmentHash.value = null;
      }
      return;
    }
    if (hash === loadedAppointmentHash.value) {
      return;
    }
    const uiData = getFreshLocalStorageUiData();
    if (uiData) {
      runLoginResumeFromHashAndLocalStorage(hash, uiData);
      return;
    }
    runAppointmentFromHash(hash);
  }
);

onMounted(() => {
  runConfirmFromHash(props.confirmAppointmentHash);

  if (props.confirmAppointmentHash) {
    clearAppointmentLocalStorage();
    clearAppointmentAuthHashSession();
    focusActiveStepperItem();
    return;
  }

  const authHash = resolveAppointmentAuthHash(props.appointmentHash);
  const uiData = getFreshLocalStorageUiData();

  if (authHash && uiData) {
    runLoginResumeFromHashAndLocalStorage(authHash, uiData);
    focusActiveStepperItem();
    return;
  }

  if (authHash) {
    runAppointmentFromHash(authHash);
    clearAppointmentLocalStorage();
    clearAppointmentAuthHashSession();
    focusActiveStepperItem();
    return;
  }

  if (uiData) {
    clearContextErrors(errorStateMap.value);

    fetchServicesAndProviders(
      props.serviceId ?? undefined,
      props.locationId ?? undefined,
      props.globalState?.baseUrl ?? undefined
    )
      .then((data) => {
        handleErrorApiResponse(
          data,
          errorStates.errorStateMap,
          currentErrorData.value
        );

        if (handleApiResponseForDownTime(data, props.globalState?.baseUrl)) {
          return;
        }

        if ((data as any)?.errors?.length) {
          return;
        }

        services.value = (data as any).services;
        relations.value = (data as any).relations;
        offices.value = (data as any).offices;

        // UI-only restore — never apply authKey from localStorage (legacy or new).
        applyLocalStorageUiData(uiData);
        clearAppointmentLocalStorage();
        clearAppointmentAuthHashSession();
      })
      .catch(() => {
        handleApiError(
          "appointmentNotFound",
          errorStateMap.value,
          currentErrorData.value
        );
      });

    focusActiveStepperItem();
    return;
  }

  clearAppointmentLocalStorage();
  clearAppointmentAuthHashSession();
  focusActiveStepperItem();
});
</script>
<style lang="scss" scoped>
@use "@/styles/breakpoints.scss" as *;

.timeout-warning-banner-slot {
  margin-top: -1.5rem;

  @media (min-width: 1200px) {
    margin-top: -2rem;
  }
}

/* Sticky cannot stick on muenchen.de: .site { overflow: hidden } is the scrollport. */
.timeout-warning-banner--pinned {
  position: fixed;
  z-index: 90;
  margin-top: 0;
}

.m-button-group {
  display: flex;
  flex-direction: row;
  margin-top: 1rem;
}

.button-item {
  margin-bottom: 0;
  margin-right: 1rem;
}

@include xs-down {
  .m-button-group {
    flex-direction: column;
    align-items: flex-start;
  }

  .button-item {
    margin-right: 0;
    margin-bottom: 1rem;
    width: auto;
    flex: none;
  }
}
</style>
