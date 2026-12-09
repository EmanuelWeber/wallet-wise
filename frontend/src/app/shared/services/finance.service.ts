import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, map } from 'rxjs';
import { environment } from '../../../environments/environment';
import type {
  ApiItem,
  ApiList,
  AssistantReport,
  BudgetGroup,
  ImportPreview,
  ImportResult,
  ImportRow,
  InstallmentPlan,
  InstallmentTotals,
  DueInvoice,
  Invoice,
  Planning,
  Transaction,
  Transfer,
  TransferInput,
} from '../../core/api/models';

/** Endpoints de transferências, faturas, parcelamentos, planejamento, assistente e importação. */
@Injectable({ providedIn: 'root' })
export class FinanceService {
  private http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  // -- transferências
  transfers(month: string, accountId?: number | null): Observable<Transfer[]> {
    const params: Record<string, string> = { month };
    if (accountId) params['account_id'] = String(accountId);
    return this.http.get<ApiList<Transfer>>(`${this.api}/transfers`, { params }).pipe(map((r) => r.data));
  }

  createTransfer(input: TransferInput): Observable<Transfer> {
    return this.http.post<ApiItem<Transfer>>(`${this.api}/transfers`, input).pipe(map((r) => r.data));
  }

  updateTransfer(id: number, input: Partial<TransferInput>): Observable<Transfer> {
    return this.http.patch<ApiItem<Transfer>>(`${this.api}/transfers/${id}`, input).pipe(map((r) => r.data));
  }

  deleteTransfer(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/transfers/${id}`);
  }

  // -- faturas
  invoices(accountId: number): Observable<{ data: Invoice[]; meta: { current: string } }> {
    return this.http.get<{ data: Invoice[]; meta: { current: string } }>(`${this.api}/accounts/${accountId}/invoices`);
  }

  /** Faturas de todos os cartões que vencem no mês. */
  dueInvoices(month: string): Observable<DueInvoice[]> {
    return this.http.get<{ data: DueInvoice[] }>(`${this.api}/invoices`, { params: { month } }).pipe(map((r) => r.data));
  }

  invoice(accountId: number, month: string): Observable<Invoice> {
    return this.http.get<ApiItem<Invoice & { transactions: (Omit<Transaction, 'amount'> & { amount: string })[] }>>(`${this.api}/accounts/${accountId}/invoices/${month}`).pipe(
      map((r) => ({ ...r.data, transactions: r.data.transactions.map((t) => ({ ...t, amount: Number(t.amount) })) })),
    );
  }

  payInvoice(accountId: number, month: string, body: { from_account_id: number; amount?: number | null; date?: string }): Observable<Invoice> {
    return this.http.post<ApiItem<Invoice>>(`${this.api}/accounts/${accountId}/invoices/${month}/pay`, body).pipe(map((r) => r.data));
  }

  // -- parcelamentos
  installments(status: 'open' | 'finished' | 'all' = 'open'): Observable<{ data: InstallmentPlan[]; meta: { totals: InstallmentTotals } }> {
    return this.http.get<{ data: InstallmentPlan[]; meta: { totals: InstallmentTotals } }>(`${this.api}/installments`, { params: { status } });
  }

  settleInstallments(group: string): Observable<{ data: { updated: number } }> {
    return this.http.post<{ data: { updated: number } }>(`${this.api}/installments/${group}/settle`, {});
  }

  // -- planejamento
  planning(month: string): Observable<Planning> {
    return this.http.get<ApiItem<Planning>>(`${this.api}/planning`, { params: { month } }).pipe(map((r) => r.data));
  }

  updatePlanningSettings(month: string, settings: Planning['settings']): Observable<Planning> {
    return this.http.put<ApiItem<Planning>>(`${this.api}/planning/settings`, settings, { params: { month } }).pipe(map((r) => r.data));
  }

  updateBudget(month: string, categoryId: number, body: { limit?: number | null; group?: BudgetGroup | null }): Observable<Planning> {
    return this.http.put<ApiItem<Planning>>(`${this.api}/budgets/${categoryId}`, body, { params: { month } }).pipe(map((r) => r.data));
  }

  // -- assistente
  assistant(month: string): Observable<AssistantReport> {
    return this.http.get<ApiItem<AssistantReport>>(`${this.api}/assistant`, { params: { month } }).pipe(map((r) => r.data));
  }

  // -- importação
  downloadTemplate(format: 'xlsx' | 'csv'): Observable<Blob> {
    return this.http.get(`${this.api}/imports/template`, { params: { format }, responseType: 'blob' });
  }

  previewImport(file: File, defaultAccountId: number | null): Observable<ImportPreview> {
    const form = new FormData();
    form.append('file', file);
    if (defaultAccountId) form.append('default_account_id', String(defaultAccountId));
    return this.http.post<ApiItem<ImportPreview>>(`${this.api}/imports/preview`, form).pipe(map((r) => r.data));
  }

  commitImport(rows: ImportRow[], createCategories: boolean): Observable<ImportResult> {
    const body = {
      create_categories: createCategories,
      rows: rows.map((r) => ({
        kind: r.kind,
        date: r.date,
        description: r.description,
        amount: r.amount,
        account_id: r.account_id,
        to_account_id: r.to_account_id,
        category_id: r.category_id,
        category_name: r.category_id ? null : r.category_name,
        paid: r.paid,
        notes: r.notes,
        spending_type: r.spending_type,
        installment_current: r.installment_current,
        installment_total: r.installment_total,
      })),
    };
    return this.http
      .post<ApiItem<ImportResult>>(`${this.api}/imports/commit`, body)
      .pipe(map((r) => r.data));
  }
}
