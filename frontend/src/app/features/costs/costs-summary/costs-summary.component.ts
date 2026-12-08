import { Component, inject, ChangeDetectionStrategy } from '@angular/core';
import { CostsService } from '../../../shared/services/costs.service';
import { BrlCurrencyPipe } from '../../../shared/pipes/brl-currency.pipe';

@Component({
  selector: 'app-costs-summary',
  standalone: true,
  imports: [BrlCurrencyPipe],
  templateUrl: './costs-summary.component.html',
  changeDetection: ChangeDetectionStrategy.Eager,
  styleUrl: './costs-summary.component.scss'
})
export class CostsSummaryComponent {
  private costsService = inject(CostsService);

  readonly totalGasto = this.costsService.totalGasto;
  readonly totalLancamentos = this.costsService.totalLancamentos;
}
