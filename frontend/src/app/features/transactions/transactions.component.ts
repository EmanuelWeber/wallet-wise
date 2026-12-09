import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { LucideDynamicIcon } from '@lucide/angular';
import { ActivatedRoute, RouterLink } from '@angular/router';
import type { Kind, Scope, Transaction, Transfer, DueInvoice } from '../../core/api/models';
import { MonthPickerComponent } from '../../shared/components/month-picker.component';
import { ScopeDialogComponent } from '../../shared/components/scope-dialog.component';
import { TransferDialogComponent } from '../../shared/components/transfer-dialog.component';
import { FinanceService } from '../../shared/services/finance.service';
import { invoiceMonthFor } from '../../shared/utils/invoice';
import { shortMonthLabel } from '../../shared/services/month.service';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { AccountsService } from '../../shared/services/accounts.service';
import { CategoriesService } from '../../shared/services/categories.service';
import { MonthService } from '../../shared/services/month.service';
import { TransactionsService } from '../../shared/services/transactions.service';
import { ToastService } from '../../core/toast/toast.service';
import { SwitchComponent } from '../../shared/components/switch.component';
import { TransactionFormComponent } from './transaction-form/transaction-form.component';

interface DayGroup {
  date: string;
  label: string;
  items: Transaction[];
  transfers: Transfer[];
  invoices: DueInvoice[];
}

const WEEKDAYS = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

@Component({
  selector: 'app-transactions',
  imports: [RouterLink, LucideDynamicIcon, SwitchComponent, BrlCurrencyPipe, MonthPickerComponent, ScopeDialogComponent, TransactionFormComponent, TransferDialogComponent],
  templateUrl: './transactions.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './transactions.component.scss',
})
export class TransactionsComponent {
  private service = inject(TransactionsService);
  private toast = inject(ToastService);
  private finance = inject(FinanceService);
  readonly month = inject(MonthService);
  readonly categories = inject(CategoriesService);
  readonly accounts = inject(AccountsService);

  readonly items = signal<Transaction[]>([]);
  /** Transferências entre contas: aparecem na lista, mas não entram nos totais. */
  readonly transfers = signal<Transfer[]>([]);
  /** Faturas de cartão que vencem no mês: aparecem no dia do vencimento (as compras já estão nos totais). */
  readonly dueInvoices = signal<DueInvoice[]>([]);
  /** Modal de transferência: undefined = fechado, null = nova. */
  readonly editingTransfer = signal<Transfer | null | undefined>(undefined);
  readonly loading = signal(true);
  readonly kindFilter = signal<Kind | null>(null);
  readonly categoryFilter = signal<number | null>(null);
  readonly accountFilter = signal<number | null>(null);
  /** Mostrar só gastos de terceiros. */
  readonly thirdPartyFilter = signal(false);

  /** Modal de formulário: undefined = fechado, null = novo, Transaction = editar. */
  readonly editing = signal<Transaction | null | undefined>(undefined);
  readonly newKind = signal<Kind>('expense');
  readonly deleting = signal<Transaction | null>(null);

  readonly filtered = computed(() => {
    const kind = this.kindFilter();
    const category = this.categoryFilter();
    const account = this.accountFilter();
    const thirdParty = this.thirdPartyFilter();
    return this.items().filter(
      (t) =>
        (!kind || t.kind === kind) &&
        (category === null || t.category_id === category) &&
        (account === null || t.account_id === account) &&
        (!thirdParty || t.third_party),
    );
  });

  readonly totals = computed(() => {
    let income = 0;
    let expense = 0;
    // gastos de terceiros ficam fora dos totais (exceto ao filtrar só por eles)
    const onlyThirdParty = this.thirdPartyFilter();
    for (const t of this.filtered()) {
      if (t.third_party && !onlyThirdParty) continue;
      if (t.kind === 'income') income += t.amount;
      else expense += t.amount;
    }
    return { income, expense, balance: income - expense };
  });

  /** Gastos de terceiros do mês: total e quanto falta devolver. */
  readonly thirdParty = computed(() => {
    let total = 0;
    let pending = 0;
    for (const t of this.items()) {
      if (!t.third_party) continue;
      total += t.amount;
      if (!t.reimbursed) pending += t.amount;
    }
    return { total, pending };
  });

  /** Transferências visíveis: só sem filtro de tipo/categoria; filtro de conta vale para origem ou destino. */
  readonly visibleTransfers = computed(() => {
    if (this.kindFilter() || this.categoryFilter() !== null || this.thirdPartyFilter()) return [];
    const account = this.accountFilter();
    return this.transfers().filter((t) => account === null || t.from_account_id === account || t.to_account_id === account);
  });

  /** Faturas visíveis: só sem filtro de receita/categoria; filtro de conta mostra a do próprio cartão. */
  readonly visibleInvoices = computed(() => {
    if (this.kindFilter() === 'income' || this.categoryFilter() !== null || this.thirdPartyFilter()) return [];
    const account = this.accountFilter();
    return this.dueInvoices().filter((i) => account === null || i.account_id === account);
  });

  readonly groups = computed<DayGroup[]>(() => {
    const map = new Map<string, DayGroup>();
    const group = (date: string) => {
      let g = map.get(date);
      if (!g) map.set(date, (g = { date, label: this.dayLabel(date), items: [], transfers: [], invoices: [] }));
      return g;
    };
    for (const t of this.filtered()) group(t.date).items.push(t);
    for (const t of this.visibleTransfers()) group(t.date).transfers.push(t);
    for (const i of this.visibleInvoices()) group(i.due_date).invoices.push(i);
    return [...map.values()].sort((a, b) => b.date.localeCompare(a.date));
  });

  readonly filterCategories = computed(() => {
    const kind = this.kindFilter();
    return kind ? this.categories.categories().filter((c) => c.kind === kind) : this.categories.categories();
  });

  constructor() {
    // /transactions?month=2027-03 (links de parcelamentos, assistente…)
    const query = inject(ActivatedRoute).snapshot.queryParamMap;
    this.month.set(query.get('month'));
    this.thirdPartyFilter.set(query.get('third_party') === '1');
    this.categories.load();
    this.accounts.load();
    // recarrega quando o mês muda
    effect(() => {
      const month = this.month.month();
      untracked(() => this.load(month));
    });
  }

  load(month = this.month.month()): void {
    this.loading.set(true);
    this.service.list(month).subscribe({
      next: (list) => {
        this.items.set(list);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
    this.finance.transfers(month).subscribe((list) => this.transfers.set(list));
    this.dueInvoices.set([]);
    this.finance.dueInvoices(month).subscribe({ next: (list) => this.dueInvoices.set(list), error: () => {} });
  }

  invoiceStatus(status: DueInvoice['status']): string {
    return { open: 'aberta', closed: 'fechada', overdue: 'atrasada', paid: 'paga', empty: '' }[status];
  }

  onTransferSaved(): void {
    this.editingTransfer.set(undefined);
    this.load();
  }

  /** Compra no cartão → fatura (mês de vencimento) em que ela cai. */
  invoiceOf(t: Transaction): { accountId: number; month: string; label: string } | null {
    const account = this.accounts.byId(t.account_id);
    if (!account || account.type !== 'credit_card') return null;
    const month = invoiceMonthFor(account, t.date);
    return month ? { accountId: account.id, month, label: `fatura ${shortMonthLabel(month)}` } : null;
  }

  accountName(id: number): string {
    return this.accounts.byId(id)?.name ?? '—';
  }

  setKindFilter(kind: Kind | null): void {
    this.kindFilter.set(kind);
    this.categoryFilter.set(null);
  }

  openNew(kind: Kind): void {
    this.newKind.set(kind);
    this.editing.set(null);
  }

  onSaved(): void {
    this.editing.set(undefined);
    this.load();
    this.accounts.refresh();
  }

  togglePaid(t: Transaction): void {
    const paid = !t.paid;
    this.items.update((list) => list.map((x) => (x.id === t.id ? { ...x, paid } : x))); // otimista
    this.service.setPaid(t.id, paid).subscribe({
      next: () => this.accounts.refresh(),
      error: () => this.items.update((list) => list.map((x) => (x.id === t.id ? { ...x, paid: !paid } : x))),
    });
  }

  confirmDelete(scope: Scope): void {
    const t = this.deleting();
    if (!t) return;
    this.deleting.set(null);
    this.service.remove(t.id, scope).subscribe({
      next: () => {
        this.toast.success('Lançamento excluído.');
        this.load();
      },
    });
  }

  isGrouped(t: Transaction): boolean {
    return t.installment !== null || t.recurrence_id !== null;
  }

  icon(t: Transaction): string {
    return t.category?.icon ?? (t.kind === 'income' ? 'circle-dollar-sign' : 'tag');
  }

  private dayLabel(date: string): string {
    const [y, m, d] = date.split('-').map(Number);
    const weekday = WEEKDAYS[new Date(y, m - 1, d).getDay()];
    return `${String(d).padStart(2, '0')}/${String(m).padStart(2, '0')} · ${weekday}`;
  }
}
