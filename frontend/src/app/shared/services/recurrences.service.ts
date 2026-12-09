import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, map } from 'rxjs';
import { environment } from '../../../environments/environment';
import type { ApiItem, ApiList, Recurrence } from '../../core/api/models';

export type RecurrenceUpdate = Partial<Pick<Recurrence, 'description' | 'amount' | 'category_id' | 'account_id' | 'end_date'>>;

function normalize(r: Recurrence): Recurrence {
  return { ...r, amount: Number(r.amount) };
}

@Injectable({ providedIn: 'root' })
export class RecurrencesService {
  private http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/recurrences`;

  list(activeOnly: boolean): Observable<Recurrence[]> {
    return this.http
      .get<ApiList<Recurrence>>(this.api, { params: activeOnly ? { active: '1' } : {} })
      .pipe(map((res) => res.data.map(normalize)));
  }

  update(id: number, input: RecurrenceUpdate): Observable<Recurrence> {
    return this.http.patch<ApiItem<Recurrence>>(`${this.api}/${id}`, input).pipe(map((res) => normalize(res.data)));
  }

  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/${id}`);
  }
}
