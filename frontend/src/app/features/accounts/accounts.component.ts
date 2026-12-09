import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { LucideDynamicIcon } from '@lucide/angular';
import { ACCOUNT_TYPE_ICONS, ACCOUNT_TYPE_LABELS, type Account, type AccountType } from '../../core/api/models';
import { fieldErrors } from '../../core/http/api-errors';
import { ToastService } from '../../core/toast/toast.service';
import { BrlInputDirective } from '../../shared/directives/brl-input.directive';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { ScopeDialogComponent } from '../../shared/components/scope-dialog.component';
import { TransferDialogComponent } from '../../shared/components/transfer-dialog.component';
import { AccountsService } from '../../shared/services/accounts.service';
import { SwitchComponent } from '../../shared/components/switch.component';

interface Draft {
  id: number | null;
  name: string;
  institution: string;
  color: string;
  type: AccountType;
  initial_balance: number;
  /** Saldo inicial negativo (cheque especial / fatura já devida). */
  negative: boolean;
  include_in_total: boolean;
  closing_day: number | null;
  due_day: number | null;
  credit_limit: number;
}

const COLORS = ['#2563eb', '#7c3aed', '#db2777', '#ea580c', '#ca8a04', '#16a34a', '#0891b2', '#475569'];

/** Grupos exibidos na tela, na ordem. */
const GROUPS: { key: string; label: string; types: AccountType[] }[] = [
  { key: 'daily', label: 'Dia a dia', types: ['checking', 'cash', 'other'] },
  { key: 'reserve', label: 'Cofrinhos e investimentos', types: ['savings', 'investment'] },
  { key: 'cards', label: 'Cartões de crédito', types: ['credit_card'] },
];

@Component({
  selector: 'app-accounts',
  imports: [SwitchComponent, FormsModule, RouterLink, LucideDynamicIcon, BrlInputDirective, BrlCurrencyPipe, ScopeDialogComponent, TransferDialogComponent],
  templateUrl: './accounts.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './accounts.component.scss',
})
export class AccountsComponent {
  private service = inject(AccountsService);
  private toast = inject(ToastService);

  readonly typeLabels = ACCOUNT_TYPE_LABELS;
  readonly typeIcons = ACCOUNT_TYPE_ICONS;
  readonly types = Object.keys(ACCOUNT_TYPE_LABELS) as AccountType[];
  readonly colors = COLORS;

  readonly totals = this.service.totals;
  readonly showArchived = signal(false);
  readonly groups = computed(() => {
    const list = this.service.accounts().filter((a) => this.showArchived() || !a.archived);
    return GROUPS.map((g) => ({ ...g, accounts: list.filter((a) => g.types.includes(a.type)) })).filter((g) => g.accounts.length);
  });
  readonly hasArchived = computed(() => this.service.accounts().some((a) => a.archived));
  readonly draft = signal<Draft | undefined>(undefined);
  readonly errors = signal<Record<string, string>>({});
  readonly saving = signal(false);
  readonly deleting = signal<Account | null>(null);
  /** Transferência aberta: conta de origem sugerida (ou null = nenhuma). */
  readonly transferFrom = signal<number | null | undefined>(undefined);

  constructor() {
    this.service.load(true);
  }

  num(v: string | null | undefined): number {
    return v == null ? 0 : Number(v);
  }

  /** Uso do limite do cartão, de 0 a 100. */
  limitUsage(a: Account): number | null {
    const limit = this.num(a.credit_limit);
    if (!limit) return null;
    return Math.min(100, Math.max(0, Math.round((-this.num(a.balance) / limit) * 100)));
  }

  startNew(type: AccountType = 'checking'): void {
    this.errors.set({});
    this.draft.set({
      id: null, name: '', institution: '', color: COLORS[0], type, initial_balance: 0, negative: false,
      include_in_total: true, closing_day: null, due_day: null, credit_limit: 0,
    });
  }

  startEdit(a: Account): void {
    this.errors.set({});
    const initial = this.num(a.initial_balance);
    this.draft.set({
      id: a.id, name: a.name, institution: a.institution ?? '', color: a.color ?? COLORS[0], type: a.type,
      initial_balance: Math.abs(initial), negative: initial < 0, include_in_total: a.include_in_total,
      closing_day: a.closing_day, due_day: a.due_day, credit_limit: this.num(a.credit_limit),
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  patchDraft(changes: Partial<Draft>): void {
    this.draft.update((d) => (d ? { ...d, ...changes } : d));
  }

  save(): void {
    const d = this.draft();
    if (!d || this.saving()) return;
    if (!d.name.trim()) {
      this.errors.set({ name: 'Informe o nome.' });
      return;
    }
    const isCard = d.type === 'credit_card';
    const input = {
      name: d.name.trim(),
      institution: d.institution.trim() || null,
      color: d.color,
      type: d.type,
      initial_balance: (d.negative ? -1 : 1) * (d.initial_balance || 0),
      include_in_total: d.include_in_total,
      closing_day: isCard ? d.closing_day || null : null,
      due_day: isCard ? d.due_day || null : null,
      credit_limit: isCard ? d.credit_limit || null : null,
    };

    this.saving.set(true);
    const request = d.id === null ? this.service.create(input) : this.service.update(d.id, input);
    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.draft.set(undefined);
        this.toast.success(d.id === null ? 'Conta criada.' : 'Conta atualizada.');
      },
      error: (err) => {
        this.saving.set(false);
        this.errors.set(fieldErrors(err));
      },
    });
  }

  toggleArchived(a: Account): void {
    this.service.update(a.id, { archived: !a.archived }).subscribe({
      next: () => this.toast.success(a.archived ? 'Conta reativada.' : 'Conta arquivada.'),
    });
  }

  confirmDelete(): void {
    const a = this.deleting();
    if (!a) return;
    this.deleting.set(null);
    this.service.remove(a.id).subscribe({
      next: () => this.toast.success('Conta excluída.'),
      // 409 (tem lançamentos/transferências) já vira toast pelo interceptor
      error: (err: HttpErrorResponse) => void err,
    });
  }
}
