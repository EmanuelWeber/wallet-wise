import { ChangeDetectionStrategy, Component, ElementRef, HostListener, computed, inject, input, model, signal } from '@angular/core';
import { LucideDynamicIcon } from '@lucide/angular';
import type { Category, Kind } from '../../../core/api/models';
import { CategoriesService } from '../../services/categories.service';

/**
 * Seletor de categoria com ícones, filtrado por tipo (despesa/receita),
 * com criação rápida de categoria. Uso: <app-category-select [kind]="k" [(value)]="id" />
 */
@Component({
  selector: 'app-category-select',
  imports: [LucideDynamicIcon],
  templateUrl: './category-select.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './category-select.component.scss',
})
export class CategorySelectComponent {
  private categoriesService = inject(CategoriesService);
  private elementRef = inject(ElementRef<HTMLElement>);

  readonly kind = input.required<Kind>();
  readonly label = input('Categoria');
  readonly inputId = input('category-select');
  readonly value = model<number | null>(null);

  readonly options = computed(() =>
    this.kind() === 'income' ? this.categoriesService.income() : this.categoriesService.expense(),
  );
  readonly selected = computed(() => this.options().find((c) => c.id === this.value()) ?? null);

  readonly isOpen = signal(false);
  readonly adding = signal(false);
  readonly newName = signal('');
  readonly saving = signal(false);

  constructor() {
    this.categoriesService.load();
  }

  icon(category: Category | null): string {
    return category?.icon ?? 'tag';
  }

  select(id: number | null): void {
    this.value.set(id);
    this.close();
  }

  toggle(): void {
    if (this.isOpen()) this.close();
    else this.isOpen.set(true);
  }

  startAdding(): void {
    this.adding.set(true);
    this.newName.set('');
  }

  add(): void {
    const name = this.newName().trim();
    if (!name || this.saving()) return;
    this.saving.set(true);
    this.categoriesService.create({ name, kind: this.kind(), icon: 'tag', color: null }).subscribe({
      next: (res) => {
        this.saving.set(false);
        this.select(res.data.id);
      },
      error: () => this.saving.set(false),
    });
  }

  private close(): void {
    this.isOpen.set(false);
    this.adding.set(false);
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (this.isOpen() && !this.elementRef.nativeElement.contains(event.target as Node)) this.close();
  }

  @HostListener('keydown.escape')
  onEscape(): void {
    this.close();
  }
}
