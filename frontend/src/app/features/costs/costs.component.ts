import { Component, ChangeDetectionStrategy } from '@angular/core';
import { CostsSummaryComponent } from './costs-summary/costs-summary.component';
import { CostFormComponent } from './cost-form/cost-form.component';
import { CostsTableComponent } from './costs-table/costs-table.component';

@Component({
  selector: 'app-costs',
  imports: [CostsSummaryComponent, CostFormComponent, CostsTableComponent],
  templateUrl: './costs.component.html',
  changeDetection: ChangeDetectionStrategy.Eager,
  styleUrl: './costs.component.scss'
})
export class CostsComponent {}
