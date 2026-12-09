# Testy Lab 8

Narzędzia: panel Sieć w przeglądarce (kody HTTP), Mailpit (wiadomości), phpMyAdmin (stan bazy).

## 1. Kontakt i odświeżenie
- Kroki: otwórz `index.php?idp=kontakt`, wyślij wiadomość z polskimi znakami, odśwież stronę po przekierowaniu.
- Oczekiwany: jeden e-mail z poprawnymi From, To i Reply-To. POST zwraca 303, po nim GET. Odświeżenie nie wysyła drugiej wiadomości.
- Rzeczywisty: zgodny z oczekiwanym.

## 2. Błędy i awaria poczty
- Kroki: wyślij błędny e-mail lub puste pole. Wyślij formularz bez tokenu CSRF. Wyślij dwa razy w ciągu 30 s. Zatrzymaj Mailpit, odczekaj 30 s i wyślij poprawny formularz.
- Oczekiwany: 400, 403, 429, a przy wyłączonym Mailpit 503 z ogólnym komunikatem.
- Rzeczywisty: zgodny z oczekiwanym.

## 3. Prośba o link
- Kroki: wyślij prośbę dla adresu z konta, potem dla nieznanego (odczekaj 30 s między próbami).
- Oczekiwany: ten sam komunikat i kod 303. Mailpit odbiera wiadomość tylko dla istniejącego konta, bez hasła. W bazie jest skrót kodu (64 znaki) i termin ważności.
- Rzeczywisty: zgodny z oczekiwanym.

## 4. Zmiana hasła i sesja
- Kroki: otwórz link z Mailpit dwa razy przez GET, potem ustaw nowe hasło. Spróbuj zalogować się starym, potem nowym hasłem. Zaloguj się w drugiej karcie przed resetem i odśwież ją po resecie.
- Oczekiwany: GET nie zużywa linku. Stare hasło odrzucone, nowe działa. Sesja sprzed resetu traci dostęp do CMS.
- Rzeczywisty: zgodny z oczekiwanym.

## 5. Ważność linku
- Kroki: użyj tego samego linku ponownie. Poproś o dwa linki i otwórz pierwszy. Ustaw `reset_expires_at` na czas przeszły (`UPDATE admin_accounts SET reset_expires_at = '2000-01-01 00:00:00' WHERE login = 'admin';`) i otwórz link.
- Oczekiwany: w każdym przypadku 400, hasło bez zmian.
- Rzeczywisty: zgodny z oczekiwanym.

## 6. Funkcje z poprzednich zajęć
- Kroki: zapisz podstronę w panelu, sprawdź szkic, katalog, filmy i AJAX. Przywróć dane testowe.
- Oczekiwany: panel zapisuje podstrony, szkic jest ukryty, pozostałe funkcje działają.
- Rzeczywisty: zgodny z oczekiwanym.