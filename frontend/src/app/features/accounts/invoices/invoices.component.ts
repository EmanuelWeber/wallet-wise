import { ChangeDetectionStrategy, Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { LucideDynamicIcon } from '@lucide/angular';
import { INVOICE_STATUS_LABELS, type Invoice } from '../../../core/api/models';
import { fieldErrors } from '../../../core/http/api-errors';
import { ToastService } from '../../../core/toast/toast.service';
import { BrlInputDirective } from '../../../shared/directives/brl-input.directive';
import { BrlCurrencyPipe } from '../../../shared/pipes/brl-currency.pipe';
import { AccountsService } from '../../../shared/services/accounts.service';
import { FinanceService } from '../../../shared/services/finance.service';
import { MONTHS, todayIso } from '../../../shared/services/month.service';

/** Faturas de um cartão: lista por mês de vencimento, compras da fatura e pagamento. */
@Component({
  selector: 'app-invoices',
  imports: [FormsModule, RouterLink, LucideDynamicIcon, BrlInputDirective, BrlCurrencyPipe],
  templateUrl: './invoices.component.html',
  styleUrl: './invoices.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class InvoicesComponent implements OnInit {
  private finance = inject(FinanceService);
  private accounts = inject(AccountsService);
  private toast = inject(ToastService);

  /** Parâmetro de rota `:id` (withComponentInputBinding). */
  readonly id = input.required<string>();
  /** `?month=YYYY-MM` (link vindo de um lançamento). */
  readonly month = input<string | undefined>();
  readonly accountId = computed(() => Number(this.id()));
  readonly card = computed(() => this.accounts.byId(this.accountId()));
  readonly payFromOptions = computed(() => this.accounts.active().filter((a) => a.type !== 'credit_card'));

  readonly statusLabels = INVOICE_STATUS_LABELS;
  readonly list = signal<Invoice[]>([]);
  readonly current = signal<string | null>(null);
  readonly selected = signal<string | null>(null);
  readonly detail = signal<Invoice | null>(null);
  readonly loading = signal(true);
  readonly failed = signal(false);

  readonly paying = signal(false);
  readonly payFrom = signal<number | null>(null);
  readonly payAmount = signal(0);
  readonly payDate = signal(todayIso());
  readonly payErrors = signal<Record<string, string>>({});
  readonly saving = signal(false);

  constructor() {
    this.accounts.load();
  }

  ngOnInit(): void {
    this.reload();
  }

  monthLabel(key: string): string {
    const [y, m] = key.split('-').map(Number);
    return `${MONTHS[m - 1]} ${y}`;
  }

  shortDate(iso: string): string {
    const [, m, d] = iso.split('-');
    return `${d}/${m}`;
  }

  num(v: string | null | undefined): number {
    return v == null ? 0 : Number(v);
  }

  reload(keepSelection = false): void {
    this.finance.invoices(this.accountId()).subscribe({
      next: (res) => {
        this.list.set(res.data);
        this.current.set(res.meta.current);
        this.loading.set(false);
        const wanted = this.month();
        const initial = wanted && /^\d{4}-\d{2}$/.test(wanted) ? wanted : res.meta.current;
        this.select(keepSelection && this.selected() ? this.selected()! : initial);
      },
      error: () => {
        this.loading.set(false);
        this.failed.set(true);
      },
    });
  }

  select(month: string): void {
    this.selected.set(month);
    this.paying.set(false);
    this.finance.invoice(this.accountId(), month).subscribe((inv) => this.detail.set(inv));
  }

  startPay(): void {
    const inv = this.detail();
    if (!inv) return;
    this.payErrors.set({});
    this.payAmount.set(this.num(inv.remaining));
    this.payDate.set(todayIso());
    // sugere a conta com mais saldo
    const richest = [...this.payFromOptions()].sort((a, b) => this.num(b.balance) - this.num(a.balance))[0];
    this.payFrom.set(this.payFrom() ?? richest?.id ?? null);
    this.paying.set(true);
  }

  pay(): void {
    const inv = this.detail();
    if (!inv || this.saving()) return;
    if (!this.payFrom()) {
      this.payErrors.set({ from_account_id: 'Escolha de qual conta sai o pagamento.' });
      return;
    }
    this.saving.set(true);
    this.finance.payInvoice(this.accountId(), inv.month, { from_account_id: this.payFrom()!, amount: this.payAmount() || null, date: this.payDate() }).subscribe({
      next: () => {
        this.saving.set(false);
        this.paying.set(false);
        this.toast.success('Pagamento registrado.');
        this.accounts.refresh();
        this.reload(true);
      },
      error: (err) => {
        this.saving.set(false);
        this.payErrors.set(fieldErrors(err));
      },
    });
  }
}
