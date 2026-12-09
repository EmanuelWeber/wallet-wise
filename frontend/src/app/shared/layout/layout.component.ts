import { ChangeDetectionStrategy, Component, ElementRef, inject, signal } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { filter } from 'rxjs';
import { LucideDynamicIcon } from '@lucide/angular';
import { AuthService } from '../../core/auth/auth.service';
import { ThemeService } from '../../core/theme/theme.service';
import { MORE_LINKS, PRIMARY_LINKS } from './nav-links';

@Component({
  selector: 'app-layout',
  imports: [RouterLink, RouterLinkActive, RouterOutlet, LucideDynamicIcon],
  templateUrl: './layout.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './layout.component.scss',
  host: {
    '(document:click)': 'onDocumentClick($event)',
    '(document:keydown.escape)': 'moreOpen.set(false)',
  },
})
export class LayoutComponent {
  readonly auth = inject(AuthService);
  readonly theme = inject(ThemeService);
  private host = inject(ElementRef<HTMLElement>);

  readonly links = PRIMARY_LINKS;
  readonly moreLinks = MORE_LINKS;
  readonly moreOpen = signal(false);
  /** Alguma tela do menu "Mais" está aberta? (destaca o botão) */
  readonly inMore = signal(false);

  constructor() {
    this.auth.refreshUser();
    const router = inject(Router);
    router.events
      .pipe(filter((e) => e instanceof NavigationEnd), takeUntilDestroyed())
      .subscribe(() => {
        this.moreOpen.set(false);
        const url = router.url.split('?')[0];
        this.inMore.set(url === '/more' || MORE_LINKS.some((l) => url.startsWith(l.path)));
      });
  }

  onDocumentClick(event: MouseEvent): void {
    if (!this.moreOpen()) return;
    const menu = (this.host.nativeElement as HTMLElement).querySelector('.topbar__more');
    if (menu && !menu.contains(event.target as Node)) this.moreOpen.set(false);
  }
}
