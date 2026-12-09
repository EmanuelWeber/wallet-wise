import { ChangeDetectionStrategy, Component, computed, inject, input, model } from '@angular/core';
import { MonthService, addMonths, shortMonthLabel } from '../services/month.service';
import { MonthPickerComponent } from './month-picker.component';
import type { Period } from '../services/reports.service';

/** Período de N meses terminando no mês selecionado (compartilhado via MonthService). */
export function periodEndingAt(to: string, months: number): Period {
  return { from: addMonths(to, -(months - 1)), to };
}

@Component({
  selector: 'app-period-picker',
  imports: [MonthPickerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="period-picker">
      <div class="segmented" role="group" aria-label="Tamanho do período">
        @for (o of options(); track o) {
          <button type="button" class="segmented__option" [class.segmented__option--active]="length() === o"
                  [attr.aria-pressed]="length() === o" (click)="length.set(o)">
            {{ o === 1 ? 'Mês' : o + 'm' }}
          </button>
        }
      </div>
      <app-month-picker />
    </div>
    @if (length() > 1) {
      <p class="period-picker__range">{{ rangeLabel() }}</p>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; align-items: flex-end; gap: 0.3rem; }
    .period-picker { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0.5rem; }
    .period-picker__range { font-size: 0.8125rem; color: var(--c-text-muted); }
    @media (max-width: 720px) { :host { align-items: stretch; } .period-picker { justify-content: flex-start; } }
  `,
})
export class PeriodPickerComponent {
  readonly month = inject(MonthService);
  readonly options = input<number[]>([1, 3, 6, 12]);
  /** Quantidade de meses do período. */
  readonly length = model(1);

  readonly period = computed(() => periodEndingAt(this.month.month(), this.length()));
  readonly rangeLabel = computed(() => {
    const p = this.period();
    return `${shortMonthLabel(p.from)} – ${shortMonthLabel(p.to)}`;
  });
}
