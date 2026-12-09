import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { provideLucideIcons } from '@lucide/angular';
import { APP_ICONS } from '../../app.icons';
import { LayoutComponent } from './layout.component';

describe('LayoutComponent', () => {
  let fixture: ComponentFixture<LayoutComponent>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [LayoutComponent],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), provideLucideIcons(...APP_ICONS)],
    }).compileComponents();

    fixture = TestBed.createComponent(LayoutComponent);
    fixture.detectChanges();
  });

  it('shows the main navigation links', () => {
    const labels = Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('.topbar__link')).map((a) => a.textContent?.trim());
    expect(labels).toEqual(['Início', 'Lançamentos', 'Contas', 'Planejamento', 'Mais']);
  });

  it('opens the "Mais" menu with the other screens', () => {
    const el = fixture.nativeElement as HTMLElement;
    (el.querySelector('.topbar__more-btn') as HTMLButtonElement).click();
    fixture.detectChanges();
    const items = Array.from(el.querySelectorAll('.topbar__menu-item strong')).map((s) => s.textContent?.trim());
    expect(items).toContain('Parcelamentos');
    expect(items).toContain('Importar planilha');
  });
});
