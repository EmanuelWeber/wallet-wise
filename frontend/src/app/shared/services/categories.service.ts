import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { environment } from '../../../environments/environment';
import type { ApiItem, ApiList, Category, Kind } from '../../core/api/models';

export type CategoryInput = Pick<Category, 'name' | 'icon' | 'color'> & { kind?: Kind };

@Injectable({ providedIn: 'root' })
export class CategoriesService {
  private http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/categories`;
  private readonly items = signal<Category[]>([]);
  private loaded = false;

  readonly categories = this.items.asReadonly();
  readonly expense = computed(() => this.items().filter((c) => c.kind === 'expense'));
  readonly income = computed(() => this.items().filter((c) => c.kind === 'income'));

  /** Carrega uma vez (ou de novo com force). */
  load(force = false): void {
    if (this.loaded && !force) return;
    this.loaded = true;
    this.http.get<ApiList<Category>>(this.api).subscribe({
      next: (res) => this.items.set(res.data),
      error: () => (this.loaded = false),
    });
  }

  byId(id: number | null | undefined): Category | undefined {
    return id == null ? undefined : this.items().find((c) => c.id === id);
  }

  create(input: CategoryInput & { kind: Kind }): Observable<ApiItem<Category>> {
    return this.http.post<ApiItem<Category>>(this.api, input).pipe(
      tap((res) => this.items.update((list) => [...list, res.data])),
    );
  }

  update(id: number, input: Partial<CategoryInput>): Observable<ApiItem<Category>> {
    return this.http.patch<ApiItem<Category>>(`${this.api}/${id}`, input).pipe(
      tap((res) => this.items.update((list) => list.map((c) => (c.id === id ? res.data : c)))),
    );
  }

  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/${id}`).pipe(
      tap(() => this.items.update((list) => list.filter((c) => c.id !== id))),
    );
  }

  reset(): void {
    this.items.set([]);
    this.loaded = false;
  }
}
