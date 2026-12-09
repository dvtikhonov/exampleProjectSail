# briskly-sync

Node/TS пакет (Node ≥ 22.13): HTTP-клиент Briskly Business + MCP `food-source` / `briskly-target` + HTTP sidecar для PHP (`service-c`). Sidecar ведёт два сценария Cursor SDK: match цен Briskly и vision OCR графика (RAG, канон выбирает PHP).

См. также: [service-c README → Синхронизация Briskly](../service-c/README.md#синхронизация-briskly), [RAG фото графика](../service-c/docs/SCHEDULE_PHOTO_RAG.md).

## Возможности

- **HTTP sidecar** (`npm run sidecar`, порт `8791`): `POST /match`, `POST /match/abort`, `POST /schedule-ocr`, `POST /capture-token`, `GET /health`
- **MCP `food-source`**: `list_source_lines` → HTTP к service-c admin source-lines
- **MCP `briskly-target`**: `list_items` / `get_item` / `update_item_price` / `list_categories` / `create_item`
- **Match**: `Agent.create` + `send` с промптом **только** из PHP `ComboCatalogPromptDto` (ENUM + PromptBuilder); Node не дублирует system-текст
- **Async handshake**: `POST /match` ждёт `create`+`send`, отвечает **202** `{ accepted, phase: "running" }`; `stream`/`wait` в фоне → `POST` колбэк PHP `match-complete`. `POST /match/abort` глушит success-колбэк (SDK cancel нет — агент может доработать)
- **Классификация 1D/2B**: в admin-потоке — на PHP после колбэка (`match_lines`); CLI `runMatch` классифицирует локально (`PriceDiffBuilder` + `VpsOnlyCreateBuilder`, cap 25, drop briskly-only)
- **Apply**: детерминированный CLI по approvals (без LLM); в admin UI apply делает PHP напрямую в Briskly API
- **CDP capture-token**: JWT из уже запущенного Chrome (`playwright-core` `connectOverCDP`)

## Схема взаимодействия с service-c

```mermaid
sequenceDiagram
  autonumber
  participant PHP as service-c PHP
  participant SC as briskly-sync sidecar
  participant Chrome as Chrome CDP
  participant Cursor as Cursor SDK / LLM
  participant Briskly as briskly.business API

  Note over PHP,Briskly: 1. Захват Bearer при создании сессии
  PHP->>SC: POST /capture-token<br/>X-Briskly-Capture-Secret
  SC->>Chrome: connectOverCDP :9222
  Chrome-->>SC: Authorization JWT (не в логи)
  SC-->>PHP: 200 { token, source: cdp }

  Note over PHP,Briskly: 2. Snapshot каталога (PHP → Briskly, не sidecar)
  PHP->>Briskly: get-list (Bearer из cache)
  Briskly-->>PHP: items page N…

  Note over PHP,Briskly: 3. Async match handshake
  PHP->>SC: POST /match<br/>session_id, match_generation,<br/>prompt DTO, source_lines, briskly_snapshot
  SC->>Cursor: Agent.create + send
  alt handshake OK
    Cursor-->>SC: accepted
    SC-->>PHP: 202 { accepted, phase: running }
  else нет ключа / сеть / timeout / CursorAgentError
    SC-->>PHP: 503 { error }
  end

  Note over PHP,Briskly: 4. Фон sidecar (PHP-job уже завершён)
  SC->>Cursor: stream + wait (до BRISKLY_SYNC_LLM_TIMEOUT)
  Cursor-->>SC: raw LLM JSON
  SC->>SC: parseMatchJson → match_lines
  alt не abort этой generation
    SC->>PHP: POST .../match-complete<br/>X-Briskly-Capture-Secret<br/>match_lines | error
    PHP->>PHP: classify 1D/2B → matched / failed
  else abort
    Note right of SC: success-колбэк глушится
  end

  Note over PHP,Briskly: 5. Apply (admin UI) — PHP, не sidecar
  PHP->>Briskly: UPDATE price / CREATE item
```

Компоненты пакета относительно PHP:

```mermaid
flowchart TB
  subgraph service_c["service-c"]
    UI["AdminBrisklySyncPage"]
    API["Session / Internal API"]
    Svc["BrisklySyncSessionService"]
    Prompt["ComboCatalogPromptBuilder"]
    GW["HttpBrisklyCatalogGateway"]
  end

  subgraph sidecar["briskly-sync"]
    HTTP["sidecar.ts :8791"]
    Match["handleAsyncMatch"]
    CDP["captureBrisklyTokenFromCdp"]
    Orch["runMatch / startCursorRun"]
    MCP_F["MCP food-source"]
    MCP_B["MCP briskly-target"]
    Client["BrisklyHttpClient"]
  end

  BrisklyAPI["briskly.business"]

  UI --> API --> Svc
  Svc --> Prompt
  Svc -->|"POST /capture-token"| HTTP
  Svc -->|"POST /match / abort"| HTTP
  Svc -->|"apply UPDATE/CREATE"| GW --> BrisklyAPI
  HTTP --> Match --> Orch
  HTTP --> CDP
  Orch -.->|"опц. enable_mcp"| MCP_F
  Orch -.->|"опц. enable_mcp"| MCP_B
  MCP_B --> Client --> BrisklyAPI
  MCP_F -->|"source-lines"| API
  Match -->|"match-complete"| API
```

> Admin apply — только PHP gateway. `BrisklyHttpClient` в Node — CLI / MCP / `applyCli`.

## SchedulePhoto OCR (RAG)

Тот же sidecar, другой контракт. Модель видит фото и окно из 7 дней и возвращает сырые надписи. Каталог, словарь алиасов и выбор канона — в PHP (`SchedulePhotoLineRetriever`). Подробности retrieval, составных строк и apply — [service-c/docs/SCHEDULE_PHOTO_RAG.md](../service-c/docs/SCHEDULE_PHOTO_RAG.md).

```mermaid
sequenceDiagram
  autonumber
  participant PHP as service-c
  participant SC as sidecar :8791
  participant Disk as SCHEDULE_PHOTO_PHOTO_ROOT
  participant Cursor as Cursor vision

  PHP->>SC: POST /schedule-ocr<br/>X-Schedule-Photo-Capture-Secret<br/>run_id, photo_key, date_from, date_to
  SC->>Disk: readSchedulePhotoByKey
  SC->>Cursor: create + send (промпт без каталога)
  alt handshake OK
    SC-->>PHP: 202 { accepted, phase: running }
  else нет ключа / корня фото / secret / callback
    SC-->>PHP: 401 или 503
  end
  SC->>Cursor: stream + wait
  SC->>SC: groups → observations
  SC->>PHP: POST .../schedule-photo/ocr-complete<br/>observations или error
  Note over PHP: retrieval и apply — только PHP
```

`restaurant_id` и `category_ids` в теле обязательны и проверяются, в промпт не попадают. `SCHEDULE_PHOTO_ALIASES_PATH` sidecar не читает.

| Метод | Путь | Поведение |
|---|---|---|
| `POST` | `/schedule-ocr` | Секрет до чтения тела: `X-Schedule-Photo-Capture-Secret`, иначе `X-Briskly-Capture-Secret`. Секрет env: `SCHEDULE_PHOTO_CAPTURE_SECRET`, иначе `BRISKLY_SYNC_CAPTURE_SECRET`. Пустой или неверный → **401**. После `create`+`send` (или сразу для `llm_response`) → **202**. Нет callback URL, секрета, ключа, корня фото, handshake → **503**. Невалидное тело, окно не 7 дней, `photo_key` вне корня → **400**. Фон: parse JSON → колбэк `observations` или `error`. |

`photo_key` — относительный путь внутри `SCHEDULE_PHOTO_PHOTO_ROOT` (корень диска `service-c/storage/app/private`). Выход из каталога файл не отдаёт.

Колбэк: `SCHEDULE_PHOTO_CALLBACK_URL`. Если пусто, путь берётся из `BRISKLY_SYNC_CALLBACK_URL` заменой `.../briskly-sync/match-complete` на `.../schedule-photo/ocr-complete`. С хоста sidecar это обычно `http://127.0.0.1:8083/...`.

## Структура пакета

```
briskly-sync/
├── src/
│   ├── http/                 # sidecar, handleAsyncMatch, postMatchComplete, abort, schedule-ocr auth
│   ├── scheduleOcr/          # POST /schedule-ocr: промпт, разбор groups, чтение фото, колбэк
│   ├── orchestrator/         # runMatch, classify, prompt assert, parseMatchJson, MCP config
│   ├── tokenCapture/         # CDP capture + normalize/validate JWT
│   ├── client/               # BrisklyHttpClient, buildUpdate/CreatePayload, query
│   ├── mcp/                  # foodSource/, brisklyTarget/
│   └── cli/                  # match, apply, capture-token, brisklyClient
├── scripts/
│   ├── run-with-node22.sh    # обёртка engines.node
│   ├── start-chrome-cdp.ps1  # Windows: Chrome с --remote-debugging-port=9222
│   └── start-cdp-proxy.ps1   # Windows→WSL прокси CDP (порт 9223)
├── fixtures/                 # match-run.json, prompt-from-php.json
└── tests/                    # vitest (match, schedule OCR, classify, client, MCP, token)
```

## Команды

```bash
npm test
npm run match -- --fixture fixtures/match-run.json
npm run apply -- …          # CLI apply по approvals
npm run mcp:food-source
npm run mcp:briskly-target
npm run sidecar
npm run capture-token
npm run capture-token -- --write-env
npm run cli                 # BrisklyHttpClient CLI
```

## Env

См. `.env.example`. Секреты не коммитить.

| Переменная | Назначение |
|---|---|
| `CURSOR_API_KEY` | Live match (Node ≥ 22.13 через `scripts/run-with-node22.sh` / `.nvmrc`; без `node:sqlite` — fallback `JsonlLocalAgentStore`) |
| `CURSOR_MODEL` | Модель Cursor (default `default` = Auto; alias `auto`; Router Teams: `auto-smart`; фикс например `composer-2.5`) |
| `CURSOR_OPTIMIZE_FOR` | Только для `auto-smart`: `cost` / `balanced` / `intelligence` (default `balanced`) |
| `FOOD_SOURCE_BASE_URL` / `FOOD_SOURCE_AUTH_TOKEN` | MCP food-source → service-c |
| `BRISKLY_TOKEN` / `BRISKLY_BASE_URL` | CLI/MCP/apply (admin UI токен берёт через CDP, не из этого env) |
| `BRISKLY_SYNC_PORT` / `BRISKLY_SYNC_HOST` | Sidecar (default `8791` / `127.0.0.1`; для Docker PHP — `HOST=0.0.0.0`) |
| `BRISKLY_SYNC_ORCHESTRATOR_HANDSHAKE_TIMEOUT` | Handshake create+send → 202/503 (сек, default `60`) |
| `BRISKLY_SYNC_LLM_TIMEOUT` | Watchdog фона `wait` + PHP expire (сек, default `900`). **Не** на сокете PHP→sidecar после 202 |
| `BRISKLY_SYNC_CALLBACK_URL` | URL PHP `.../api/food/internal/briskly-sync/match-complete` **с хоста sidecar** (часто `http://127.0.0.1:8083/...`; не `host.docker.internal`) |
| `BRISKLY_CDP_URL` | CDP endpoint (default `http://127.0.0.1:9222`) |
| `BRISKLY_CDP_CAPTURE_TIMEOUT_MS` | Timeout наблюдения JWT (default `20000`) |
| `BRISKLY_SYNC_CAPTURE_SECRET` | Обязателен для `POST /capture-token` и колбэка match-complete. Для `/schedule-ocr` — запасной секрет, если `SCHEDULE_PHOTO_CAPTURE_SECRET` пуст |
| `SCHEDULE_PHOTO_CALLBACK_URL` | Колбэк `.../api/food/internal/schedule-photo/ocr-complete` с хоста sidecar. Пусто — выводится из `BRISKLY_SYNC_CALLBACK_URL` |
| `SCHEDULE_PHOTO_CAPTURE_SECRET` | Секрет `POST /schedule-ocr` и колбэка OCR. Пусто — `BRISKLY_SYNC_CAPTURE_SECRET` |
| `SCHEDULE_PHOTO_LLM_TIMEOUT` | Wait vision OCR, сек (default `900`) |
| `SCHEDULE_PHOTO_PHOTO_ROOT` | Корень фото на хосте sidecar (`service-c/storage/app/private`). Пусто — `POST /schedule-ocr` отвечает 503 |
| `SCHEDULE_PHOTO_ALIASES_PATH` | В retrieval не используется: словарь применяет PHP |

PHP смотрит на sidecar через `BRISKLY_SYNC_ORCHESTRATOR_URL` (в Docker: `http://host.docker.internal:8791`). Feature-тесты PHP — БД `sail_db_testing`.

### Sidecar HTTP

| Метод | Путь | Поведение |
|---|---|---|
| `POST` | `/match` | Тело: `session_id`, `match_generation` (uuid), `prompt`, `source_lines`, `briskly_snapshot`; опц. `llm_response` (fixture), `enable_mcp`. После успешного `create`+`send` (или сразу для fixture) → **202** `{ accepted: true, phase: "running" }`. Нет ключа/сети/`CursorAgentError` / handshake timeout / нет callback URL или secret → **503**. Невалидное тело → **400**. Фон: stream+wait+parse → колбэк `match_lines` или `error`. |
| `POST` | `/schedule-ocr` | Vision OCR графика. Секрет до тела. **202** после handshake, фон → колбэк `observations`. Канон не выбирает. См. [SchedulePhoto OCR (RAG)](#schedulephoto-ocr-rag) |
| `POST` | `/match/abort` | `{ session_id, match_generation }` — глушит success-колбэк этой generation |
| `POST` | `/capture-token` | Header `X-Briskly-Capture-Secret` → JWT из CDP |
| `GET` | `/health` | `{ ok: true, service: "briskly-sync" }` |

Тесты handshake: `npm test -- --run tests/handleAsyncMatch.test.ts` (202 после mock `send`, 503 на throw/timeout, abort глушит callback).

## CDP capture-token

Захват Bearer JWT из **уже запущенного** Chrome через `playwright-core` (`chromium.connectOverCDP`). JWT в логи не пишется (только `token_len` / `captured`).

### 1. Chrome с remote debugging

**Windows (рекомендуется скрипт):**

```powershell
powershell -File briskly-sync\scripts\start-chrome-cdp.ps1
```

Скрипт останавливает текущий Chrome и поднимает профиль с `--remote-debugging-port=9222`. Дальше не стартовать Chrome обычным ярлыком. Открыть/восстановить вкладку Briskly `/items`, войти при необходимости.

Проверка: `http://127.0.0.1:9222/json/version`. CDP endpoint: `http://127.0.0.1:9222`.

**Вручную (отдельный user-data):**

```bat
"%ProgramFiles%\Google\Chrome\Application\chrome.exe" --remote-debugging-port=9222 --user-data-dir="%TEMP%\chrome-briskly-cdp" --no-first-run https://briskly.business/items
```

**WSL:** если Chrome на Windows, порт `9222` должен быть доступен из WSL. Иначе:

```powershell
powershell -File briskly-sync\scripts\start-cdp-proxy.ps1
```

В `.env`: `BRISKLY_CDP_URL=http://<IP-Windows>:9223`.

**Linux Chrome:**

```bash
google-chrome --remote-debugging-port=9222 --user-data-dir=/tmp/chrome-briskly-cdp
```

### 2. Sidecar endpoint

```bash
# в .env: BRISKLY_SYNC_CAPTURE_SECRET=...  (+ при необходимости BRISKLY_CDP_URL)
npm run sidecar
```

```bash
curl -sS -X POST "http://127.0.0.1:8791/capture-token" \
  -H "X-Briskly-Capture-Secret: $BRISKLY_SYNC_CAPTURE_SECRET"
```

Ответы:

- `200` `{ "token": "<jwt>", "source": "cdp" }`
- `503` `{ "error": "capture_disabled" }` — секрет не задан в env sidecar
- `401` `{ "error": "unauthorized" }` — нет / неверный заголовок
- `503`/`422` `{ "error": "cdp_unavailable" | "no_briskly_tab" | "not_logged_in" | "no_token_observed" | "timeout" }`

### 3. CLI (для CLI/MCP, не для admin UI)

```bash
npm run capture-token                 # JWT в stdout
npm run capture-token -- --write-env  # записать BRISKLY_TOKEN в .env пакета
```

## Fixture match

`fixtures/match-run.json` содержит `prompt` как из PHP PromptBuilder + `llm_response`.
Прогон без Cursor: `npm run match -- --fixture fixtures/match-run.json`.
