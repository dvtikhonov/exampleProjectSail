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
  UI->>PHP: POST /runs<br/>useSchedulePhoto.startRun<br/>AdminSchedulePhotoController::store
  PHP->>PHP: фото на диск, прогон pending, окно 7 дней<br/>SchedulePhotoRunStarter::start<br/>dateToFrom, LaravelSchedulePhotoPhotoStore::storeFromLocalPath
  PHP-->>UI: 202 pending
  PHP->>Q: очередь OCR<br/>LaravelSchedulePhotoOcrQueue::dispatch
  Q->>PHP: pending → ocr_running<br/>RunSchedulePhotoOcrJob::handle<br/>SchedulePhotoOcrJobHandler::performQueuedOcr
  Q->>SC: POST /schedule-ocr, photo_key, окно дат<br/>SchedulePhotoOcrJobHandler::runOcrHandshake<br/>HttpSchedulePhotoOcrOrchestrator::start
  SC->>Cursor: create + send, фото без каталога<br/>handleAsyncScheduleOcr<br/>readSchedulePhotoByKey, buildScheduleOcrPrompt, startScheduleOcrRun
  SC-->>Q: 202 running
  Note over Q: job закончен, wait модели на sidecar

  SC->>Cursor: stream + wait<br/>runCursorBackground, awaitCursorRun
  Cursor-->>SC: JSON groups
  SC->>SC: groups → observations<br/>parseScheduleOcrJson
  SC->>PHP: POST .../ocr-complete, observations<br/>postScheduleOcrComplete
  PHP->>PHP: сохранить наблюдения<br/>InternalSchedulePhotoOcrController::complete<br/>SchedulePhotoOcrCompleter::completeFromObservations
  PHP->>PHP: retrieval по catalog scope<br/>SchedulePhotoRematcher::rematch<br/>SchedulePhotoLineRetriever::retrieve
  PHP->>PHP: matched + discarded<br/>SchedulePhotoRematcher::snapshot

  Mgr->>UI: разобрать discarded / подтвердить
  UI->>PHP: POST .../resolve-discarded или .../rematch<br/>useSchedulePhoto.resolveDiscardedRow / rematchRun<br/>AdminSchedulePhotoController::resolveDiscarded / rematch
  PHP->>PHP: resolve-discarded — алиас, затем retrieval<br/>SchedulePhotoDiscardedResolver::persistAlias<br/>FilesystemSchedulePhotoAliasesWriter::upsertPair<br/>SchedulePhotoRematcher::rematch<br/>rematch — только retrieval, SchedulePhotoRematcher::rematchOwned
  UI->>PHP: POST .../apply<br/>useSchedulePhoto.confirmApply<br/>AdminSchedulePhotoController::apply
  PHP->>PT: только каноны matched<br/>SchedulePhotoRunApplier::apply<br/>SchedulePhotoStoredMatchEntries::fromMatchResult<br/>HttpSchedulePhotoPhotoTextClient::apply
  PT-->>PHP: график записан
  PHP-->>UI: applied
```

Окно всегда ровно 7 дней: в форме только `date_from`, `date_to = date_from + 6` считает `SchedulePhotoRunStarter`.

## Схема RAG

Модель переписывает фото. Канон выбирает PHP: словарь и catalog scope в промпт не входят. В график уходят только строки `matched`. `discarded` человек закрывает новым алиасом или повторным retrieval по тем же наблюдениям, без нового OCR.

```mermaid
flowchart TD
  photo["Фото, origin, категории, date_from<br/>SchedulePhotoRunStarter::start"] --> ocr["briskly-sync: vision OCR<br/>без каталога и без словаря<br/>handleAsyncScheduleOcr<br/>startScheduleOcrRun"]
  ocr --> obs["observations: raw_title, dates, reason<br/>parseScheduleOcrJson"]
  obs --> agg["Склейка: один нормализованный ключ и один reason<br/>SchedulePhotoObservationAggregator::aggregate<br/>MarkdownSchedulePhotoAliasDictionary::normalizeKey"]
  agg --> row{"Строка<br/>SchedulePhotoLineRetriever::resolve"}

  row -->|"reason задан"| skipped["skipped: только discarded<br/>resolve, reason не пустой"]
  row -->|"ключ пустой<br/>normalizeKey"| nf["not_found"]
  row -->|"пара в словаре<br/>resolveCanon"| canon{"Канон в scope<br/>по полному имени<br/>SchedulePhotoScopeDishLookup::findScopeDishes"}
  canon -->|"одно блюдо"| ok["matched<br/>SchedulePhotoLineRetriever::decide"]
  canon -->|"ноль"| nf
  canon -->|"несколько id"| amb["ambiguous<br/>SchedulePhotoLineRetriever::decide"]

  row -->|"алиаса нет"| lex["Лексикон scope<br/>SchedulePhotoScopeLexicon::catalogCandidates"]
  lex -->|"одно блюдо"| ok
  lex -->|"несколько id"| amb
  lex -->|"ноль"| cut{"Разрез строки<br/>SchedulePhotoCompoundLineSplitter::split"}
  cut -->|"полное покрытие<br/>isComplete"| parts["несколько matched, даты общие<br/>resolve по split.parts"]
  cut -->|"список: хотя бы один кусок — блюдо<br/>hasSeparateLines"| segs["строка на каждый кусок<br/>resolve по split.segments"]
  cut -->|"пояснение без строк<br/>note"| nfNote["одна not_found и пояснение<br/>resolve по split.note"]
  cut -->|"пусто"| word{"Одно слово<br/>внутри имени без скобок<br/>SchedulePhotoScopeLexicon::singleWordCandidates"}
  word -->|"одно блюдо"| ok
  word -->|"несколько id"| amb
  word -->|"ноль"| nf

  ok --> snap["снимок: matched, issues, discarded<br/>SchedulePhotoRematcher::snapshot"]
  parts --> snap
  segs --> snap
  amb --> snap
  nf --> snap
  nfNote --> snap
  skipped --> snap

  snap --> human{"Есть discarded"}
  human -->|"resolve-discarded"| dict["алиас куска, затем retrieval<br/>SchedulePhotoDiscardedResolver::persistAlias<br/>FilesystemSchedulePhotoAliasesWriter::upsertPair<br/>SchedulePhotoRematcher::rematch"]
  human -->|"rematch"| again["retrieval по сохранённым наблюдениям<br/>SchedulePhotoRematcher::rematchOwned"]
  dict --> snap
  again --> snap
  snap --> apply["apply: только каноны matched<br/>SchedulePhotoRunApplier::apply<br/>SchedulePhotoStoredMatchEntries::fromMatchResult<br/>HttpSchedulePhotoPhotoTextClient::apply"]
```

Лексикон, пока алиаса на всю строку нет, идёт сверху вниз и останавливается на первом непустом наборе (`SchedulePhotoScopeLexicon::catalogCandidates`, шаги 1–3). Шаг 4 — отдельный вызов `singleWordCandidates`, уже после пустого разреза.

1. полное имя: тот же ключ или тот же набор значимых слов (`collect`, полное имя);
2. имя без состава в скобках и без точки в конце (`collect` по `withoutComposition`);
3. обрезанное окончание (`abbreviatedCandidates`, `isTruncatedEnding`). Несколько таких блюд — `ambiguous`, до разреза дело не доходит.
4. одно значимое слово внутри имени без скобок (`singleWordCandidates`) — только если шаги 1–3 и разрез строки пусты. В строке ровно одно такое слово: вес и цена по-прежнему не слова. Слово ищется как отдельный токен, не как кусок другого слова («карт» не становится «картофель»). Слово только внутри скобок не считается («яйцо» в составе салата — пустой набор). Одно блюдо — `matched` («Кальмарик» → «Салат "Кальмарик"»). Несколько — `ambiguous`, один id не выбирается («пюре» при двух картофельных пюре). Ноль — прежний `not_found`.

Составная строка начинается лишь после пустых шагов 1–3, до шага 4. Кусок ищется наоборот: сначала имя каталога, алиас — если в каталоге пусто. Поиск одного слова внутри более длинного имени кусок не вызывает.

```mermaid
flowchart TD
  subgraph lineSplit [Разрез строки]
    whole["Целая строка не найдена<br/>SchedulePhotoLineRetriever::resolve<br/>catalogCandidates пуст"] --> punct{"Есть ; или ,<br/>SchedulePhotoCompoundLineSplitter::punctuationSplit"}
    punct -->|"полное покрытие<br/>isComplete"| done["несколько matched<br/>SchedulePhotoCompoundSplit.parts"]
    punct -->|"хотя бы один кусок — блюдо<br/>hasSeparateLines"| lines["кусок = своя строка<br/>SchedulePhotoCompoundSplit.segments"]
    punct -->|"ни один кусок не узнал каталог"| words["Покрытие значимыми словами<br/>wordCovers<br/>SchedulePhotoSignificantTokens::ordered"]
    words -->|"ровно одно покрытие"| done
    words -->|"два и больше наборов<br/>ambiguousCoversNote"| hold["не режем: перечислены наборы"]
    words -->|"больше 8 наборов<br/>MAX_COVERS, wordCovers → null"| overflow["пояснение списка, иначе не режем"]
    words -->|"покрытия нет"| plain["пояснение списка или пустой разрез<br/>punctuation note или пустой CompoundSplit"]
  end

  subgraph piece [Как узнаётся кусок]
    chunk["Кусок<br/>classifyPhrase"] --> cat{"Полное имя, имя без скобок,<br/>обрезанное окончание<br/>classify → ScopeLexicon::catalogCandidates"}
    cat -->|"одно блюдо"| dish["блюдо каталога<br/>kind = dish"]
    cat -->|"несколько"| many["кусок без канона<br/>kind = ambiguous или none"]
    cat -->|"ноль"| alias{"Алиас куска в scope<br/>MarkdownSchedulePhotoAliasDictionary::resolveCanon<br/>SchedulePhotoScopeDishLookup::findScopeDishes"}
    alias -->|"одно блюдо"| dish
    alias -->|"иначе"| many
  end
```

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
3. **Алиас.** Пара из `phototext-dish-aliases.md` обязательна и закрывает строку. Канон ищется в scope только по полному нормализованному имени: без сокращения и без перестановки слов. Отката к сырой надписи нет. Один id → `matched`. Ноль → `not_found`. Больше одного id → `ambiguous`.
4. **Каталог без алиаса.** `SchedulePhotoScopeLexicon`, первый непустой набор:
   - полное имя: тот же нормализованный ключ или тот же набор значимых слов (порядок не важен). Короткое имя каталога побеждает длинное: «гречка» не становится «Гречка с грибами». Запятая, которая не меняет набор слов, тоже совпадает здесь («рис, с овощами» = «рис с овощами») и до разреза не доходит;
   - если пусто — имя без состава в скобках и без точки в конце. Блюдо, у которого имя без скобок совпадает с полным, на этом шаге не дублируется. Точное короткое имя из шага выше не смешивается с тем же именем плюс состав. Два разных состава одного короткого имени остаются `ambiguous`;
   - если снова пусто — обрезанное окончание: столько же слов слева направо, слово совпадает или является началом слова блюда не короче 4 букв, непрочитанный хвост не длиннее 3 букв («тушен» → «тушеная»; «карт» и «карт.» не становятся «картофель»). Хотя бы одно слово короче. Несколько таких блюд остаются `ambiguous`. Одно слово внутри более длинного имени на этом шаге не ищется.
5. **Составная строка**, только если шаг 4 дал `not_found`. Целое имя каталога на части не режется: при блюде «Пюре булгур» строка «пюре булгур» остаётся одним блюдом, даже если рядом есть «Пюре» и «Булгур». При блюде с именем «Пюре» разрез «пюре булгур» по-прежнему берёт короткое имя, не «Картофельное пюре».

   `SchedulePhotoCompoundLineSplitter` принимает полное однозначное покрытие из двух и более блюд. Кусок ищется не как целая строка: сначала лексикон каталога, алиас — только если в каталоге пусто. Хвостовая точка куска снимается до поиска.
   - `;` и `,` — список. Полное покрытие принимается сразу и покрытие словами уже не считается;
   - в том же списке достаточно одного узнанного блюда, чтобы каждый кусок стал своей строкой: однозначный кусок — `matched`, несколько кандидатов — `ambiguous`, пустой — `not_found` с `aliasFragment` этого куска. Покрытие словами для такого списка уже не считается;
   - ни один кусок не узнал каталог, или разделителя нет — покрытие значимыми словами слева направо, не больше 8 наборов. Ровно одно такое покрытие принимается;
   - несколько наборов или больше 8 — строка не режется, одна `not_found` с пояснением.

   Неузнанный кусок не становится `matched`. Даты каждой строки — даты исходного наблюдения. `raw_title` в снимке — уже кусок. Алиас пишется на кусок без канона, не на всю сырую строку. Несколько таких кусков — у каждого свой `aliasFragment`.

6. **Одно слово внутри имени без скобок**, только если шаг 4 пуст и разрез (шаг 5) тоже пуст: нет полного покрытия и нет пояснения разреза. В запросе ровно одно значимое слово; вес и цена по-прежнему не слова. Слово ищется как отдельный токен имени без круглых скобок, не как кусок другого слова: «карт» не становится «картофель». Слово только внутри скобок не считается: «яйцо» в составе салата даёт пустой набор. Одно такое блюдо — `matched` («Кальмарик» → «Салат "Кальмарик"»; рядом «Кальмары в сметанном соусе» не выбираются). Несколько — `ambiguous`, один id не выбирается («пюре» при двух картофельных пюре). Ноль — прежний `not_found`. Кусок составной строки этим шагом не ищется.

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

Ручной `dish_name` пишется в `phototext-dish-aliases.md` до retrieval. Сбой записи алиаса retrieval не запускает. Пустой `dish_name` берёт канон из уже существующей пары и новую строку словаря не добавляет. Канона нет ни в теле, ни в словаре — `422`. Канон вне scope — тоже `422`, словарь при этом не меняется.

Для составной строки в словарь попадает `alias_title` куска, не вся сырая строка: пара «пюре булгур» → «Пюре» склеила бы два блюда навсегда. Если разрез уже полный, пара не пишется: строку закроет следующий retrieval. Если резать нельзя и куска для алиаса нет — `422`, повторный retrieval не запускается. Один и тот же нормализованный сырой текст закрывается одним проходом.

Даты. Дни с фото на discarded, если они внутри окна, важнее тела запроса. Дней с фото нет — берутся даты из запроса, но не все семь дней окна. Наблюдение без даты внутри окна получает эти дни. Наблюдение, у которого дата с фото уже есть, не перезаписывается. Совпадающего наблюдения нет — строка добавляется к наблюдениям. День вне окна (`reason`) этот проход не трогает.

Чтение прогона не меняет снимок. `SchedulePhotoAdminViewBuilder` только подсказывает UI: `suggested_canon` из словаря, `suggested_in_scope`, живой разрез составной строки и `alias_title` куска.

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
