import { ChangeDetectionStrategy, Component, input, output } from '@angular/core';
import { BrnSwitch, BrnSwitchThumb } from '@spartan-ng/brain/switch';

/**
 * Interruptor liga/desliga (spartan/brain: role="switch", teclado e foco acessíveis).
 * O texto vai como conteúdo: `<app-switch [checked]="x" (checkedChange)="...">Rótulo</app-switch>`.
 */
@Component({
  selector: 'app-switch',
  imports: [BrnSwitch, BrnSwitchThumb],
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { class: 'switch-field', '[class.switch-field--disabled]': 'disabled()' },
  template: `
    <label class="switch-field__label">
      <brn-switch [checked]="checked()" (checkedChange)="checkedChange.emit($event)" [disabled]="disabled()" [aria-label]="ariaLabel()">
        <brn-switch-thumb />
      </brn-switch>
      <span class="switch-field__text"><ng-content /></span>
    </label>
  `,
})
export class SwitchComponent {
  readonly checked = input(false);
  readonly disabled = input(false);
  /** Use quando não houver texto visível (ex.: dentro de uma tabela). */
  readonly ariaLabel = input<string | null>(null);
  readonly checkedChange = output<boolean>();
}
