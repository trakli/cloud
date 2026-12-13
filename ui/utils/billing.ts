import type { BillingStatus, CloudPlan, CloudPlans } from '../types/api';

export type PlanTone = 'success' | 'warning' | 'primary' | 'default';

const statuses: Record<string, { tone: PlanTone; label: string }> = {
  active: { tone: 'success', label: 'Active' },
  group: { tone: 'primary', label: 'Group subscription' },
  comped: { tone: 'success', label: 'Complimentary' },
  trialing: { tone: 'primary', label: 'Trial' },
  past_due: { tone: 'warning', label: 'Payment due' },
  canceled: { tone: 'default', label: 'Cancelled' }
};

export function planStatus(status: string): { tone: PlanTone; label: string } {
  return statuses[status] ?? { tone: 'default', label: 'Free' };
}

export type Period = 'yearly' | 'monthly';

export interface Offer {
  currency: string;
  monthly: number;
  yearly: number;
  saving: number;
}

export function offerFor(plans: CloudPlans | null): Offer | null {
  const region = plans?.regions[plans.region ?? 'us'];
  const monthly = region?.prices.monthly?.price;
  const yearly = region?.prices.yearly?.price;
  if (!region || !monthly || !yearly) return null;
  return {
    currency: region.currency,
    monthly,
    yearly,
    saving: Math.max(0, Math.round((1 - yearly / (monthly * 12)) * 100))
  };
}

export function formatPrice(amount: number, currency: string, locale?: string): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(amount);
}

export function monthlyShare(offer: Offer, period: Period): number {
  return period === 'yearly' ? Math.floor((offer.yearly / 12) * 100) / 100 : offer.monthly;
}

export type Allowance =
  | { type: 'included' }
  | { type: 'excluded' }
  | { type: 'unlimited' }
  | { type: 'count'; amount: number };

export interface ComparisonRow {
  label: string;
  free: Allowance;
  premium: Allowance;
}

const limit = (value: number | null | undefined): Allowance =>
  value == null
    ? { type: 'unlimited' }
    : value > 0
      ? { type: 'count', amount: value }
      : { type: 'excluded' };

const feature = (plan: CloudPlan | undefined, key: string): boolean =>
  (plan?.feature_keys ?? []).includes(key);

export function comparisonRows(status: BillingStatus, plans: CloudPlans | null): ComparisonRow[] {
  const free = plans?.plans?.find((plan) => plan.id === 'free');
  const premium = plans?.plans?.find((plan) => plan.id === 'monthly');
  return [
    {
      label: 'Sync between your phone and the web',
      free: feature(free, 'sync') ? { type: 'included' } : { type: 'excluded' },
      premium: feature(premium, 'sync') ? { type: 'included' } : { type: 'excluded' }
    },
    {
      label: 'Wallets',
      free: limit(status.limits.wallets),
      premium: limit(premium?.limits?.max_wallets)
    },
    {
      label: 'Custom categories',
      free: limit(status.limits.categories),
      premium: limit(premium?.limits?.max_categories)
    },
    {
      label: 'Bank connections',
      free: limit(status.limits.bank_connections),
      premium: feature(premium, 'bank_connections') ? { type: 'unlimited' } : { type: 'excluded' }
    },
    {
      label: 'Assistant',
      free: status.ai_usage.allowance > 0 ? { type: 'included' } : { type: 'excluded' },
      premium: (premium?.token_allowance ?? 0) > 0 ? { type: 'included' } : { type: 'excluded' }
    }
  ];
}

export interface PlanMeter {
  label: string;
  used: number | null;
  limit: number | null;
}

export function planMeters(status: BillingStatus): PlanMeter[] {
  return [
    { label: 'Wallets', used: status.usage?.wallets ?? null, limit: status.limits.wallets },
    {
      label: 'Custom categories',
      used: status.usage?.categories ?? null,
      limit: status.limits.categories
    },
    { label: 'Bank connections', used: null, limit: status.limits.bank_connections }
  ];
}

export function usageShare(used: number, allowance: number): number {
  if (allowance <= 0) return 0;
  return Math.min(100, Math.round((used / allowance) * 100));
}

export interface CheckoutNotice {
  tone: 'success' | 'info';
  message: string;
  refresh?: boolean;
}

export function checkoutNotice(returned: unknown, active: boolean): CheckoutNotice | null {
  if (returned === 'success') {
    return active
      ? { tone: 'success', message: 'Payment confirmed. Paid access is active.' }
      : {
          tone: 'info',
          refresh: true,
          message: 'Payment confirmation is pending. Refresh in a moment to see it.'
        };
  }
  if (returned === 'cancelled') {
    return { tone: 'info', message: 'Checkout cancelled. Nothing has changed.' };
  }
  return null;
}

export function formatCents(amount: number, currency: string, locale?: string): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(amount / 100);
}
