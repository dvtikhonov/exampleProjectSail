/**
 * Парсинг JSON-ответа vision OCR графика.
 * Из групп дня собираются сырые наблюдения, не канонические entries.
 */

export interface ScheduleOcrObservation {
  raw_title: string;
  dates: string[];
  /** Строка вне сопоставления (день вне окна). Нет поля — строка внутри окна. */
  reason?: string;
}

export interface ScheduleOcrParsed {
  observations: ScheduleOcrObservation[];
}

const YMD_RE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Извлекает observations из текста ассистента (допускает ```json fences).
 */
export function parseScheduleOcrJson(rawText: string): ScheduleOcrParsed {
  const jsonText = extractJsonObject(rawText);
  let decoded: unknown;
  try {
    decoded = JSON.parse(jsonText);
  } catch {
    throw new Error('Schedule OCR response is not valid JSON');
  }

  if (!decoded || typeof decoded !== 'object' || Array.isArray(decoded)) {
    throw new Error('Schedule OCR JSON must be an object');
  }

  return { observations: parseDayGroups(decoded as Record<string, unknown>) };
}

/**
 * Группа дня: одна date заголовка копируется на каждую строку lines.
 * Одинаковый raw_title и reason с разных дней склеиваются.
 */
function parseDayGroups(obj: Record<string, unknown>): ScheduleOcrObservation[] {
  if (!Array.isArray(obj.groups)) {
    throw new Error('Schedule OCR JSON must contain groups');
  }

  const grouped = new Map<string, ScheduleOcrObservation>();
  const order: string[] = [];

  for (const group of obj.groups) {
    if (!group || typeof group !== 'object' || Array.isArray(group)) {
      continue;
    }
    const g = group as Record<string, unknown>;
    const headerDates = groupHeaderDates(g);
    const headerDate = headerDates.length === 1 ? headerDates[0] : null;
    if (headerDate === undefined || headerDate === null) {
      continue;
    }

    const groupReason = asNonEmptyString(g.reason);
    const linesRaw = Array.isArray(g.lines) ? g.lines : [];
    for (const line of linesRaw) {
      const parsed = parseLine(line, groupReason);
      if (parsed === null) {
        continue;
      }
      const key = `${parsed.rawTitle}\0${parsed.reason ?? ''}`;
      const existing = grouped.get(key);
      if (existing === undefined) {
        grouped.set(key, {
          raw_title: parsed.rawTitle,
          dates: [headerDate],
          ...(parsed.reason !== undefined ? { reason: parsed.reason } : {}),
        });
        order.push(key);
        continue;
      }
      if (!existing.dates.includes(headerDate)) {
        existing.dates.push(headerDate);
      }
    }
  }

  return order.map((key) => {
    const row = grouped.get(key);
    if (row === undefined) {
      throw new Error('Schedule OCR observation key missing');
    }
    row.dates.sort();
    return row;
  });
}

/** Одна дата заголовка группы. Несколько дат на группе не размазываются на строки. */
function groupHeaderDates(group: Record<string, unknown>): string[] {
  if (typeof group.date === 'string') {
    return normalizeDates([group.date]);
  }
  return normalizeDates(group.dates);
}

function parseLine(
  line: unknown,
  groupReason: string | undefined,
): { rawTitle: string; reason?: string } | null {
  if (typeof line === 'string') {
    const rawTitle = line.trim();
    if (rawTitle === '') {
      return null;
    }
    return groupReason !== undefined
      ? { rawTitle, reason: groupReason }
      : { rawTitle };
  }

  if (!line || typeof line !== 'object' || Array.isArray(line)) {
    return null;
  }
  const row = line as Record<string, unknown>;
  const rawTitle = asNonEmptyString(row.raw_title ?? row.name);
  if (rawTitle === undefined) {
    return null;
  }
  const reason = asNonEmptyString(row.reason) ?? groupReason;
  return reason !== undefined ? { rawTitle, reason } : { rawTitle };
}

function normalizeDates(value: unknown): string[] {
  if (!Array.isArray(value)) {
    return [];
  }
  const out: string[] = [];
  for (const item of value) {
    if (typeof item !== 'string') {
      continue;
    }
    const trimmed = item.trim();
    if (YMD_RE.test(trimmed) && !out.includes(trimmed)) {
      out.push(trimmed);
    }
  }
  return out;
}

function extractJsonObject(rawText: string): string {
  const trimmed = rawText.trim();
  const fence = /```(?:json)?\s*([\s\S]*?)```/i.exec(trimmed);
  const candidate = (fence?.[1] ?? trimmed).trim();
  const start = candidate.indexOf('{');
  const end = candidate.lastIndexOf('}');
  if (start < 0 || end <= start) {
    throw new Error('Schedule OCR response has no JSON object');
  }
  return candidate.slice(start, end + 1);
}

function asNonEmptyString(value: unknown): string | undefined {
  if (typeof value !== 'string') {
    return undefined;
  }
  const trimmed = value.trim();
  return trimmed !== '' ? trimmed : undefined;
}
