import { ChangeDetectionStrategy, Component, input, output, signal } from '@angular/core';
import type { Scope } from '../../core/api/models';

/**
 * Confirmação com escolha de escopo, para lançamentos parcelados/recorrentes.
 * Sem `grouped`, vira uma confirmação simples.
 */
@Component({
  selector: 'app-scope-dialog',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="modal-backdrop" (click)="cancel.emit()">
      <div class="modal" role="dialog" aria-modal="true" [attr.aria-label]="title()" (click)="$event.stopPropagation()">
        <div class="modal__header">
          <h2 class="modal__title">{{ title() }}</h2>
        </div>
        <p class="scope-dialog__message">{{ message() }}</p>

        @if (grouped()) {
          <div class="scope-dialog__options" role="radiogroup">
            @for (opt of options; track opt.value) {
              <label class="checkbox scope-dialog__option">
                <input type="radio" name="scope" [checked]="scope() === opt.value" (change)="scope.set(opt.value)" />
                {{ opt.label }}
              </label>
            }
          </div>
        }

        <div class="modal__footer">
          <button type="button" class="btn btn--secondary" (click)="cancel.emit()">Cancelar</button>
          <button type="button" class="btn" [class.btn--danger]="danger()" [class.btn--primary]="!danger()" (click)="confirm.emit(scope())">
            {{ confirmLabel() }}
          </button>
        </div>
      </div>
    </div>
  `,
  styles: `
    .scope-dialog__message { color: var(--c-text-muted); }
    .scope-dialog__options { display: flex; flex-direction: column; gap: 0.6rem; margin-top: 1rem; }
    .scope-dialog__option { font-size: 0.9375rem; }
  `,
})
export class ScopeDialogComponent {
  readonly title = input('Confirmar');
  readonly message = input('');
  readonly confirmLabel = input('Confirmar');
  readonly danger = input(false);
  /** Mostra as opções de escopo (lançamento parcelado ou recorrente). */
  readonly grouped = input(false);
  readonly confirm = output<Scope>();
  readonly cancel = output<void>();

  readonly scope = signal<Scope>('this');
  readonly options: { value: Scope; label: string }[] = [
    { value: 'this', label: 'Só este lançamento' },
    { value: 'future', label: 'Este e os próximos' },
    { value: 'all', label: 'Todos (inclusive os anteriores)' },
  ];
}
