# Igor Kornienko · Senior PHP Developer · Team Lead

I build PHP integrations with marketplaces, 1C ERP and Diadoc. I lead a four-person web team.

[Experience and CVs](https://igor-kornienko.ru/en/) · [Русский](README.md)

## How do you keep a retry from reserving points twice?

The partner reserved 30 of 100 points, but the reply was lost. When the order arrived again, the handler looked up the decision using the same order ID. **One reservation, 70 points left.**

[PHP handler](current-experience/ecommerce-marketplace/src/Bonus/Reservations.php) · [Failure test](current-experience/ecommerce-marketplace/tests/Bonus/ReservationTest.php#L63) · [Two workers](current-experience/ecommerce-marketplace/tests/Bonus/ReservationTest.php#L140)

<details>
<summary>Run offline without Composer</summary>

From the repository root with 64-bit PHP 8.2+, PDO SQLite and SQLite 3.35+.

~~~sh
php current-experience/ecommerce-marketplace/bin/bonus.php
~~~

Expect `holds=1 balance=70 display=70`. [Reconciliation and partner requirements](current-experience/ecommerce-marketplace/BONUS.md#english).

</details>

## How I organised AI-assisted development

We tested permissions and interface elements for two roles on staging. I gave reviewers a manual acceptance scenario covering draft shifts and schedule publication.

[My decisions and the tests](leadership/ai-assisted-development/README.en.md) · [Dispatch tests](leadership/ai-assisted-development/tests/test_dispatch.py)

---

I used Codex and fictional data for the modern examples. [Other integrations](current-experience/) · [My earlier code](past-work/) · [All checks](VERIFY.md#english)
