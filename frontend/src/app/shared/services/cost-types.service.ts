import { Injectable, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { environment } from '../../../environments/environment';

export interface CostType {
  id: number;
  nome: string;
  icon?: string | null;
  ordem?: number | null;
  is_system?: boolean;
}

@Injectable({ providedIn: 'root' })
export class CostTypesService {
  private typesSignal = signal<CostType[]>([]);
  private readonly apiUrl = `${environment.apiUrl}/cost-types`;

  readonly types = this.typesSignal.asReadonly();

  constructor(private http: HttpClient) {
    this.loadTypes();
  }

  loadTypes(): void {
    this.http.get<CostType[]>(this.apiUrl).subscribe({
      next: (list) => this.typesSignal.set(list),
      error: () => this.typesSignal.set([]),
    });
  }

  adicionarTipo(nome: string, icon?: string | null): Observable<CostType> {
    return this.http
      .post<CostType>(this.apiUrl, { nome: nome.trim(), icon: icon ?? null })
      .pipe(
        tap((created) =>
          this.typesSignal.update((list) => [...list, created].sort((a, b) => (a.ordem ?? 999) - (b.ordem ?? 999)))
        )
      );
  }

  atualizarTipo(
    id: number,
    data: { nome?: string; icon?: string | null; ordem?: number | null }
  ): Observable<CostType> {
    return this.http.put<CostType>(`${this.apiUrl}/${id}`, data).pipe(
      tap((updated) =>
        this.typesSignal.update((list) =>
          list.map((t) => (t.id === id ? updated : t)).sort((a, b) => (a.ordem ?? 999) - (b.ordem ?? 999))
        )
      )
    );
  }

  removerTipo(id: number): Observable<void> {
    return this.http.delete<void>(`${this.apiUrl}/${id}`).pipe(
      tap(() => this.typesSignal.update((list) => list.filter((t) => t.id !== id)))
    );
  }
}
