import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { LucideDynamicIcon } from '@lucide/angular';
import type { ImportPreview, ImportRow } from '../../core/api/models';
import { ToastService } from '../../core/toast/toast.service';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { AccountsService } from '../../shared/services/accounts.service';
import { CategoriesService } from '../../shared/services/categories.service';
import { FinanceService } from '../../shared/services/finance.service';
import { saveBlob } from '../../shared/utils/download';
import { SwitchComponent } from '../../shared/components/switch.component';

interface PreviewRow extends ImportRow {
  include: boolean;
}

const MAX_BYTES = 2 * 1024 * 1024;

/** Importação de lançamentos por planilha (XLSX/CSV) ou extrato do banco (OFX): arquivo → prévia → confirmação. */
@Component({
  selector: 'app-import',
  imports: [SwitchComponent, FormsModule, RouterLink, LucideDynamicIcon, BrlCurrencyPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './import.component.html',
  styleUrl: './import.component.scss',
})
export class ImportComponent {
  private finance = inject(FinanceService);
  private toast = inject(ToastService);
  private router = inject(Router);
  private categories = inject(CategoriesService);
  readonly accounts = inject(AccountsService);

  readonly file = signal<File | null>(null);
  readonly defaultAccount = signal<number | null>(null);
  readonly createCategories = signal(true);
  readonly dragging = signal(false);
  readonly loading = signal(false);
  readonly committing = signal(false);
  readonly error = signal<string | null>(null);

  readonly preview = signal<ImportPreview | null>(null);
  readonly rows = signal<PreviewRow[]>([]);
  readonly view = signal<'all' | 'problems'>('all');

  readonly selected = computed(() => this.rows().filter((r) => r.include));
  readonly visibleRows = computed(() =>
    this.view() === 'all' ? this.rows() : this.rows().filter((r) => r.errors.length || r.warnings.length || r.duplicate),
  );
  readonly selectedTotals = computed(() => {
    let income = 0, expense = 0, transfers = 0;
    for (const r of this.selected()) {
      if (r.kind === 'income') income += r.amount ?? 0;
      else if (r.kind === 'expense') expense += r.amount ?? 0;
      else transfers++;
    }
    return { income, expense, transfers };
  });

  constructor() {
    this.accounts.load();
  }

  download(format: 'xlsx' | 'csv'): void {
    this.finance.downloadTemplate(format).subscribe((blob) => saveBlob(blob, `modelo-importacao-wallet-wise.${format}`));
  }

  onFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.pick(input.files?.[0] ?? null);
    input.value = '';
  }

  onDrop(event: DragEvent): void {
    event.preventDefault();
    this.dragging.set(false);
    this.pick(event.dataTransfer?.files?.[0] ?? null);
  }

  private pick(file: File | null): void {
    this.error.set(null);
    if (!file) return;
    if (!/\.(xlsx|csv|txt|ofx|qfx)$/i.test(file.name)) {
      this.error.set('Formato não suportado. Envie uma planilha (.xlsx ou .csv) ou o extrato do banco (.ofx).');
      return;
    }
    if (file.size > MAX_BYTES) {
      this.error.set('Arquivo muito grande (máximo 2 MB). Divida a planilha em partes.');
      return;
    }
    this.file.set(file);
    this.analyze();
  }

  analyze(): void {
    const file = this.file();
    if (!file) return;
    this.loading.set(true);
    this.error.set(null);
    this.finance.previewImport(file, this.defaultAccount()).subscribe({
      next: (p) => {
        this.loading.set(false);
        this.preview.set(p);
        this.rows.set(p.rows.map((r) => ({ ...r, include: r.errors.length === 0 && !r.duplicate && !r.suggest_skip })));
        this.view.set(p.summary.with_errors || p.summary.duplicates ? 'problems' : 'all');
      },
      error: (err) => {
        this.loading.set(false);
        this.preview.set(null);
        this.error.set(err?.error?.message ?? 'Não foi possível ler o arquivo.');
      },
    });
  }

  toggle(row: PreviewRow, include: boolean): void {
    this.rows.update((list) => list.map((r) => (r.line === row.line ? { ...r, include } : r)));
  }

  toggleAll(include: boolean): void {
    this.rows.update((list) => list.map((r) => ({ ...r, include: include && r.errors.length === 0 && !r.duplicate && !r.suggest_skip })));
  }

  reset(): void {
    this.file.set(null);
    this.preview.set(null);
    this.rows.set([]);
    this.error.set(null);
  }

  kindLabel(r: ImportRow): string {
    return r.kind === 'income' ? 'Receita' : r.kind === 'expense' ? 'Despesa' : r.kind === 'transfer' ? 'Transferência' : '—';
  }

  spendingLabel(r: ImportRow): string {
    if (r.kind === 'transfer') return '—';
    if (r.spending_type === 'recurring') return 'Recorrente';
    if (r.spending_type === 'installments') return `Parcelado ${r.installment_current}/${r.installment_total}`;
    return 'Único';
  }

  shortDate(iso: string | null): string {
    if (!iso) return '—';
    const [y, m, d] = iso.split('-');
    return `${d}/${m}/${y}`;
  }

  commit(): void {
    const rows = this.selected();
    if (!rows.length || this.committing()) return;
    this.committing.set(true);
    this.finance.commitImport(rows, this.createCategories()).subscribe({
      next: (res) => {
        this.committing.set(false);
        const parts = [`${res.transactions} lançamento(s)`];
        if (res.installment_plans) parts.push(`${res.installment_plans} parcelamento(s)`);
        if (res.recurring) parts.push(`${res.recurring} conta(s) recorrente(s)`);
        if (res.transfers) parts.push(`${res.transfers} transferência(s)`);
        if (res.categories_created) parts.push(`${res.categories_created} categoria(s) nova(s)`);
        this.toast.success(`Importado: ${parts.join(', ')}.`);
        this.accounts.refresh();
        if (res.categories_created) this.categories.load(true);
        this.router.navigateByUrl('/transactions');
      },
      error: (err) => {
        this.committing.set(false);
        this.error.set(err?.error?.message ?? 'Não foi possível importar. Confira as linhas marcadas.');
      },
    });
  }
}
