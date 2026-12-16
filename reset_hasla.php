<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/contact.php';

$pdoAuth = null;
try {
    require __DIR__ . '/cfg_auth.php';
} catch (PDOException $e) {
    error_log('Blad polaczenia auth: ' . $e->getMessage());
    $pdoAuth = null;
}

function KontoZTokenem(?PDO $pdo, string $token): ?int
{
    if ($pdo === null) {
        return null;
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id FROM admin_accounts WHERE reset_token_hash = :skrot '
            . 'AND reset_expires_at > UTC_TIMESTAMP()'
        );
        $stmt->execute([':skrot' => hash('sha256', $token)]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    } catch (Throwable $e) {
        error_log('Blad sprawdzania tokenu: ' . $e->getMessage());
        return null;
    }
}

$stan = ['kod' => 200, 'blad' => ''];
$wyslano = false;
$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$tokenOk = is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$tryb = $tokenOk ? 'nowe' : 'prosba';
$metoda = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (!$tokenOk && (isset($_GET['token']) || isset($_POST['token']))) {
    $stan = ['kod' => 400, 'blad' => 'Link jest nieprawidłowy lub wygasł.'];
    $tryb = 'wygasl';
} elseif ($metoda === 'POST' && $tokenOk) {
    $csrf = $_POST['csrf'] ?? null;
    $sesja = $_SESSION['csrf_reset'] ?? null;
    $id = null;

    if (!is_string($csrf) || !is_string($sesja) || !hash_equals($sesja, $csrf)) {
        $stan = ['kod' => 403, 'blad' => 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.'];
    } elseif (($id = KontoZTokenem($pdoAuth, $token)) === null) {
        $stan = ['kod' => 400, 'blad' => 'Link jest nieprawidłowy lub wygasł.'];
        $tryb = 'wygasl';
    } else {
        $h1 = $_POST['haslo'] ?? null;
        $h2 = $_POST['haslo2'] ?? null;
        if (!is_string($h1) || !is_string($h2) || $h1 !== $h2) {
            $stan = ['kod' => 400, 'blad' => 'Hasła muszą być takie same.'];
        } elseif (strlen($h1) < 12 || strlen($h1) > 72) {
            $stan = ['kod' => 400, 'blad' => 'Hasło musi mieć od 12 do 72 bajtów.'];
        } else {
            try {
                $upd = $pdoAuth->prepare(
                    'UPDATE admin_accounts SET password_hash = :h, reset_token_hash = NULL, '
                    . 'reset_expires_at = NULL, session_version = session_version + 1 '
                    . 'WHERE id = :id AND reset_token_hash = :skrot AND reset_expires_at > UTC_TIMESTAMP()'
                );
                $upd->execute([
                    ':h'     => password_hash($h1, PASSWORD_DEFAULT),
                    ':id'    => $id,
                    ':skrot' => hash('sha256', $token),
                ]);
                if ($upd->rowCount() === 1) {
                    unset($_SESSION['csrf_reset']);
                    header('Location: admin/admin.php', true, 303);
                    exit;
                }
                $stan = ['kod' => 400, 'blad' => 'Link jest nieprawidłowy lub wygasł.'];
                $tryb = 'wygasl';
            } catch (Throwable $e) {
                error_log('Blad zmiany hasla: ' . $e->getMessage());
                $stan = ['kod' => 500, 'blad' => 'Nie udało się zmienić hasła.'];
            }
        }
    }
} elseif ($metoda === 'POST') {
    $stan = PrzypomnijHaslo($pdoAuth);
} elseif ($tokenOk) {
    if (KontoZTokenem($pdoAuth, $token) === null) {
        $stan = ['kod' => 400, 'blad' => 'Link jest nieprawidłowy lub wygasł.'];
        $tryb = 'wygasl';
    }

    // GET tylko sprawdza ważność kodu (SELECT) i pokazuje formularz.
    // Kod zużywa dopiero POST z tokenem CSRF i nowym hasłem (jeden UPDATE),
    // dzięki czemu otwarcie linku (np. przez skaner poczty) go nie unieważni.
    
} elseif (!empty($_SESSION['reset_potwierdzenie'])) {
    unset($_SESSION['reset_potwierdzenie']);
    $wyslano = true;
}

http_response_code($stan['kod']);
$e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="pl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset hasła</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <main>
    <h1>Reset hasła</h1>
<?php if ($wyslano) : ?>
    <p role="status">Jeśli adres należy do konta, sprawdź skrzynkę</p>
<?php else : ?>
<?php if ($stan['blad'] !== '') : ?>
    <p role="alert"><?php echo $e($stan['blad']); ?></p>
<?php endif; ?>
<?php if ($tryb === 'nowe') : ?>
    <form method="post" action="reset_hasla.php" class="formularz" novalidate>
      <input type="hidden" name="csrf" value="<?php echo $e(TokenReset()); ?>">
      <input type="hidden" name="token" value="<?php echo $e($token); ?>">
      <label for="nowe-haslo">Nowe hasło</label>
      <input type="password" id="nowe-haslo" name="haslo" autocomplete="new-password">
      <label for="nowe-haslo2">Powtórz hasło</label>
      <input type="password" id="nowe-haslo2" name="haslo2" autocomplete="new-password">
      <button type="submit">Ustaw hasło</button>
    </form>
<?php elseif ($tryb === 'prosba') : ?>
    <form method="post" action="reset_hasla.php" class="formularz" novalidate>
      <input type="hidden" name="csrf" value="<?php echo $e(TokenReset()); ?>">
      <label for="reset-email">E-mail konta</label>
      <input type="text" id="reset-email" name="email">
      <button type="submit">Wyślij link</button>
    </form>
<?php endif; ?>
<?php endif; ?>
    <p><a href="admin/admin.php">Wróć do logowania</a></p>
  </main>
</body>
</html>