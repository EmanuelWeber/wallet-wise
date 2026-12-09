import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, map } from 'rxjs';
import { environment } from '../../../environments/environment';
import type { ApiItem, Summary } from '../../core/api/models';

@Injectable({ providedIn: 'root' })
export class SummaryService {
  private http = inject(HttpClient);

  get(month: string): Observable<Summary> {
    return this.http
      .get<ApiItem<Summary>>(`${environment.apiUrl}/summary`, { params: { month } })
      .pipe(map((res) => res.data));
  }
}
