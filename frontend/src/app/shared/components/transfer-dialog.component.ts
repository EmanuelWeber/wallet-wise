import { ChangeDetectionStrategy, Component, OnInit, computed, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LucideDynamicIcon } from '@lucide/angular';
import type { Transfer } from '../../core/api/models';
import { fieldErrors } from '../../core/http/api-errors';
import { ToastService } from '../../core/toast/toast.service';
import { BrlInputDirective } from '../directives/brl-input.directive';
import { AccountsService } from '../services/accounts.service';
import { FinanceService } from '../services/finance.service';
import { todayIso } from '../services/month.service';

/**
 * Transferência entre contas (ex.: conta corrente → cofrinho/CDB). Não é receita nem despesa:
 * só move saldo de uma conta para outra.
 */
@Component({
  selector: 'app-transfer-dialog',
  imports: [FormsModule, LucideDynamicIcon, BrlInputDirective],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let err = errors();
    <div class="modal-backdrop" (click)="closed.emit()">
      <form class="modal" role="dialog" aria-modal="true" aria-labelledby="tr-title" (click)="$event.stopPropagation()" (ngSubmit)="save()">
        <header class="modal__header">
          <h2 class="modal__title" id="tr-title">{{ transfer() ? 'Editar transferência' : 'Transferir entre contas' }}</h2>
          <button type="button" class="icon-btn" (click)="closed.emit()" aria-label="Fechar"><svg lucideIcon="x" size="18"></svg></button>
        </header>

        <div class="tr-grid">
          <div class="field">
            <label class="field__label" for="tr-from">De</label>
            <select id="tr-from" class="input" name="from" [class.input--invalid]="err['from_account_id']" [ngModel]="from()" (ngModelChange)="from.set($event)">
              <option [ngValue]="null" disabled>Escolha a conta</option>
              @for (a of accounts(); track a.id) { <option [ngValue]="a.id">{{ a.name }}</option> }
            </select>
            @if (err['from_account_id']) { <span class="field__error">{{ err['from_account_id'] }}</span> }
          </div>
          <button type="button" class="icon-btn tr-swap" (click)="swap()" aria-label="Inverter contas" title="Inverter">
            <svg lucideIcon="arrow-left-right" size="18"></svg>
          </button>
          <div class="field">
            <label class="field__label" for="tr-to">Para</label>
            <select id="tr-to" class="input" name="to" [class.input--invalid]="err['to_account_id']" [ngModel]="to()" (ngModelChange)="to.set($event)">
              <option [ngValue]="null" disabled>Escolha a conta</option>
              @for (a of accounts(); track a.id) { <option [ngValue]="a.id" [disabled]="a.id === from()">{{ a.name }}</option> }
            </select>
            @if (err['to_account_id']) { <span class="field__error">{{ err['to_account_id'] }}</span> }
          </div>
        </div>

        <div class="tr-row">
          <div class="field">
            <label class="field__label" for="tr-amount">Valor</label>
            <input id="tr-amount" class="input" name="amount" appBrlInput inputmode="decimal" [class.input--invalid]="err['amount']"
                   [ngModel]="amount()" (ngModelChange)="amount.set($event)" />
            @if (err['amount']) { <span class="field__error">{{ err['amount'] }}</span> }
          </div>
          <div class="field">
            <label class="field__label" for="tr-date">Data</label>
            <input id="tr-date" class="input" type="date" name="date" [class.input--invalid]="err['date']" [ngModel]="date()" (ngModelChange)="date.set($event)" />
            @if (err['date']) { <span class="field__error">{{ err['date'] }}</span> }
          </div>
        </div>

        <div class="field">
          <label class="field__label" for="tr-desc">Descrição (opcional)</label>
          <input id="tr-desc" class="input" name="description" maxlength="120" placeholder="Ex.: Guardar no cofrinho"
                 [ngModel]="description()" (ngModelChange)="description.set($event)" />
        </div>

        @if (fromBalance() !== null) {
          <p class="tr-hint">Saldo atual de {{ fromName() }}: <strong>{{ fromBalance() }}</strong></p>
        }

        <footer class="modal__footer">
          @if (transfer()) {
            <button type="button" class="btn btn--ghost tr-delete" (click)="remove()">Excluir</button>
          }
          <button type="button" class="btn btn--secondary" (click)="closed.emit()">Cancelar</button>
          <button type="submit" class="btn btn--primary" [disabled]="saving()">{{ saving() ? 'Salvando…' : 'Salvar' }}</button>
        </footer>
      </form>
    </div>
  `,
  styles: `
    .modal { display: flex; flex-direction: column; gap: 0.9rem; }
    .tr-grid { display: grid; grid-template-columns: 1fr auto 1fr; gap: 0.5rem; align-items: end; }
    .tr-swap { margin-bottom: 0.35rem; }
    .tr-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
    .tr-hint { font-size: 0.85rem; color: var(--c-text-muted); }
    .tr-delete { margin-right: auto; color: var(--c-expense); }
    @media (max-width: 480px) {
      .tr-grid { grid-template-columns: 1fr; }
      .tr-swap { justify-self: center; transform: rotate(90deg); margin: 0; }
    }
  `,
})
export class TransferDialogComponent implements OnInit {
  private finance = inject(FinanceService);
  private accountsService = inject(AccountsService);
  private toast = inject(ToastService);

  /** Para editar uma transferência existente. */
  readonly transfer = input<Transfer | null>(null);
  /** Conta de origem sugerida ao abrir. */
  readonly fromAccountId = input<number | null>(null);
  readonly toAccountId = input<number | null>(null);

  readonly saved = output<void>();
  readonly closed = output<void>();

  readonly accounts = this.accountsService.active;
  readonly from = signal<number | null>(null);
  readonly to = signal<number | null>(null);
  readonly amount = signal<number>(0);
  readonly date = signal(todayIso());
  readonly description = signal('');
  readonly errors = signal<Record<string, string>>({});
  readonly saving = signal(false);

  readonly fromName = computed(() => this.accountsService.byId(this.from())?.name ?? '');
  readonly fromBalance = computed(() => {
    const b = this.accountsService.byId(this.from())?.balance;
    if (b == null) return null;
    return Number(b).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  });

  constructor() {
    this.accountsService.load();
  }

  ngOnInit(): void {
    const t = this.transfer();
    if (t) {
      this.from.set(t.from_account_id);
      this.to.set(t.to_account_id);
      this.amount.set(Number(t.amount));
      this.date.set(t.date);
      this.description.set(t.description ?? '');
    } else {
      this.from.set(this.fromAccountId());
      this.to.set(this.toAccountId());
    }
  }

  swap(): void {
    const f = this.from();
    this.from.set(this.to());
    this.to.set(f);
  }

  save(): void {
    if (this.saving()) return;
    if (!this.from() || !this.to()) {
      this.errors.set({ from_account_id: this.from() ? '' : 'Escolha a conta de origem.', to_account_id: this.to() ? '' : 'Escolha a conta de destino.' });
      return;
    }
    this.saving.set(true);
    this.errors.set({});
    const input = {
      from_account_id: this.from()!,
      to_account_id: this.to()!,
      amount: this.amount(),
      date: this.date(),
      description: this.description().trim() || null,
      notes: null,
    };
    const t = this.transfer();
    const request = t ? this.finance.updateTransfer(t.id, input) : this.finance.createTransfer(input);
    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.accountsService.refresh();
        this.toast.success(t ? 'Transferência atualizada.' : 'Transferência registrada.');
        this.saved.emit();
      },
      error: (err) => {
        this.saving.set(false);
        this.errors.set(fieldErrors(err));
      },
    });
  }

  remove(): void {
    const t = this.transfer();
    if (!t || !confirm('Excluir esta transferência? Os saldos das duas contas serão recalculados.')) return;
    this.finance.deleteTransfer(t.id).subscribe({
      next: () => {
        this.accountsService.refresh();
        this.toast.success('Transferência excluída.');
        this.saved.emit();
      },
    });
  }
}
