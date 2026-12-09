import { TestBed } from '@angular/core/testing';
import { MonthService, toMonthKey } from './month.service';

describe('MonthService', () => {
  let service: MonthService;

  beforeEach(() => {
    service = TestBed.inject(MonthService);
  });

  it('starts on the current month', () => {
    expect(service.month()).toBe(toMonthKey(new Date()));
    expect(service.isCurrent()).toBe(true);
  });

  it('shifts across years and labels in Portuguese', () => {
    service.goToToday();
    const [year] = service.month().split('-').map(Number);
    // vai para janeiro do ano atual e volta um mês
    const monthIndex = Number(service.month().split('-')[1]) - 1;
    service.shift(-monthIndex);
    expect(service.month()).toBe(`${year}-01`);
    service.shift(-1);
    expect(service.month()).toBe(`${year - 1}-12`);
    expect(service.label()).toBe(`Dezembro ${year - 1}`);
    expect(service.defaultDate()).toBe(`${year - 1}-12-01`);
  });
});
