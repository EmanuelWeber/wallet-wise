/** Tipos espelhando os recursos da API v1 (backend/app/Http/Resources). */

export type Kind = 'expense' | 'income';
export type AccountType = 'cash' | 'checking' | 'savings' | 'investment' | 'credit_card' | 'other';
export type Frequency = 'weekly' | 'monthly' | 'yearly';
/** Escopo de edição/exclusão para parcelados e recorrentes. */
export type Scope = 'this' | 'future' | 'all';

export interface User {
  id: number;
  name: string;
  email: string;
}

export interface AuthResponse {
  token: string;
  user: User;
}

export interface Category {
  id: number;
  name: string;
  icon: string | null;
  color: string | null;
  kind: Kind;
  sort_order: number;
  is_system: boolean;
}

export interface Account {
  id: number;
  name: string;
  institution: string | null;
  color: string | null;
  type: AccountType;
  /** Valores monetários vêm como texto com 2 casas ("1500.00"). */
  initial_balance: string;
  include_in_total: boolean;
  closing_day: number | null;
  due_day: number | null;
  credit_limit: string | null;
  archived: boolean;
  /** Só na listagem: saldo atual (cartão: negativo = valor devido). */
  balance?: string;
  /** Só na listagem: saldo previsto no fim do mês. */
  projected_balance?: string;
  /** Só na listagem de cartões com limite. */
  available_limit?: string;
}

export interface AccountTotals {
  balance: string;
  projected_balance: string;
  reserved: string;
  card_debt: string;
}

export interface Transfer {
  id: number;
  from_account_id: number;
  to_account_id: number;
  from_account?: Pick<Account, 'id' | 'name' | 'type' | 'color'>;
  to_account?: Pick<Account, 'id' | 'name' | 'type' | 'color'>;
  amount: string;
  date: string;
  description: string | null;
  notes: string | null;
  invoice_month: string | null;
}

export interface TransferInput {
  from_account_id: number;
  to_account_id: number;
  amount: number;
  date: string;
  description: string | null;
  notes: string | null;
}

export type InvoiceStatus = 'empty' | 'open' | 'closed' | 'paid' | 'overdue';

export interface Invoice {
  account_id: number;
  month: string;
  period_start: string;
  period_end: string;
  closing_date: string;
  due_date: string;
  total: string;
  paid_amount: string;
  remaining: string;
  status: InvoiceStatus;
  count: number;
  transactions?: Transaction[];
}

/** GET /invoices?month= — fatura que vence no mês, com o cartão. */
export interface DueInvoice extends Invoice {
  account: { id: number; name: string; color: string | null };
}

export interface InstallmentPlan {
  group: string;
  description: string;
  kind: Kind;
  category: { id: number; name: string; icon: string | null; color: string | null } | null;
  account: { id: number; name: string; type: AccountType } | null;
  installments_total: number;
  installments_paid: number;
  installment_amount: string;
  total_amount: string;
  paid_amount: string;
  remaining_amount: string;
  first_date: string;
  last_date: string;
  next_date: string | null;
  next_number: number | null;
  next_transaction_id: number | null;
  overdue: boolean;
  ends_this_month: boolean;
  status: 'open' | 'finished';
}

export interface InstallmentTotals {
  open_count: number;
  remaining: string;
  this_month: string;
  ending_this_month: number;
}

export type BudgetGroup = 'needs' | 'wants' | 'savings';

export interface PlanningCategory {
  id: number;
  name: string;
  icon: string | null;
  color: string | null;
  is_system: boolean;
  group: BudgetGroup;
  limit: string | null;
  spent: string;
  used_pct: number | null;
  remaining: string | null;
  status: 'none' | 'ok' | 'warning' | 'exceeded';
}

export interface Planning {
  month: string;
  income: string;
  income_basis: 'month' | 'average_3_months' | 'none';
  expense: string;
  settings: { needs_pct: number; wants_pct: number; savings_pct: number; emergency_months: number };
  groups: {
    group: BudgetGroup;
    label: string;
    target_pct: number;
    target_amount: string;
    actual_amount: string;
    actual_pct: number | null;
    status: 'none' | 'ok' | 'off';
  }[];
  categories: PlanningCategory[];
  budget_totals: { limit: string; spent_in_budgeted: string; exceeded: number; warning: number };
  emergency: {
    monthly_cost: string;
    months_with_data: number;
    target_months: number;
    target: string;
    current: string;
    progress_pct: number | null;
    months_covered: number | null;
    missing: string;
  };
}

export type InsightSeverity = 'alert' | 'warning' | 'info' | 'good';

export interface Insight {
  id: string;
  severity: InsightSeverity;
  icon: string;
  title: string;
  message: string;
  action: { label: string; route: string } | null;
}

export interface AssistantReport {
  month: string;
  greeting: string;
  headline: string;
  insights: Insight[];
  answers: Record<'status' | 'save' | 'daily' | 'reserve' | 'biggest' | 'rule', string>;
  categories: { name: string; spent: string; average: string | null }[];
}

export type SpendingType = 'single' | 'recurring' | 'installments';

/** PUT /transactions/{id}/type */
export interface SpendingTypeChange {
  type: SpendingType;
  installments?: number;
  current?: number;
  amount_is?: 'installment' | 'total';
  frequency?: Frequency;
  end_date?: string | null;
}

/** Resultado da importação. */
export interface ImportResult {
  transactions: number;
  transfers: number;
  categories_created: number;
  recurring: number;
  installment_plans: number;
}

export interface ImportRow {
  line: number;
  date: string | null;
  description: string;
  amount: number | null;
  kind: Kind | 'transfer' | null;
  category_id: number | null;
  category_name: string | null;
  account_id: number | null;
  account_name: string | null;
  to_account_id: number | null;
  to_account_name: string | null;
  paid: boolean | null;
  notes: string | null;
  /** Único, recorrente (conta fixa mensal) ou parcelado. */
  spending_type: SpendingType;
  installment_current: number | null;
  installment_total: number | null;
  errors: string[];
  warnings: string[];
  duplicate: boolean;
  /** Identificador do lançamento no banco (FITID do OFX). */
  external_id: string | null;
  /** Sugestão de deixar desmarcada (ex.: pagamento de fatura no extrato do cartão). */
  suggest_skip: boolean;
}

export interface ImportPreview {
  /** Planilha (XLSX/CSV) ou extrato OFX do banco. */
  source: { type: 'spreadsheet' | 'ofx'; bank: string | null; account_name: string | null };
  rows: ImportRow[];
  summary: {
    total: number;
    valid: number;
    with_errors: number;
    duplicates: number;
    income: string;
    expense: string;
    transfers: number;
    recurring: number;
    installment_plans: number;
  };
  unknown_categories: { name: string; kind: Kind }[];
}

export interface Transaction {
  id: number;
  kind: Kind;
  description: string;
  /** Convertido de string para number no service. */
  amount: number;
  date: string; // YYYY-MM-DD
  paid: boolean;
  notes: string | null;
  /** Gasto feito para outra pessoa: não conta nos seus totais. */
  third_party: boolean;
  third_party_name: string | null;
  /** A pessoa já devolveu o valor. */
  reimbursed: boolean;
  category_id: number | null;
  account_id: number | null;
  category?: Category | null;
  account?: Account | null;
  recurrence_id: number | null;
  installment: { group: string; number: number; total: number } | null;
}

export interface TransactionInput {
  kind: Kind;
  description: string;
  amount: number;
  date: string;
  category_id: number | null;
  account_id: number | null;
  paid: boolean;
  notes: string | null;
  third_party?: boolean;
  third_party_name?: string | null;
  reimbursed?: boolean;
  installments?: number;
  repeat?: { frequency: Frequency; end_date: string | null };
}

export interface Recurrence {
  id: number;
  kind: Kind;
  description: string;
  amount: number;
  frequency: Frequency;
  start_date: string;
  end_date: string | null;
  category_id: number | null;
  account_id: number | null;
  category?: Category | null;
  account?: Account | null;
}

export interface Summary {
  month: string;
  income: { total: string; received: string; pending: string };
  expense: { total: string; paid: string; pending: string };
  balance: string;
  count: number;
  by_category: { category_id: number | null; name: string; icon: string | null; color: string | null; total: string }[];
  by_account: { account_id: number | null; name: string; income: string; expense: string }[];
  /** Gastos de terceiros do mês (fora dos totais acima). */
  third_party: { total: string; pending: string; people: { name: string; total: string; pending: string; count: number }[] };
}

export interface CategoryRef {
  category_id: number | null;
  name: string;
  icon: string | null;
  color: string | null;
}

/** GET /reports/distribution */
export interface DistributionReport {
  kind: Kind;
  from: string;
  to: string;
  months: number;
  total: string;
  monthly_average: string;
  previous_total: string;
  /** Variação % contra o período anterior de mesmo tamanho (null se não havia base). */
  change: number | null;
  by_category: (CategoryRef & {
    total: string;
    count: number;
    share: number;
    monthly_average: string;
    previous_total: string;
    change: number | null;
  })[];
  by_account: { account_id: number | null; name: string; total: string; count: number; share: number }[];
  top: {
    id: number;
    description: string;
    amount: string;
    date: string;
    category: { id: number; name: string; icon: string | null; color: string | null } | null;
  }[];
}

export interface OverviewMonth {
  month: string;
  income: string;
  expense: string;
  expense_paid: string;
  balance: string;
  cumulative: string;
  savings_rate: number | null;
}

export interface OverviewCategoryRow extends CategoryRef {
  values: string[];
  total: string;
  monthly_average: string;
}

/** GET /reports/overview */
export interface OverviewReport {
  from: string;
  to: string;
  months: string[];
  totals: {
    income: string;
    expense: string;
    balance: string;
    monthly_income: string;
    monthly_expense: string;
    savings_rate: number | null;
    count: number;
  };
  series: OverviewMonth[];
  categories: Record<Kind, OverviewCategoryRow[]>;
}

export interface ApiList<T> {
  data: T[];
}

export interface ApiItem<T> {
  data: T;
}

/** Corpo de erro de validação (422) do Laravel. */
export interface ValidationErrorBody {
  message: string;
  errors: Record<string, string[]>;
}

export const ACCOUNT_TYPE_LABELS: Record<AccountType, string> = {
  cash: 'Dinheiro',
  checking: 'Conta corrente',
  savings: 'Poupança',
  investment: 'Cofrinho / investimento',
  credit_card: 'Cartão de crédito',
  other: 'Outra',
};

export const ACCOUNT_TYPE_ICONS: Record<AccountType, string> = {
  cash: 'banknote',
  checking: 'landmark',
  savings: 'piggy-bank',
  investment: 'trending-up',
  credit_card: 'credit-card',
  other: 'wallet',
};

export const FREQUENCY_LABELS: Record<Frequency, string> = {
  weekly: 'Semanal',
  monthly: 'Mensal',
  yearly: 'Anual',
};

export const BUDGET_GROUP_LABELS: Record<BudgetGroup, string> = {
  needs: 'Necessidades',
  wants: 'Desejos',
  savings: 'Poupança',
};

export const INVOICE_STATUS_LABELS: Record<InvoiceStatus, string> = {
  empty: 'Sem compras',
  open: 'Aberta',
  closed: 'Fechada',
  paid: 'Paga',
  overdue: 'Atrasada',
};
