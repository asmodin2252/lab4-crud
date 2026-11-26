# Лабораторна робота №4. CRUD-система «Архітектура ПК»

**Автор:** _ПІБ студента_, група КІ-251, спеціальність 121 «Інженерія програмного забезпечення»
**Дисципліна:** Організація баз даних, НУ «Чернігівська політехніка»

## Опис застосунку

Вебдодаток-каталог і конфігуратор ПК: комплектуючі (процесори, оперативна пам'ять, материнські плати, відеокарти, SSD), ігрова периферія (клавіатури, миші, аудіогарнітури), виробники, категорії, користувачі, збірки та замовлення. Для всіх сутностей реалізовано CRUD на PHP 8.3 + PDO, база даних — MySQL 8.4, запуск — Docker Compose.

## Запуск

```bash
cp .env.example .env        # за потреби змініть паролі
docker compose up -d --build
docker compose ps           # обидва сервіси мають бути Up
```

Сайт: http://localhost:8080/

Скинути базу й створити її заново (скрипти з `db/init/` виконуються лише для порожньої бази):

```bash
docker compose down -v
docker compose up -d --build
```

## Структура

```
lab4-crud/
├── docker-compose.yml
├── Dockerfile
├── .env.example            # шаблон змінних (комітиться)
├── .env                    # реальні паролі (НЕ комітиться)
├── db/init/                # 01_schema.sql, 02_data.sql
├── diagrams/               # схеми для draw.io
├── src/                    # db.php, helpers.php, layout.php, crud.php, entities.php, order_service.php
└── public/                 # сторінки: по папці на кожну сутність
```

## Таблиці

users, manufacturers, categories, components, component_specs, builds, build_components (M:M), orders, order_items (M:M).

```mermaid
erDiagram
    USERS ||--o{ BUILDS : "створює"
    USERS ||--o{ ORDERS : "оформлює"
    CATEGORIES ||--o{ COMPONENTS : "містить"
    MANUFACTURERS ||--o{ COMPONENTS : "випускає"
    COMPONENTS ||--o{ COMPONENT_SPECS : "має"
    BUILDS ||--o{ BUILD_COMPONENTS : "складається з"
    COMPONENTS ||--o{ BUILD_COMPONENTS : "входить у"
    ORDERS ||--o{ ORDER_ITEMS : "містить"
    COMPONENTS ||--o{ ORDER_ITEMS : "замовляється як"
```

## Реалізовано

- CRUD для всіх 9 таблиць; у списках FK показано назвами (JOIN), у формах — випадаючі списки з довідників.
- Пошук (`LIKE`) і пагінація (`LIMIT/OFFSET` через `bindValue` з `PDO::PARAM_INT`) у кожному списку.
- Безпека: підготовлені запити PDO, `htmlspecialchars` (функція `h()`), CSRF-токени (відповідь 419), серверна валідація, обробка помилок БД (1062, 1452, 1451), Post/Redirect/Get з flash-повідомленнями, видалення лише методом POST.
- Транзакція: «Замовлення зі збірки» (`src/order_service.php`) — створення замовлення, позицій і списання залишків в одній транзакції з відкатом.

## Скриншоти

_Додайте скриншоти: список, форма створення, повідомлення валідації, видалення, перевірка SQL-ін'єкції та XSS._
