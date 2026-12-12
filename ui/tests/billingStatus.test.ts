import { describe, expect, it } from 'vitest';
import messages from '../i18n/locales/en.json';
import {
  comparisonRows,
  monthlyShare,
  offerFor,
  planMeters,
  planStatus,
  usageShare
} from '../utils/billing';
import plansFixture from './fixtures/plans-uk.json';
import statusFixture from './fixtures/status-free.json';

describe('billing logic', () => {
  it.each([
    ['free', 'default'],
    ['active', 'success'],
    ['comped', 'success'],
    ['trialing', 'primary'],
    ['past_due', 'warning'],
    ['canceled', 'default']
  ])('shows %s with a %s chip and a translated label', (status, tone) => {
    const result = planStatus(status);
    expect(result.tone).toBe(tone);
    expect(messages).toHaveProperty([result.label]);
  });

  it('prices the region the server chose and works out the yearly saving', () => {
    const offer = offerFor(plansFixture.data)!;
    expect(offer).toEqual({ currency: 'GBP', monthly: 8.99, yearly: 86.28, saving: 20 });
    expect(monthlyShare(offer, 'yearly')).toBe(7.19);
    expect(monthlyShare(offer, 'monthly')).toBe(8.99);
  });

  it('offers nothing when the chosen region has no prices', () => {
    expect(offerFor({ ...plansFixture.data, region: 'jp' })).toBeNull();
  });

  it('compares the free account with premium, sync first', () => {
    const rows = comparisonRows(statusFixture.data, plansFixture.data);
    expect(rows[0]).toEqual({
      label: 'Sync between your phone and the web',
      free: { type: 'excluded' },
      premium: { type: 'included' }
    });
    expect(rows.map((row) => [row.free, row.premium])).toEqual([
      [{ type: 'excluded' }, { type: 'included' }],
      [{ type: 'count', amount: 3 }, { type: 'unlimited' }],
      [{ type: 'count', amount: 5 }, { type: 'unlimited' }],
      [{ type: 'excluded' }, { type: 'unlimited' }],
      [{ type: 'excluded' }, { type: 'included' }]
    ]);
    for (const row of rows) expect(messages).toHaveProperty([row.label]);
  });

  it('pairs each free limit with what is in use', () => {
    expect(planMeters(statusFixture.data)).toEqual([
      { label: 'Wallets', used: 1, limit: 3 },
      { label: 'Custom categories', used: 0, limit: 5 },
      { label: 'Bank connections', used: null, limit: 0 }
    ]);
    const { usage: _usage, ...older } = statusFixture.data;
    expect(planMeters(older)[0]).toEqual({ label: 'Wallets', used: null, limit: 3 });
  });

  it('caps the usage meter at a full bar', () => {
    expect(usageShare(420, 100000)).toBe(0);
    expect(usageShare(50000, 100000)).toBe(50);
    expect(usageShare(120000, 100000)).toBe(100);
    expect(usageShare(10, 0)).toBe(0);
  });
});
