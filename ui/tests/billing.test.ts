import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { ref, type Ref } from 'vue';
import BillingSettings from '../components/BillingSettings.vue';
import plansFixture from './fixtures/plans-uk.json';
import statusFixture from './fixtures/status-free.json';

const request = vi.hoisted(() => vi.fn());
const navigate = vi.hoisted(() => vi.fn());
vi.mock('~/composables/useApi', () => ({ useApi: () => request }));
vi.stubGlobal('navigateTo', navigate);
const states = new Map<string, Ref<unknown>>();
vi.stubGlobal('useState', (key: string, init: () => unknown) => {
  if (!states.has(key)) states.set(key, ref(init()));
  return states.get(key);
});

const current = statusFixture.data;
const plans = plansFixture.data;

function respond(status: object, pricing: object = plans) {
  request.mockImplementation((path: string, options?: { method?: string }) =>
    Promise.resolve({
      success: true,
      message: 'Success',
      data: options?.method
        ? { url: 'https://example.invalid/pay' }
        : path === '/cloud/plans'
          ? pricing
          : status
    })
  );
}

function render() {
  return mount(BillingSettings, { attachTo: document.body });
}

const text = () => document.body.textContent ?? '';
const button = (label: string) =>
  ([...document.body.querySelectorAll('button')] as HTMLElement[]).find(
    (el) => el.textContent?.trim() === label
  );

beforeEach(() => {
  states.clear();
  request.mockReset();
  navigate.mockReset();
  document.body.innerHTML = '';
  vi.stubGlobal('useRoute', () => ({
    path: '/settings',
    query: { tab: 'billing', checkout: 'success' }
  }));
  vi.stubGlobal('useRouter', () => ({ hasRoute: () => true }));
  respond(current);
});

describe('plan and billing tab', () => {
  it('keeps free access until the server confirms payment', async () => {
    const wrapper = render();
    await flushPromises();
    expect(text()).toContain('Your plan');
    expect(text()).toContain('Payment confirmation is pending');
    expect(button('Upgrade to Premium')).toBeDefined();
    expect(button('Manage billing')).toBeUndefined();
    wrapper.unmount();
  });

  it('shows how much of each free limit is in use', async () => {
    const wrapper = render();
    await flushPromises();
    expect(text()).toContain('1 of 3');
    expect(text()).toContain('0 of 5');
    expect(text()).toContain('With Premium');
    expect(document.body.querySelector('[role="meter"][aria-label="Wallets"]')).not.toBeNull();
    wrapper.unmount();
  });

  it("sells the yearly plan in the visitor's currency with no region to pick", async () => {
    const wrapper = render();
    await flushPromises();
    expect(text()).toContain('£7.19');
    expect(text()).toContain('£86.28 billed once a year');
    expect(text()).toContain('Save 20% yearly');
    expect(document.body.querySelector('#billing-region')).toBeNull();
    expect(text()).not.toContain('$');
    wrapper.unmount();
  });

  it('starts checkout with yearly billing and allows switching to monthly', async () => {
    const wrapper = render();
    await flushPromises();
    button('Upgrade to Premium')!.click();
    await flushPromises();
    expect(request).toHaveBeenCalledWith('/cloud/billing/checkout', {
      method: 'POST',
      body: { plan: 'yearly' }
    });
    button('Monthly')!.click();
    await flushPromises();
    expect(text()).toContain('£8.99');
    expect(text()).toContain('Billed monthly');
    button('Upgrade to Premium')!.click();
    await flushPromises();
    expect(request).toHaveBeenCalledWith('/cloud/billing/checkout', {
      method: 'POST',
      body: { plan: 'monthly' }
    });
    expect(navigate).toHaveBeenCalledWith('https://example.invalid/pay', {
      external: true
    });
    wrapper.unmount();
  });

  it('keeps billing management for an account whose payment failed', async () => {
    respond({ ...current, status: 'past_due', has_billing_account: true });
    const wrapper = render();
    await flushPromises();
    expect(button('Manage billing')).toBeDefined();
    expect(button('Upgrade to Premium')).toBeDefined();
    wrapper.unmount();
  });

  it('shows only server-confirmed access and monthly usage', async () => {
    respond({
      ...current,
      paid_access: true,
      has_billing_account: true,
      status: 'active',
      ai_usage: { ...current.ai_usage, used: 420, allowance: 100000 }
    });
    const wrapper = render();
    await flushPromises();
    expect(text()).toContain('Active');
    expect(button('Upgrade to Premium')).toBeUndefined();
    expect(text()).toContain('420 / 100,000');
    expect(text()).toContain('Payment confirmed. Paid access is active.');
    expect(button('Manage billing')).toBeDefined();
    expect(text()).not.toContain('Payment confirmation is pending');
    wrapper.unmount();
  });

  it('sends app store subscribers to the store to manage their plan', async () => {
    const store = 'https://apps.apple.com/account/subscriptions';
    respond({ ...current, paid_access: true, status: 'active', manage_url: store });
    const wrapper = render();
    await flushPromises();
    expect(button('Manage billing')).toBeUndefined();
    button('Manage in app store')!.click();
    expect(navigate).toHaveBeenCalledWith(store, { external: true });
    wrapper.unmount();
  });

  it('hides bank management when the bank layer is absent', async () => {
    vi.stubGlobal('useRouter', () => ({ hasRoute: () => false }));
    respond({ ...current, paid_access: true, has_billing_account: true });
    const wrapper = render();
    await flushPromises();
    expect(button('Manage billing')).toBeDefined();
    expect(button('Manage banks')).toBeUndefined();
    wrapper.unmount();
  });

  it('clears the checkout result from the address when dismissed', async () => {
    const wrapper = render();
    await flushPromises();
    (document.body.querySelector('[aria-label="Dismiss"]') as HTMLElement).click();
    await flushPromises();
    expect(navigate).toHaveBeenCalledWith(
      { path: '/settings', query: { tab: 'billing' } },
      { replace: true }
    );
    expect(text()).not.toContain('Payment confirmation is pending');
    wrapper.unmount();
  });
});
