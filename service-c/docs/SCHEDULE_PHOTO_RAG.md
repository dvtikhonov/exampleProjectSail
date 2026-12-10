# Фото графика: RAG (service-c + briskly-sync)

Админский прогон «фото графика» (`menu_manager`, страница `AdminSchedulePhotoPage`) делит работу на две части.

**Генерация** — vision-модель в sidecar `briskly-sync`. Она переписывает рукописный график сырыми строками и днями. Каталог и словарь алиасов в промпт не входят.

**Retrieval** — PHP, `SchedulePhotoLineRetriever`. По сохранённым наблюдениям он выбирает канон из catalog scope выбранных категорий. В запись графика уходят только однозначно найденные каноны.

Slash-команда `/phototext-schedule` — другой путь: агент в чате сам сводит имена к канону и вызывает PhotoText `schedule/match`. Ниже описан только админский прогон.

Пакет Node: [briskly-sync/README.md](../../briskly-sync/README.md). UI и API service-c: [README → Фото графика](../README.md#фото-графика-schedulephoto-rag).

## Поток

```mermaid
sequenceDiagram
  autonumber
  actor Mgr as menu_manager
  participant UI as AdminSchedulePhotoPage
  participant PHP as service-c
  participant Q as RunSchedulePhotoOcrJob
  participant SC as briskly-sync :8791
  participant Cursor as Cursor vision
  participant PT as PhotoText schedule/apply

  Mgr->>UI: origin, ресторан, категории, date_from, фото
  UI->>PHP: POST /runs
  PHP->>PHP: фото на диск, прогон pending, окно 7 дней
  PHP-->>UI: 202 pending
  PHP->>Q: RunSchedulePhotoOcrJob
  Q->>PHP: pending → ocr_running
  Q->>SC: POST /schedule-ocr<br/>photo_key, окно дат
  SC->>Cursor: create + send (фото, без каталога)
  SC-->>Q: 202 running
  Note over Q: job закончен, wait модели на sidecar

  SC->>Cursor: stream + wait
  Cursor-->>SC: JSON groups
  SC->>SC: groups → observations
  SC->>PHP: POST .../ocr-complete<br/>observations
  PHP->>PHP: сохранить наблюдения
  PHP->>PHP: retrieval по catalog scope
  PHP->>PHP: matched + discarded

  Mgr->>UI: разобрать discarded / подтвердить
  UI->>PHP: POST .../resolve-discarded или .../rematch
  PHP->>PHP: алиас в словарь, снова retrieval
  UI->>PHP: POST .../apply
  PHP->>PT: только каноны matched
  PT-->>PHP: график записан
  PHP-->>UI: applied
```

Окно всегда ровно 7 дней: в форме только `date_from`, `date_to = date_from + 6` считает `SchedulePhotoRunStarter`.

## Статусы прогона

`SchedulePhotoRunStatus`: `pending` → `ocr_running` → `matched` → `applying` → `applied`. Сбой handshake, OCR или retrieval из `pending` / `ocr_running` → `failed`.

| Кто | Что делает |
|---|---|
| `POST /runs` | Сохраняет фото, создаёт `pending`, ставит `RunSchedulePhotoOcrJob` (`tries = 1`) |
| Job | CAS `pending` → `ocr_running`, handshake `POST /schedule-ocr`. Ответ 202 — job завершается. Wait модели в PHP-очереди не висит |
| Sidecar | После `wait` шлёт колбэк. Успех — `observations`. Ошибка модели, разбора JSON или таймаута — `error` |
| `SchedulePhotoOcrCompleter` | Пишет наблюдения и вызывает `SchedulePhotoRematcher`. Повторный колбэк не из `ocr_running` → `409` |
| `POST .../apply` | Только создатель прогона, только из `matched`, только если есть matched. CAS `applying`, затем PhotoText. Повтор при `applying` / `applied` PhotoText не вызывает |

Колбэк принимает ровно одно из трёх: `observations`, устаревшие `entries` (exact-match PhotoText, старый контракт) или `error`.

## Что видит модель

`buildScheduleOcrPrompt` описывает окно дат и блоки дней на фото. Модель возвращает один JSON:

```json
{
  "groups": [
    { "date": "YYYY-MM-DD", "lines": ["как на фото"] }
  ]
}
```

День заголовка вне окна — группа с `reason: "out_of_window"`. Зачёркнутое не берётся. Подпись дня блюдом не считается. `parseScheduleOcrJson` копирует дату заголовка на каждую строку `lines` и склеивает одинаковые надписи с разных дней в одно наблюдение `{ raw_title, dates, reason? }`.

`restaurant_id` и `category_ids` sidecar проверяет как непустые, в промпт и в retrieval не подставляет. Словарь `phototext-dish-aliases.md` sidecar не читает: `readAliasesFile` в конфиге остаётся неиспользуемым.

Фото sidecar берёт только по относительному `photo_key` внутри `SCHEDULE_PHOTO_PHOTO_ROOT` (`readSchedulePhotoByKey`: `realpath`, файл обязан лежать внутри корня). Корень — диск Laravel `local`, каталог `storage/app/private`. PHP перед handshake выставляет каталогу `0755` и файлу `0644`, чтобы процесс sidecar на хосте мог прочитать фото, записанное `www-data`.

## Retrieval

`SchedulePhotoRematcher` строит scope и прогоняет `SchedulePhotoLineRetriever`.

**Scope.** Хотя бы одна категория, в ней есть блюда. Локальный origin читает меню Food напрямую: алиас и повторное сопоставление не зависят от PhotoText и кнопки «Вкл. доступ AI». Удалённый origin берёт тот же каталог через PhotoText. Блюдо вне выбранных категорий в scope не входит.

**Склейка.** `SchedulePhotoObservationAggregator` объединяет наблюдения с одним нормализованным ключом и одним `reason`, даты сливает и сортирует. Строка с `reason` не смешивается со строкой без него: день вне окна не попадает в даты сопоставления.

Дальше по каждой строке, по порядку. Первый сработавший шаг заканчивает строку.

1. **Вне окна.** `reason` непустой (`out_of_window`) → `skipped`. Каталог не смотрится.
2. **Пустой ключ.** После нормализации не осталось текста → `not_found`.
3. **Алиас.** Пара из `phototext-dish-aliases.md` обязательна. Канон ищется только в scope, отката к сырой надписи нет. Один id → `matched`. Ноль → `not_found`. Больше одного id → `ambiguous`.
4. **Каталог без алиаса.** `SchedulePhotoScopeLexicon`:
   - полное имя: тот же нормализованный ключ или тот же набор значимых слов (порядок не важен);
   - если пусто — имя без состава в скобках и без точки в конце (`Овощи на пару (брокколи, …)` сравнивается и как «Овощи на пару»);
   - если снова пусто — обрезанное окончание: столько же слов слева направо, слово совпадает или является началом слова блюда не короче 4 букв, непрочитанный хвост не длиннее 3 букв («тушен» → «тушеная»; «карт» не становится «картофель»). Хотя бы одно слово короче. Несколько таких блюд остаются `ambiguous`;
   - если снова пусто — каждое слово строки целиком входит в имя без состава в скобках, и такое блюдо в scope ровно одно («Кальмарик» → «Салат "Кальмарик"»). Scope собран только из категорий прогона, блюда других категорий не сравниваются. Несколько таких блюд в выбранных категориях остаются `ambiguous`.
5. **Составная строка**, только если шаг 4 дал `not_found`. `SchedulePhotoCompoundLineSplitter`:
   - `;` и `,` — список кусков, каждый кусок снова ищется в scope. Если хотя бы один кусок — одно блюдо, каждый кусок становится своей строкой: однозначное блюдо → `matched`, кусок без канона → `not_found` (алиас только на этот кусок), несколько кандидатов → `ambiguous`. Ни один кусок не блюдо каталога — строка не режется;
   - пробел — покрытие именами каталога целиком и однозначно (не больше 8 наборов).
   Алиас на всю сырую строку не записывается. Несколько одинаково полных покрытий по пробелам → `not_found` с пояснением, строка не режется.

Один id на совпадение. Одинаковое имя в двух категориях — два блюда, строка `ambiguous`.

**Нормализация ключа** (`MarkdownSchedulePhotoAliasDictionary`): trim, без кавычек, `ё` → `е`, один пробел, нижний регистр.

**Значимые слова** не включают вес и цену: `100 г`, `0,5 л`, `75 ₽`, `75 руб`.

## Что записывается в прогон

| Решение | Куда |
|---|---|
| `matched` | `match_result.matched`: id, канон, категория, даты. `raw_title` в снимке — уже кусок, если строка разрезана |
| `not_found`, `ambiguous` | `issues` (`dish_not_found` / `dish_ambiguous`) и `discarded` |
| `skipped` | только `discarded`, в issues нет |

`POST .../apply` шлёт в PhotoText только каноны matched (`SchedulePhotoStoredMatchEntries`, `includeIssues: false`). Issues retrieval остаются в отчёте прогона. `matched_count = 0` запись не начинает.

## Ручная правка словаря

`POST .../resolve-discarded` доступен создателю при `matched`.

Ручной `dish_name` пишется в `phototext-dish-aliases.md` до retrieval. Сбой записи алиаса retrieval не запускает. Для составной строки в словарь попадает `alias_title` куска, не вся сырая строка: пара «пюре булгур» → «Пюре» склеила бы два блюда навсегда. Один и тот же нормализованный сырой текст закрывается одним проходом.

`POST .../rematch` заново строит scope и гоняет retrieval по уже сохранённым наблюдениям. Из `applying` и `applied` снимок не перезаписывается. Новый OCR при этом не вызывается.

Путь словаря: `SCHEDULE_PHOTO_ALIASES_PATH`, иначе `.cursor/commands/phototext-dish-aliases.md`, иначе `service-c/phototext-dish-aliases.md`.

## Контракт sidecar

`POST /schedule-ocr`. До тела — секрет: заголовок `X-Schedule-Photo-Capture-Secret`, иначе `X-Briskly-Capture-Secret`. Секрет в env: `SCHEDULE_PHOTO_CAPTURE_SECRET`, иначе `BRISKLY_SYNC_CAPTURE_SECRET`. Пустой или неверный секрет → `401`, тело не читается.

Тело: `run_id` (uuid), `photo_key`, `date_from`, `date_to` (ровно 7 дней), `restaurant_id`, `category_ids[]`. Для прогона без модели — `llm_response`.

| Ответ | Когда |
|---|---|
| `202 { accepted, phase: "running" }` | `create`+`send` прошли, либо сразу для fixture |
| `400` | Невалидное тело, окно не 7 дней, `photo_key` вне корня |
| `503` | Нет callback URL, секрета, `CURSOR_API_KEY`, корня фото, либо handshake не удался |

Колбэк: `POST /api/food/internal/schedule-photo/ocr-complete`, заголовок `X-Schedule-Photo-Capture-Secret`. Тело — `run_id` и либо `observations`, либо `error`.

`SCHEDULE_PHOTO_CALLBACK_URL` пустой — URL выводится из `BRISKLY_SYNC_CALLBACK_URL` заменой хвоста `.../briskly-sync/match-complete` на `.../schedule-photo/ocr-complete`. Колбэк идёт с хоста sidecar на PHP (`http://127.0.0.1:8083/...`), не через `host.docker.internal`.
