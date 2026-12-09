import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LucideDynamicIcon } from '@lucide/angular';
import { BUDGET_GROUP_LABELS, type BudgetGroup, type Planning, type PlanningCategory } from '../../core/api/models';
import { ToastService } from '../../core/toast/toast.service';
import { MonthPickerComponent } from '../../shared/components/month-picker.component';
import { BrlInputDirective } from '../../shared/directives/brl-input.directive';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { FinanceService } from '../../shared/services/finance.service';
import { MonthService } from '../../shared/services/month.service';

/** Planejamento: regra 50/30/20 ajustável, teto por categoria e reserva de emergência. */
@Component({
  selector: 'app-planning',
  imports: [FormsModule, LucideDynamicIcon, MonthPickerComponent, BrlInputDirective, BrlCurrencyPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './planning.component.html',
  styleUrl: './planning.component.scss',
})
export class PlanningComponent {
  private finance = inject(FinanceService);
  private toast = inject(ToastService);
  readonly month = inject(MonthService);

  readonly groupLabels = BUDGET_GROUP_LABELS;
  readonly groupKeys: BudgetGroup[] = ['needs', 'wants', 'savings'];
  readonly groupHints: Record<BudgetGroup, string> = {
    needs: 'Moradia, mercado, contas, saúde, transporte',
    wants: 'Lazer, restaurantes, compras, assinaturas',
    savings: 'Reserva, investimentos, quitar dívidas',
  };

  readonly data = signal<Planning | null>(null);
  readonly loading = signal(true);

  /** Edição dos percentuais. */
  readonly editingSettings = signal(false);
  readonly needs = signal(50);
  readonly wants = signal(30);
  readonly savings = signal(20);
  readonly emergencyMonths = signal(6);
  readonly settingsSum = computed(() => (+this.needs() || 0) + (+this.wants() || 0) + (+this.savings() || 0));

  /** Categoria com teto em edição. */
  readonly editingLimit = signal<number | null>(null);
  readonly limitValue = signal(0);

  readonly categoriesByGroup = computed(() => {
    const cats = this.data()?.categories ?? [];
    return this.groupKeys.map((g) => ({
      group: g,
      items: cats.filter((c) => c.group === g).sort((a, b) => Number(b.spent) - Number(a.spent)),
    }));
  });

  constructor() {
    effect(() => {
      const month = this.month.month();
      untracked(() => this.load(month));
    });
  }

  num(v: string | null | undefined): number {
    return v == null ? 0 : Number(v);
  }

  load(month = this.month.month()): void {
    this.loading.set(true);
    this.finance.planning(month).subscribe({
      next: (p) => {
        this.data.set(p);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }

  /** Largura da barra (0–100) e posição da meta numa escala que comporta os dois valores. */
  bar(actual: number, target: number): { fill: number; marker: number } {
    const max = Math.max(actual, target, 1);
    return { fill: (actual / max) * 100, marker: (target / max) * 100 };
  }

  openSettings(): void {
    const s = this.data()?.settings;
    if (s) {
      this.needs.set(s.needs_pct);
      this.wants.set(s.wants_pct);
      this.savings.set(s.savings_pct);
      this.emergencyMonths.set(s.emergency_months);
    }
    this.editingSettings.set(true);
  }

  saveSettings(): void {
    if (this.settingsSum() !== 100) return;
    this.finance
      .updatePlanningSettings(this.month.month(), {
        needs_pct: +this.needs(),
        wants_pct: +this.wants(),
        savings_pct: +this.savings(),
        emergency_months: +this.emergencyMonths(),
      })
      .subscribe((p) => {
        this.data.set(p);
        this.editingSettings.set(false);
        this.toast.success('Metas atualizadas.');
      });
  }

  resetSettings(): void {
    this.needs.set(50);
    this.wants.set(30);
    this.savings.set(20);
  }

  startLimit(c: PlanningCategory): void {
    this.editingLimit.set(c.id);
    this.limitValue.set(this.num(c.limit));
  }

  saveLimit(c: PlanningCategory): void {
    const value = this.limitValue();
    this.finance.updateBudget(this.month.month(), c.id, { limit: value > 0 ? value : null }).subscribe((p) => {
      this.data.set(p);
      this.editingLimit.set(null);
      this.toast.success(value > 0 ? `Teto de ${c.name} salvo.` : `Teto de ${c.name} removido.`);
    });
  }

  changeGroup(c: PlanningCategory, group: BudgetGroup): void {
    this.finance.updateBudget(this.month.month(), c.id, { group }).subscribe((p) => this.data.set(p));
  }
}
