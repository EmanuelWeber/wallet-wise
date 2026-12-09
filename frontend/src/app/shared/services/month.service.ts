import { Injectable, computed, signal } from '@angular/core';

export const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

export function toMonthKey(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

/** Soma `delta` meses a uma chave YYYY-MM. */
export function addMonths(key: string, delta: number): string {
  const [year, month] = key.split('-').map(Number);
  return toMonthKey(new Date(year, month - 1 + delta, 1));
}

/** "2026-12" → "dez/26" */
export function shortMonthLabel(key: string): string {
  const [year, month] = key.split('-').map(Number);
  return `${MONTHS[month - 1].slice(0, 3).toLowerCase()}/${String(year).slice(2)}`;
}

/** Hoje no formato YYYY-MM-DD (fuso local). */
export function todayIso(): string {
  const d = new Date();
  return `${toMonthKey(d)}-${String(d.getDate()).padStart(2, '0')}`;
}

/** Mês selecionado, compartilhado entre o dashboard e os lançamentos. */
@Injectable({ providedIn: 'root' })
export class MonthService {
  private readonly current = signal(toMonthKey(new Date()));

  readonly month = this.current.asReadonly();
  readonly label = computed(() => {
    const [year, month] = this.current().split('-').map(Number);
    return `${MONTHS[month - 1]} ${year}`;
  });
  readonly isCurrent = computed(() => this.current() === toMonthKey(new Date()));

  shift(delta: number): void {
    const [year, month] = this.current().split('-').map(Number);
    this.current.set(toMonthKey(new Date(year, month - 1 + delta, 1)));
  }

  /** Vai direto para um mês (YYYY-MM); ignora valores inválidos. */
  set(key: string | null | undefined): void {
    if (key && /^\d{4}-(0[1-9]|1[0-2])$/.test(key)) this.current.set(key);
  }

  goToToday(): void {
    this.current.set(toMonthKey(new Date()));
  }

  /** Data padrão para um novo lançamento: hoje, se estiver no mês selecionado; senão dia 1. */
  defaultDate(): string {
    return this.isCurrent() ? todayIso() : `${this.current()}-01`;
  }
}
