import { Routes } from '@angular/router';
import { authGuard, guestGuard } from './core/auth/auth.guards';

export const routes: Routes = [
  {
    path: 'login',
    canActivate: [guestGuard],
    data: { mode: 'login' },
    title: 'Entrar · Wallet Wise',
    loadComponent: () => import('./features/auth/auth-page.component').then((m) => m.AuthPageComponent),
  },
  {
    path: 'register',
    canActivate: [guestGuard],
    data: { mode: 'register' },
    title: 'Criar conta · Wallet Wise',
    loadComponent: () => import('./features/auth/auth-page.component').then((m) => m.AuthPageComponent),
  },
  {
    path: 'forgot-password',
    canActivate: [guestGuard],
    data: { mode: 'forgot' },
    title: 'Esqueci minha senha · Wallet Wise',
    loadComponent: () => import('./features/auth/password-reset.component').then((m) => m.PasswordResetComponent),
  },
  {
    // link enviado por e-mail (sem guard: quem está logado em outro usuário também pode redefinir)
    path: 'reset-password',
    data: { mode: 'reset' },
    title: 'Nova senha · Wallet Wise',
    loadComponent: () => import('./features/auth/password-reset.component').then((m) => m.PasswordResetComponent),
  },
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./shared/layout/layout.component').then((m) => m.LayoutComponent),
    children: [
      {
        path: '',
        title: 'Início · Wallet Wise',
        loadComponent: () => import('./features/dashboard/dashboard.component').then((m) => m.DashboardComponent),
      },
      {
        path: 'transactions',
        title: 'Lançamentos · Wallet Wise',
        loadComponent: () => import('./features/transactions/transactions.component').then((m) => m.TransactionsComponent),
      },
      {
        path: 'distribution',
        title: 'Distribuição · Wallet Wise',
        loadComponent: () => import('./features/distribution/distribution.component').then((m) => m.DistributionComponent),
      },
      {
        path: 'reports',
        title: 'Relatórios · Wallet Wise',
        loadComponent: () => import('./features/reports/reports.component').then((m) => m.ReportsComponent),
      },
      {
        path: 'recurrences',
        title: 'Recorrentes · Wallet Wise',
        loadComponent: () => import('./features/recurrences/recurrences.component').then((m) => m.RecurrencesComponent),
      },
      {
        path: 'categories',
        title: 'Categorias · Wallet Wise',
        loadComponent: () => import('./features/categories/categories.component').then((m) => m.CategoriesComponent),
      },
      {
        path: 'accounts',
        title: 'Contas · Wallet Wise',
        loadComponent: () => import('./features/accounts/accounts.component').then((m) => m.AccountsComponent),
      },
      {
        path: 'accounts/:id/invoices',
        title: 'Faturas · Wallet Wise',
        loadComponent: () => import('./features/accounts/invoices/invoices.component').then((m) => m.InvoicesComponent),
      },
      {
        path: 'installments',
        title: 'Parcelamentos · Wallet Wise',
        loadComponent: () => import('./features/installments/installments.component').then((m) => m.InstallmentsComponent),
      },
      {
        path: 'planning',
        title: 'Planejamento · Wallet Wise',
        loadComponent: () => import('./features/planning/planning.component').then((m) => m.PlanningComponent),
      },
      {
        path: 'assistant',
        title: 'Assistente Wise · Wallet Wise',
        loadComponent: () => import('./features/assistant/assistant.component').then((m) => m.AssistantComponent),
      },
      {
        path: 'import',
        title: 'Importar planilha · Wallet Wise',
        loadComponent: () => import('./features/import/import.component').then((m) => m.ImportComponent),
      },
      {
        path: 'settings',
        title: 'Minha conta · Wallet Wise',
        loadComponent: () => import('./features/settings/settings.component').then((m) => m.SettingsComponent),
      },
      {
        path: 'more',
        title: 'Mais · Wallet Wise',
        loadComponent: () => import('./features/more/more.component').then((m) => m.MoreComponent),
      },
    ],
  },
  { path: 'costs', redirectTo: 'transactions' },
  { path: '**', redirectTo: '' },
];
