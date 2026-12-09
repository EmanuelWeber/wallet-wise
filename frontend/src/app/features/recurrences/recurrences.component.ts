import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LucideDynamicIcon } from '@lucide/angular';
import { FREQUENCY_LABELS, type Recurrence } from '../../core/api/models';
import { fieldErrors } from '../../core/http/api-errors';
import { ToastService } from '../../core/toast/toast.service';
import { CategorySelectComponent } from '../../shared/components/category-select/category-select.component';
import { ScopeDialogComponent } from '../../shared/components/scope-dialog.component';
import { BrlInputDirective } from '../../shared/directives/brl-input.directive';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { AccountsService } from '../../shared/services/accounts.service';
import { todayIso } from '../../shared/services/month.service';
import { RecurrencesService } from '../../shared/services/recurrences.service';
import { SwitchComponent } from '../../shared/components/switch.component';

interface Draft {
  description: string;
  amount: number;
  category_id: number | null;
  account_id: number | null;
  end_date: string;
}

@Component({
  selector: 'app-recurrences',
  imports: [SwitchComponent, FormsModule, LucideDynamicIcon, BrlCurrencyPipe, BrlInputDirective, CategorySelectComponent, ScopeDialogComponent],
  templateUrl: './recurrences.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './recurrences.component.scss',
})
export class RecurrencesComponent {
  private service = inject(RecurrencesService);
  private toast = inject(ToastService);
  readonly accounts = inject(AccountsService);

  readonly frequencyLabels = FREQUENCY_LABELS;
  readonly activeOnly = signal(true);
  readonly items = signal<Recurrence[]>([]);
  readonly loading = signal(true);

  readonly editing = signal<Recurrence | null>(null);
  readonly draft = signal<Draft | null>(null);
  readonly errors = signal<Record<string, string>>({});
  readonly saving = signal(false);
  readonly deleting = signal<Recurrence | null>(null);

  readonly monthlyTotal = computed(() => {
    let income = 0;
    let expense = 0;
    for (const r of this.items()) {
      if (r.end_date && r.end_date < todayIso()) continue;
      const monthly = r.frequency === 'weekly' ? (r.amount * 52) / 12 : r.frequency === 'yearly' ? r.amount / 12 : r.amount;
      if (r.kind === 'income') income += monthly;
      else expense += monthly;
    }
    return { income, expense };
  });

  constructor() {
    this.accounts.load();
    effect(() => {
      const active = this.activeOnly();
      untracked(() => this.load(active));
    });
  }

  load(active = this.activeOnly()): void {
    this.loading.set(true);
    this.service.list(active).subscribe({
      next: (list) => {
        this.items.set(list);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }

  isEnded(r: Recurrence): boolean {
    return !!r.end_date && r.end_date < todayIso();
  }

  formatDate(date: string): string {
    const [y, m, d] = date.split('-');
    return `${d}/${m}/${y}`;
  }

  startEdit(r: Recurrence): void {
    this.errors.set({});
    this.editing.set(r);
    this.draft.set({
      description: r.description,
      amount: r.amount,
      category_id: r.category_id,
      account_id: r.account_id,
      end_date: r.end_date ?? '',
    });
  }

  patchDraft(changes: Partial<Draft>): void {
    this.draft.update((d) => (d ? { ...d, ...changes } : d));
  }

  save(): void {
    const r = this.editing();
    const d = this.draft();
    if (!r || !d || this.saving()) return;
    this.saving.set(true);
    this.service
      .update(r.id, { ...d, description: d.description.trim(), end_date: d.end_date || null })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.editing.set(null);
          this.toast.success('Recorrência atualizada. Lançamentos futuros em aberto foram ajustados.');
          this.load();
        },
        error: (err) => {
          this.saving.set(false);
          this.errors.set(fieldErrors(err));
        },
      });
  }

  /** Encerra hoje: não gera mais lançamentos e remove os futuros em aberto. */
  end(r: Recurrence): void {
    this.service.update(r.id, { end_date: todayIso() }).subscribe({
      next: () => {
        this.toast.success(`“${r.description}” encerrada.`);
        this.load();
      },
    });
  }

  confirmDelete(): void {
    const r = this.deleting();
    if (!r) return;
    this.deleting.set(null);
    this.service.remove(r.id).subscribe({
      next: () => {
        this.toast.success('Recorrência excluída.');
        this.load();
      },
    });
  }
}
