import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, map } from 'rxjs';
import { environment } from '../../../environments/environment';
import type { ApiItem, DistributionReport, Kind, OverviewReport } from '../../core/api/models';

export interface Period {
  from: string;
  to: string;
}

@Injectable({ providedIn: 'root' })
export class ReportsService {
  private http = inject(HttpClient);

  distribution(period: Period, kind: Kind): Observable<DistributionReport> {
    return this.http
      .get<ApiItem<DistributionReport>>(`${environment.apiUrl}/reports/distribution`, { params: { ...period, kind } })
      .pipe(map((res) => res.data));
  }

  overview(period: Period): Observable<OverviewReport> {
    return this.http
      .get<ApiItem<OverviewReport>>(`${environment.apiUrl}/reports/overview`, { params: { ...period } })
      .pipe(map((res) => res.data));
  }
}
