# Практическая работа №11

Итоговая версия учебного MVC-магазина на PHP, HTML и CSS. Маршрутизатор, HTTP-параметры, оформление заказа и шаблоны находятся в отдельных слоях. Тег `before-refactor` указывает на состояние после работы №10. Тег `v1.0.0` отмечает итоговую версию.

## Запуск

Нужен PHP 8.1 или новее с поддержкой сессий. У PHP должны быть права записи в `data/`. В корне репозитория запустите:

```bash
php -S 127.0.0.1:8000 -t public
```

Откройте http://127.0.0.1:8000. Товар добавляется с карточки. Из корзины можно перейти к оформлению.

## Как проходит запрос

```text
public/index.php → Request → Application → Router → Controller
                                                     ├→ Repository → Model
                                                     ├→ Service → Repository
                                                     └→ View → шаблон и layout
```

`Application` собирает зависимости, запускает сессию и регистрирует маршруты. `CartService` рассчитывает корзину. `OrderValidator` проверяет форму. `CheckoutService` передаёт заказ в `OrderRepository`, который сохраняет его в `data/orders.json`. Подтверждение доступно в сессии, создавшей последний заказ.

## Проверка архитектуры

Таблица соответствует `dataset/architecture_checklist.csv`.

| Пункт | Где реализован |
| --- | --- |
| Single entry point | `public/index.php` вызывает `Application::run`. |
| Router without HTML | `src/Core/Router.php` сопоставляет метод и путь и вызывает обработчик. |
| Controllers choose views | `src/Controller/` передаёт имя шаблона и подготовленные переменные в `View`. |
| Models without HTTP globals | `src/Model/` содержит обычные объекты. HTTP-параметры собирает `Request`, сессией управляет `Session`. |
| Views without data access | `views/` выводит переданные значения. JSON читает слой данных. |
| Namespaces | Классы лежат в `App\Core`, `App\Controller`, `App\Model`, `App\Repository`, `App\Service` и `App\Validation`. |
| Autoload | `src/bootstrap.php` сопоставляет полное имя класса с путём в `src/`. |
| 404 handler | `ErrorController::notFound` используется для неизвестных страниц и товаров. Общий шаблон — `views/errors/status.php`. |

## Проверка маршрутов и ввода

При запущенном сервере откройте второй терминал в корне проекта:

```bash
php tests/check_http.php
php tests/check_cart.php
php tests/check_checkout.php
find public src views tests -name '*.php' -exec php -l {} \;
```

`check_http.php` читает `dataset/route_tests.csv` и `dataset/security_cases.json`. Скрипт проверяет методы и статусы, экранирование HTML, пустую форму, неверное количество, неизвестный товар и запрос без CSRF-токена. При успешном добавлении ожидается 302, после создания заказа — 303. Неожиданные ошибки приложения возвращают страницу 500, подробности видны в локальном журнале PHP.

## Ограничения проекта

Заказы хранятся в одном локальном JSON-файле. Магазин демонстрирует оформление без оплаты, аккаунтов и учёта складских остатков. При загрузке нового набора товаров расчёты используют цены этого набора. Приложение рассчитано на учебный запуск встроенным сервером PHP.
