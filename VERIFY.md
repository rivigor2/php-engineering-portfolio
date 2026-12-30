# Проверки и ограничения

[English](#english) · [Портфолио](README.md)

Для полного прогона нужны Composer 2, PHP 8.2+ (64 бита), PDO SQLite (SQLite 3.35+), proc_open и расширения PHPUnit. При установке нужен доступ к пакетам. HTTP-тесты временно запускают локальный PHP-сервер. Рабочие API не вызываются.

~~~sh
composer install --no-interaction --prefer-dist
composer check
php current-experience/ecommerce-marketplace/bin/bonus.php
php tools/smoke-test.php
php current-experience/crm-workflow-backend/bin/task-stages.php
php current-experience/b2b-document-flow/bin/document-package.php
~~~

В composer check входят PHPUnit, PHPStan уровня 8 и php tools/walkthrough.php. При ошибке любой из этих команд возвращается ненулевой код.

- [Резерв бонусов](current-experience/ecommerce-marketplace/BONUS.md) проверяет потерю ответа, восстановление и конкуренцию двух процессов. Для безопасного повтора нужен устойчивый ключ у партнёра.
- [Магазин](current-experience/ecommerce-marketplace/) проверяет потребность по снимку склада. Между проверкой и сборкой остаток может измениться. Бронирование и защита от гонок на складе за рамками расчёта. Обработка событий с SQLite — самостоятельная модель повтора и отката.
- [CRM](current-experience/crm-workflow-backend/) показывает только выбор действия при восстановлении индекса. В отдельной модели стадий одна запись проходит, затем три отклоняются. [Тест](current-experience/crm-workflow-backend/tests/TaskStagesTest.php) перечитывает версию, историю и видимые стадии после каждого запроса.
- [ЭДО](current-experience/b2b-document-flow/) обновляет локальную проекцию и квитанцию одной транзакцией. Полномочия имитируются, подписания нет. При повторе список изменений пуст, сохранённая версия прежняя.
- [ИИ](leadership/ai-assisted-development/) показывает отдельные контракты. Проверка приёмки входит в PHPUnit. Дополнительно с Python 3.11+ можно проверить маршрут и сбой запуска без обращения к Paperclip.

~~~sh
python -B leadership/ai-assisted-development/code/dispatch_demo.py
python -B leadership/ai-assisted-development/tests/test_dispatch.py
php leadership/ai-assisted-development/code/session_gate.php leadership/ai-assisted-development/example-run/06-implementation-plan.md
~~~

[Исторические фрагменты](past-work/) не входят в проверки. Лицензия MIT распространяется на содержимое этого репозитория. Закрытые реализации и данные исключены.

## English

Run the commands above from the project root. Use 64-bit PHP 8.2+, PDO SQLite (SQLite 3.35+), proc_open, PHPUnit extensions and Composer 2. Installation needs package access. HTTP tests use a temporary local server. The optional dispatch tests require Python 3.11+.

- The stock calculation uses one snapshot. It does not reserve inventory. The order and receipt transaction is a separate example.
- The CRM decision is read-only. The task-stage scenario persists one edit, rejects three and verifies the version and history.
- The document example stores a receipt and the local record atomically. Authority is simulated. There is no digital signing.
- The Python example connects routing to dispatch. Plan validation and [acceptance tests](leadership/ai-assisted-development/tests/DeliveryReviewTest.php) are independent PHP examples. No production service or AI runtime is required. The archive is outside this suite.
