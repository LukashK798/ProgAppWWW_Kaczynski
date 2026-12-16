<?php
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/vendor/autoload.php';

function WyslijMailSmtp(string $doAdres, string $temat, string $tresc, ?string $replyTo = null): bool
{
    $cfg = require __DIR__ . '/cfg_mail.php';

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = '127.0.0.1';
        $mail->Port = 1025;
        $mail->SMTPAuth = false;
        $mail->SMTPAutoTLS = false;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->isHTML(false);

        $mail->setFrom($cfg['nadawca'], $cfg['nazwa_nadawcy']);
        $mail->addAddress($doAdres);
        if ($replyTo !== null) {
            $mail->addReplyTo($replyTo);
        }

        $mail->Subject = $temat;
        $mail->Body = $tresc;
        $mail->send();

        return true;
    } catch (Exception $e) {
        error_log('Blad SMTP: ' . $e->getMessage());

        return false;
    }
}

function TokenKontaktu(): string
{
    if (!isset($_SESSION['csrf_kontakt']) || !is_string($_SESSION['csrf_kontakt'])) {
        $_SESSION['csrf_kontakt'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_kontakt'];
}

/**
 * Sprawdza pola formularza kontaktowego.
 *
 * Wejście: e-mail, temat i treść jako napisy (jeszcze bez przycinania).
 * Wynik: tablica z kluczami kod (200 lub 400), blad (komunikat albo pusty
 * napis) oraz email, temat, tresc po przycięciu przez trim().
 * Skutki uboczne: brak, funkcja nie używa sesji, bazy ani poczty.
 */
function SprawdzDaneKontaktu(string $email, string $temat, string $tresc): array
{
    $wynik = [
        'kod' => 200,
        'blad' => '',
        'email' => trim($email),
        'temat' => trim($temat),
        'tresc' => trim($tresc),
    ];

    $dlugoscTematu = mb_strlen($wynik['temat'], 'UTF-8');
    $dlugoscTresci = mb_strlen($wynik['tresc'], 'UTF-8');

    if (filter_var($wynik['email'], FILTER_VALIDATE_EMAIL) === false) {
        $wynik['kod'] = 400;
        $wynik['blad'] = 'Podaj poprawny adres e-mail.';
    } elseif ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        $wynik['kod'] = 400;
        $wynik['blad'] = 'Temat musi mieć od 3 do 120 znaków.';
    } elseif ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        $wynik['kod'] = 400;
        $wynik['blad'] = 'Treść musi mieć od 10 do 2000 znaków.';
    }

    return $wynik;
}

/**
 * Sprawdza dane kontaktu i wysyła wiadomość do odbiorcy z cfg_mail.php.
 *
 * Wejście: e-mail klienta, temat i treść jako napisy.
 * Wynik: tablica jak z SprawdzDaneKontaktu(); kod 200 po wysyłce,
 * 400 przy błędnych danych, 503 przy awarii SMTP.
 * Skutek: przy poprawnych danych wysyła pocztę przez SMTP (e-mail klienta
 * trafia tylko do Reply-To).
 */
function WyslijMailKontakt(string $email, string $temat, string $tresc): array
{
    $wynik = SprawdzDaneKontaktu($email, $temat, $tresc);
    if ($wynik['kod'] !== 200) {
        return $wynik;
    }

    $cfg = require __DIR__ . '/cfg_mail.php';

    $wiadomosc = "E-mail klienta: " . $wynik['email'] . "\n"
        . "Temat klienta: " . $wynik['temat'] . "\n\n"
        . $wynik['tresc'];

    $wyslano = WyslijMailSmtp(
        $cfg['odbiorca_kontaktu'],
        'Wiadomość z formularza kontaktowego',
        $wiadomosc,
        $wynik['email']
    );

    if (!$wyslano) {
        $wynik['kod'] = 503;
        $wynik['blad'] = 'Nie można teraz wysłać wiadomości. Spróbuj później.';
    }

    return $wynik;
}

/**
 * Obsługuje żądanie strony kontaktu (GET i POST).
 *
 * Wejście: brak argumentów, dane z $_SERVER, $_POST i $_SESSION.
 * Wynik: tablica stanu dla PokazKontakt() (kod, blad, email, temat, tresc,
 * wyslano). Przy błędzie CSRF zwraca 403, przy limicie 429, przy złych
 * danych 400, przy awarii SMTP 503.
 * Skutek: po udanej wysyłce zapisuje czas w sesji i przekierowuje (303).
 */
function ObsluzKontakt(): array
{
    $wynik = ['kod' => 200, 'blad' => '', 'email' => '', 'temat' => '', 'tresc' => '', 'wyslano' => false];

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        if (!empty($_SESSION['kontakt_potwierdzenie'])) {
            unset($_SESSION['kontakt_potwierdzenie']);
            $wynik['wyslano'] = true;
        }

        return $wynik;
    }

    $token = $_POST['csrf'] ?? null;
    $sesja = $_SESSION['csrf_kontakt'] ?? null;
    if (!is_string($token) || !is_string($sesja) || !hash_equals($sesja, $token)) {
        $wynik['kod'] = 403;
        $wynik['blad'] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';

        return $wynik;
    }

    $ostatnia = $_SESSION['kontakt_ostatnia'] ?? 0;
    if (is_int($ostatnia) && time() - $ostatnia < 30) {
        $wynik['kod'] = 429;
        $wynik['blad'] = 'Poczekaj chwilę przed kolejną wiadomością.';

        return $wynik;
    }

    $email = $_POST['email'] ?? null;
    $temat = $_POST['temat'] ?? null;
    $tresc = $_POST['tresc'] ?? null;
    if (!is_string($email) || !is_string($temat) || !is_string($tresc)) {
        $wynik['kod'] = 400;
        $wynik['blad'] = 'Nieprawidłowe dane formularza.';

        return $wynik;
    }

    $wyslanie = WyslijMailKontakt($email, $temat, $tresc);
    $wynik['email'] = $wyslanie['email'];
    $wynik['temat'] = $wyslanie['temat'];
    $wynik['tresc'] = $wyslanie['tresc'];

    if ($wyslanie['kod'] !== 200) {
        $wynik['kod'] = $wyslanie['kod'];
        $wynik['blad'] = $wyslanie['blad'];

        return $wynik;
    }

    $_SESSION['kontakt_ostatnia'] = time();
    $_SESSION['kontakt_potwierdzenie'] = true;
    header('Location: index.php?idp=kontakt', true, 303);
    exit;
}

function PokazKontakt(array $stan): void
{
    if ($stan['wyslano']) {
        echo '<p class="kontakt-ok">Dziękujemy, wiadomość została wysłana.</p>';

        return;
    }

    if ($stan['blad'] !== '') {
        echo '<p class="kontakt-blad" role="alert">' . htmlspecialchars($stan['blad'], ENT_QUOTES, 'UTF-8') . '</p>';
    }
    ?>
    <form method="post" action="index.php?idp=kontakt" class="formularz-kontakt" novalidate>
      <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(TokenKontaktu(), ENT_QUOTES, 'UTF-8'); ?>">
      <p>
        <label for="kontakt-email">E-mail</label><br>
        <input type="text" id="kontakt-email" name="email" value="<?php echo htmlspecialchars($stan['email'], ENT_QUOTES, 'UTF-8'); ?>">
      </p>
      <p>
        <label for="kontakt-temat">Temat</label><br>
        <input type="text" id="kontakt-temat" name="temat" value="<?php echo htmlspecialchars($stan['temat'], ENT_QUOTES, 'UTF-8'); ?>">
      </p>
      <p>
        <label for="kontakt-tresc">Treść</label><br>
        <textarea id="kontakt-tresc" name="tresc" rows="6"><?php echo htmlspecialchars($stan['tresc'], ENT_QUOTES, 'UTF-8'); ?></textarea>
      </p>
      <p><button type="submit">Wyślij</button></p>
    </form>
    <?php
}

function TokenReset(): string
{
    if (!isset($_SESSION['csrf_reset']) || !is_string($_SESSION['csrf_reset'])) {
        $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_reset'];
}

function PrzypomnijHaslo(?PDO $pdo): array
{
    $wynik = ['kod' => 200, 'blad' => ''];

    $token = $_POST['csrf'] ?? null;
    $sesja = $_SESSION['csrf_reset'] ?? null;
    if (!is_string($token) || !is_string($sesja) || !hash_equals($sesja, $token)) {
        return ['kod' => 403, 'blad' => 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.'];
    }

    $ostatnia = $_SESSION['reset_ostatnia'] ?? 0;
    if (is_int($ostatnia) && time() - $ostatnia < 30) {
        return ['kod' => 429, 'blad' => 'Poczekaj chwilę przed kolejną próbą.'];
    }

    $email = $_POST['email'] ?? null;
    if (!is_string($email)) {
        return ['kod' => 400, 'blad' => 'Podaj poprawny adres e-mail.'];
    }
    $email = trim($email);
    if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return ['kod' => 400, 'blad' => 'Podaj poprawny adres e-mail.'];
    }

    $_SESSION['reset_ostatnia'] = time();

    try {
        if ($pdo === null) {
            throw new RuntimeException('Brak polaczenia auth');
        }

        $stmt = $pdo->prepare('SELECT id, email FROM admin_accounts WHERE email = :email');
        $stmt->execute([':email' => $email]);
        $konto = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($konto !== false) {
            $kod = bin2hex(random_bytes(32));
            $skrot = hash('sha256', $kod);

            $upd = $pdo->prepare(
                'UPDATE admin_accounts SET reset_token_hash = :skrot, '
                . 'reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) WHERE id = :id'
            );
            $upd->execute([':skrot' => $skrot, ':id' => (int) $konto['id']]);

            $cfg = require __DIR__ . '/cfg_mail.php';
            $link = rtrim($cfg['adres_bazowy'], '/') . '/reset_hasla.php?token=' . $kod;
            $tresc = "Otrzymaliśmy prośbę o ustawienie nowego hasła do panelu CMS.\n\n"
                . "Link jest ważny 15 minut:\n" . $link . "\n\n"
                . "Jeśli to nie Ty, zignoruj tę wiadomość.";

            WyslijMailSmtp($konto['email'], 'Reset hasła w panelu CMS', $tresc);
        }
    } catch (Throwable $e) {
        error_log('Blad resetu hasla: ' . $e->getMessage());
    }

    $_SESSION['reset_potwierdzenie'] = true;
    header('Location: reset_hasla.php', true, 303);
    exit;
}