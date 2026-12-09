import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { LucideDynamicIcon } from '@lucide/angular';
import type { Kind, OverviewReport } from '../../core/api/models';
import { MonthChartComponent, type ChartSeries } from '../../shared/charts/month-chart.component';
import { PeriodPickerComponent, periodEndingAt } from '../../shared/components/period-picker.component';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { MonthService, shortMonthLabel } from '../../shared/services/month.service';
import { ReportsService } from '../../shared/services/reports.service';
import { csvCell, saveBlob } from '../../shared/utils/download';

/** Lê a cor de um token CSS (os gráficos SVG recebem cor por atributo). */
function cssVar(name: string, fallback: string): string {
  if (typeof document === 'undefined') return fallback;
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
}

@Component({
  selector: 'app-reports',
  imports: [LucideDynamicIcon, BrlCurrencyPipe, PeriodPickerComponent, MonthChartComponent],
  templateUrl: './reports.component.html',
  styleUrl: './reports.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReportsComponent {
  private reports = inject(ReportsService);
  private month = inject(MonthService);

  readonly length = signal(12);
  readonly matrixKind = signal<Kind>('expense');
  readonly report = signal<OverviewReport | null>(null);
  readonly loading = signal(true);

  readonly period = computed(() => periodEndingAt(this.month.month(), this.length()));

  private readonly colors = {
    income: cssVar('--chart-income', '#257de0'),
    expense: cssVar('--chart-expense', '#f47230'),
    balance: cssVar('--chart-balance', '#6a4ce2'),
  };

  readonly flowSeries = computed<ChartSeries[]>(() => {
    const r = this.report();
    if (!r) return [];
    return [
      { key: 'income', label: 'Receitas', color: this.colors.income, values: r.series.map((m) => Number(m.income)) },
      { key: 'expense', label: 'Despesas', color: this.colors.expense, values: r.series.map((m) => Number(m.expense)) },
    ];
  });

  readonly balanceSeries = computed<ChartSeries[]>(() => {
    const r = this.report();
    if (!r) return [];
    return [{ key: 'cumulative', label: 'Saldo acumulado', color: this.colors.balance, values: r.series.map((m) => Number(m.cumulative)) }];
  });

  readonly matrix = computed(() => this.report()?.categories[this.matrixKind()] ?? []);
  /** Maior célula da matriz: escala do sombreamento (sequencial, um só tom). */
  readonly matrixMax = computed(() => Math.max(1, ...this.matrix().flatMap((row) => row.values.map(Number))));
  readonly matrixTotals = computed(() => {
    const r = this.report();
    if (!r) return [];
    const key = this.matrixKind() === 'expense' ? 'expense' : 'income';
    return r.series.map((m) => Number(m[key]));
  });

  constructor() {
    effect(() => {
      const period = this.period();
      untracked(() => this.load(period));
    });
  }

  private load(period: { from: string; to: string }): void {
    this.loading.set(true);
    this.reports.overview(period).subscribe({
      next: (r) => {
        this.report.set(r);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }

  num(v: string | number | null | undefined): number {
    return Number(v ?? 0);
  }

  label(month: string): string {
    return shortMonthLabel(month);
  }

  pct(v: number | null): string {
    return v === null ? '—' : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
  }

  /** Intensidade 0–0,35 para o fundo da célula; o valor continua escrito na célula. */
  heat(value: string): number {
    const v = Number(value);
    return v <= 0 ? 0 : 0.06 + (v / this.matrixMax()) * 0.29;
  }

  exportCsv(): void {
    const r = this.report();
    if (!r) return;
    const brl = (v: string | number) => Number(v).toFixed(2).replace('.', ',');
    const lines: string[][] = [
      ['Mês', 'Receitas', 'Despesas', 'Saldo', 'Saldo acumulado', 'Taxa de poupança (%)'],
      ...r.series.map((m) => [m.month, brl(m.income), brl(m.expense), brl(m.balance), brl(m.cumulative), m.savings_rate === null ? '' : String(m.savings_rate).replace('.', ',')]),
      [],
      ...(['expense', 'income'] as const).flatMap((kind) => [
        [kind === 'expense' ? 'Despesas por categoria' : 'Receitas por categoria', ...r.months, 'Total', 'Média/mês'],
        ...r.categories[kind].map((c) => [c.name, ...c.values.map(brl), brl(c.total), brl(c.monthly_average)]),
        [],
      ]),
    ];
    // csvCell neutraliza fórmulas (ex.: categoria "=HYPERLINK(...)") — proteção contra CSV injection.
    const csv = lines.map((row) => row.map(csvCell).join(';')).join('\r\n');
    // BOM para o Excel abrir acentos corretamente; ";" é o separador padrão no Excel em pt-BR.
    saveBlob(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }), `wallet-wise_${r.from}_${r.to}.csv`);
  }
}
