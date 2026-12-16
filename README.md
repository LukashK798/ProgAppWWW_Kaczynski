# Lab 9: Jakość i czytelność kodu CMS (v1.8)

Projekt sklepu z CMS. Klient wysyła zapytanie ze strony Kontakt, a administrator odzyskuje dostęp do panelu przez jednorazowy link w wiadomości. Oba formularze korzystają z jednej funkcji wysyłającej pocztę przez SMTP (PHPMailer). Lab 9 to refaktoryzacja kodu z labu 8 bez zmiany zachowania aplikacji.

## Wymagania

- XAMPP (Apache, MySQL, PHP), Composer
- Mailpit (lokalna poczta testowa)

## Uruchomienie

1. Uruchom Apache i MySQL w XAMPP.
2. W katalogu `lab9`: `composer install`.
3. Uruchom Mailpit: `mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025`. Wiadomości: [http://127.0.0.1:8025](http://127.0.0.1:8025)
4. Odtwórz bazę `moja_strona_lab9`: zaimportuj skrypty z `sql/` (w tym `sql/08_admin.sql`).
5. Skopiuj `cfg_mail.example.php` do `cfg_mail.php`, `cfg_auth.example.php` do `cfg_auth.php` i `admin/cfg_admin.example.php` do `admin/cfg_admin.php`. Uzupełnij lokalne dane (nazwa bazy `moja_strona_lab9`, adres bazowy aplikacji `http://localhost/lab9`).
6. Załóż konto: `php -r "echo password_hash('TWOJE_HASLO', PASSWORD_DEFAULT);"`, a wynik wstaw do tabeli `admin_accounts` razem z loginem i fikcyjnym e-mailem. Skrótu nie dodawaj do repozytorium.
7. Strona: http://localhost/lab9/index.php?idp=kontakt. Panel: http://localhost/lab9/admin/admin.php

## Przebieg kontaktu

1. GET `index.php?idp=kontakt` pokazuje formularz (`PokazKontakt()`) z tokenem CSRF.
2. POST sprawdza kolejno: CSRF (brak lub błąd: 403), limit jednej próby na 30 s w sesji (429), pola `email`, `temat`, `tresc` (błąd: 400). Adres musi przejść `FILTER_VALIDATE_EMAIL`, temat ma 3–120 znaków, treść 10–2000 znaków, tablice są odrzucane.
3. Wiadomość idzie przez SMTP. Nadawca i odbiorca pochodzą z `cfg_mail.php`, adres klienta trafia tylko do `Reply-To`.
4. Sukces: 303 i potwierdzenie po GET. Awaria SMTP: 503 i ogólny komunikat.

## Przebieg resetu hasła

1. Link „Nie pamiętam hasła" prowadzi do `reset_hasla.php`.
2. POST z adresem sprawdza CSRF (403), adres (400) i limit (429). Potem zawsze 303 i ten sam komunikat „Jeśli adres należy do konta, sprawdź skrzynkę", także przy awarii SMTP. Błąd trafia do logu bez treści wiadomości.
3. Dla znalezionego konta powstaje kod `bin2hex(random_bytes(32))`. W bazie zapisywany jest tylko jego skrót SHA-256 i termin ważności 15 minut według zegara bazy (UTC). Nowa prośba zastępuje poprzedni kod. Link idzie wyłącznie na e-mail zapisany przy koncie i nie zawiera hasła.
4. GET z ważnym kodem pokazuje dwa pola hasła i nie zużywa linku. Nagłówki: `Cache-Control: no-store`, `Referrer-Policy: no-referrer`.
5. POST nowego hasła sprawdza CSRF (403), format kodu (64 znaki szesnastkowe), zgodność haseł i długość (12–72 bajty). Jeden `UPDATE` ustawia skrót hasła, czyści pola resetu i zwiększa `session_version`. Sukces to dokładnie jeden zmieniony wiersz, potem 303 do logowania. Kod niepoprawny, zużyty lub wygasły daje 400.

## Połączenia PDO

| Plik | Konto bazy | Zadanie |
| --- | --- | --- |
| lokalna konfiguracja publiczna | cms_odczyt | odczyt treści podstron |
| `admin/cfg_admin.php` | cms_admin | zapis podstron w panelu |
| `cfg_auth.php` | konto z prawami SELECT i UPDATE tylko do `admin_accounts` | logowanie i reset hasła |

## Bezpieczeństwo

- Zapytania używają parametrów PDO.
- Hasła przechowywane przez `password_hash()`, sprawdzane przez `password_verify()`.
- W bazie jest tylko skrót kodu resetu, nigdy sam kod.
- Hasła i linki nie są zapisywane w logach.
- Lokalne pliki konfiguracyjne są wykluczone z Git.

## Próby przed i po zmianach

Dane testowe: kopia bazy `moja_strona_lab9` z lab8. Kody HTTP sprawdzone w panelu Sieć, wiadomości w Mailpit. Kolumna „Przed zmianami" opisuje stan wyjściowy (commit przed refaktoryzacją).

| Próba | Kroki | Oczekiwany wynik | Przed zmianami | Po zmianach | Różnica i przyczyna |
|---|---|---|---|---|---|
| 1. Widoki i katalog | Strona główna, Filmy, style, AJAX do status.php, nieznany alias, filtr w katalogu | Strony działają, nieznany alias daje 404, filtr zapamiętany | Zgodny: kody 200, nieznany alias 404, filtr zapamiętany | do uzupełnienia | Brak |
| 2. Edycja i dostęp do CMS | Zapis szkicu, menu przed i po publikacji, wylogowanie, ten sam adres edycji | Strona w menu po publikacji, po wylogowaniu brak formularza | Zgodny | do uzupełnienia | Brak |
| 3. Kontakt i poczta | Poprawne zgłoszenie, odświeżenie, wyłączony Mailpit | 303 i jedna wiadomość, odświeżenie nie ponawia wysyłki, bez Mailpit 503 | Zgodny: 303, 1 wiadomość, 503 | do uzupełnienia | Brak |
| 4. Reset hasła i sesja | Reset w drugim profilu, ponowne użycie linku, odświeżenie panelu w pierwszym profilu | Użyty link 400, nowe hasło działa, dostęp do panelu znika, wybór w katalogu zostaje | Zgodny po poprawce konfiguracji | do uzupełnienia | `adres_bazowy` w `cfg_mail.php` wskazywał na lab8, więc link z maila prowadził do lab8. Zmieniono na lab9. |
| 5. Błąd danych przy edycji | Adres edycji z id=0 w zalogowanym panelu | 400, treści w bazie bez zmian | Zgodny: 400, treść bez zmian | do uzupełnienia | Brak |
| 6. Start z czystej kopii | Nowa kopia z Git, `composer install`, odtworzenie bazy i konfiguracji wg README | Sklep, panel i wysyłka działają | nie dotyczy | do uzupełnienia | do uzupełnienia |

## Uporządkowanie kodu (Zadanie 2)

Styl: w zmienianych plikach (`contact.php`, `admin/admin.php`) wcięcia mają 4 spacje, bez tabulatorów, każda instrukcja jest w osobnym wierszu, a klamra jednowierszowej deklaracji funkcji stoi w następnym wierszu (styl PHP-FIG).

Zmiany w `contact.php`:

- `SprawdzDaneKontaktu()` (nowa) przyjmuje e-mail, temat i treść jako argumenty. Zwraca przycięte dane oraz kod (200 lub 400) i komunikat błędu. Nie używa sesji, bazy ani poczty, więc da się ją sprawdzić samymi argumentami.
- `WyslijMailKontakt()` wywołuje `SprawdzDaneKontaktu()`. Przy błędzie zwraca go bez wysyłania, przy poprawnych danych wysyła pocztę przez SMTP, a przy awarii SMTP zwraca 503. Zwraca teraz tablicę zamiast wartości `bool`.
- `ObsluzKontakt()` zachowuje kontrolę CSRF, limit 30 s i sprawdzenie typów pól. Walidację i wysyłkę oddaje `WyslijMailKontakt()`.
- `PokazKontakt()` i `PrzypomnijHaslo()` zostały bez zmian, reguły walidacji są te same.

Zmiany w `admin/admin.php`:

- Sprawdzanie stanu zalogowania i zgodności `session_version` jest już zebrane w jednej funkcji `Zalogowany()` (z labu 8). Wywołują ją wszystkie chronione zapisy i widoki panelu. `WyczyscLogowanie()` nie usuwa wyboru produktu z katalogu.
- Zgodnie z poleceniem wskazano więc inne miejsce do poprawy. Ciąg „sprawdź id, pobierz stronę, przy braku zwróć 400 lub 404" powtarzał się trzy razy (`EdytujPodstrone()` w widoku GET oraz `UsunPodstrone()` w POST i GET). Wydzielono go do `PobierzStroneLubOdmow()`. Dzięki temu logika jest w jednym miejscu, a kody błędów nie mogą się rozjechać.
- W części POST funkcji `EdytujPodstrone()` ciąg zostawiono, bo walidacja danych formularza musi tam stać między sprawdzeniem `id` a pobraniem rekordu (zmiana kolejności mogłaby zmienić kod błędu).

Dokumentacja: PHPDoc mają `SprawdzDaneKontaktu()`, `WyslijMailKontakt()` (skutek: wysłanie poczty), `ObsluzKontakt()` i `PobierzStroneLubOdmow()`.

Test potwierdzający działanie: próba 3 (kontakt i poczta) dla kontaktu oraz próba 5 (id=0 daje 400, nieistniejący id daje 404) dla panelu.

## Przepływ danych (Zadanie 3)

### 1. Odczyt podstrony

- Żądanie: GET `index.php?idp=filmy`.
- Pole wejściowe: `idp` z `$_GET`. Pusty alias zamienia się na `glowna`.
- Sprawdzenie: `index.php` wymaga napisu pasującego do `^[a-z0-9-]{1,20}$`. Potem `PokazPodstrone()` z `showpage.php` szuka rekordu.
- Baza: `SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1` (prepare i execute). Menu: `SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id`.
- Sukces: 200 i strona z treścią. Błąd: zły format aliasu lub brak opublikowanego rekordu daje 404, wyjątek bazy daje 500 (szczegóły tylko w logu).

### 2. Zapis edycji w CMS

- Żądanie: POST `admin/admin.php`, pole `akcja=edytuj`.
- Pola: `csrf`, `akcja`, `id`, `tytul`, `tresc`, `opublikowana`.
- Sprawdzenie po kolei: `TokenPoprawny()` (403), lista dozwolonych akcji (400), `Zalogowany()` z kontrolą `session_version` (403), `WalidujId()` (400), `WalidujDaneStrony()` (tytuł 1–255 znaków, treść oczyszczona przez HTML Purifier, do 60000 znaków, `opublikowana` 0 lub 1; błąd 400), `PobierzStrone()` (404 przy braku rekordu), zakaz wyłączenia strony `glowna` (409).
- Baza: `UPDATE page_list SET page_title, page_content, status WHERE id = :id` (jeden wiersz, wybrany przez klucz główny).
- Sukces: 303 do `admin.php?msg=zapisano`. Błąd bazy: 500.

### 3. Wysyłka formularza kontaktowego

- Żądanie: POST `index.php?idp=kontakt`.
- Pola: `csrf`, `email`, `temat`, `tresc`.
- Sprawdzenie w `ObsluzKontakt()`: token CSRF zgodny z sesją (403), limit jednej próby na 30 s (429), pola muszą być tekstem (400). Potem `WyslijMailKontakt()` wywołuje `SprawdzDaneKontaktu()`: poprawny e-mail, temat 3–120 znaków, treść 10–2000 znaków (400).
- Poczta: `WyslijMailSmtp()` wysyła wiadomość przez SMTP (Mailpit). Nadawca i odbiorca pochodzą z `cfg_mail.php`, a adres klienta służy tylko jako `Reply-To`. Baza nie jest używana.
- Sukces: czas wysyłki trafia do sesji i następuje 303 do `index.php?idp=kontakt` z potwierdzeniem po GET. Awaria SMTP: 503 i ogólny komunikat.

### 4. Ustawienie nowego hasła

- Żądanie: POST `reset_hasla.php`.
- Pola: `token` (64 znaki szesnastkowe), `csrf`, `haslo`, `haslo2`.
- Sprawdzenie po kolei: format tokenu (400), CSRF (403), `KontoZTokenem()` sprawdza skrót tokenu i termin ważności (400), zgodność haseł (400), długość 12–72 bajty (400).
- Baza: jeden `UPDATE admin_accounts SET password_hash, reset_token_hash = NULL, reset_expires_at = NULL, session_version = session_version + 1 WHERE id = :id AND reset_token_hash = :skrot AND reset_expires_at > UTC_TIMESTAMP()`. Zmiana jest udana tylko wtedy, gdy `rowCount()` wynosi 1.
- Sukces: 303 do `admin/admin.php` (logowanie). Zużyty, zły lub wygasły kod: 400. Błąd bazy: 500.
- Dlaczego GET nie zużywa kodu: samo otwarcie linku wykonuje tylko `SELECT` w `KontoZTokenem()`, czyli sprawdza, czy kod jest ważny, i pokazuje formularz. Kod jest unieważniany dopiero przez POST z tokenem CSRF i nowym hasłem. Dzięki temu skaner poczty lub podgląd linku nie zużyją kodu przed użytkownikiem.

### Kontrola wejścia

- Pola `$_GET` i `$_POST` są sprawdzane przed użyciem: obecność (`?? null`), typ (`is_string`), format (`preg_match`, `ctype_digit`, `FILTER_VALIDATE_EMAIL`) i zakres (długość, wartości 0 lub 1).
- Alias i akcje panelu są dopuszczane tylko z listy lub wzorca. Pliki PHP są dołączane ze stałych ścieżek (`__DIR__`).
- Zapytania używają `prepare()` i `execute()`. Zwykły tekst w HTML jest kodowany przez `htmlspecialchars()`, a treść HTML z CMS oczyszcza HTML Purifier.

## Analiza zapytań (Zadanie 4)

| Zapytanie | Wiersze | Co to zapewnia |
|---|---|---|
| Strona po aliasie (`PokazPodstrone()`): `SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1` | najwyżej 1 | Równość na kolumnie `alias` z kluczem unikalnym `uq_alias` wskazuje najwyżej jeden wiersz. `LIMIT 1` dodatkowo ogranicza wynik w odczycie. Warunek `status = 1` sprawia, że szkic nie jest widoczny. |
| Menu (`index.php`): `SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id` | wszystkie opublikowane strony | Celowo bez `LIMIT`, bo menu ma pokazać każdą opublikowaną stronę. Warunek `status = 1` wybiera opublikowane, a `ORDER BY id` (klucz główny) daje stałą kolejność. |
| Zapis w CMS (`EdytujPodstrone()`): `UPDATE page_list SET page_title, page_content, status WHERE id = :id` oraz usunięcie (`UsunPodstrone()`): `DELETE FROM page_list WHERE id = :id` | najwyżej 1 | O wyborze rekordu decyduje `WHERE id = :id`. Kolumna `id` jest kluczem głównym, więc warunek wskazuje najwyżej jeden wiersz. Wcześniej `id` przechodzi przez `WalidujId()`, a rekord jest sprawdzany przez `PobierzStrone()`. |

### EXPLAIN dla odczytu strony po aliasie

Polecenie (baza `moja_strona_lab9`, alias istniejącej opublikowanej strony):

`EXPLAIN SELECT id, page_title, page_content FROM page_list WHERE alias = 'filmy' AND status = 1 LIMIT 1;`

Wynik: `type = const`, `possible_keys = uq_alias`, `key = uq_alias`, `key_len = 82`, `ref = const`, `rows = 1`.

Baza wybrała indeks unikalny `uq_alias` na kolumnie `alias` (`SHOW INDEX` pokazuje też `PRIMARY` na `id`). Typ `const` oznacza, że przy porównaniu z wartością stałą po indeksie unikalnym baza czyta jeden wiersz, a oszacowanie `rows = 1` to potwierdza.

## Odpowiedzialność plików (Zadanie 5)

Aplikacja rozdziela widok, logikę, konfigurację i dane.

| Plik / katalog | Rola |
|---|---|
| `index.php` | Widok: szkielet strony, menu, ładowanie treści z bazy (`?idp=`) |
| `showpage.php` | Pobranie i wyświetlenie treści podstrony |
| `lab4.php` | Katalog produktów z filtrem (używa `includes/`) |
| `contact.php` | Obsługa formularza kontaktowego i wysyłka maila |
| `reset_hasla.php` | Reset hasła |
| `status.php` | Kontrola stanu aplikacji |
| `admin/admin.php` | Panel administratora |
| `cfg.php`, `cfg_auth.php`, `cfg_mail.php`, `admin/cfg_admin.php` | Konfiguracja (baza, logowanie, poczta, admin); pliki lokalne, nieśledzone przez Git |
| `*.example.php` | Szablony konfiguracji do skopiowania na własne pliki `cfg*.php` |
| `includes/` | Wspólne elementy: `naglowek.php`, `produkty.php` |
| `css/`, `js/`, `img/` | Style, skrypty i obrazy |
| `sql/` | `schema.sql` (struktura), `seed.sql` (dane), `08_admin.sql` (administrator) |
| `vendor/`, `composer.*` | Zależności (PHPMailer, HTMLPurifier) oraz jQuery |
| `README.md`, `TESTY.md` | Dokumentacja i opis testów |

### Usunięte pliki

Katalog `html/` (4 statyczne pliki z wcześniejszych labów) został usunięty, bo nic się do niego nie odwoływało. Treść podstron jest w bazie danych.

Testy: zobacz `TESTY.md`.