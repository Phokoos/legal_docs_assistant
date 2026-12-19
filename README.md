# Legal Docs Assistant

Навчальний проєкт: помічник для роботи з юридичними документами на Laravel.

Зараз це лише заготовка. Піднято середовище в Docker, встановлено чистий Laravel 13 і підключено Laravel Boost для роботи з AI-агентами. Жодної бізнес-логіки ще немає: працює тільки стартова сторінка Laravel. База даних уже на Postgres із розширенням pgvector, бо далі планується пошук по документах за змістом (embeddings).

## Що всередині

- **Laravel 13** на PHP 8.4
- **PostgreSQL 17 + pgvector**: основна база і майбутнє сховище векторів
- **Redis**: піднятий, але поки не використовується (сесії, кеш і черги працюють через базу)
- **nginx + PHP-FPM** у Docker
- **Laravel Boost**: MCP-сервер і набір скілів для Claude Code

## Структура

```
.
├── docker-compose.yaml   # db, redis, php, nginx
├── docker/               # Dockerfile для PHP і конфіг nginx
├── src/                  # сам Laravel-застосунок
├── .claude/skills/       # скіли Laravel Boost
├── .mcp.json             # MCP-сервер Boost
└── CLAUDE.md             # підказки для Claude Code
```

Усі команди `artisan` і `composer` стосуються папки `src/`.

## Запуск

Потрібен лише Docker.

```sh
cp src/.env.example src/.env        # потім додай свій ANTHROPIC_API_KEY
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate
docker compose exec php php artisan claude:ask
```

У `src/.env` впиши свій ключ у рядок `ANTHROPIC_API_KEY=`.

Остання команда, `claude:ask`, надсилає тестовий запит до Claude через SDK, виводить відповідь і записує виклик (модель, токени, час) у таблицю `llm_calls`.

Застосунок буде на http://localhost:9999.

База даних доступна ззовні на `localhost:5432` (база `legal_docs`, користувач `app`, пароль `secret`). Це пароль для локальної розробки, на сервері його треба замінити.

## Щоденна робота

Усе виконується в контейнері `php`:

```sh
docker compose exec php php artisan migrate
docker compose exec php php artisan test
docker compose exec php vendor/bin/pint
```

Тести йдуть на SQLite в пам'яті, а не на Postgres, тож усе, що залежить від pgvector, ними поки не перевіряється.

## Чого тут ще немає

- Моделей, маршрутів і сторінок, окрім стандартних
- Завантаження та розбору документів
- Роботи з embeddings і пошуку
- Конфігурації для продакшену: поточний `docker-compose.yaml` призначений тільки для розробки
