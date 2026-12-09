import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { LucideDynamicIcon } from '@lucide/angular';
import { CATEGORY_COLOR_CHOICES, CATEGORY_ICON_CHOICES } from '../../app.icons';
import type { Category, Kind } from '../../core/api/models';
import { fieldErrors } from '../../core/http/api-errors';
import { ToastService } from '../../core/toast/toast.service';
import { ScopeDialogComponent } from '../../shared/components/scope-dialog.component';
import { CategoriesService } from '../../shared/services/categories.service';

interface Draft {
  id: number | null;
  name: string;
  icon: string;
  color: string;
}

@Component({
  selector: 'app-categories',
  imports: [NgTemplateOutlet, LucideDynamicIcon, ScopeDialogComponent],
  templateUrl: './categories.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './categories.component.scss',
})
export class CategoriesComponent {
  private service = inject(CategoriesService);
  private toast = inject(ToastService);

  readonly icons = CATEGORY_ICON_CHOICES;
  readonly colors = CATEGORY_COLOR_CHOICES;

  readonly kind = signal<Kind>('expense');
  readonly list = computed(() => (this.kind() === 'income' ? this.service.income() : this.service.expense()));
  /** Rascunho do editor: id null = nova categoria; undefined = editor fechado. */
  readonly draft = signal<Draft | undefined>(undefined);
  readonly error = signal<string | null>(null);
  readonly saving = signal(false);
  readonly deleting = signal<Category | null>(null);

  constructor() {
    this.service.load(true);
  }

  setKind(kind: Kind): void {
    this.kind.set(kind);
    this.draft.set(undefined);
  }

  startNew(): void {
    this.error.set(null);
    this.draft.set({ id: null, name: '', icon: 'tag', color: this.colors[8] });
  }

  startEdit(c: Category): void {
    this.error.set(null);
    this.draft.set({ id: c.id, name: c.name, icon: c.icon ?? 'tag', color: c.color ?? this.colors[12] });
  }

  patchDraft(changes: Partial<Draft>): void {
    this.draft.update((d) => (d ? { ...d, ...changes } : d));
  }

  save(): void {
    const d = this.draft();
    if (!d || this.saving()) return;
    const name = d.name.trim();
    if (!name) {
      this.error.set('Informe o nome.');
      return;
    }

    this.saving.set(true);
    const input = { name, icon: d.icon, color: d.color };
    const request = d.id === null ? this.service.create({ ...input, kind: this.kind() }) : this.service.update(d.id, input);

    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.draft.set(undefined);
        this.toast.success(d.id === null ? 'Categoria criada.' : 'Categoria atualizada.');
      },
      error: (err) => {
        this.saving.set(false);
        this.error.set(fieldErrors(err)['name'] ?? null);
      },
    });
  }

  confirmDelete(): void {
    const c = this.deleting();
    if (!c) return;
    this.deleting.set(null);
    this.service.remove(c.id).subscribe({ next: () => this.toast.success('Categoria removida.') });
  }
}
