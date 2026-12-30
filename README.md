# Игорь Корниенко · Senior PHP · Team Lead

Пишу на PHP интеграции с 1С, маркетплейсами и Диадоком. Руковожу веб-командой из четырёх человек.

[Опыт и резюме](https://igor-kornienko.ru/) · [English](README.en.md)

## Как избежать двойного резерва бонусов?

Партнёр зарезервировал 30 бонусов из 100, но ответ потерялся. Заказ пришёл повторно. Обработчик запросил статус по тому же номеру заказа. **Итог — один резерв и 70 доступных бонусов.**

[Обработчик на PHP](current-experience/ecommerce-marketplace/src/Bonus/Reservations.php) · [Тест сбоя](current-experience/ecommerce-marketplace/tests/Bonus/ReservationTest.php#L63) · [Два процесса](current-experience/ecommerce-marketplace/tests/Bonus/ReservationTest.php#L140)

<details>
<summary>Воспроизвести без сети и Composer</summary>

Из корня репозитория, 64-битный PHP 8.2+ с PDO SQLite и SQLite 3.35+.

~~~sh
php current-experience/ecommerce-marketplace/bin/bonus.php
~~~

Ожидаемый результат — `holds=1 balance=70 display=70`. [Как работает сверка и что требуется от партнёра](current-experience/ecommerce-marketplace/BONUS.md).

</details>

## Как я организовал разработку с ИИ

В пилоте планирования смен на стенде проверили права и интерфейс двух ролей. Я подготовил сценарий ручной приёмки и передал его коллегам.

[Мои решения и тестирование](leadership/ai-assisted-development/) · [Тесты запуска агентов](leadership/ai-assisted-development/tests/test_dispatch.py)

---

Современные примеры я подготовил с Codex на вымышленных данных. [Другие интеграции](current-experience/) · [Мой ранний код](past-work/) · [Все проверки](VERIFY.md)
