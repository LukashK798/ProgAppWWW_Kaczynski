## Testy

Dane testowe: aliasy `test`, `abc`, `html`. Statusy HTTP sprawdzone w panelu Network przeglądarki, skutki w phpMyAdmin.

| Próba | Kroki | Oczekiwany wynik | Rzeczywisty wynik |
|---|---|---|---|
| Dostęp do panelu | Wylogowanie i wejście na link edycji; `curl -X POST -d "id=1&tytul=x"` na `admin.php` | Formularz logowania; POST bez sesji daje 403, baza bez zmian | Zgodny: formularz logowania, 403 „Brak dostępu”, rekord id=1 bez zmian |
| Logowanie i sesja | Złe hasło; poprawne hasło; wylogowanie; wybór produktu w lab4 | Formularz z komunikatem; zmiana `PHPSESSID` po zalogowaniu; po wylogowaniu zapis zablokowany; wybór z lab4 zachowany | Zgodny. Ciasteczko ma HttpOnly i SameSite=Lax |
| Dodanie i publikacja | Dodanie szkicu `test`; publikacja; powtórzenie aliasu | Szkic niepubliczny; po publikacji działa adres i menu; duplikat 409 bez rekordu | Zgodny. Duplikat: 409, jeden rekord `test` |
| Edycja i odświeżenie | Zmiana tytułu i treści; odświeżenie F5; zapis bez zmian | Id i alias bez zmian; POST 303, potem GET 200; F5 nie powtarza operacji; zapis bez zmian jest sukcesem | Zgodny: POST 303, GET 200 |
| Usuwanie i strona główna | Anulowanie; potwierdzone usunięcie `test`; usunięcie `glowna` | Anulowanie nie usuwa; usunięty tylko wskazany rekord; `glowna` daje 409 | Zgodny. `glowna` zostaje, komunikat o braku możliwości usunięcia |
| Walidacja i token CSRF | Pusty tytuł; alias `ABC!`; `id=0`; `id[]=1`; `id=9999`; zmieniony token | 400; 400; 400; 400; 404; 403; dane bez zmian | Zgodny: 400, 400, 400, 400, 404, 403, baza bez zmian |
| Treść HTML i stare funkcje | Wstawienie `<script>`, `onclick`, zamknięcia `textarea` | Kod się nie uruchamia; polskie znaki, filmy, AJAX i katalog z sesją działają | Zgodny: brak alertów w panelu i na stronie, polskie znaki zachowane |
| Awaria połączenia panelu | Błędny port w `cfg_admin.php`; potem przywrócenie | 500 bez szczegółów technicznych; publiczny odczyt działa | Zgodny: 500 bez szczegółów; strona publiczna działała; port przywrócony |