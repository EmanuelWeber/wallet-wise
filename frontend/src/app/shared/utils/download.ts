/** Baixa um Blob como arquivo. */
export function saveBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/**
 * Célula de CSV segura: escapa aspas e neutraliza fórmulas (=, +, -, @, tab, CR) para
 * que o Excel/Sheets não execute o conteúdo ao abrir o arquivo (CSV injection).
 */
export function csvCell(value: unknown): string {
  let s = value == null ? '' : String(value);
  const isNumber = typeof value === 'number' || /^-?\d+([.,]\d+)?$/.test(s);
  if (!isNumber && /^[=+\-@\t\r]/.test(s)) s = `'${s}`;
  return /[";\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
}
