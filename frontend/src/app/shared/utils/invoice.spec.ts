import { invoiceMonthFor } from './invoice';

describe('invoiceMonthFor', () => {
  // fecha 3, vence 10 → fecha e vence no mesmo mês
  const sameMonth = { closing_day: 3, due_day: 10 };
  // fecha 25, vence 5 → vence no mês seguinte ao fechamento
  const nextMonth = { closing_day: 25, due_day: 5 };

  it('purchase up to closing day goes to the invoice that closes that month', () => {
    expect(invoiceMonthFor(sameMonth, '2026-12-03')).toBe('2026-12');
    expect(invoiceMonthFor(sameMonth, '2026-12-04')).toBe('2027-01');
  });

  it('handles due day before closing day', () => {
    expect(invoiceMonthFor(nextMonth, '2026-03-10')).toBe('2026-04');
    expect(invoiceMonthFor(nextMonth, '2026-03-26')).toBe('2026-05');
  });

  it('matches the backend example (fecha 5, vence 15: compras de 06/fev a 05/mar → março)', () => {
    expect(invoiceMonthFor({ closing_day: 5, due_day: 15 }, '2026-02-06')).toBe('2026-03');
    expect(invoiceMonthFor({ closing_day: 5, due_day: 15 }, '2026-03-05')).toBe('2026-03');
  });

  it('clamps closing day 31 in short months', () => {
    expect(invoiceMonthFor({ closing_day: 31, due_day: 8 }, '2026-02-28')).toBe('2026-03');
  });

  it('returns null for accounts without cycle', () => {
    expect(invoiceMonthFor({ closing_day: null, due_day: null }, '2026-02-28')).toBeNull();
  });
});
