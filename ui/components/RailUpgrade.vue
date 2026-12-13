<template>
  <NuxtLink
    v-if="status && !status.paid_access"
    to="/billing"
    :title="t('Upgrade to Premium')"
    :aria-label="t('Upgrade to Premium')"
  >
    <IconPremium aria-hidden="true" />
    <span>{{ t('Upgrade') }}</span>
  </NuxtLink>
</template>

<script setup lang="ts">
import { onMounted } from 'vue';
import IconPremium from '~icons/solar/crown-star-bold-duotone';
import { useApi } from '~/composables/useApi';
import type { BillingStatus, PremiumResponse } from '../types/api';
import { useBillingStatus } from '../composables/useBillingStatus';

const { t } = useI18n();
const api = useApi();
const status = useBillingStatus();

onMounted(async () => {
  if (status.value) return;
  try {
    status.value = (await api<PremiumResponse<BillingStatus>>('/cloud/billing/status')).data;
  } catch {
    status.value = null;
  }
});
</script>
