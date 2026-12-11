import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { ref, type Ref } from 'vue';
import RailUpgrade from '../components/RailUpgrade.vue';

const request = vi.hoisted(() => vi.fn());
vi.mock('~/composables/useApi', () => ({ useApi: () => request }));
const states = new Map<string, Ref<unknown>>();
vi.stubGlobal('useState', (key: string, init: () => unknown) => {
  if (!states.has(key)) states.set(key, ref(init()));
  return states.get(key);
});

const NuxtLink = { props: ['to'], template: '<a :href="to"><slot /></a>' };

function onPlan(paid: boolean) {
  request.mockResolvedValue({
    success: true,
    message: 'Success',
    data: { paid_access: paid, status: paid ? 'active' : 'free' }
  });
}

const render = () => mount(RailUpgrade, { global: { stubs: { NuxtLink } } });

beforeEach(() => {
  states.clear();
  request.mockReset();
});

describe('upgrade in the sidebar', () => {
  it('points a free account to the plans', async () => {
    onPlan(false);
    const wrapper = render();
    await flushPromises();
    expect(request).toHaveBeenCalledWith('/cloud/billing/status');
    expect(wrapper.find('a').attributes('href')).toBe('/billing');
    expect(wrapper.text()).toContain('Upgrade');
  });

  it('shows nothing once the account pays', async () => {
    onPlan(true);
    const wrapper = render();
    await flushPromises();
    expect(wrapper.find('a').exists()).toBe(false);
  });

  it('shows nothing when the plan cannot be loaded', async () => {
    request.mockRejectedValue(new Error('offline'));
    const wrapper = render();
    await flushPromises();
    expect(wrapper.find('a').exists()).toBe(false);
  });
});
