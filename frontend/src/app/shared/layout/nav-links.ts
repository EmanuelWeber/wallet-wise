export interface NavLink {
  path: string;
  label: string;
  icon: string;
  exact?: boolean;
  description?: string;
}

/** Links principais: barra superior (desktop) e barra inferior (celular). */
export const PRIMARY_LINKS: NavLink[] = [
  { path: '/', label: 'Início', icon: 'layout-dashboard', exact: true },
  { path: '/transactions', label: 'Lançamentos', icon: 'list' },
  { path: '/accounts', label: 'Contas', icon: 'wallet' },
  { path: '/planning', label: 'Planejamento', icon: 'target' },
];

/** Demais telas: menu "Mais". */
export const MORE_LINKS: NavLink[] = [
  { path: '/assistant', label: 'Assistente Wise', icon: 'sparkles', description: 'Dicas e respostas sobre o seu mês' },
  { path: '/reports', label: 'Relatórios', icon: 'chart-column', description: 'Receitas, despesas e saldo mês a mês' },
  { path: '/distribution', label: 'Distribuição', icon: 'chart-pie', description: 'Para onde vai o seu dinheiro' },
  { path: '/installments', label: 'Parcelamentos', icon: 'layers', description: 'Compras parceladas em aberto' },
  { path: '/recurrences', label: 'Recorrentes', icon: 'repeat', description: 'Contas fixas e receitas que se repetem' },
  { path: '/categories', label: 'Categorias', icon: 'tags', description: 'Organize seus lançamentos' },
  { path: '/import', label: 'Importar planilha', icon: 'file-up', description: 'Traga dados de uma planilha ou extrato' },
  { path: '/settings', label: 'Minha conta', icon: 'user-cog', description: 'Senha e sessões' },
];
