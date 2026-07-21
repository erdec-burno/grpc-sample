# grpc-sample

Локальный стенд для микросервисной схемы с HTTP gateway, gRPC-сервисом и observability stack.

## Состав проекта

- `laravel/` — Laravel-приложение, внешний HTTP gateway
- `grpc-user-service/` — внутренний gRPC user-service на Node.js
- `contracts/` — protobuf-контракты между сервисами
- `infra/` — конфиги OpenTelemetry Collector и Prometheus
- `docker-compose.yml` — сборка и запуск всего стенда

## Архитектура

Основной поток запроса:

1. клиент приходит в `nginx`
2. `nginx` проксирует запрос в `laravel-app`
3. Laravel обрабатывает HTTP и вызывает `grpc-user-service`
4. `grpc-user-service` работает с Postgres
5. ответ возвращается через Laravel обратно клиенту

Observability-поток:

1. `laravel-app` и `grpc-user-service` создают spans
2. трейсы отправляются в `otel-collector`
3. `otel-collector` экспортирует их в `jaeger`
4. `prometheus` и `grafana` используются для метрик и дашбордов

## Сервисы

- `nginx`
- `laravel-app`
- `grpc-user-service`
- `postgres`
- `redis`
- `rabbitmq`
- `jaeger`
- `otel-collector`
- `prometheus`
- `grafana`

## Текущее состояние

Что уже работает:

- `POST /users`
- `GET /users/{id}`
- `GET /healthz`
- `GET /readyz`
- Laravel как gRPC-клиент
- `grpc-user-service` с хранением users в Postgres
- сквозной tracing между Laravel и `grpc-user-service`
- healthchecks и readiness в Docker Compose
- `Jaeger`, `Prometheus`, `Grafana` в составе стенда

Что важно понимать:

- Laravel здесь не основной user backend, а HTTP gateway
- user-данные обслуживает `grpc-user-service`
- users сейчас хранятся в таблице `grpc_users`
- `Redis` и `RabbitMQ` подняты как часть окружения, но не являются центральной частью users-flow

## Конфигурация

Проект использует один общий корневой файл `/.env`:

- `docker compose` читает его напрямую
- Laravel использует этот же файл как runtime `.env`

Ключевые переменные:

- `NGINX_PORT`
- `GRPC_USER_SERVICE_HOST`
- `GRPC_USER_SERVICE_PORT`
- `DB_HOST`
- `DB_PORT`
- `DB_DATABASE`
- `DB_USERNAME`
- `DB_PASSWORD`
- `OTEL_HTTP_PORT`
- `JAEGER_UI_PORT`
- `GRAFANA_PORT`

## Protobuf Workflow

Canonical protobuf contract:

- `contracts/user/v1/user.proto`

Текущая модель:

- `Laravel` использует сгенерированные PHP gRPC артефакты из `laravel/app/Grpc`
- `grpc-user-service` грузит `.proto` на лету через `@grpc/proto-loader`

Правило:

- все изменения API начинаются с `contracts/user/v1/user.proto`
- после этого для Laravel регенерируются PHP gRPC артефакты

Скрипты генерации:

- PowerShell: `scripts/generate-php-grpc.ps1`
- sh: `scripts/generate-php-grpc.sh`

Подробности:

- `docs/protobuf-workflow.md`

## Быстрый старт

1. Подготовьте корневой `.env`
2. Запустите стенд:

```bash
docker compose up --build -d
```

3. Проверьте HTTP endpoint:

```bash
curl http://localhost:8080/users/1
```

4. Проверьте health endpoints:

```bash
curl http://localhost:8080/healthz
curl http://localhost:8080/readyz
curl http://localhost:9464/healthz
curl http://localhost:9464/readyz
```

5. Создайте пользователя:

```bash
curl -X POST http://localhost:8080/users \
  -H "Content-Type: application/json" \
  -d "{\"name\":\"Alice\",\"email\":\"alice@example.com\"}"
```

## Healthchecks

Laravel:

- `GET /healthz` — liveness
- `GET /readyz` — readiness

`/readyz` проверяет:
- доступность Postgres
- доступность `grpc-user-service`

gRPC user-service:

- `GET /healthz` на порту `${GRPC_METRICS_PORT}` — liveness
- `GET /readyz` на порту `${GRPC_METRICS_PORT}` — readiness

`/readyz` проверяет:
- что gRPC server уже поднят
- что Postgres отвечает

Docker Compose использует healthchecks для:

- `postgres`
- `grpc-user-service`
- `laravel-app`
- `nginx`

## Observability

Интерфейсы:

- Jaeger: `http://localhost:${JAEGER_UI_PORT}`
- Prometheus: `http://localhost:${PROMETHEUS_PORT}`
- Grafana: `http://localhost:${GRAFANA_PORT}`

Grafana по умолчанию:

- login: `admin`
- password: `admin`

Для появления сервисов в Jaeger нужен реальный трафик через приложение. После `POST /users` или `GET /users/{id}` в списке сервисов должны появляться как минимум:

- `laravel-app`
- `grpc-user-service`
- `jaeger-all-in-one`

## Payload Tracing

Для `POST`-запросов проект теперь использует двухуровневую схему:

- в traces попадает только безопасная summary payload
- в logs попадает redacted payload

### Что видно в Jaeger

В spans можно увидеть:

- `payload.field_count`
- `payload.keys`
- `payload.size_bytes`
- `payload.email.masked`
- `trace_id`
- `correlation_id`

Это сделано специально:

- Jaeger удобен для навигации по trace
- большие и чувствительные request body не должны храниться в spans целиком

### Что видно в логах Laravel

Laravel пишет событие:

- `http.request.payload`

В нём есть:

- `trace_id`
- `span_id`
- `traceparent`
- `correlation_id`
- `payload.redacted`

Это позволяет:

1. найти trace в Jaeger
2. взять `trace_id`
3. найти по нему запись в логах Laravel

### Что видно в логах grpc-user-service

Node-сервис пишет событие:

- `grpc request payload`

В нём есть:

- `trace_id`
- `span_id`
- `traceparent`
- `correlation_id`
- `payload_redacted`

### Какие поля редактируются

Полностью редактируются ключи вроде:

- `password`
- `token`
- `secret`
- `authorization`
- `cookie`
- `api_key`

Email не исчезает полностью, а маскируется.

### Где это реализовано

- `laravel/app/Http/Middleware/LogRequestPayload.php`
- `laravel/app/Support/Logging/PayloadRedactor.php`
- `grpc-user-service/server.js`

## Примечания

- `grpc-user-service` использует отдельную таблицу `grpc_users`, а не Laravel-таблицу `users`
- если меняются зависимости Node-сервиса, контейнер `grpc-user-service` нужно пересобирать
- для `grpc-user-service` в Compose выделен отдельный volume под `/app/node_modules`, чтобы bind mount с кодом не затирал контейнерные зависимости
- `nginx` зависит от healthy-состояния `laravel-app`, а `laravel-app` — от healthy-состояния `postgres` и `grpc-user-service`

## Tests

Сейчас добавлены feature-тесты для основного HTTP users-flow:

- `GET /users/{id}` успешный сценарий
- `GET /users/{id}` c `NOT_FOUND`
- `POST /users` успешный сценарий
- `POST /users` c duplicate email -> `409`

Файл:

- `laravel/tests/Feature/UserRoutesTest.php`

Текущее ограничение:

- в текущем snapshot проекта `phpunit`, `artisan test` и `pint` не установлены как dev-зависимости

Поэтому сначала из каталога `laravel` нужно установить dev-зависимости:

```bash
composer require --dev phpunit/phpunit nunomaduro/collision laravel/pint
```

После этого можно запускать:

```bash
php vendor/bin/phpunit --filter UserRoutesTest
```

Или весь набор тестов:

```bash
php vendor/bin/phpunit
```

Если после установки dev-зависимостей появится команда `artisan test`, можно использовать и её:

```bash
php artisan test
```
