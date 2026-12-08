import { Component, inject, ChangeDetectionStrategy } from '@angular/core';
import { FormsModule } from '@angular/forms';
import type { Cost } from '../../../shared/services/costs.service';
import { CostsService } from '../../../shared/services/costs.service';
import { BrlInputDirective } from '../../../shared/directives/brl-input.directive';
import { CostTypeSelectComponent } from '../cost-type-select/cost-type-select.component';

interface CostFormModel {
  nome: string;
  valor: number;
  cost_type_id: number | null;
}

@Component({
  selector: 'app-cost-form',
  standalone: true,
  imports: [FormsModule, BrlInputDirective, CostTypeSelectComponent],
  templateUrl: './cost-form.component.html',
  changeDetection: ChangeDetectionStrategy.Eager,
  styleUrl: './cost-form.component.scss'
})
export class CostFormComponent {
  private costsService = inject(CostsService);

  model: CostFormModel = {
    nome: '',
    valor: 0,
    cost_type_id: null
  };

  submit(): void {
    const nome = this.model.nome?.trim();
    if (!nome) return;
    this.costsService.adicionar({
      nome,
      valor: Number(this.model.valor) || 0,
      cost_type_id: this.model.cost_type_id ?? undefined
    });
    this.model = { nome: '', valor: 0, cost_type_id: null };
  }
}
