# Бонусы при оформлении заказа

[English](#english) · [Весь магазин](README.md) · [Портфолио](../../README.md)

В рабочем проекте я реализовал синхронизацию балансов с 1С и резервирование бонусов по вебхуку. Позже изменил запуск синхронизации, чтобы пропускать проход при занятом обработчике. У файлового признака были ограничения. Два запуска могли одновременно пройти проверку, а после аварии признак мог остаться.

Здесь я смоделировал с Codex более строгий вариант на вымышленных данных. Две базы SQLite представляют приложение и партнёра. Вызов PHP заменяет сеть.

## Как восстановить заказ, когда ответ потерялся

1. [Reservations](src/Bonus/Reservations.php) сохраняет заказ со статусом `pending` до обращения к партнёру. Локальная транзакция не удерживает блокировку во время вызова.
2. [Ledger](src/Bonus/Ledger.php) в своей транзакции занимает уникальный ключ заказа и уменьшает доступный баланс, только если баллов достаточно. Сохраняет и отказ. При повторе карта и сумма должны совпадать.
3. Ответ пропал. Партнёр уже оставил на карте 70 из 100 баллов. Приложение по-прежнему видит `pending`. После перезапуска `recover()` выбирает до 100 незавершённых заказов и запрашивает решение. Если решения ещё нет, отправляет тот же ключ. Ошибка связи оставляет исход неизвестным.
4. [BalanceSync](src/Bonus/BalanceSync.php) обновляет только отображаемый остаток. Запуск получает номер поколения на 60 условных секунд. После истечения срока новый запуск может забрать работу. Поздняя запись старого поколения отклоняется.

## Запуск

Из корня репозитория, 64-битный PHP 8.2+ с PDO SQLite и SQLite 3.35+ для `RETURNING`. Для демонстрации достаточно первой команды. Тесты требуют Composer и доступного `proc_open`.

~~~sh
php current-experience/ecommerce-marketplace/bin/bonus.php
composer install --no-interaction --prefer-dist
vendor/bin/phpunit current-experience/ecommerce-marketplace/tests/Bonus
~~~

[Демонстрация](bin/bonus.php) завершается строкой `holds=1 balance=70 display=70`. [Тесты](tests/Bonus/ReservationTest.php) используют файлы БД, прерывают запись после подтверждения партнёром и запускают два PHP-процесса. Проверяются повтор одного заказа и конкуренция разных заказов за остаток.

## Границы решения

Один продавец, один резерв на заказ. Отмена и частичное списание не моделируются. SQLite сериализует записи. Для другой СУБД нужно проверить её блокировки и поведение транзакций. У партнёра должны быть поиск результата и защита от повторного списания по ключу. Без них при неизвестном результате нужна отдельная сверка. Первая ошибка в пакете прерывает проход. Для эксплуатации нужны расписание повторов, изоляция проблемных заказов и наблюдение за ними.

## English

I built balance sync and a reservation webhook for a mobile app. The original sync used a file flag. Concurrent checks could race and a crash could leave the flag behind. I designed this independent demo with Codex using fictional records.

Run the commands above from the repository root with 64-bit PHP 8.2+, PDO SQLite and SQLite 3.35+. Only the first command is needed to see `holds=1 balance=70 display=70`. The tests use Composer and `proc_open`.

[The handler](src/Bonus/Reservations.php) saves intent before calling the partner. [The partner](src/Bonus/Ledger.php) records the decision and checks funds in one transaction. If a reply is lost, the order stays pending. Recovery looks up the decision before retrying with the same key. Changing the card or amount under that key is a conflict. [The display sync](src/Bonus/BalanceSync.php) rejects writes from expired workers using a generation number and a 60-second lease.

[Tests](tests/Bonus/ReservationTest.php) cover a failed acknowledgement, a restart, rollback, stale writes and competing processes. Two SQLite databases simulate separate systems. SQLite serializes writers. The partner must support lookup and idempotent reservations. Otherwise unknown outcomes require reconciliation. One merchant, one hold per order, no cancellation. Recovery stops on the first failure and needs an external retry policy.
