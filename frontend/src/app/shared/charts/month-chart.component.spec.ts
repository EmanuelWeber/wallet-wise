import { TestBed } from '@angular/core/testing';
import { MonthChartComponent, compactBrl } from './month-chart.component';
import { periodEndingAt } from '../components/period-picker.component';
import { addMonths, shortMonthLabel } from '../services/month.service';

describe('chart and period helpers', () => {
  it('formats compact BRL values', () => {
    expect(compactBrl(0)).toBe('R$ 0');
    expect(compactBrl(800)).toBe('R$ 800');
    expect(compactBrl(1500)).toBe('R$ 1,5 mil');
    expect(compactBrl(-2000)).toBe('−R$ 2 mil');
    expect(compactBrl(2_500_000)).toBe('R$ 2,5 mi');
  });

  it('builds periods ending at a month, across years', () => {
    expect(addMonths('2026-01', -1)).toBe('2025-12');
    expect(periodEndingAt('2026-03', 12)).toEqual({ from: '2025-04', to: '2026-03' });
    expect(periodEndingAt('2026-03', 1)).toEqual({ from: '2026-03', to: '2026-03' });
    expect(shortMonthLabel('2026-12')).toBe('dez/26');
  });

  it('renders one bar per series per month and a nice zero-based scale', () => {
    const fixture = TestBed.createComponent(MonthChartComponent);
    fixture.componentRef.setInput('months', ['2026-01', '2026-02']);
    fixture.componentRef.setInput('series', [
      { key: 'a', label: 'A', color: '#257de0', values: [1000, 3700] },
      { key: 'b', label: 'B', color: '#f47230', values: [500, 0] },
    ]);
    fixture.detectChanges();
    const chart = fixture.componentInstance;
    expect(chart.scale().ticks).toEqual([0, 1000, 2000, 3000, 4000]);
    // a barra de valor 0 não desenha nada
    expect(chart.bars().filter((b) => b.d !== '').length).toBe(3);
    expect(fixture.nativeElement.querySelectorAll('.chart-legend li').length).toBe(2);
  });
});
