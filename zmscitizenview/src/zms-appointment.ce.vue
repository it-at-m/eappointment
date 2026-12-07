<template>
  <link
    href="https://assets.muenchen.de/mde/1.2.4/css/index.css"
    rel="stylesheet"
    @load="onStylesheetLoaded"
    @error="onStylesheetLoaded"
  />
  <main :class="{ 'styles-loading': !stylesLoaded }">
    <div>
      <div v-html="sanitizeHtml(mucIconsSprite)"></div>
      <div v-html="sanitizeHtml(customIconsSprit)"></div>
      <appointment-view
        :global-state="globalState"
        :service-id="serviceId"
        :location-id="locationId"
        :exclusive-location="exclusiveLocation"
        :appointment-hash="appointmentHash"
        :confirm-appointment-hash="confirmAppointmentHash"
        :appointment-detail-url="appointmentDetailUrl"
        :show-login-option="showLoginOption.toLowerCase() === 'true'"
        :t="t"
      />
    </div>
    <build-info-badge />
  </main>
</template>

<script lang="ts" setup>
import customIconsSprit from "@muenchen/muc-patternlab-vue/assets/icons/custom-icons.svg?raw";
import mucIconsSprite from "@muenchen/muc-patternlab-vue/assets/icons/muc-icons.svg?raw";
import { onMounted, onUnmounted, ref } from "vue";
import { useI18n } from "vue-i18n";

import AppointmentView from "@/components/Appointment/AppointmentView.vue";
import BuildInfoBadge from "@/components/Common/BuildInfoBadge.vue";
import { sanitizeHtml } from "@/utils/sanitizeHtml";
import { trackWidgetView } from "@/utils/trackAppointmentEvent";
import { useGlobalState } from "./utils/useGlobalState";

// Props
const props = withDefaults(
  defineProps<{
    baseUrl?: string;
    appointmentDetailUrl?: string;
    showLoginOption?: string;
  }>(),
  {
    baseUrl: undefined,
    appointmentDetailUrl: "appointment-detail.html",
    showLoginOption: "true",
  }
);

// START Routing
// Helper function to parse the URL hash with Safari iOS encoding support
const parseUrlHash = () => {
  const rawHash = window.location.hash.startsWith("#")
    ? window.location.hash.substring(1)
    : window.location.hash;

  // Decode repeatedly to handle double/triple URL encoding (Safari iOS issue)
  // Some browsers/email clients may encode the hash multiple times
  let decodedHash: string = rawHash;
  let prevHash: string;
  let iterations = 0;
  const maxIterations = 5; // Safety limit to prevent infinite loops

  do {
    prevHash = decodedHash;
    try {
      decodedHash = decodeURIComponent(decodedHash);
    } catch {
      // Stop if decoding fails (e.g., malformed URI)
      break;
    }
    iterations++;
  } while (decodedHash !== prevHash && iterations < maxIterations);

  // Remove trailing = (URL artifact) and normalize
  const cleanedHash = decodedHash.replace(/=+$/, "");
  const normalized = cleanedHash.startsWith("/")
    ? cleanedHash
    : `/${cleanedHash}`;

  return normalized.split("/");
};

// Initialize refs
const serviceId = ref<string | undefined>(undefined);
const locationId = ref<string | undefined>(undefined);
const confirmAppointmentHash = ref<string | undefined>(undefined);
const appointmentHash = ref<string | undefined>(undefined);
const exclusiveLocation = ref<string | undefined>(undefined);

// Function to extract route parameters from URL elements
const extractRouteParams = (urlElements: string[]) => {
  if (urlElements.length >= 3 && urlElements[1] === "services") {
    serviceId.value = urlElements[2];
  }
  if (urlElements.length >= 5 && urlElements[3] === "locations") {
    locationId.value = urlElements[4];
  }
  if (
    urlElements.length === 4 &&
    urlElements[1] === "appointment" &&
    urlElements[2] === "confirm"
  ) {
    confirmAppointmentHash.value = urlElements[3];
  }
  if (urlElements.length === 3 && urlElements[1] === "appointment") {
    appointmentHash.value = urlElements[2];
  }
  // Read search params from the current location (not a module-load snapshot) so
  // zmsjump remounts and exclusiveLocation=1 stay in sync with the address bar.
  const params = new URLSearchParams(new URL(window.location.href).search);
  if (params.get("exclusiveLocation")) {
    exclusiveLocation.value = "1";
  }
};

const syncRouteFromHash = () => {
  serviceId.value = undefined;
  locationId.value = undefined;
  confirmAppointmentHash.value = undefined;
  appointmentHash.value = undefined;
  exclusiveLocation.value = undefined;

  extractRouteParams(parseUrlHash());
};

const onRouteHashChange = () => {
  syncRouteFromHash();
};

const onPageShow = (event: PageTransitionEvent) => {
  if (event.persisted) {
    syncRouteFromHash();
  }
};

// Parse hash immediately (works most of the time)
syncRouteFromHash();

onMounted(() => {
  trackWidgetView("appointment");
  // Re-sync after mount for Safari timing and when iOS reuses an existing tab
  syncRouteFromHash();

  window.addEventListener("hashchange", onRouteHashChange);
  window.addEventListener("pageshow", onPageShow);
});

onUnmounted(() => {
  window.removeEventListener("hashchange", onRouteHashChange);
  window.removeEventListener("pageshow", onPageShow);
});
// END Routing

// i18n & Global State
const { t } = useI18n();
const globalState = useGlobalState(props);

// Prevent flickering: hide content until external stylesheet is loaded
// This prevents icons from appearing large/unstyled before CSS applies
const stylesLoaded = ref(false);
const onStylesheetLoaded = () => {
  stylesLoaded.value = true;
};

// Fallback: reveal content after 3s even if stylesheet fails or never loads
onMounted(() => {
  setTimeout(() => {
    stylesLoaded.value = true;
  }, 3000);
});
</script>

<style>
@import "@muenchen/muc-patternlab-vue/assets/css/custom-style.css";
@import "@muenchen/muc-patternlab-vue/style.css";
@import "altcha/altcha.css";

:host {
  display: block;
  position: relative;
  font-family: var(--mde-typography-font-family-base);
  color: var(--mde-color-body);
}

main {
  padding-bottom: 32px;
}

/* Hide content until external stylesheet is loaded to prevent icon flickering */
main.styles-loading {
  visibility: hidden;
}
</style>
