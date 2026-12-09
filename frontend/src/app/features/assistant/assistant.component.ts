import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LucideDynamicIcon } from '@lucide/angular';
import type { AssistantReport, Insight } from '../../core/api/models';
import { MonthPickerComponent } from '../../shared/components/month-picker.component';
import { FinanceService } from '../../shared/services/finance.service';
import { MonthService } from '../../shared/services/month.service';

type TipKey = keyof AssistantReport['answers'];

/** Cartões de dica, na ordem em que aparecem. */
export const TIPS: { key: TipKey; title: string; icon: string }[] = [
  { key: 'status', title: 'Seu mês', icon: 'calendar-days' },
  { key: 'daily', title: 'Quanto gastar por dia', icon: 'wallet' },
  { key: 'biggest', title: 'Para onde vai o dinheiro', icon: 'chart-pie' },
  { key: 'save', title: 'Como economizar', icon: 'piggy-bank' },
  { key: 'reserve', title: 'Reserva de emergência', icon: 'shield' },
  { key: 'rule', title: 'Regra 50/30/20', icon: 'scale' },
];

const SECTIONS: { title: string; severities: Insight['severity'][] }[] = [
  { title: 'Precisa de atenção', severities: ['alert', 'warning'] },
  { title: 'Bom saber', severities: ['info'] },
  { title: 'Mandou bem', severities: ['good'] },
];

/**
 * Assistente Wise: dicas geradas por regras a partir dos seus dados.
 * Nada sai do seu servidor — não há IA externa nem conversa, só análises do mês.
 */
@Component({
  selector: 'app-assistant',
  imports: [RouterLink, LucideDynamicIcon, MonthPickerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './assistant.component.html',
  styleUrl: './assistant.component.scss',
})
export class AssistantComponent {
  private finance = inject(FinanceService);
  readonly month = inject(MonthService);

  readonly report = signal<AssistantReport | null>(null);
  readonly loading = signal(true);
  readonly failed = signal(false);

  readonly sections = computed(() => {
    const insights = this.report()?.insights ?? [];
    return SECTIONS.map((s) => ({ title: s.title, items: insights.filter((i) => s.severities.includes(i.severity)) })).filter(
      (s) => s.items.length,
    );
  });

  readonly tips = computed(() => {
    const answers = this.report()?.answers;
    return answers ? TIPS.map((t) => ({ ...t, text: answers[t.key] })).filter((t) => t.text) : [];
  });

  constructor() {
    effect(() => {
      const month = this.month.month();
      untracked(() => this.load(month));
    });
  }

  load(month = this.month.month()): void {
    this.loading.set(true);
    this.failed.set(false);
    this.finance.assistant(month).subscribe({
      next: (r) => {
        this.report.set(r);
        this.loading.set(false);
      },
      error: () => {
        this.loading.set(false);
        this.failed.set(true);
      },
    });
  }
}
