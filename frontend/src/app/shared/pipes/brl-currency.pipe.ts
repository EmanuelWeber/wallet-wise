import { Pipe, PipeTransform } from '@angular/core';

@Pipe({ name: 'brlCurrency', standalone: true })
export class BrlCurrencyPipe implements PipeTransform {
  transform(value: number | string | null | undefined): string {
    const n = value == null || value === '' ? NaN : Number(value);
    if (Number.isNaN(n)) return 'R$ 0,00';
    const fixed = n.toFixed(2);
    const [intPart, decPart] = fixed.split('.');
    const withDots = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    // "-1.234,50" → "-R$ 1.234,50"
    return withDots.startsWith('-') ? `-R$ ${withDots.slice(1)},${decPart}` : `R$ ${withDots},${decPart}`;
  }
}
