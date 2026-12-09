import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { LucideDynamicIcon } from '@lucide/angular';
import { MonthService } from '../services/month.service';

@Component({
  selector: 'app-month-picker',
  imports: [LucideDynamicIcon],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="month-picker">
      <button type="button" class="icon-btn" (click)="month.shift(-1)" aria-label="Mês anterior">
        <svg lucideIcon="chevron-left" size="20"></svg>
      </button>
      <span class="month-picker__label">{{ month.label() }}</span>
      <button type="button" class="icon-btn" (click)="month.shift(1)" aria-label="Próximo mês">
        <svg lucideIcon="chevron-right" size="20"></svg>
      </button>
      @if (!month.isCurrent()) {
        <button type="button" class="btn btn--ghost btn--sm" (click)="month.goToToday()">Hoje</button>
      }
    </div>
  `,
  styles: `
    .month-picker {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      padding: 0.25rem;
      background: var(--c-surface);
      border: 1px solid var(--c-border);
      border-radius: var(--radius);
    }
    .month-picker__label {
      min-width: 9.5rem;
      text-align: center;
      font-weight: 600;
    }
  `,
})
export class MonthPickerComponent {
  readonly month = inject(MonthService);
}
