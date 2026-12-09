import type { Account } from '../../core/api/models';
import { shortMonthLabel } from '../services/month.service';

/** Dia `day` do mês de `year-month`, limitado ao último dia (ex.: 31 em fevereiro → 28/29). */
function clampDay(year: number, month: number, day: number): number {
  return Math.min(day, new Date(year, month, 0).getDate());
}

/**
 * Mês de vencimento (YYYY-MM) da fatura em que cai uma compra no cartão.
 * Espelha CreditCardInvoiceService::dueMonthFor no backend.
 */
export function invoiceMonthFor(card: Pick<Account, 'closing_day' | 'due_day'>, date: string): string | null {
  if (!card.closing_day || !card.due_day) return null;
  const [y, m, d] = date.split('-').map(Number);
  const closing = clampDay(y, m, card.closing_day);
  // mês (0-based) em que a fatura da compra fecha
  let closeIndex = y * 12 + (m - 1) + (d > closing ? 1 : 0);
  // vence no mesmo mês do fechamento só se o vencimento for depois do fechamento
  if (card.due_day <= card.closing_day) closeIndex += 1;
  const year = Math.floor(closeIndex / 12);
  const month = (closeIndex % 12) + 1;
  return `${year}-${String(month).padStart(2, '0')}`;
}

/** "Fatura jan/27" */
export function invoiceLabel(card: Pick<Account, 'closing_day' | 'due_day'>, date: string): string | null {
  const month = invoiceMonthFor(card, date);
  return month ? `fatura ${shortMonthLabel(month)}` : null;
}
