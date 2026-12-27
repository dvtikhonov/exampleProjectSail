# service-k — кабинет покупателя

Прототип кабинета торговой компании: покупатель открывает прямую ссылку и видит, как обрабатывается заявка. Вход, регистрация и профиль не нужны.

Стек: Laravel 13 (PHP 8.4) и Vue 3 SPA. Каркас UI: Blade + Vite + Vue Router + Tailwind. Без обязательного Sanctum.

Порт по умолчанию: **8091** (`SERVICE_K_PORT`). Vite dev: **5176** (`SERVICE_K_VITE_PORT`).

Публичный кабинет: [https://buyers-cabinet.94-228-117-27.sslip.io/](https://buyers-cabinet.94-228-117-27.sslip.io/). Вход не нужен.

| Документ | Назначение |
|---|---|
| [корневой README](../README.md) | Docker, gateway, общая инфраструктура |

## Стек

- Laravel 13, Vue 3 (`<script setup>`), Vue Router, axios, Tailwind CSS 4, Vite 8
- Docker-образ `service-k` (PHP 8.4 + Node 22), `php artisan serve` на внутреннем порту `8000`
- Учебные данные: JSON и PDF в `storage/demo/` (`order.json`, `positions.csv`, `invoice-demo.pdf`)
- SQLite-файл `database/database.sqlite` только для каркаса Laravel; заявки в таблицах не хранятся
- MySQL, очередь и отдельная БД `service_k_db` для прототипа не нужны
- PHPUnit: SQLite `:memory:` (`phpunit.xml` и `.env.testing`)

Модульный монолит: один Laravel-процесс, модули `Shared`, `BuyerRequest`, `Offer`, `Invoice`. Модуль не читает внутренности другого модуля. `BuyerRequest` собирает снимок страницы через публичные контракты `Offer` и `Invoice`. Публичное API без `auth:sanctum`.

### Почему выбран этот стек

- **Laravel 13 и PHP 8.4** — тот же каркас, что у соседних сервисов монорепозитория. Для прототипа хватает маршрутов, валидации query, JSON-ответов и отдачи файла. Отдельный API-фреймворк не нужен.
- **Vue 3 SPA, Vue Router, Vite, Tailwind CSS 4** — экран заявки собирается из небольших блоков: статусы, позиции, итог, счёт. Кабинет открывается по прямой ссылке, без Sanctum.
- **Один процесс Laravel + SPA** — страница и API живут на одном origin. Покупателю не нужен отдельный фронтенд-хостинг и CORS.
- **JSON и PDF в `storage/demo/`** — учебная заявка уже дана файлами. Для обязательного прототипа этого достаточно: суммы, статусы и счёт воспроизводятся без миграций заявок.
- **SQLite** — только каркас Laravel (сессии, служебные таблицы). MySQL, очередь и `service_k_db` для демо не требуются.
- **Docker** — одинаковый запуск локально и при публикации: PHP 8.4, Node 22, сборка SPA и `artisan serve` внутри образа.
- **Модули и контракты** — заявка, предложение и счёт разделены по смыслу экрана. Так проще заменить JSON-репозиторий на хранение в БД, не переписывая страницу.

## Бэкенд прототипа

Бэкенд реализован и входит в тот же сервис `service-k`. Его назначение — отдать покупателю учебную заявку и счёт без входа.

Что делает текущий бэкенд:

- читает `storage/demo/order.json` и накладывает демо-пресет;
- считает статусы, следующий шаг, позиции и итог в копейках;
- валидирует query `demo`;
- отдаёт JSON для SPA;
- скачивает учебный `invoice-demo.pdf`, когда предложение готово и ещё не оплачено.

Это прототипный бэкенд кабинета. Учётной системы, записи заявок в БД и проведения оплаты в нём нет. Страница работает через HTTP API сервиса.

## Предлагаемая серверная архитектура

Ниже — целевая схема, если кабинет развивать дальше. В текущем прототипе она не реализована.

### Хранение заявок

- Таблица заявок: номер, публичный токен ссылки, статусы обработки и оплаты, реквизиты плательщика.
- Таблица позиций: исходное наименование клиента, предложение поставщика, количество, цена в копейках, статус `matched` / `pending`.
- Таблица счетов: номер, заявка, сумма, путь к PDF, признак доступности.
- Файлы счетов — в файловом хранилище сервиса, рядом с записью счёта.
- Источник изменений — учётная система или внутренний контур менеджера. Кабинет покупателя эти данные только читает.

### API

Публичные методы покупателя, доступ по токену ссылки:

| Метод | Путь | Назначение |
|---|---|---|
| `GET` | `/api/requests/{token}` | Снимок заявки для страницы |
| `GET` | `/api/requests/{token}/invoice` | Мета счёта |
| `GET` | `/api/requests/{token}/invoice/download` | Скачивание PDF |

Внутренние методы для менеджера или интеграции, уже с авторизацией:

| Метод | Путь | Назначение |
|---|---|---|
| `POST` | `/api/internal/requests` | Создать заявку и выдать ссылку покупателю |
| `PATCH` | `/api/internal/requests/{id}` | Обновить статусы, позиции и оплату |
| `POST` | `/api/internal/requests/{id}/invoice` | Сформировать или заменить PDF счёта |

Текущие учебные пути `/api/requests/current?...` можно оставить только для демо.

### Права доступа

- Покупатель открывает заявку по секретной ссылке с токеном. Логин, регистрация и профиль не обязательны.
- Токен даёт доступ только к своей заявке и своему счёту.
- Менеджер и интеграция работают через внутреннее API с отдельной авторизацией.
- Публичная ссылка не показывает чужие заявки и не даёт менять статусы.

### Работа со счетами

- PDF формируется, когда все позиции подобраны.
- Скачать счёт можно при готовом предложении. После оплаты кабинет показывает статус «Оплачено» и этап отгрузки.
- Сумма счёта совпадает с итогом подобранных позиций.
- Пока позиция ожидает подбора, она не входит ни в итог, ни в счёт.
- Оплату проводит платёжный контур компании. Кабинет только показывает статус и отдаёт файл.

## Пользовательский сценарий

Покупатель открывает ссылку и сразу видит свою заявку. SPA читает query `demo` и запрашивает один снимок `GET /api/requests/current`.

На первом экране сверху вниз:

1. Номер заявки, прогресс подбора, статус обработки и статус оплаты — две независимые шкалы.
2. «Что происходит сейчас»: текущий шаг и нужно ли действие покупателя.
3. «Этапы обработки»: пройденные, текущий и будущие этапы. Подпись шкалы: оплата идёт отдельно и сама по себе этапы не двигает.
4. Реквизиты плательщика с пометкой «Вымышленные реквизиты».
5. Позиции: исходное наименование клиента и предложенный товар поставщика.
6. Итог по оценённым позициям. Пока сумма предварительная, рядом бейдж «Сумма предварительная».
7. Блок «Счёт» и кнопка «Скачать счёт» (PDF).
8. Демо-переключатель состояний внизу страницы.

Переключатель не маскируется под рабочие действия покупателя: это служебный блок «Демо-режим». Отдельной админки нет. Неизвестные клиентские пути Vue Router показывают экран «Страница не найдена» и оставляют исходный URL. Заявка открывается по `/`.

Основное учебное состояние (как в `order.json`, пресет `partial-unpaid`):

- заявка **№853933**, оплата `unpaid`, валюта RUB;
- подобрано **9 из 10** позиций, итог оценённых: **131 786,00 ₽**. В `order.json` это поле `totalKopecks` (`13178600`). В JSON API то же число приходит как `data.totals.matchedTotalKopecks`, на экране — `data.totals.matchedTotalFormatted`;
- плательщик: ООО Учебный покупатель, ИНН 0000000000, КПП 000000000, «Учебный адрес, дом 0», `buyer@example.com` — вымышленные реквизиты;
- счёт **DEMO-853933**, файл `invoice-demo.pdf`; в PDF входят только 9 подобранных позиций;
- позиция 10: «Тройник DN160/110 45°», 4 шт., статус `pending`, без цены.

Покупателю на этом экране: дождаться подбора оставшейся позиции. Прототип оплату не проводит.

## Статусы глазами покупателя

Обработка заявки и оплата разделены.

### Обработка заявки

| Код | Подпись | Смысл |
|---|---|---|
| `received` | Заявка принята | Компания получила список товаров |
| `matching` | Подбираем товары | Идёт подбор предложений поставщиков |
| `offer_partial` | Предложение частично готово (90%) | Текущие учебные данные: 9 из 10 позиций, счёт ещё недоступен, итог предварительный |
| `offer_ready` | Предложение готово | Все позиции подобраны, итог окончательный по составу |
| `fulfilling` | Готовим отгрузку | После оплаты |
| `shipped` | Отгружено | Товары отгружены |

Процент в подписи `offer_partial` считается из числа подобранных позиций. Этапы `received` и `shipped` есть на шкале; отдельного демо-пресета, где они текущие, сейчас нет.

### Оплата (отдельный бейдж)

| Код | Подпись |
|---|---|
| `unpaid` | Не оплачено |
| `paid` | Оплачено |

Переходы обработки: `received` → `matching` → `offer_partial` → `offer_ready`. Оплата сама по себе обработку не двигает: скачать счёт можно на `offer_ready` при `unpaid`. Этап `fulfilling` в демо показывается вместе с `paid`.

На готовом неоплаченном предложении блок «Что происходит сейчас» просит скачать счёт и оплатить его. Кнопка скачивания работает; оплату прототип не проводит.

### Демо-пресеты

| `demo` | Обработка | Оплата | Что видно |
|---|---|---|---|
| `matching` | `matching` | `unpaid` | Подбор ещё идёт, все 10 позиций `pending`, итог на экране «—», счёта нет, кнопка неактивна с пояснением |
| `partial-unpaid` (по умолчанию) | из состава позиций `order.json` | `unpaid` | Позиции как в файле. Сейчас 9 из 10 → `offer_partial`, итог 131 786,00 ₽, кнопка счёта неактивна. Если все строки `matched` — `offer_ready` и счёт доступен; если ни одной — `matching` |
| `offer-ready-unpaid` | `offer_ready` | `unpaid` | 10 из 10, итог **139 286,00 ₽**, счёт доступен, не оплачено |
| `paid-fulfilling` | `fulfilling` | `paid` | Оплачено, готовим отгрузку, итог 139 286,00 ₽, кнопка счёта неактивна с пояснением |

Пустой или отсутствующий `demo` даёт пресет по умолчанию. Неизвестный `demo` даёт `422` с текстом допустимых значений.

Поле `paymentStatus` в `order.json` обязательно и проверяется как `unpaid` или `paid`. На экран оно не попадает: оплату кабинета задаёт только демо-пресет. Если в файле будет `paid`, пресет по умолчанию всё равно покажет «Не оплачено».

Поле `invoice.filename` обязательно и принимается только как безопасное имя файла: basename без `/`, `\` и управляющих символов. Такое имя попадает в мету счёта и в `Content-Disposition` при скачивании.

Для пресетов `offer-ready-unpaid` и `paid-fulfilling` каждая `pending`-позиция получает учебное предложение поставщика. У учебной десятой строки это «Тройник ПВХ для наружной канализации DN160/110, 45°», артикул `DEMO-010`, цена **1 875,00 ₽**, сумма строки **7 500,00 ₽**, срок «5-7 рабочих дней после оплаты». У другой незакрытой строки артикул собирается из её `id` (`DEMO-007` для позиции 7), имя поставщика берётся из наименования клиента, цена и срок те же. Это демо-надстройка, в исходном `order.json` незакрытые позиции остаются `pending`. Итог и доступность счёта считаются уже по дополненному составу.

## Позиции и итог

Для каждой строки:

- наименование из заявки клиента;
- предложенный товар поставщика и артикул, если позиция подобрана;
- количество и единица;
- цена и сумма;
- срок отгрузки, если известен.

Связь «клиент ↔ поставщик» показана двумя названиями в одной карточке или строке. На desktop — таблица, на телефоне — карточки.

Позиция `pending` отображается как «Ожидает подбора», цена и сумма — «—», без вида ошибки и без 0 ₽. В итог она не входит.

Итог основного экрана: **131 786,00 ₽** по 9 позициям. Рядом бейдж «Сумма предварительная», пока не подобрана 1 позиция. На пресете `matching` итог показывается как «—». На готовом предложении итог **139 286,00 ₽**, бейджа предварительной суммы нет. Суммы на экране считаются из копеек и всегда показываются с двумя знаками после запятой.

## Счёт

`GET /api/requests/current/invoice/download` отдаёт `invoice-demo.pdf` с `Content-Disposition: attachment`. Кнопка на странице реально скачивает файл.

На пресетах `matching` и `paid-fulfilling` скачивание недоступно (`409`), под кнопкой показывается причина. Для `matching`: «Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.» Для текущего `partial-unpaid` (9 из 10): «Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.» Для `paid-fulfilling`: «Заявка уже оплачена, скачивать счёт не нужно. Компания готовит отгрузку.» Когда предложение готово и ещё не оплачено — в том числе если пресет по умолчанию читает полностью подобранный `order.json` — кнопка отдаёт тот же учебный `invoice-demo.pdf`. PDF не пересобирается под 10 позиций: это один файл из `storage/demo/`.

## API

Все маршруты публичные. JSON бизнес-ответов обёрнут в `data`. `HEAD` для GET-маршрутов разрешён, изменяющие методы дают `405`.

| Метод | Путь | Описание |
|---|---|---|
| `GET` | `/up` | Health check Laravel. С `Accept: application/json` — `{"status":"up"}`. Без этого заголовка — HTML-страница «Application up», заголовок вкладки `service-k` |
| `GET` | `/api/health` | Health JSON сервиса: `{"status":"ok","service":"service-k"}` |
| `GET` | `/api/requests/current?demo=` | Снимок заявки: статусы, следующий шаг, шкала, реквизиты, позиции, итог, мета счёта, список пресетов |
| `GET` | `/api/requests/current/lines?demo=` | Позиции предложения и итог |
| `GET` | `/api/requests/current/invoice?demo=` | Мета учебного счёта |
| `GET` | `/api/requests/current/invoice/download?demo=` | Скачивание PDF |

Query `demo` необязателен. Допустимые значения: `matching`, `partial-unpaid`, `offer-ready-unpaid`, `paid-fulfilling`.

SPA для страницы использует только `GET /api/requests/current`. Маршруты `lines` и `invoice` оставлены как отдельные публичные срезы того же снимка.

Неизвестный путь `/api` или `/api/*` отвечает `404` JSON с полем `message`. Оболочка кабинета эти пути не перехватывает.

Корневой `routes/api.php` содержит только `/api/health`. Бизнес-маршруты подключают провайдеры модулей.

## Структура

```
service-k/
├── app/Modules/
│   ├── Shared/         # деньги в копейках, демо-пресет, JSON/PDF адаптеры
│   ├── BuyerRequest/   # номер, плательщик, статусы, следующий шаг, шкала
│   ├── Offer/          # позиции client/supplier, matched | pending
│   └── Invoice/        # мета счёта и скачивание PDF
├── bootstrap/providers.php
├── config/demo.php     # пути к order.json и invoice-demo.pdf
├── resources/js/spa-app/
│   ├── shared/
│   ├── modules/request/
│   ├── modules/offer/
│   ├── modules/invoice/
│   └── modules/demo/
├── storage/demo/       # order.json, positions.csv, invoice-demo.pdf
├── routes/api.php      # только /api/health; бизнес-маршруты — в модулях
├── tests/
│   ├── Feature/
│   ├── Unit/
│   └── Architecture/ModuleIsolationTest.php
├── Dockerfile
└── docker-entrypoint.sh
```

### Диаграмма модулей

Стрелка означает зависимость: модуль вызывает публичный контракт или компонент другого модуля. `Shared` доступен всем. `BuyerRequest` собирает снимок страницы через контракты `Offer` и `Invoice`. `Offer` и `Invoice` работают независимо друг от друга. Границы PHP-модулей проверяет `tests/Architecture/ModuleIsolationTest`.

```mermaid
flowchart TB
    subgraph spa [SPA resources/js/spa-app]
        RequestMod["request<br/>страница заявки"]
        OfferMod["offer<br/>позиции и итог"]
        InvoiceMod["invoice<br/>скачивание PDF"]
        DemoMod["demo<br/>переключатель пресетов"]
        SharedSpa["shared<br/>axios, форматтеры, бейджи"]
        RequestMod --> OfferMod
        RequestMod --> InvoiceMod
        RequestMod --> DemoMod
        RequestMod --> SharedSpa
        OfferMod --> SharedSpa
        InvoiceMod --> SharedSpa
    end

    subgraph backend [app/Modules]
        BuyerRequest["BuyerRequest<br/>номер, статусы, следующий шаг"]
        Offer["Offer<br/>позиции matched / pending"]
        Invoice["Invoice<br/>мета счёта и PDF"]
        Shared["Shared<br/>деньги, пресет, JSON и PDF"]
        BuyerRequest -->|"OfferLinesQueryInterface"| Offer
        BuyerRequest -->|"InvoiceQueryInterface"| Invoice
        BuyerRequest --> Shared
        Offer --> Shared
        Invoice --> Shared
    end

    Files["storage/demo/<br/>order.json, invoice-demo.pdf"]

    RequestMod -->|"GET /api/requests/current"| BuyerRequest
    InvoiceMod -->|"GET .../invoice/download"| Invoice
    Shared --> Files
```

| Модуль | Ответственность | Публичный вход |
|---|---|---|
| `Shared` | Деньги в копейках, демо-пресет, чтение `order.json` и PDF | `DemoScenarioResolverInterface`, `DemoOrderRepositoryInterface`, `InvoiceFileRepositoryInterface` |
| `BuyerRequest` | Номер, плательщик, статусы, следующий шаг, шкала | `GET /api/requests/current` |
| `Offer` | Позиции client/supplier, `matched` / `pending`, итог | `OfferLinesQueryInterface`, `GET /api/requests/current/lines` |
| `Invoice` | Мета счёта и скачивание PDF | `InvoiceQueryInterface`, `GET /api/requests/current/invoice`, `GET .../invoice/download` |

### Диаграмма слоёв домена

Запрос идёт сверху вниз: HTTP принимает вход, домен считает снимок, инфраструктура читает учебные файлы. Сервисы зависят от контрактов. Репозитории реализуют порты `Shared` и отдают `*Record`. `Illuminate` остаётся в HTTP, `routes.php` и `Providers`. В `Services`, `Contracts`, `DTO` и `Enums` его запрещает `ModuleIsolationTest`.

```mermaid
flowchart TB
    subgraph client [Клиент]
        SPA[Vue SPA]
    end

    subgraph http [HTTP-слой]
        Routes["routes.php модулей"]
        FR[DemoPresetRequest]
        Ctrl[Controllers]
        Res[JsonResource]
    end

    subgraph domain [Домен]
        Con[Contracts]
        Svc[Services]
        Types["DTO, Record, Enum, Exceptions"]
        Svc --> Con
        Svc --> Types
    end

    subgraph infra [Инфраструктура]
        Repo["Repositories Shared<br/>JSON и PDF"]
        Prov[Providers]
        Cfg[config/demo.php]
        Repo --> Con
        Repo --> Types
        Cfg --> Repo
        Prov -.->|биндинг| Con
        Prov --> Svc
        Prov --> Repo
    end

    subgraph data [Учебные данные]
        Files["storage/demo/<br/>order.json, invoice-demo.pdf"]
    end

    SPA --> Routes --> FR --> Ctrl
    Ctrl --> Con
    Repo --> Files
    Ctrl --> Res --> SPA
```

| Слой | Каталоги | Что делает | Laravel |
|---|---|---|---|
| HTTP | `Http/`, `routes.php` | Валидация `demo`, вызов контракта, JSON и PDF | да |
| Домен | `Services/`, `Contracts/`, `DTO/`, `Enums/`, `Exceptions/` | Статусы, позиции, итог, мета счёта, деньги в копейках | нет |
| Инфраструктура | `Repositories/`, `Providers/`, `config/demo.php` | Чтение файлов, биндинг контрактов, пути к демо | `Providers` — да; репозитории работают с файлами PHP |
| Данные | `storage/demo/` | `order.json`, `positions.csv`, `invoice-demo.pdf` | нет |

Контроллер валидирует вход, в том числе `demo`. Сервис зависит от контрактов, DTO и Enum. Учебные данные читает репозиторий, не контроллер. Пути к файлам задаются в `config/demo.php`.

## Локальный запуск

Команды выполняются из корня монорепозитория. Нужны Docker и Docker Compose. Файл `service-k/.env` должен существовать до `up`: compose монтирует его в контейнер.

```bash
cp service-k/.env.example service-k/.env
docker compose build service-k
docker compose up -d service-k gateway
docker compose exec service-k php artisan key:generate
```

Прямой доступ: [http://localhost:8091/](http://localhost:8091/)  
Health: [http://localhost:8091/up](http://localhost:8091/up)

Через gateway: [http://cabinet.localhost:8080/](http://cabinet.localhost:8080/)  
Нужна запись в `/etc/hosts` (Linux/WSL), если имя не резолвится само:

```text
127.0.0.1 cabinet.localhost buyers-cabinet.localhost
```

Gateway маршрутизирует `cabinet.localhost`, `cabinet.*`, `buyers-cabinet.localhost` и `buyers-cabinet.*` в `service-k` без `auth_request`. Демо открывается без входа. На VPS публичное имя — `buyers-cabinet.94-228-117-27.sslip.io`.

Vite (внутри контейнера `service-k`):

```bash
docker compose exec service-k npm install
docker compose exec service-k npm run dev
```

Production-сборка:

```bash
docker compose exec service-k npm run build
```

Исходники SPA: `resources/js/spa-app/`. Точка входа — `app.js`, шаблон — `resources/views/spa.blade.php`, ассеты — `public/spa-build/`. Если фронтенд ещё не собран, Blade показывает заглушку с командой сборки.

При первом старте контейнер создаёт `database/database.sqlite` при необходимости и собирает фронтенд, если нет `public/spa-build/manifest.json` (см. `docker-entrypoint.sh`).

Миграции заявок не выполняются: данные читаются из JSON.

## Тесты

```bash
docker compose exec -T service-k php artisan test
```

Сейчас в контейнере проходит полный набор PHPUnit: **320** тестов. Отдельная MySQL-база для них не нужна: `phpunit.xml` задаёт SQLite `:memory:`.

- Feature: health и SPA, JSON 404 для неизвестных `/api/*`, снимок заявки, позиции, счёт и PDF, валидация `demo`, публичный доступ без входа.
- Unit: деньги, статусы обработки, резолвер пресетов, сервисы заявки, позиций и счёта.
- Architecture: `tests/Architecture/ModuleIsolationTest` — границы модулей и запрет `Illuminate` / моделей в Services, Contracts, DTO и Enum.

Локально также доступен Pint из `require-dev`:

```bash
docker compose exec -T service-k ./vendor/bin/pint --test
```

## Ограничения прототипа

- Бэкенд прототипа читает учебный JSON и отдаёт один PDF. Интеграции с учётной системой (1С и т.п.) нет.
- Заявки не хранятся в БД и не создаются через API.
- Нет каталога, корзины, логина, профиля и адресов.
- Оплата не проводится: бейдж `paid` появляется только в демо-пресете. `paymentStatus` из `order.json` проверяется, но экран его не использует.
- Реквизиты плательщика и счёт учебные, не для реальных платежей.
- Источник истины основного экрана — `storage/demo/order.json`; CSV дублирует позиции.
- PDF счёта один и тот же учебный файл; готовое предложение на экране может показывать 10 позиций, а в PDF остаются 9.
- Доступ к демо открыт всем, у кого есть URL. Секретного токена заявки нет.
- Целевая серверная архитектура выше описывает развитие кабинета и в прототип не входит.
- CI монорепо (Pint, frontend-build и backend-tests в GitHub Actions) для `service-k` не запускается. Образ сервиса при этом описан в `docker-compose.yml` и `docker-compose.ci.yml`.

## Использование AI

Прототип собран в Cursor с ассистентом Grok. AI использовался для:

- каркаса Laravel + Vue;
- модулей `Shared`, `BuyerRequest`, `Offer`, `Invoice`;
- экрана заявки, статусов, позиций и скачивания счёта;
- Docker, gateway `cabinet.*` и `buyers-cabinet.*`, публикацию на `https://buyers-cabinet.94-228-117-27.sslip.io/` и этот README.

Учебные суммы, статусы и состав заявки сверялись с `order.json`, живым API и экраном кабинета. Решения по статусам глазами покупателя, переходам и демо-пресетам зафиксированы в этом файле.

## Публикация на VPS

Кабинет уже открыт без входа: [https://buyers-cabinet.94-228-117-27.sslip.io/](https://buyers-cabinet.94-228-117-27.sslip.io/).

MySQL, очередь и отдельная БД сервису не нужны. На этом VPS страница идёт через общий gateway монорепозитория, а не через отдельный публичный порт контейнера.

Цепочка запроса:

1. Браузер открывает `https://buyers-cabinet.94-228-117-27.sslip.io/`.
2. Для sslip.io отдельная A-запись не нужна: имя резолвится на тот же IP, что и `94-228-117-27.sslip.io`.
3. Host nginx принимает HTTPS. Сертификат Let's Encrypt включает `buyers-cabinet.94-228-117-27.sslip.io` вместе с основным доменом, `yandexmaps.*`, `urlshort.*`, `listtodo.*` и `pma.*`. HTTP отвечает `301` на HTTPS.
4. Nginx проксирует этот Host на Docker gateway `127.0.0.1:8080` и передаёт `Host`, `X-Forwarded-For`, `X-Forwarded-Proto`.
5. Gateway по `buyers-cabinet.*` отправляет запрос в `service-k:8000` без `auth_request`.
6. Laravel отдаёт SPA, JSON и PDF. `AppServiceProvider` включает схему `https`, потому что `APP_URL` начинается с `https://`.

`service-k/.env` на VPS — обычный файл, не каталог. Его нужно создать до `docker compose up`, иначе Docker смонтирует пустой каталог вместо файла.

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://buyers-cabinet.94-228-117-27.sslip.io
```

Свой `APP_KEY` берётся так:

```bash
docker run --rm --entrypoint php exampleprojectsail-service-k artisan key:generate --show
```

В `docker-compose.prod.yml` контейнер слушает только `127.0.0.1:8091`. Образ уже содержит `vendor` и `public/spa-build`. Поверх образа монтируются только `service-k/.env` и `service-k/storage`: корневой `.dockerignore` не кладёт `storage/demo` в образ, а без `order.json` и `invoice-demo.pdf` API не соберёт заявку.

Повторный запуск из корня репозитория на VPS:

```bash
export COMPOSE_FILE=docker-compose.yml:docker-compose.prod.yml
docker compose build service-k
docker compose up -d --no-deps service-k
docker compose up -d --no-deps --force-recreate gateway
```

Субдомен в сертификат и в `server_name` host nginx добавляет `scripts/vps-nginx-ssl.sh`. При расширении сертификата нужно сохранить уже выпущенные имена, включая `pma.94-228-117-27.sslip.io`.

Проверка публичного URL:

```bash
curl -sS -H 'Accept: application/json' https://buyers-cabinet.94-228-117-27.sslip.io/up
curl -sS https://buyers-cabinet.94-228-117-27.sslip.io/api/health
curl -sS -o /tmp/invoice-demo.pdf \
  "https://buyers-cabinet.94-228-117-27.sslip.io/api/requests/current/invoice/download?demo=offer-ready-unpaid"
```

На странице без query видна заявка №853933 и итог **131 786,00 ₽**. `/?demo=offer-ready-unpaid` включает кнопку «Скачать счёт» и показывает итог **139 286,00 ₽**. Счёт и реквизиты учебные.

Проверка локально собранного контейнера до выкладки:

```bash
curl -sS -H 'Accept: application/json' http://localhost:8091/up
curl -sS http://localhost:8091/api/health
curl -sS -o /tmp/invoice-demo.pdf "http://localhost:8091/api/requests/current/invoice/download?demo=offer-ready-unpaid"
```
