import { Component, inject, signal, ChangeDetectionStrategy } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LucideDynamicIcon } from '@lucide/angular';
import type { CostType } from '../../shared/services/cost-types.service';
import { CostTypesService } from '../../shared/services/cost-types.service';
import { take } from 'rxjs';

@Component({
  selector: 'app-categories',
  standalone: true,
  imports: [FormsModule, LucideDynamicIcon],
  templateUrl: './categories.component.html',
  changeDetection: ChangeDetectionStrategy.Eager,
  styleUrl: './categories.component.scss',
})
export class CategoriesComponent {
  private costTypesService = inject(CostTypesService);

  readonly types = this.costTypesService.types;
  newNome = signal('');
  editingId = signal<number | null>(null);
  editingNome = signal('');
  errorMessage = signal<string | null>(null);

  getIconSlug(type: CostType): string {
    return type.icon ?? 'tag';
  }

  addCategory(): void {
    const nome = this.newNome().trim();
    if (!nome) return;
    this.errorMessage.set(null);
    this.costTypesService.adicionarTipo(nome).pipe(take(1)).subscribe({
      next: () => this.newNome.set(''),
      error: (err) =>
        this.errorMessage.set(err?.error?.message ?? 'Não foi possível adicionar a categoria.'),
    });
  }

  startEdit(type: CostType): void {
    this.editingId.set(type.id);
    this.editingNome.set(type.nome);
    this.errorMessage.set(null);
  }

  saveEdit(): void {
    const id = this.editingId();
    const nome = this.editingNome().trim();
    if (id == null || !nome) {
      this.cancelEdit();
      return;
    }
    this.errorMessage.set(null);
    this.costTypesService.atualizarTipo(id, { nome }).pipe(take(1)).subscribe({
      next: () => {
        this.editingId.set(null);
        this.editingNome.set('');
      },
      error: (err) =>
        this.errorMessage.set(err?.error?.message ?? 'Não foi possível alterar a categoria.'),
    });
  }

  cancelEdit(): void {
    this.editingId.set(null);
    this.editingNome.set('');
    this.errorMessage.set(null);
  }

  removeCategory(type: CostType): void {
    if (type.is_system) return;
    if (!confirm(`Remover a categoria "${type.nome}"?`)) return;
    this.errorMessage.set(null);
    this.costTypesService.removerTipo(type.id).pipe(take(1)).subscribe({
      error: (err) =>
        this.errorMessage.set(err?.error?.message ?? 'Não foi possível remover a categoria.'),
    });
  }
}
