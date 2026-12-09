import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LucideDynamicIcon } from '@lucide/angular';
import { AuthService } from '../../core/auth/auth.service';
import { ThemeService } from '../../core/theme/theme.service';
import { SwitchComponent } from '../../shared/components/switch.component';
import { MORE_LINKS } from '../../shared/layout/nav-links';

/** Menu "Mais" no celular. */
@Component({
  selector: 'app-more',
  imports: [RouterLink, LucideDynamicIcon, SwitchComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page page--narrow">
      <header class="page__header"><h1 class="page__title">Mais</h1></header>
      <nav class="card more">
        @for (link of links; track link.path) {
          <a [routerLink]="link.path" class="more__item">
            <span class="more__icon"><svg [lucideIcon]="link.icon" size="20"></svg></span>
            <span class="more__text"><strong>{{ link.label }}</strong><small>{{ link.description }}</small></span>
            <svg lucideIcon="chevron-right" size="18" class="more__chevron"></svg>
          </a>
        }
        <div class="more__item">
          <span class="more__icon"><svg [lucideIcon]="theme.theme() === 'dark' ? 'moon' : 'sun'" size="20"></svg></span>
          <span class="more__text"><strong>Tema escuro</strong></span>
          <app-switch [checked]="theme.theme() === 'dark'" (checkedChange)="theme.set($event ? 'dark' : 'light')" ariaLabel="Tema escuro" />
        </div>
        <button type="button" class="more__item more__logout" (click)="auth.logout()">
          <span class="more__icon"><svg lucideIcon="log-out" size="20"></svg></span>
          <span class="more__text"><strong>Sair</strong></span>
        </button>
      </nav>
    </div>
  `,
  styles: `
    .more { padding: 0.35rem; }
    .more__item {
      display: flex; align-items: center; gap: 0.8rem; width: 100%; padding: 0.75rem 0.6rem;
      border: none; border-radius: var(--radius-sm); background: none; color: var(--c-text);
      text-decoration: none; text-align: left; font: inherit; cursor: pointer;
    }
    .more__item:hover { background: var(--c-subtle-bg); }
    .more__item + .more__item { border-top: 1px solid var(--c-border); border-radius: 0; }
    .more__icon { display: inline-flex; padding: 0.5rem; border-radius: 10px; background: var(--c-primary-soft); color: var(--c-primary); }
    .more__text { flex: 1; display: flex; flex-direction: column; }
    .more__text small { font-size: 0.8rem; color: var(--c-text-muted); }
    .more__chevron { color: var(--c-text-subtle); }
    .more__logout .more__icon { background: var(--c-expense-soft); color: var(--c-expense); }
  `,
})
export class MoreComponent {
  readonly auth = inject(AuthService);
  readonly theme = inject(ThemeService);
  readonly links = MORE_LINKS;
}
