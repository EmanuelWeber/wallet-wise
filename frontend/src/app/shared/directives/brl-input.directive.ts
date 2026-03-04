import { Directive, ElementRef, HostListener, inject } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

function formatBrl(value: number): string {
  if (value == null || Number.isNaN(value) || value === 0) return '';
  const fixed = value.toFixed(2);
  const [intPart, decPart] = fixed.split('.');
  const withDots = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return `R$ ${withDots},${decPart}`;
}

function parseBrl(raw: string): number {
  const digits = raw.replace(/\D/g, '');
  if (digits.length === 0) return 0;
  return parseInt(digits, 10) / 100;
}

@Directive({
  selector: 'input[appBrlInput]',
  standalone: true,
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: BrlInputDirective,
      multi: true
    }
  ]
})
export class BrlInputDirective implements ControlValueAccessor {
  private el = inject(ElementRef<HTMLInputElement>);
  private onChange: (value: number) => void = () => {};
  private onTouched: () => void = () => {};

  writeValue(value: number | null | undefined): void {
    const num = value != null && !Number.isNaN(value) ? value : 0;
    this.el.nativeElement.value = num === 0 ? '' : formatBrl(num);
  }

  registerOnChange(fn: (value: number) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  setDisabledState(isDisabled: boolean): void {
    this.el.nativeElement.disabled = isDisabled;
  }

  @HostListener('input')
  onInput(): void {
    const value = this.el.nativeElement.value;
    const num = parseBrl(value);
    this.onChange(num);
    this.el.nativeElement.value = num === 0 ? '' : formatBrl(num);
    this.el.nativeElement.setSelectionRange(
      this.el.nativeElement.value.length,
      this.el.nativeElement.value.length
    );
  }

  @HostListener('blur')
  onBlur(): void {
    this.onTouched();
    const raw = this.el.nativeElement.value;
    const num = parseBrl(raw);
    this.el.nativeElement.value = num === 0 ? '' : formatBrl(num);
  }
}
