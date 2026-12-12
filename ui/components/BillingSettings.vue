<template>
  <div class="billing">
    <BillingNotice
      v-if="notice"
      v-bind="notice"
      :loading="loading"
      @refresh="load"
      @dismiss="dismiss"
    />

    <DsStatePanel v-if="loading && !status" state="loading" :title="t('Loading your plan')" />

    <DsStatePanel
      v-else-if="loadError && !status"
      state="error"
      :title="t('Could not load your plan')"
      :description="loadError"
      :action-label="t('Try again')"
      @action="load"
    />

    <template v-else-if="status">
      <DsCard
        v-if="status.paid_access || status.has_billing_account || status.manage_url"
        padding="md"
        class="billing__plan"
      >
        <div class="billing__plan-head">
          <div class="billing__plan-title">
            <h3>{{ status.paid_access ? t('Paid plan') : t('Free plan') }}</h3>
            <DsChip size="sm" :variant="plan.tone">{{ t(plan.label) }}</DsChip>
          </div>
          <p v-if="status.paid_through" class="billing__muted">
            {{
              t('Paid through {date}', {
                date: formatDate(status.paid_through)
              })
            }}
          </p>
          <div
            v-if="status.paid_access || status.has_billing_account || status.manage_url"
            class="billing__plan-actions"
          >
            <DsButton
              v-if="hasBanks && status.paid_access"
              variant="ghost"
              @click="navigateTo('/banks')"
            >
              {{ t('Manage banks') }}
            </DsButton>
            <DsButton v-if="status.manage_url" variant="secondary" @click="manageInStore">
              <template #icon><IconExternal /></template>
              {{ t('Manage in app store') }}
            </DsButton>
            <DsButton
              v-if="status.has_billing_account"
              variant="secondary"
              :loading="busy === 'portal'"
              @click="portal"
            >
              <template #icon><IconExternal /></template>
              {{ t('Manage billing') }}
            </DsButton>
          </div>
        </div>

        <dl class="billing__limits">
          <div v-for="item in limits" :key="item.label" class="billing__limit">
            <dt>{{ t(item.label) }}</dt>
            <dd>
              {{ item.value === null ? t('Unlimited') : item.value.toLocaleString(lang) }}
            </dd>
          </div>
        </dl>

        <div v-if="status.ai_usage.allowance > 0" class="billing__usage">
          <div class="billing__usage-head">
            <strong>{{ t('Monthly model usage') }}</strong>
            <span>
              {{ status.ai_usage.used.toLocaleString(lang) }} /
              {{ status.ai_usage.allowance.toLocaleString(lang) }}
              {{ t('tokens') }}
            </span>
          </div>
          <div
            class="billing__meter"
            role="meter"
            :aria-label="t('Monthly model usage')"
            :aria-valuenow="usage"
            aria-valuemin="0"
            aria-valuemax="100"
          >
            <span :style="{ width: `${usage}%` }" />
          </div>
          <p class="billing__muted">
            {{
              t('Resets {date} (UTC)', {
                date: formatDate(status.ai_usage.period_end)
              })
            }}
          </p>
        </div>
      </DsCard>

      <template v-if="!status.paid_access">
        <DsCard padding="md" class="billing__offer">
          <div class="billing__pitch">
            <span class="billing__tile" :style="areaStyle('amber')" aria-hidden="true">
              <IconPremium />
            </span>
            <div>
              <p class="billing__eyebrow">{{ t('Trakli Premium') }}</p>
              <h3>{{ t('Your money on your phone and the web') }}</h3>
              <p class="billing__muted">
                {{
                  t(
                    'Record on your phone, plan on the web, and see the same numbers everywhere. Premium also lifts every limit and connects your banks.'
                  )
                }}
              </p>
            </div>
          </div>

          <div v-if="offer" class="billing__buy">
            <div class="billing__period">
              <DsTabs
                v-model="period"
                :options="periods"
                :label="t('Billing period')"
                variant="solid"
                role="group"
              />
              <DsChip v-if="offer.saving > 0" size="sm" variant="success">
                {{ t('Save {percent}% yearly', { percent: offer.saving }) }}
              </DsChip>
            </div>
            <div class="billing__price">
              <strong>{{ price(monthlyShare(offer, period)) }}</strong>
              <span>{{ t('a month') }}</span>
            </div>
            <p class="billing__muted">
              {{
                period === 'yearly'
                  ? t('{price} billed once a year', { price: price(offer.yearly) })
                  : t('Billed monthly')
              }}
            </p>
            <DsButton
              class="billing__cta"
              size="lg"
              :loading="busy === 'checkout'"
              @click="checkout"
            >
              {{ t('Upgrade to Premium') }}
            </DsButton>
            <p v-if="pricing?.trial_days" class="billing__muted">
              {{
                t('A {days}-day trial is available once per account.', {
                  days: pricing.trial_days
                })
              }}
            </p>
          </div>
          <p v-else class="billing__muted">
            {{ t('Plans are not available in your region yet.') }}
          </p>
        </DsCard>

        <DsCard padding="md" class="billing__compare">
          <table>
            <caption class="billing__sr">
              {{
                t('What each plan includes')
              }}
            </caption>
            <thead>
              <tr>
                <th scope="col">
                  <span class="billing__sr">{{ t('Feature') }}</span>
                </th>
                <th scope="col">
                  {{ t('Free') }}
                  <DsChip size="sm">{{ t('Your plan') }}</DsChip>
                </th>
                <th scope="col" class="billing__premium" :style="areaStyle('amber')">
                  {{ t('Premium') }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.label">
                <th scope="row">{{ t(row.label) }}</th>
                <td v-for="column in ['free', 'premium'] as const" :key="column">
                  <IconIncluded
                    v-if="row[column].type === 'included'"
                    class="billing__yes"
                    :aria-label="t('Included')"
                  />
                  <IconExcluded
                    v-else-if="row[column].type === 'excluded'"
                    class="billing__no"
                    :aria-label="t('Not included')"
                  />
                  <template v-else>{{ allowance(row[column]) }}</template>
                </td>
              </tr>
            </tbody>
          </table>
          <p v-if="period === 'yearly'" class="billing__muted">
            {{ t('Yearly plans also include premium support and early access to new features.') }}
          </p>
        </DsCard>
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { DsButton, DsCard, DsChip, DsStatePanel, DsTabs, areaStyle } from '@whilesmart/design';
import IconExternal from '~icons/solar/arrow-right-up-linear';
import IconIncluded from '~icons/solar/check-circle-bold';
import IconExcluded from '~icons/solar/minus-circle-linear';
import IconPremium from '~icons/solar/crown-star-bold-duotone';
import { useApi } from '~/composables/useApi';
import { extractApiErrors } from '~/utils/apiErrors';
import type { BillingStatus, CloudPlans, PremiumResponse } from '../types/api';
import {
  type Allowance,
  type Period,
  checkoutNotice,
  comparisonRows,
  formatPrice,
  monthlyShare,
  offerFor,
  planStatus,
  usageShare
} from '../utils/billing';
import { useBillingRedirect } from '../composables/useBillingRedirect';
import { useBillingStatus } from '../composables/useBillingStatus';
import BillingNotice from './BillingNotice.vue';

const { t, locale } = useI18n();
const lang = computed(() => locale.value);
const api = useApi();
const route = useRoute();
const hasBanks = useRouter().hasRoute('banks');

const status = useBillingStatus();
const pricing = ref<CloudPlans | null>(null);
const loading = ref(true);
const loadError = ref<string | null>(null);
const dismissed = ref(false);
const { busy, error: actionError, go } = useBillingRedirect<'checkout' | 'portal'>();
const period = ref<Period>('yearly');

const periods = computed(() => [
  { key: 'yearly', label: t('Yearly') },
  { key: 'monthly', label: t('Monthly') }
]);
const offer = computed(() => offerFor(pricing.value));
const rows = computed(() => (status.value ? comparisonRows(status.value, pricing.value) : []));
const plan = computed(() => planStatus(status.value?.status ?? 'free'));
const usage = computed(() =>
  status.value ? usageShare(status.value.ai_usage.used, status.value.ai_usage.allowance) : 0
);
const limits = computed(() => [
  { label: 'Wallets', value: status.value?.limits.wallets ?? null },
  {
    label: 'Custom categories',
    value: status.value?.limits.categories ?? null
  },
  {
    label: 'Bank connections',
    value: status.value?.limits.bank_connections ?? null
  }
]);

const price = (amount: number) => formatPrice(amount, offer.value?.currency ?? 'USD', lang.value);

function allowance(value: Allowance): string {
  if (value.type === 'unlimited') return t('Unlimited');
  if (value.type === 'tokens') {
    return t('{count} tokens a month', { count: value.amount.toLocaleString(lang.value) });
  }
  return value.type === 'count' ? value.amount.toLocaleString(lang.value) : '';
}

const notice = computed(() => {
  if (actionError.value) return { tone: 'error' as const, message: actionError.value };
  if (dismissed.value || !status.value) return null;
  const returned = checkoutNotice(route.query.checkout, status.value.paid_access);
  return returned ? { ...returned, message: t(returned.message) } : null;
});

const formatDate = (value: string) => new Date(value).toLocaleDateString(lang.value);

async function load() {
  loading.value = true;
  loadError.value = null;
  try {
    const [current, plans] = await Promise.all([
      api<PremiumResponse<BillingStatus>>('/cloud/billing/status'),
      api<PremiumResponse<CloudPlans>>('/cloud/plans')
    ]);
    status.value = current.data;
    pricing.value = plans.data;
  } catch (e) {
    loadError.value = extractApiErrors(e);
  } finally {
    loading.value = false;
  }
}

const checkout = () => go('checkout', '/cloud/billing/checkout', { plan: period.value });
const portal = () => go('portal', '/cloud/billing/portal');
const manageInStore = () =>
  status.value?.manage_url && navigateTo(status.value.manage_url, { external: true });

async function dismiss() {
  if (actionError.value) {
    actionError.value = null;
    return;
  }
  dismissed.value = true;
  const { checkout: _checkout, ...query } = route.query;
  await navigateTo({ path: route.path, query }, { replace: true });
}

onMounted(load);
</script>

<style scoped>
.billing {
  display: grid;
  min-width: 0;
  gap: var(--ds-space-4);
  max-width: 64rem;
}

.billing h3 {
  margin: 0;
  color: var(--ds-text-primary);
  font-size: var(--ds-text-lg);
  font-weight: var(--ds-font-weight-semibold);
}

.billing__muted {
  margin: 0;
  color: var(--ds-text-secondary);
  font-size: var(--ds-text-sm);
}

.billing__plan,
.billing__offer,
.billing__compare {
  min-width: 0;
  display: grid;
  gap: var(--ds-space-4);
}

.billing__plan-head {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--ds-space-1) var(--ds-space-4);
}

.billing__plan-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ds-space-2);
}

.billing__plan-head .billing__muted {
  grid-column: 1;
}

.billing__plan-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ds-space-2);
  grid-column: 2;
  grid-row: 1 / span 2;
}

.billing__limits {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--ds-space-3);
  margin: 0;
}

.billing__limit {
  display: grid;
  gap: var(--ds-space-1);
  padding: var(--ds-space-3);
  border-radius: var(--ds-radius-lg);
  background: var(--ds-bg-subtle);
}

.billing__limit dt {
  color: var(--ds-text-secondary);
  font-size: var(--ds-text-xs);
}

.billing__limit dd {
  margin: 0;
  color: var(--ds-text-primary);
  font-size: var(--ds-text-xl);
  font-weight: var(--ds-font-weight-semibold);
}

.billing__usage {
  display: grid;
  gap: var(--ds-space-2);
}

.billing__usage-head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--ds-space-2);
  color: var(--ds-text-primary);
  font-size: var(--ds-text-sm);
}

.billing__meter {
  height: 0.5rem;
  border-radius: var(--ds-radius-full);
  background: var(--ds-bg-muted);
  overflow: hidden;
}

.billing__meter span {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: var(--ds-interactive-primary);
}

.billing__offer {
  grid-template-columns: minmax(0, 1.2fr) minmax(16rem, 1fr);
  align-items: start;
  gap: var(--ds-space-6);
}

.billing__pitch {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: start;
  gap: var(--ds-space-4);
}

.billing__pitch > div {
  display: grid;
  gap: var(--ds-space-2);
}

.billing__eyebrow {
  margin: 0;
  color: var(--ds-text-secondary);
  font-size: var(--ds-text-xs);
  font-weight: var(--ds-font-weight-semibold);
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.billing__tile {
  display: grid;
  place-items: center;
  width: 3rem;
  height: 3rem;
  border-radius: var(--ds-radius-lg);
  background: var(--ds-area-fill);
  color: var(--ds-area-ink);
  font-size: 1.5rem;
}

.billing__buy {
  display: grid;
  gap: var(--ds-space-2);
  padding: var(--ds-space-4);
  border-radius: var(--ds-radius-lg);
  background: var(--ds-bg-subtle);
}

.billing__period {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ds-space-2);
}

.billing__price {
  display: flex;
  align-items: baseline;
  gap: var(--ds-space-1);
  margin-top: var(--ds-space-2);
  color: var(--ds-text-primary);
}

.billing__price strong {
  font-size: var(--ds-text-3xl);
  font-weight: var(--ds-font-weight-bold);
  line-height: var(--ds-leading-tight);
}

.billing__price span {
  color: var(--ds-text-secondary);
  font-size: var(--ds-text-sm);
}

.billing__cta {
  width: 100%;
  margin-top: var(--ds-space-2);
}

.billing__compare table {
  width: 100%;
  table-layout: fixed;
  border-collapse: collapse;
  font-size: var(--ds-text-sm);
}

.billing__compare th,
.billing__compare td {
  padding: 6px 10px;
  border-bottom: 1px solid var(--ds-border-base);
  color: var(--ds-text-primary);
  text-align: left;
}

.billing__compare tbody th {
  font-weight: var(--ds-font-weight-normal);
}

.billing__compare thead th {
  font-weight: var(--ds-font-weight-semibold);
  white-space: nowrap;
}

.billing__compare td,
.billing__compare thead th:not(:first-child) {
  width: 11rem;
  text-align: center;
}

.billing__compare tbody tr:last-child > * {
  border-bottom: 0;
}

.billing__compare .billing__premium {
  border-radius: var(--ds-radius-md) var(--ds-radius-md) 0 0;
  background: var(--ds-area-fill);
  color: var(--ds-area-ink);
}

.billing__yes,
.billing__no {
  display: inline-block;
}

.billing__yes {
  color: var(--ds-status-success-text);
  font-size: 1.125rem;
  vertical-align: middle;
}

.billing__no {
  color: var(--ds-text-muted);
  font-size: 1.125rem;
  vertical-align: middle;
}

.billing__sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}

@media (max-width: 820px) {
  .billing__offer {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 640px) {
  .billing__plan-head {
    grid-template-columns: 1fr;
  }

  .billing__plan-actions {
    grid-column: 1;
    grid-row: auto;
  }

  .billing__plan-actions > * {
    flex: 1 1 0;
  }

  .billing__limits {
    grid-template-columns: 1fr;
  }

  .billing__limit {
    grid-template-columns: 1fr auto;
    align-items: center;
  }

  .billing__pitch {
    grid-template-columns: 1fr;
  }

  .billing__compare td,
  .billing__compare thead th:not(:first-child) {
    width: 5.5rem;
    white-space: normal;
  }

  .billing__compare th,
  .billing__compare td {
    padding: 6px 4px;
  }
}
</style>
