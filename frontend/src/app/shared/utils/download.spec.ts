import { csvCell } from './download';

describe('csvCell', () => {
  it('neutralizes spreadsheet formulas', () => {
    expect(csvCell('=HYPERLINK("http://x")')).toBe(`"'=HYPERLINK(""http://x"")"`);
    expect(csvCell('+55 11')).toBe("'+55 11");
    expect(csvCell('@SUM(A1)')).toBe("'@SUM(A1)");
  });

  it('keeps numbers (including negative amounts) untouched', () => {
    expect(csvCell('-120,50')).toBe('-120,50');
    expect(csvCell(-3)).toBe('-3');
    expect(csvCell('Mercado')).toBe('Mercado');
  });

  it('quotes separators', () => {
    expect(csvCell('a;b')).toBe('"a;b"');
  });
});
