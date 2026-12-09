import type { DueInvoice, Transaction } from '../../core/api/models';
import { buildBills } from './dashboard.component';

const tx = (id: number, date: string, amount: number, card = false): Transaction =>
  ({
    id,
    kind: 'expense',
    description: `T${id}`,
    amount,
    date,
    paid: false,
    notes: null,
    third_party: false,
    third_party_name: null,
    reimbursed: false,
    category_id: null,
    account_id: card ? 9 : 1,
    account: { type: card ? 'credit_card' : 'checking' },
    recurrence_id: null,
    installment: null,
  }) as unknown as Transaction;

const invoice = (remaining: string, due: string): DueInvoice =>
  ({ account_id: 9, month: due.slice(0, 7), due_date: due, remaining, status: 'closed', account: { id: 9, name: 'Nubank', color: null } }) as DueInvoice;

describe('buildBills', () => {
  it('replaces card purchases with the invoice on its due date', () => {
    const bills = buildBills([tx(1, '2026-03-20', 100), tx(2, '2026-03-02', 50, true)], [invoice('320.00', '2026-03-10')]);
    expect(bills.map((b) => b.title)).toEqual(['Fatura Nubank', 'T1']);
    expect(bills[0].amount).toBe(320);
    expect(bills[0].invoice?.month).toBe('2026-03');
  });

  it('skips invoices already paid', () => {
    expect(buildBills([], [invoice('0.00', '2026-03-10')])).toEqual([]);
  });
});
