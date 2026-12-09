import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { LucideDynamicIcon } from '@lucide/angular';
import type { DistributionReport, Kind } from '../../core/api/models';
import { PeriodPickerComponent, periodEndingAt } from '../../shared/components/period-picker.component';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { MonthService } from '../../shared/services/month.service';
import { ReportsService } from '../../shared/services/reports.service';

const FALLBACK_COLOR = '#94a3b8';

@Component({
  selector: 'app-distribution',
  imports: [LucideDynamicIcon, BrlCurrencyPipe, PeriodPickerComponent],
  templateUrl: './distribution.component.html',
  styleUrl: './distribution.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class DistributionComponent {
  private reports = inject(ReportsService);
  private month = inject(MonthService);

  readonly kind = signal<Kind>('expense');
  readonly length = signal(1);
  readonly report = signal<DistributionReport | null>(null);
  readonly loading = signal(true);
  /** Categoria destacada (hover na barra ou na lista). */
  readonly active = signal<number | null>(null);

  readonly period = computed(() => periodEndingAt(this.month.month(), this.length()));
  readonly isExpense = computed(() => this.kind() === 'expense');
  readonly maxAccount = computed(() => Math.max(1, ...(this.report()?.by_account ?? []).map((a) => Number(a.total))));

  constructor() {
    effect(() => {
      const period = this.period();
      const kind = this.kind();
      untracked(() => this.load(period, kind));
    });
  }

  private load(period: { from: string; to: string }, kind: Kind): void {
    this.loading.set(true);
    this.reports.distribution(period, kind).subscribe({
      next: (r) => {
        this.report.set(r);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }

  key(categoryId: number | null): number {
    return categoryId ?? 0;
  }

  color(c: string | null): string {
    return c ?? FALLBACK_COLOR;
  }

  num(v: string | number | null | undefined): number {
    return Number(v ?? 0);
  }

  pct(v: number): string {
    return `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
  }

  /**
   * Classe da variação: para despesas, subir é ruim; para receitas, subir é bom.
   * O texto sempre leva seta e sinal — a cor nunca é a única pista.
   */
  changeClass(change: number | null): string {
    if (change === null || change === 0) return 'change--neutral';
    const good = this.isExpense() ? change < 0 : change > 0;
    return good ? 'change--good' : 'change--bad';
  }

  changeLabel(change: number | null): string {
    if (change === null) return 'novo';
    const sign = change > 0 ? '+' : change < 0 ? '−' : '';
    return `${sign}${this.pct(Math.abs(change))}`;
  }

  shortDate(date: string): string {
    const [, m, d] = date.split('-');
    return `${d}/${m}`;
  }
}
