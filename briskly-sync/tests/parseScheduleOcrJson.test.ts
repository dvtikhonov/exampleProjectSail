import { describe, expect, it } from 'vitest';
import { parseScheduleOcrJson } from '../src/scheduleOcr/parseScheduleOcrJson.js';

describe('parseScheduleOcrJson', () => {
  it('собирает наблюдения из groups[].lines и склеивает даты', () => {
    const parsed = parseScheduleOcrJson(JSON.stringify({
      groups: [
        { date: '2026-08-14', lines: ['Картофельное пюре', 'хз'] },
        { date: '2026-08-13', lines: ['Картофельное пюре'] },
      ],
    }));

    expect(parsed.observations).toEqual([
      { raw_title: 'Картофельное пюре', dates: ['2026-08-13', '2026-08-14'] },
      { raw_title: 'хз', dates: ['2026-08-14'] },
    ]);
  });

  it('копирует reason группы на строки вне окна', () => {
    const parsed = parseScheduleOcrJson(JSON.stringify({
      groups: [
        {
          date: '2026-08-01',
          reason: 'out_of_window',
          lines: ['Суп', { raw_title: 'Хлеб' }],
        },
      ],
    }));

    expect(parsed.observations).toEqual([
      { raw_title: 'Суп', dates: ['2026-08-01'], reason: 'out_of_window' },
      { raw_title: 'Хлеб', dates: ['2026-08-01'], reason: 'out_of_window' },
    ]);
  });

  it('принимает name у объекта строки и fences', () => {
    const parsed = parseScheduleOcrJson(`\`\`\`json
{"groups":[{"date":"2026-08-13","lines":[{"name":"Суп"}]}]}
\`\`\``);

    expect(parsed.observations).toEqual([
      { raw_title: 'Суп', dates: ['2026-08-13'] },
    ]);
  });

  it('несколько дат на группе не размазываются на строки', () => {
    const parsed = parseScheduleOcrJson(JSON.stringify({
      groups: [{
        dates: ['2026-10-26', '2026-10-27'],
        lines: ['Смак'],
      }],
    }));

    expect(parsed.observations).toEqual([]);
  });

  it('пустые groups допустимы', () => {
    const parsed = parseScheduleOcrJson('{"groups":[]}');
    expect(parsed.observations).toEqual([]);
  });

  it('без groups это ошибка, а не пустой успех', () => {
    expect(() => parseScheduleOcrJson('{"entries":[{"raw_title":"Суп","dates":["2026-08-13"]}]}'))
      .toThrow(/groups/);
  });
});
