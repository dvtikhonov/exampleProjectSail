import { describe, expect, it } from 'vitest';
import {
  buildScheduleOcrPrompt,
  buildWeekdayDates,
} from '../src/scheduleOcr/buildScheduleOcrPrompt.js';

describe('buildWeekdayDates', () => {
  it('строит 7 дней от четверга', () => {
    const rows = buildWeekdayDates('2026-08-13', '2026-08-19');
    expect(rows).toHaveLength(7);
    expect(rows[0]).toEqual({ weekdayRu: 'Четверг', date: '2026-08-13' });
    expect(rows[6]).toEqual({ weekdayRu: 'Среда', date: '2026-08-19' });
  });

  it('отклоняет неверное окно', () => {
    expect(() => buildWeekdayDates('2026-08-13', '2026-08-18')).toThrow(/7 days/);
  });
});

describe('buildScheduleOcrPrompt', () => {
  it('просит сырые строки дня и не содержит каталог или словарь', () => {
    const text = buildScheduleOcrPrompt({
      dateFrom: '2026-08-13',
      dateTo: '2026-08-19',
      weekdayDates: buildWeekdayDates('2026-08-13', '2026-08-19'),
    });

    expect(text).toContain('## Изоляция OCR');
    expect(text).toContain('## Окно дат');
    expect(text).toContain('## Блоки дня на фото');
    expect(text).toContain('date_from=2026-08-13');
    expect(text).toContain('date_to=2026-08-19');
    expect(text).toContain('Четверг: 2026-08-13');
    expect(text).toContain('Не подставляй все дни окна');
    expect(text).toContain('блюдо ААА');
    expect(text).toContain('"lines"');
    expect(text).toContain('out_of_window');
    expect(text).toContain('без канона');
    expect(text).not.toContain('Каталог scope');
    expect(text).not.toContain('Словарь сокращений');
    expect(text).not.toContain('Сопоставление имён');
    expect(text).not.toContain('restaurant_id');
    expect(text).not.toContain('"entries"');
    expect(text).not.toContain('"discarded"');
  });
});
