# Lab 7 – panel administracyjny CMS (v1.6)

Panel do dodawania, edycji i usuwania podstron w tabeli `page_list` (baza `moja_strona`).
Publiczny widok nadal działa pod adresami `index.php?idp=alias`.

## Wymagania

- XAMPP (Apache, MySQL, PHP 8)
- Composer

## Odtworzenie projektu

1. Skopiuj katalog `lab7` do `htdocs`.
2. W phpMyAdmin utwórz bazę `moja_strona` (utf8mb4) i zaimportuj plik SQL z repozytorium.
3. Sprawdź, że kolumna `alias` w `page_list` ma indeks UNIQUE (`uq_alias`).
4. Skopiuj `cfg.example.php` do `cfg.php` i wpisz dane konta tylko do odczytu.
5. Skopiuj `admin/cfg_admin.example.php` do `admin/cfg_admin.php`. Wpisz tam login administratora, skrót hasła wygenerowany przez `password_hash($haslo, PASSWORD_DEFAULT)` oraz dane osobnego konta bazy z prawami SELECT, INSERT, UPDATE, DELETE tylko do `page_list`.
6. W katalogu `lab7` uruchom `composer install`.
7. Otwórz `http://localhost/lab7/admin/admin.php`.

Pliki `cfg.php` i `admin/cfg_admin.php` są wykluczone z Git (`.gitignore`). Hasła i skrótów nie ma w repozytorium.

## Pseudokod zapisu (dodanie, edycja, usunięcie)

1. Start sesji (przed jakimkolwiek HTML).
2. Jeśli metoda to POST:
3. Jeśli brak `$_SESSION['admin_zalogowany']`: odpowiedź 403 i koniec. W tym miejscu serwer sprawdza uprawnienia.
4. Jeśli token CSRF nie jest tekstem lub `hash_equals()` zwraca fałsz: odpowiedź 403 i koniec.
5. Sprawdź typy i zakres pól (id, tytuł, alias, treść, checkbox). Błąd daje 400.
6. Oczyść HTML przez HTML Purifier.
7. Jeśli operacja usuwa lub wyłącza stronę `glowna`: odpowiedź 409.
8. Wykonaj zapytanie PDO przez `prepare()` i `execute()`. UPDATE i DELETE używają `WHERE id = :id`.
9. Brak rekordu daje 404, powtórzony alias 409, awaria bazy 500 (szczegóły tylko w logu).
10. Sukces: przekierowanie 303 i `exit`.
11. Jeśli metoda to GET: tylko odczyt danych i wyświetlenie listy lub formularza.