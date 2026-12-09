import { BrlCurrencyPipe } from './brl-currency.pipe';

describe('BrlCurrencyPipe', () => {
  const pipe = new BrlCurrencyPipe();

  it('formats numbers and API strings', () => {
    expect(pipe.transform(1234.5)).toBe('R$ 1.234,50');
    expect(pipe.transform('1500.00')).toBe('R$ 1.500,00');
  });

  it('puts the sign before the symbol', () => {
    expect(pipe.transform('-2500.10')).toBe('-R$ 2.500,10');
  });

  it('handles empty values', () => {
    expect(pipe.transform(null)).toBe('R$ 0,00');
    expect(pipe.transform('abc')).toBe('R$ 0,00');
  });
});
