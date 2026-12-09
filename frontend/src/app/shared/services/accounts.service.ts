import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { environment } from '../../../environments/environment';
import type { Account, AccountTotals, ApiItem, ApiList } from '../../core/api/models';

export type AccountInput = Partial<
  Pick<Account, 'name' | 'type' | 'institution' | 'color' | 'include_in_total' | 'closing_day' | 'due_day' | 'archived'> & {
    initial_balance: number;
    credit_limit: number | null;
  }
>;

@Injectable({ providedIn: 'root' })
export class AccountsService {
  private http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/accounts`;
  /** Inclui as arquivadas; use `active` nos seletores. */
  private readonly items = signal<Account[]>([]);
  private loaded = false;

  private readonly totalsSignal = signal<AccountTotals | null>(null);

  readonly accounts = this.items.asReadonly();
  /** Patrimônio (contas marcadas para entrar no total). */
  readonly totals = this.totalsSignal.asReadonly();
  readonly active = computed(() => this.items().filter((a) => !a.archived));

  load(force = false): void {
    if (this.loaded && !force) return;
    this.loaded = true;
    this.http.get<ApiList<Account> & { meta: { totals: AccountTotals } }>(`${this.api}?include_archived=1`).subscribe({
      next: (res) => {
        this.items.set(res.data);
        this.totalsSignal.set(res.meta.totals);
      },
      error: () => (this.loaded = false),
    });
  }

  /** Recarrega saldos (após lançar, transferir ou pagar fatura). */
  refresh(): void {
    this.load(true);
  }

  byId(id: number | null | undefined): Account | undefined {
    return id == null ? undefined : this.items().find((a) => a.id === id);
  }

  create(input: AccountInput): Observable<ApiItem<Account>> {
    return this.http.post<ApiItem<Account>>(this.api, input).pipe(
      tap(() => this.refresh()),
    );
  }

  update(id: number, input: AccountInput): Observable<ApiItem<Account>> {
    return this.http.patch<ApiItem<Account>>(`${this.api}/${id}`, input).pipe(
      tap(() => this.refresh()),
    );
  }

  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/${id}`).pipe(
      tap(() => this.items.update((list) => list.filter((a) => a.id !== id))),
    );
  }

  reset(): void {
    this.items.set([]);
    this.totalsSignal.set(null);
    this.loaded = false;
  }
}
