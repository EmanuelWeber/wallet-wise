import {
  Component,
  inject,
  input,
  model,
  output,
  signal,
  HostListener,
  ElementRef,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LucideAngularModule } from 'lucide-angular';
import type { CostType } from '../../../shared/services/cost-types.service';
import { CostTypesService } from '../../../shared/services/cost-types.service';
import { take } from 'rxjs';

@Component({
  selector: 'app-cost-type-select',
  standalone: true,
  imports: [FormsModule, LucideAngularModule],
  templateUrl: './cost-type-select.component.html',
  styleUrl: './cost-type-select.component.scss',
})
export class CostTypeSelectComponent {
  private costTypesService = inject(CostTypesService);
  private elementRef = inject(ElementRef);

  label = input<string>('Categoria');
  modelValue = model<number | null>(null);
  modelValueChange = output<number | null>();

  readonly types = this.costTypesService.types;
  isOpen = signal(false);
  showAddForm = signal(false);
  newCategoryName = signal('');

  getIconSlug(type: CostType): string {
    return type.icon ?? 'tag';
  }

  select(typeId: number | null): void {
    this.modelValue.set(typeId);
    this.modelValueChange.emit(typeId);
    this.isOpen.set(false);
  }

  toggleOpen(): void {
    this.isOpen.update((v) => !v);
    if (!this.isOpen()) this.showAddForm.set(false);
  }

  openAddForm(): void {
    this.showAddForm.set(true);
    this.newCategoryName.set('');
  }

  addCategory(): void {
    const nome = this.newCategoryName().trim();
    if (!nome) return;
    this.costTypesService.adicionarTipo(nome).pipe(take(1)).subscribe({
      next: (created) => {
        this.select(created.id);
        this.showAddForm.set(false);
        this.newCategoryName.set('');
        this.isOpen.set(false);
      },
    });
  }

  selectedLabel(): string {
    const id = this.modelValue();
    if (id == null) return 'Selecione a categoria';
    const list = this.types();
    const t = list.find((x) => x.id === id);
    return t?.nome ?? 'Selecione a categoria';
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (!this.isOpen()) return;
    const host = this.elementRef.nativeElement as HTMLElement;
    if (host.contains(event.target as Node)) return;
    this.isOpen.set(false);
    this.showAddForm.set(false);
  }
}
