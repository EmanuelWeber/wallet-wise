import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LucideDynamicIcon } from '@lucide/angular';
import type { InstallmentPlan, InstallmentTotals } from '../../core/api/models';
import { ToastService } from '../../core/toast/toast.service';
import { BrlCurrencyPipe } from '../../shared/pipes/brl-currency.pipe';
import { ScopeDialogComponent } from '../../shared/components/scope-dialog.component';
import { FinanceService } from '../../shared/services/finance.service';
import { MONTHS } from '../../shared/services/month.service';

type Filter = 'open' | 'finished';

/** Compras parceladas: quanto falta, próxima parcela e quitação antecipada. */
@Component({
  selector: 'app-installments',
  imports: [RouterLink, LucideDynamicIcon, BrlCurrencyPipe, ScopeDialogComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './installments.component.html',
  styleUrl: './installments.component.scss',
})
export class InstallmentsComponent {
  private finance = inject(FinanceService);
  private toast = inject(ToastService);

  readonly filter = signal<Filter>('open');
  readonly plans = signal<InstallmentPlan[]>([]);
  readonly totals = signal<InstallmentTotals | null>(null);
  readonly loading = signal(true);
  readonly settling = signal<InstallmentPlan | null>(null);
  readonly sorted = computed(() =>
    [...this.plans()].sort((a, b) => (a.next_date ?? a.last_date).localeCompare(b.next_date ?? b.last_date)),
  );

  constructor() {
    this.load();
  }

  setFilter(f: Filter): void {
    this.filter.set(f);
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.finance.installments(this.filter()).subscribe({
      next: (res) => {
        this.plans.set(res.data);
        this.totals.set(res.meta.totals);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }

  progress(p: InstallmentPlan): number {
    return Math.round((p.installments_paid / p.installments_total) * 100);
  }

  /** "2027-03-10" → "mar/27" */
  monthOf(iso: string): string {
    const [y, m] = iso.split('-').map(Number);
    return `${MONTHS[m - 1].slice(0, 3).toLowerCase()}/${String(y).slice(2)}`;
  }

  shortDate(iso: string): string {
    const [, m, d] = iso.split('-');
    return `${d}/${m}`;
  }

  confirmSettle(): void {
    const p = this.settling();
    if (!p) return;
    this.settling.set(null);
    this.finance.settleInstallments(p.group).subscribe({
      next: (res) => {
        this.toast.success(`${res.data.updated} parcela(s) marcada(s) como paga(s).`);
        this.load();
      },
    });
  }
}
