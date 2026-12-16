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

do uzupełnienia: opis nowych i zmienionych funkcji, uzasadnienie wyboru zmian.

## Przepływ danych (Zadanie 3)

do uzupełnienia: cztery żądania (odczyt podstrony, zapis edycji w CMS, formularz kontaktowy, ustawienie nowego hasła).

## Analiza zapytań (Zadanie 4)

do uzupełnienia: trzy zapytania, liczba wierszy, wynik EXPLAIN (kolumna key).

## Odpowiedzialność plików (Zadanie 5)

do uzupełnienia: widok, dostęp do bazy, panel, wysyłka.

Testy: zobacz `TESTY.md`.