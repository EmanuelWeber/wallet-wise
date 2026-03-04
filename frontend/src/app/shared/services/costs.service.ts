import { Injectable, signal, computed } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { environment } from '../../../environments/environment';
import type { CostType } from './cost-types.service';

export interface Cost {
  id?: number;
  nome: string;
  valor: number;
  cost_type_id?: number | null;
  cost_type?: CostType | null;
}

@Injectable({ providedIn: 'root' })
export class CostsService {
  private costsSignal = signal<Cost[]>([]);
  private readonly apiUrl = `${environment.apiUrl}/costs`;

  readonly costs = this.costsSignal.asReadonly();
  readonly totalGasto = computed(() =>
    this.costsSignal().reduce((acc, c) => acc + Number(c.valor), 0)
  );
  readonly totalLancamentos = computed(() => this.costsSignal().length);

  constructor(private http: HttpClient) {
    this.loadCosts();
  }

  private loadCosts(): void {
    this.http.get<Cost[]>(this.apiUrl).subscribe({
      next: (list) =>
        this.costsSignal.set(
          list.map((c) => ({ ...c, valor: Number(c.valor) }))
        ),
      error: () => this.costsSignal.set([]),
    });
  }

  adicionar(custo: Cost): void {
    const payload: Record<string, unknown> = { nome: custo.nome, valor: custo.valor };
    if (custo.cost_type_id != null) payload['cost_type_id'] = custo.cost_type_id;
    this.http.post<Cost>(this.apiUrl, payload).subscribe({
      next: (saved) =>
        this.costsSignal.update((list) => [{ ...saved, valor: Number(saved.valor) }, ...list]),
      error: () => {},
    });
  }

  remover(id: number): void {
    this.http.delete(`${this.apiUrl}/${id}`).subscribe({
      next: () =>
        this.costsSignal.update((list) => list.filter((c) => c.id !== id)),
      error: () => {},
    });
  }
}
