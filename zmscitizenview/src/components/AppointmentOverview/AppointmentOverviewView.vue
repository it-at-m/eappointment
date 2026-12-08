<template>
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

  <!-- Normal Content -->
  <div
    v-if="
      !isInMaintenanceModeComputed &&
      !isInSystemFailureModeComputed &&
      !errorStates.errorStateMap.apiErrorRateLimitExceeded.value &&
      globalState.isLoggedIn
    "
    class="container"
  >
    <h2 style="display: flex; align-items: center; margin-bottom: 24px">
      <muc-icon
        style="width: 32px; height: 32px; margin-right: 8px"
        icon="calendar"
      />
      {{ t("upcomingAppointments") }} ({{ appointments.length }})
    </h2>
    <error-alert
      v-if="loadingError"
      :message="t('apiErrorLoadingAppointmentsText')"
      :header="t('apiErrorLoadingAppointmentsHeader')"
    >
      <muc-button
        icon="arrow-right"
        @onclick="goToOverviewLink"
      >
        {{ t("buttonBackToOverview") }}
      </muc-button>
    </error-alert>
    <div v-else>
      <muc-card-container
        v-if="loading"
        class="appointment-card-container"
      >
        <skeleton-loader
          v-for="elem in [1, 2, 3, 4]"
          :key="elem"
        >
        </skeleton-loader>
      </muc-card-container>
      <muc-card-container
        v-else
        class="appointment-card-container"
      >
        <appointment-card
          v-for="(appointment, index) in appointments"
          :id="`appointment-${appointment.processId}-displayNumber-${appointment.displayNumber}`"
          :key="index"
          :appointment="appointment"
          :appointment-detail-url="appointmentDetailUrl"
          :offices="offices"
          :services="services"
          :t="t"
        >
        </appointment-card>
        <add-appointment-card
          :title="t('newAppointmentTitle')"
          :new-appointment-url="newAppointmentUrl"
          :t="t"
        >
          <template #content>
            <add-appointment-svg />
          </template>
        </add-appointment-card>
      </muc-card-container>
    </div>
  </div>
</template>

<script setup lang="ts">
import {
  MucButton,
  MucCardContainer,
  MucIcon,
} from "@muenchen/muc-patternlab-vue";
import { computed, onMounted, ref } from "vue";

import { AppointmentDTO } from "@/api/models/AppointmentDTO";
import { Office } from "@/api/models/Office";
import { Service } from "@/api/models/Service";
import { fetchServicesAndProviders } from "@/api/ZMSAppointmentAPI";
import { getMyAppointments } from "@/api/ZMSAppointmentUserAPI";
import AddAppointmentCard from "@/components/AppointmentOverview/AddAppointmentCard.vue";
import AddAppointmentSvg from "@/components/AppointmentOverview/AddAppointmentSvg.vue";
import ErrorAlert from "@/components/Common/ErrorAlert.vue";
import SkeletonLoader from "@/components/Common/SkeletonLoader.vue";
import { GlobalState } from "@/types/GlobalState";
import {
  handleApiResponseForDownTime,
  isInMaintenanceMode,
  isInSystemFailureMode,
} from "@/utils/apiStatusService";
import {
  createErrorStates,
  getApiErrorTranslation,
  handleApiResponse as handleErrorApiResponse,
} from "@/utils/errorHandler";
import AppointmentCard from "./AppointmentCard.vue";

const props = defineProps<{
  globalState: GlobalState;
  appointmentDetailUrl: string;
  newAppointmentUrl: string;
  overviewUrl: string;
  t: (key: string) => string;
}>();

const appointments = ref<AppointmentDTO[]>([]);
const offices = ref<Office[]>([]);
const services = ref<Service[]>([]);
const loading = ref(true);
const loadingError = ref(false);

// API status state
const isInMaintenanceModeComputed = computed(() => isInMaintenanceMode());
const isInSystemFailureModeComputed = computed(() => isInSystemFailureMode());

// Error handling state
const errorStates = createErrorStates();
const currentErrorData = computed(() => errorStates.currentErrorData);
const apiErrorTranslation = computed(() =>
  getApiErrorTranslation(errorStates.errorStateMap, currentErrorData.value)
);

const goToOverviewLink = () => {
  location.href = props.overviewUrl;
};

onMounted(() => {
  loading.value = true;
  fetchServicesAndProviders(
    undefined,
    undefined,
    props.globalState.baseUrl ?? undefined
  )
    .then((data) => {
      // Check if any error state should be activated
      if (handleApiResponseForDownTime(data, props.globalState.baseUrl)) {
        return;
      }

      // Handle normal errors (like rate limit)
      handleErrorApiResponse(
        data,
        errorStates.errorStateMap,
        currentErrorData.value
      );

      offices.value = data.offices;
      services.value = data.services ?? [];
      getMyAppointments(props.globalState).then((data) => {
        if (
          Array.isArray(data) &&
          data.every((item) => item.processId !== undefined)
        ) {
          appointments.value = data.toSorted(
            (a, b) => a.timestamp - b.timestamp
          );
        } else {
          loadingError.value = true;
        }
      });
    })
    .finally(() => (loading.value = false));
});
</script>

<style scoped>
.m-button {
  margin-bottom: 0 !important;
}

.card:hover {
  background-color: var(--mde-color-background-subtle) !important;
}

.appointment-card-container {
  grid-template-columns: repeat(auto-fit, 100%);
}

@media (min-width: 768px) {
  .appointment-card-container {
    grid-template-columns: repeat(auto-fit, 589px);
  }
}
</style>
