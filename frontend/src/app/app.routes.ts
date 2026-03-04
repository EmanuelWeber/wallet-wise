import { Routes } from '@angular/router';

export const routes: Routes = [
  {
    path: '',
    loadComponent: () =>
      import('./shared/layout/layout.component')
        .then(m => m.LayoutComponent),
    children: [
      {
        path: '',
        loadComponent: () =>
          import('./features/dashboard/home/home.component')
            .then(m => m.HomeComponent)
      },
      {
        path: 'costs',
        loadComponent: () =>
          import('./features/costs/costs.component')
            .then(m => m.CostsComponent)
      },
      {
        path: 'categories',
        loadComponent: () =>
          import('./features/categories/categories.component')
            .then(m => m.CategoriesComponent)
      }
    ]
  }
];
