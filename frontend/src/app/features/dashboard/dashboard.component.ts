import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LucideDynamicIcon } from '@lucide/angular';
import { catchError, forkJoin, of } from 'rxjs';
import type { AssistantReport, DueInvoice, Summary, Transaction } from '../../core/api/models';
import { AuthService } from '../../core/auth/auth.service';
import { MonthPickerComponent } from '../../shared/components/month-picker.component';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { FinanceService } from '../../shared/services/finance.service';
import { MonthService } from '../../shared/services/month.service';
import { SummaryService } from '../../shared/services/summary.service';
import { TransactionsService } from '../../shared/services/transactions.service';

/** Item de "Contas a pagar": um lançamento ou a fatura de um cartão. */
export interface Bill {
  key: string;
  date: string;
  title: string;
  amount: number;
  installment: { number: number; total: number } | null;
  /** Só faturas: link para a fatura e situação. */
  invoice: { accountId: number; month: string; status: DueInvoice['status'] } | null;
}

/**
 * Junta contas a pagar do mês: compras no cartão não entram uma a uma —
 * quem vence é a fatura, que aparece na data de vencimento.
 */
export function buildBills(pending: Transaction[], invoices: DueInvoice[]): Bill[] {
  const bills: Bill[] = pending
    .filter((t) => t.account?.type !== 'credit_card')
    .map((t) => ({ key: `t${t.id}`, date: t.date, title: t.description, amount: t.amount, installment: t.installment, invoice: null }));
  for (const inv of invoices) {
    const remaining = Number(inv.remaining);
    if (remaining <= 0) continue;
    bills.push({
      key: `i${inv.account_id}-${inv.month}`,
      date: inv.due_date,
      title: `Fatura ${inv.account.name}`,
      amount: remaining,
      installment: null,
      invoice: { accountId: inv.account_id, month: inv.month, status: inv.status },
    });
  }
  return bills.sort((a, b) => a.date.localeCompare(b.date));
}

@Component({
  selector: 'app-dashboard',
  imports: [RouterLink, LucideDynamicIcon, BrlCurrencyPipe, MonthPickerComponent],
  templateUrl: './dashboard.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './dashboard.component.scss',
})
export class DashboardComponent {
  private summaryService = inject(SummaryService);
  private transactions = inject(TransactionsService);
  private finance = inject(FinanceService);
  readonly month = inject(MonthService);
  readonly auth = inject(AuthService);

  readonly summary = signal<Summary | null>(null);
  readonly bills = signal<Bill[]>([]);
  readonly visibleBills = computed(() => this.bills().slice(0, 7));
  readonly loading = signal(true);
  /** Dicas do Assistente Wise (carregadas à parte: se falharem, o resto do painel continua). */
  readonly assistant = signal<AssistantReport | null>(null);
  readonly topInsights = computed(() => (this.assistant()?.insights ?? []).slice(0, 3));

  readonly firstName = computed(() => this.auth.user()?.name.split(' ')[0] ?? '');
  readonly balance = computed(() => Number(this.summary()?.balance ?? 0));
  /** Maior gasto por categoria, para escalar as barras. */
  readonly maxCategory = computed(() => Math.max(1, ...(this.summary()?.by_category ?? []).map((c) => Number(c.total))));
  readonly pendingTotal = computed(() => this.bills().reduce((sum, b) => sum + b.amount, 0));

  constructor() {
    effect(() => {
      const month = this.month.month();
      untracked(() => this.load(month));
    });
  }

  load(month: string): void {
    this.loading.set(true);
    this.assistant.set(null);
    this.finance.assistant(month).subscribe({ next: (r) => this.assistant.set(r), error: () => {} });
    forkJoin({
      summary: this.summaryService.get(month),
      pending: this.transactions.list(month, { kind: 'expense', paid: false }),
      invoices: this.finance.dueInvoices(month).pipe(catchError(() => of([] as DueInvoice[]))),
    }).subscribe({
      next: ({ summary, pending, invoices }) => {
        this.summary.set(summary);
        this.bills.set(buildBills(pending, invoices));
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }

  num(value: string | number | undefined): number {
    return Number(value ?? 0);
  }

  barWidth(total: string): number {
    return Math.max(2, (Number(total) / this.maxCategory()) * 100);
  }

  invoiceStatus(status: DueInvoice['status']): string {
    return { open: 'aberta', closed: 'fechada', overdue: 'atrasada', paid: 'paga', empty: '' }[status];
  }

  shortDate(date: string): string {
    const [, m, d] = date.split('-');
    return `${d}/${m}`;
  }
}
