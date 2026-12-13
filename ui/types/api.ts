export interface BillingStatus {
  paid_access: boolean;
  has_billing_account: boolean;
  status: string;
  paid_through: string | null;
  store_customer_id: string;
  manage_url: string | null;
  limits: {
    wallets: number | null;
    categories: number | null;
    bank_connections: number | null;
  };
  usage?: {
    wallets: number;
    categories: number;
  };
  ai_usage: {
    used: number;
    allowance: number;
    remaining: number;
    period_start: string;
    period_end: string;
  };
}
export interface PremiumResponse<T> {
  success: boolean;
  message: string;
  data: T;
}
export interface CloudPlan {
  id: string;
  feature_keys?: string[];
  limits?: { max_wallets?: number | null; max_categories?: number | null };
  token_allowance?: number;
}
export interface CloudPlans {
  trial_days: number;
  region?: string;
  plans?: CloudPlan[];
  regions: Record<
    string,
    {
      name: string;
      currency: string;
      prices: Record<string, { price: number; price_formatted: string }>;
    }
  >;
}
