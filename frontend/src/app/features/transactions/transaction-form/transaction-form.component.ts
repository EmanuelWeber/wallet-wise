import { ChangeDetectionStrategy, Component, OnInit, computed, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable, of, switchMap } from 'rxjs';
import { LucideDynamicIcon } from '@lucide/angular';
import { FREQUENCY_LABELS, type Frequency, type Kind, type Scope, type SpendingTypeChange, type Transaction, type TransactionInput } from '../../../core/api/models';
import { fieldErrors } from '../../../core/http/api-errors';
import { ToastService } from '../../../core/toast/toast.service';
import { CategorySelectComponent } from '../../../shared/components/category-select/category-select.component';
import { BrlInputDirective } from '../../../shared/directives/brl-input.directive';
import { BrlCurrencyPipe } from '../../../shared/pipes/brl-currency.pipe';
import { AccountsService } from '../../../shared/services/accounts.service';
import { TransactionsService } from '../../../shared/services/transactions.service';
import { invoiceLabel } from '../../../shared/utils/invoice';
import { SwitchComponent } from '../../../shared/components/switch.component';

type Mode = 'single' | 'installments' | 'repeat';

interface FormModel {
  kind: Kind;
  description: string;
  amount: number;
  date: string;
  category_id: number | null;
  account_id: number | null;
  paid: boolean;
  notes: string;
  third_party: boolean;
  third_party_name: string;
  reimbursed: boolean;
  installments: number;
  /** Na edição → parcelado: esta é a parcela nº. */
  currentInstallment: number;
  /** Na edição → parcelado: o valor é de cada parcela ou o total da compra. */
  amountIs: 'installment' | 'total';
  frequency: Frequency;
  end_date: string;
}

/** Modal de criar/editar lançamento (despesa ou receita; único, parcelado ou recorrente). */
const brl = new BrlCurrencyPipe();

@Component({
  selector: 'app-transaction-form',
  imports: [SwitchComponent, FormsModule, LucideDynamicIcon, BrlInputDirective, BrlCurrencyPipe, CategorySelectComponent],
  templateUrl: './transaction-form.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './transaction-form.component.scss',
})
export class TransactionFormComponent implements OnInit {
  private transactions = inject(TransactionsService);
  private accountsService = inject(AccountsService);
  private toast = inject(ToastService);

  /** Lançamento a editar; vazio = criar. */
  readonly transaction = input<Transaction | null>(null);
  readonly defaultKind = input<Kind>('expense');
  readonly defaultDate = input.required<string>();

  readonly saved = output<void>();
  readonly closed = output<void>();

  readonly frequencyLabels = FREQUENCY_LABELS;
  readonly frequencies = Object.keys(FREQUENCY_LABELS) as Frequency[];

  readonly model = signal<FormModel>({
    kind: 'expense',
    description: '',
    amount: 0,
    date: '',
    category_id: null,
    account_id: null,
    paid: false,
    notes: '',
    third_party: false,
    third_party_name: '',
    reimbursed: false,
    installments: 2,
    currentInstallment: 1,
    amountIs: 'installment',
    frequency: 'monthly',
    end_date: '',
  });
  readonly mode = signal<Mode>('single');
  readonly scope = signal<Scope>('this');
  readonly errors = signal<Record<string, string>>({});
  readonly saving = signal(false);

  readonly isEdit = computed(() => this.transaction() !== null);
  /** Tipo de gasto atual do lançamento em edição. */
  readonly originalMode = computed<Mode>(() => {
    const t = this.transaction();
    return t?.installment ? 'installments' : t?.recurrence_id ? 'repeat' : 'single';
  });
  /** Na edição, o usuário escolheu outro tipo de gasto. */
  readonly typeChanged = computed(() => this.isEdit() && this.mode() !== this.originalMode());
  readonly isGrouped = computed(() => {
    const t = this.transaction();
    return !!t && (t.installment !== null || t.recurrence_id !== null);
  });
  readonly accounts = computed(() => {
    const current = this.model().account_id;
    return this.accountsService.accounts().filter((a) => !a.archived || a.id === current);
  });
  /** Para compras no cartão: em qual fatura o lançamento entra. */
  readonly invoiceHint = computed(() => {
    const m = this.model();
    const account = this.accountsService.byId(m.account_id);
    if (!account || account.type !== 'credit_card' || !m.date) return null;
    return invoiceLabel(account, m.date);
  });
  /** Valores como o backend divide: centavos que sobram vão na 1ª parcela. */
  readonly installmentSplit = computed(() => {
    const { amount, installments } = this.model();
    const n = installments >= 2 ? installments : 1;
    const cents = Math.round(amount * 100);
    const base = Math.floor(cents / n);
    return { first: (base + (cents - base * n)) / 100, rest: base / 100 };
  });

  /** Texto de prévia ao transformar um gasto único em parcelado (mesmas contas do backend). */
  readonly conversionPreview = computed(() => {
    const m = this.model();
    const total = m.installments;
    const current = m.currentInstallment;
    if (!(total >= 2 && total <= 120 && current >= 1 && current <= total)) return '';
    const cents = Math.round(m.amount * 100);
    const base = m.amountIs === 'total' ? Math.floor(cents / total) : cents;
    const first = m.amountIs === 'total' ? base + (cents - base * total) : cents;
    const each = brl.transform((current === 1 ? first : base) / 100);
    const rest = total - current;
    const before = current > 1 ? ` As ${current - 1} anteriores contam como já pagas.` : '';
    const after = rest > 0 ? ` Serão criadas mais ${rest} parcela${rest > 1 ? 's' : ''} de ${brl.transform(base / 100)}, uma por mês.` : ' É a última parcela.';
    return `Este lançamento vira a parcela ${current}/${total} (${each}).${after}${before}`;
  });

  /** Recorrente ↔ parcelado só passando por único (regra do backend). */
  modeDisabled(mode: Mode): boolean {
    const original = this.originalMode();
    return this.isEdit() && original !== 'single' && mode !== 'single' && mode !== original;
  }

  ngOnInit(): void {
    this.accountsService.load();
    const t = this.transaction();
    this.mode.set(this.originalMode());
    this.model.update((m) =>
      t
        ? {
            ...m,
            kind: t.kind,
            description: t.description,
            amount: t.amount,
            date: t.date,
            category_id: t.category_id,
            account_id: t.account_id,
            paid: t.paid,
            notes: t.notes ?? '',
            third_party: t.third_party,
            third_party_name: t.third_party_name ?? '',
            reimbursed: t.reimbursed,
          }
        : { ...m, kind: this.defaultKind(), date: this.defaultDate(), account_id: this.accountsService.active()[0]?.id ?? null },
    );
  }

  patch(changes: Partial<FormModel>): void {
    this.model.update((m) => ({ ...m, ...changes }));
    // limpa o erro do campo editado
    const keys = Object.keys(changes);
    if (keys.some((k) => this.errors()[k])) {
      this.errors.update((e) => Object.fromEntries(Object.entries(e).filter(([k]) => !keys.includes(k))));
    }
  }

  setKind(kind: Kind): void {
    // categoria de despesa não serve para receita (e vice-versa)
    this.patch({ kind, category_id: null });
  }

  submit(): void {
    const m = this.model();
    const errors: Record<string, string> = {};
    if (!m.description.trim()) errors['description'] = 'Informe uma descrição.';
    if (!(m.amount > 0)) errors['amount'] = 'Informe um valor maior que zero.';
    if (!m.date) errors['date'] = 'Informe a data.';
    const toInstallments = this.mode() === 'installments' && (!this.isEdit() || this.typeChanged());
    if (toInstallments && !(m.installments >= 2 && m.installments <= 120)) {
      errors['installments'] = 'Entre 2 e 120 parcelas.';
    } else if (toInstallments && this.isEdit() && !(m.currentInstallment >= 1 && m.currentInstallment <= m.installments)) {
      errors['current'] = `Entre 1 e ${m.installments}.`;
    }
    if (Object.keys(errors).length) {
      this.errors.set(errors);
      return;
    }

    const payload: TransactionInput = {
      kind: m.kind,
      description: m.description.trim(),
      amount: Math.round(m.amount * 100) / 100,
      date: m.date,
      category_id: m.category_id,
      account_id: m.account_id,
      paid: m.paid,
      notes: m.notes.trim() || null,
      third_party: m.kind === 'expense' && m.third_party,
      third_party_name: m.kind === 'expense' && m.third_party ? m.third_party_name.trim() || null : null,
      reimbursed: m.kind === 'expense' && m.third_party && m.reimbursed,
    };

    this.saving.set(true);
    const t = this.transaction();
    const request: Observable<unknown> = t
      ? this.transactions
          .update(t.id, this.editPayload(payload), this.isGrouped() && !this.typeChanged() ? this.scope() : 'this')
          .pipe(switchMap((updated) => (this.typeChanged() ? this.transactions.changeType(updated.id, this.typeChange()) : of(updated))))
      : this.transactions.create(this.withMode(payload));

    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.toast.success(t ? (this.typeChanged() ? this.typeChangedMessage() : 'Lançamento atualizado.') : this.createdMessage());
        this.saved.emit();
      },
      error: (err) => {
        this.saving.set(false);
        this.errors.set(fieldErrors(err));
      },
    });
  }

  private withMode(payload: TransactionInput): TransactionInput {
    const m = this.model();
    if (this.mode() === 'installments') return { ...payload, installments: m.installments };
    if (this.mode() === 'repeat') return { ...payload, repeat: { frequency: m.frequency, end_date: m.end_date || null } };
    return payload;
  }

  private typeChange(): SpendingTypeChange {
    const m = this.model();
    switch (this.mode()) {
      case 'installments':
        return { type: 'installments', installments: m.installments, current: m.currentInstallment, amount_is: m.amountIs };
      case 'repeat':
        return { type: 'recurring', frequency: m.frequency, end_date: m.end_date || null };
      default:
        return { type: 'single' };
    }
  }

  private typeChangedMessage(): string {
    if (this.mode() === 'installments') return 'Agora é um parcelamento.';
    if (this.mode() === 'repeat') return 'Agora é um gasto recorrente.';
    return 'Agora é um gasto único.';
  }

  /** Na edição o tipo (despesa/receita) não muda. */
  private editPayload(payload: TransactionInput): Partial<TransactionInput> {
    const { kind: _kind, ...rest } = payload;
    return rest;
  }

  private createdMessage(): string {
    if (this.mode() === 'installments') return `${this.model().installments} parcelas criadas.`;
    if (this.mode() === 'repeat') return 'Lançamento recorrente criado.';
    return 'Lançamento criado.';
  }
}
