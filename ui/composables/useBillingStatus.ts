import type { BillingStatus } from '../types/api';

/** The signed-in account's plan, shared by every screen that shows it so an upgrade shows everywhere at once. */
export const useBillingStatus = () =>
  useState<BillingStatus | null>('cloud.billing.status', () => null);
