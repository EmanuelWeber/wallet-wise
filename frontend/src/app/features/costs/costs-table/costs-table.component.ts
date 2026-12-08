import { Component, inject, ChangeDetectionStrategy } from '@angular/core';
import { CostsService } from '../../../shared/services/costs.service';
import { BrlCurrencyPipe } from '../../../shared/pipes/brl-currency.pipe';
import type { Cost } from '../../../shared/services/costs.service';
import { LucideDynamicIcon } from '@lucide/angular';

@Component({
  selector: 'app-costs-table',
  standalone: true,
  imports: [BrlCurrencyPipe, LucideDynamicIcon],
  templateUrl: './costs-table.component.html',
  changeDetection: ChangeDetectionStrategy.Eager,
  styleUrl: './costs-table.component.scss'
})
export class CostsTableComponent {
  private costsService = inject(CostsService);

  readonly costs = this.costsService.costs;

  getCategoryIconSlug(custo: Cost): string {
    return custo.cost_type?.icon ?? 'tag';
  }

  remover(id: number): void {
    this.costsService.remover(id);
  }
}
