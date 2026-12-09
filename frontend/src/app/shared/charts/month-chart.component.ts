import { ChangeDetectionStrategy, Component, DestroyRef, ElementRef, afterNextRender, computed, inject, input, signal } from '@angular/core';
import { BrlCurrencyPipe } from '../pipes/brl-currency.pipe';
import { shortMonthLabel } from '../services/month.service';

export interface ChartSeries {
  key: string;
  label: string;
  /** Cor da série (validada para daltonismo: ver styles.scss `--chart-*`). */
  color: string;
  values: number[];
}

const H = 240;
const PAD = { top: 12, right: 12, bottom: 28, left: 64 };
const PLOT_H = H - PAD.top - PAD.bottom;

/** Passo "redondo" (1, 2, 2,5, 5 × 10^n) para ~4 divisões. */
function niceStep(span: number): number {
  if (span <= 0) return 1;
  const raw = span / 4;
  const pow = 10 ** Math.floor(Math.log10(raw));
  return ([1, 2, 2.5, 5, 10].find((m) => m * pow >= raw) ?? 10) * pow;
}

/** "R$ 1,5 mil", "R$ 800", "−R$ 2 mil" */
export function compactBrl(value: number): string {
  const sign = value < 0 ? '−' : '';
  const abs = Math.abs(value);
  if (abs >= 1_000_000) return `${sign}R$ ${(abs / 1_000_000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mi`;
  if (abs >= 1_000) return `${sign}R$ ${(abs / 1_000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mil`;
  return `${sign}R$ ${Math.round(abs)}`;
}

/**
 * Gráfico mensal em SVG puro: barras agrupadas (`mode="bars"`) ou linhas (`mode="line"`),
 * um único eixo em R$, grade discreta, legenda (2+ séries) e tooltip ao passar o mouse.
 */
@Component({
  selector: 'app-month-chart',
  imports: [BrlCurrencyPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (series().length > 1) {
      <ul class="chart-legend">
        @for (s of series(); track s.key) {
          <li><span class="chart-legend__swatch" [style.background]="s.color"></span>{{ s.label }}</li>
        }
      </ul>
    }
    <div class="chart" (mouseleave)="hover.set(null)">
      <svg [attr.width]="W()" [attr.height]="H" [attr.viewBox]="'0 0 ' + W() + ' ' + H" role="img" [attr.aria-label]="ariaLabel()" preserveAspectRatio="xMidYMid meet">
        @for (t of scale().ticks; track t) {
          <line class="chart__grid" [class.chart__grid--zero]="t === 0"
                [attr.x1]="PAD.left" [attr.x2]="W() - PAD.right" [attr.y1]="y(t)" [attr.y2]="y(t)" />
          <text class="chart__tick" [attr.x]="PAD.left - 8" [attr.y]="y(t)" text-anchor="end" dominant-baseline="middle">{{ compact(t) }}</text>
        }
        @for (m of months(); track m; let i = $index) {
          @if (showLabel(i)) {
            <text class="chart__tick" [attr.x]="cx(i)" [attr.y]="H - 8" text-anchor="middle">{{ label(m) }}</text>
          }
        }

        @if (hover() !== null) {
          @if (mode() === 'bars') {
            <rect class="chart__band" [attr.x]="PAD.left + hover()! * groupW()" [attr.y]="PAD.top" [attr.width]="groupW()" [attr.height]="PLOT_H" />
          } @else {
            <line class="chart__crosshair" [attr.x1]="cx(hover()!)" [attr.x2]="cx(hover()!)" [attr.y1]="PAD.top" [attr.y2]="PAD.top + PLOT_H" />
          }
        }

        @if (mode() === 'bars') {
          @for (b of bars(); track b.id) {
            <path [attr.d]="b.d" [attr.fill]="b.color" />
          }
        } @else {
          @for (l of lines(); track l.key) {
            <path class="chart__line" [attr.d]="l.d" [attr.stroke]="l.color" />
            @if (hover() !== null) {
              <circle class="chart__dot" [attr.cx]="cx(hover()!)" [attr.cy]="y(l.values[hover()!])" r="4.5" [attr.fill]="l.color" />
            }
          }
        }

        @for (m of months(); track m; let i = $index) {
          <rect class="chart__hit" [attr.x]="PAD.left + i * groupW()" [attr.y]="0" [attr.width]="groupW()" [attr.height]="H"
                (mouseenter)="hover.set(i)" (click)="hover.set(i)" />
        }
      </svg>

      @if (hover() !== null) {
        @let i = hover()!;
        <div class="chart__tooltip" [style.left.px]="cx(i)" [class.chart__tooltip--left]="cx(i) > W() * 0.6">
          <strong>{{ label(months()[i]) }}</strong>
          @for (s of series(); track s.key) {
            <span class="chart__tooltip-row">
              <span class="chart-legend__swatch" [style.background]="s.color"></span>
              {{ s.label }} <b>{{ s.values[i] | brlCurrency }}</b>
            </span>
          }
        </div>
      }
    </div>
  `,
  styles: `
    :host { display: block; }
    .chart { position: relative; }
    svg { display: block; overflow: visible; }
    .chart__grid { stroke: var(--c-border); stroke-width: 1; }
    .chart__grid--zero { stroke: var(--c-border-strong); }
    .chart__tick { font-size: 11px; fill: var(--c-text-muted); font-variant-numeric: tabular-nums; }
    .chart__band { fill: var(--c-primary-soft); opacity: 0.5; }
    .chart__crosshair { stroke: var(--c-border-strong); stroke-width: 1; stroke-dasharray: 3 3; }
    .chart__line { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
    .chart__dot { stroke: var(--c-surface); stroke-width: 2; }
    .chart__hit { fill: transparent; cursor: crosshair; }
    .chart__tooltip {
      position: absolute; top: 0; transform: translateX(12px); pointer-events: none;
      display: flex; flex-direction: column; gap: 0.2rem; min-width: 12rem; width: max-content;
      padding: 0.5rem 0.65rem; border-radius: var(--radius-sm);
      background: var(--c-surface); border: 1px solid var(--c-border); box-shadow: var(--shadow-lg);
      font-size: 0.8125rem; color: var(--c-text);
    }
    .chart__tooltip--left { transform: translateX(calc(-100% - 12px)); }
    .chart__tooltip-row { display: flex; align-items: center; gap: 0.4rem; white-space: nowrap; }
    .chart__tooltip-row b { margin-left: auto; padding-left: 0.75rem; font-variant-numeric: tabular-nums; }
    .chart-legend { list-style: none; display: flex; flex-wrap: wrap; gap: 0.35rem 1rem; margin-bottom: 0.5rem; font-size: 0.8125rem; color: var(--c-text-muted); }
    .chart-legend li { display: inline-flex; align-items: center; gap: 0.4rem; }
    .chart-legend__swatch { display: inline-block; width: 0.7rem; height: 0.7rem; border-radius: 3px; flex: none; }
  `,
})
export class MonthChartComponent {
  readonly months = input.required<string[]>();
  readonly series = input.required<ChartSeries[]>();
  readonly mode = input<'bars' | 'line'>('bars');
  readonly ariaLabel = input('Gráfico mensal');

  readonly hover = signal<number | null>(null);

  /** Largura real do container: o SVG é desenhado em pixels 1:1 para o texto não encolher. */
  readonly W = signal(640);
  protected readonly H = H;
  protected readonly PAD = PAD;
  protected readonly PLOT_H = PLOT_H;

  readonly groupW = computed(() => (this.W() - PAD.left - PAD.right) / Math.max(1, this.months().length));

  constructor() {
    const host = inject(ElementRef).nativeElement as HTMLElement;
    const destroyRef = inject(DestroyRef);
    afterNextRender(() => {
      const ro = new ResizeObserver(([entry]) => this.W.set(Math.max(280, Math.floor(entry.contentRect.width))));
      ro.observe(host);
      destroyRef.onDestroy(() => ro.disconnect());
    });
  }

  readonly scale = computed(() => {
    const all = this.series().flatMap((s) => s.values);
    const lo0 = Math.min(0, ...all);
    const hi0 = Math.max(0, ...all);
    const step = niceStep(hi0 - lo0 || 1);
    const lo = Math.floor(lo0 / step) * step;
    const hi = Math.max(step, Math.ceil(hi0 / step) * step);
    const ticks: number[] = [];
    for (let t = lo; t <= hi + step / 2; t += step) ticks.push(Math.round(t * 100) / 100);
    return { lo, hi, ticks };
  });

  readonly bars = computed(() => {
    const series = this.series();
    const gw = this.groupW();
    const gap = 2;
    const barW = Math.min(28, (gw * 0.72 - gap * (series.length - 1)) / Math.max(1, series.length));
    const groupInner = barW * series.length + gap * (series.length - 1);
    const base = this.y(0);
    return this.months().flatMap((_, i) =>
      series.map((s, k) => {
        const x = PAD.left + i * gw + (gw - groupInner) / 2 + k * (barW + gap);
        const v = s.values[i] ?? 0;
        return { id: `${s.key}-${i}`, color: s.color, d: this.barPath(x, barW, base, this.y(v)) };
      }),
    );
  });

  readonly lines = computed(() =>
    this.series().map((s) => ({
      key: s.key,
      color: s.color,
      values: s.values,
      d: s.values.map((v, i) => `${i === 0 ? 'M' : 'L'}${this.cx(i).toFixed(1)},${this.y(v).toFixed(1)}`).join(' '),
    })),
  );

  y(value: number): number {
    const { lo, hi } = this.scale();
    return PAD.top + PLOT_H - ((value - lo) / (hi - lo || 1)) * PLOT_H;
  }

  cx(i: number): number {
    return PAD.left + (i + 0.5) * this.groupW();
  }

  /** Com muitos meses, rotula só alguns para não encavalar. */
  showLabel(i: number): boolean {
    const n = this.months().length;
    const every = Math.max(1, Math.ceil(44 / this.groupW()));
    return (n - 1 - i) % every === 0;
  }

  label(month: string): string {
    return shortMonthLabel(month);
  }

  compact(value: number): string {
    return compactBrl(value);
  }

  /** Barra com cantos de 4px só na ponta de dados (ancorada na linha de base). */
  private barPath(x: number, w: number, base: number, top: number): string {
    const h = Math.abs(base - top);
    if (h < 0.5) return '';
    const r = Math.min(4, w / 2, h);
    if (top <= base) {
      return `M${x},${base} V${top + r} Q${x},${top} ${x + r},${top} H${x + w - r} Q${x + w},${top} ${x + w},${top + r} V${base} Z`;
    }
    return `M${x},${base} V${top - r} Q${x},${top} ${x + r},${top} H${x + w - r} Q${x + w},${top} ${x + w},${top - r} V${base} Z`;
  }
}
