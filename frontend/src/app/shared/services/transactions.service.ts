import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable, map } from 'rxjs';
import { environment } from '../../../environments/environment';
import type { ApiItem, ApiList, Kind, Scope, Transaction, TransactionInput, SpendingTypeChange } from '../../core/api/models';

export interface TransactionFilters {
  kind?: Kind | null;
  category_id?: number | null;
  account_id?: number | null;
  paid?: boolean | null;
}

/** A API manda valores como string ("89.90"); aqui viram number. */
function normalize(t: Transaction): Transaction {
  return { ...t, amount: Number(t.amount) };
}

@Injectable({ providedIn: 'root' })
export class TransactionsService {
  private http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/transactions`;

  list(month: string, filters: TransactionFilters = {}): Observable<Transaction[]> {
    let params = new HttpParams().set('month', month);
    for (const [key, value] of Object.entries(filters)) {
      if (value !== null && value !== undefined && value !== '') {
        params = params.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
      }
    }
    return this.http.get<ApiList<Transaction>>(this.api, { params }).pipe(map((res) => res.data.map(normalize)));
  }

  /** Cria (parcelado/recorrente gera vários); devolve todos os lançamentos criados. */
  create(input: TransactionInput): Observable<Transaction[]> {
    return this.http.post<ApiList<Transaction>>(this.api, input).pipe(map((res) => res.data.map(normalize)));
  }

  update(id: number, input: Partial<TransactionInput>, scope: Scope = 'this'): Observable<Transaction> {
    return this.http
      .patch<ApiItem<Transaction>>(`${this.api}/${id}`, { ...input, scope })
      .pipe(map((res) => normalize(res.data)));
  }

  /** Muda o tipo de gasto (único, recorrente ou parcelado) seguindo as regras do backend. */
  changeType(id: number, body: SpendingTypeChange): Observable<Transaction> {
    return this.http.put<ApiItem<Transaction>>(`${this.api}/${id}/type`, body).pipe(map((res) => normalize(res.data)));
  }

  setPaid(id: number, paid: boolean): Observable<Transaction> {
    return this.update(id, { paid });
  }

  remove(id: number, scope: Scope = 'this'): Observable<void> {
    return this.http.delete<void>(`${this.api}/${id}`, { params: { scope } });
  }
}
