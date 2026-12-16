<?php
declare(strict_types=1);

ob_start();

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

require __DIR__ . '/cfg_admin.php';
require __DIR__ . '/../vendor/autoload.php';

$pdoAuth = null;
try {
    require __DIR__ . '/../cfg_auth.php';
} catch (PDOException $e) {
    error_log('Blad polaczenia auth: ' . $e->getMessage());
    $pdoAuth = null;
}

if (empty($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

function e(string $tekst): string
{
    return htmlspecialchars($tekst, ENT_QUOTES, 'UTF-8');
}

function Odmow(int $kod, string $tekst): never
{
    ob_clean();
    http_response_code($kod);
    echo e($tekst);
    exit;
}

function TokenPoprawny(): bool
{
    $t = $_POST['csrf'] ?? null;
    return is_string($t) && hash_equals($_SESSION['csrf_admin'], $t);
}

function PolaczenieAuth(): PDO
{
    global $pdoAuth;
    if (!$pdoAuth instanceof PDO) {
        throw new PDOException('Brak polaczenia auth');
    }
    return $pdoAuth;
}

function WyczyscLogowanie(): void
{
    unset($_SESSION['admin_zalogowany'], $_SESSION['admin_id'], $_SESSION['admin_wersja']);
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

function Zalogowany(): bool
{
    static $wynik = null;
    if ($wynik !== null) {
        return $wynik;
    }

    if (($_SESSION['admin_zalogowany'] ?? false) !== true) {
        return $wynik = false;
    }

    $id = $_SESSION['admin_id'] ?? null;
    $wersja = $_SESSION['admin_wersja'] ?? null;
    if (!is_int($id) || !is_int($wersja)) {
        WyczyscLogowanie();
        return $wynik = false;
    }

    try {
        $stmt = PolaczenieAuth()->prepare('SELECT session_version FROM admin_accounts WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $w = $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log($e->getMessage());
        return $wynik = false;
    }

    if ($w === false || (int) $w !== $wersja) {
        WyczyscLogowanie();
        return $wynik = false;
    }

    return $wynik = true;
}

function WalidujId(mixed $v): ?int
{
    if (!is_string($v) || !ctype_digit($v)) {
        return null;
    }
    $i = (int) $v;
    return $i > 0 ? $i : null;
}

function OczyscHtml(string $html): string
{
    $c = HTMLPurifier_Config::createDefault();
    $c->set('Core.Encoding', 'UTF-8');
    $c->set('Attr.EnableID', true);
    $c->set('HTML.SafeIframe', true);
    $c->set('URI.SafeIframeRegexp', '%^(https?:)?//(www\.youtube\.com/embed/|www\.youtube-nocookie\.com/embed/)%');
    $c->set('HTML.Allowed',
        'h1,h2,h3,h4,p[class|id],br,strong,em,b,i,u,ul[class],ol[class],li[class],'
        . 'a[href|title|target|class],img[src|alt|width|height|class],'
        . 'div[class|id],span[class|id],table,thead,tbody,tr,th,td,'
        . 'iframe[src|width|height|title|allowfullscreen|class]'
    );
    return (new HTMLPurifier($c))->purify($html);
}

function WalidujDaneStrony(): array
{
    $tytul = $_POST['tytul'] ?? null;
    $tresc = $_POST['tresc'] ?? null;
    $opub  = $_POST['opublikowana'] ?? '0';

    if (!is_string($tytul) || !is_string($tresc)) {
        Odmow(400, 'Błędne dane');
    }
    if ($opub !== '0' && $opub !== '1') {
        Odmow(400, 'Błędne dane');
    }

    $tytul = trim($tytul);
    $dlugosc = mb_strlen($tytul, 'UTF-8');
    if ($dlugosc < 1 || $dlugosc > 255) {
        Odmow(400, 'Błędne dane');
    }

    $tresc = OczyscHtml($tresc);
    if (trim($tresc) === '' || strlen($tresc) > 60000) {
        Odmow(400, 'Błędne dane');
    }

    return [$tytul, $tresc, (int) $opub];
}

function PobierzStrone(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $w = $stmt->fetch(PDO::FETCH_ASSOC);
    return $w === false ? null : $w;
}

/**
 * Wczytuje podstronę wskazaną przez surowy identyfikator z żądania.
 *
 * Wejście: połączenie PDO i surowa wartość id z $_GET lub $_POST.
 * Wynik: rekord podstrony jako tablica.
 * Skutek: gdy id jest błędne, kończy żądanie kodem 400; gdy rekordu nie ma,
 * kodem 404 (przez Odmow()).
 */
function PobierzStroneLubOdmow(PDO $pdo, mixed $surowyId): array
{
    $id = WalidujId($surowyId);
    if ($id === null) {
        Odmow(400, 'Błędne dane');
    }

    $r = PobierzStrone($pdo, $id);
    if ($r === null) {
        Odmow(404, 'Nie znaleziono');
    }

    return $r;
}

function FormularzLogowania(string $komunikat = ''): void
{
    echo '<form method="post" action="admin.php" class="formularz">';
    if ($komunikat !== '') {
        echo '<p role="alert">' . e($komunikat) . '</p>';
    }
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf_admin']) . '">';
    echo '<input type="hidden" name="akcja" value="login">';
    echo '<label for="login">Login</label>';
    echo '<input type="text" id="login" name="login" required>';
    echo '<label for="haslo">Hasło</label>';
    echo '<input type="password" id="haslo" name="haslo" required>';
    echo '<button type="submit">Zaloguj</button>';
    echo '<p><a href="../reset_hasla.php">Nie pamiętam hasła</a></p>';
    echo '</form>';
}

function ListaPodstron(PDO $pdo): void
{
    $stmt = $pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id');

    echo '<p><a href="admin.php?akcja=nowa">Nowa podstrona</a></p>';
    echo '<table class="tabela">';
    echo '<thead><tr><th>ID</th><th>Alias</th><th>Tytuł</th><th>Status</th><th>Akcje</th></tr></thead><tbody>';

    while ($w = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id     = (int) $w['id'];
        $status = ((int) $w['status'] === 1) ? 'opublikowana' : 'szkic';

        echo '<tr>';
        echo '<td>' . $id . '</td>';
        echo '<td>' . e($w['alias']) . '</td>';
        echo '<td>' . e($w['page_title']) . '</td>';
        echo '<td>' . $status . '</td>';
        echo '<td><a href="admin.php?akcja=edytuj&amp;id=' . $id . '">Edytuj</a> | ';
        echo '<a href="admin.php?akcja=usun&amp;id=' . $id . '">Usuń</a></td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}

function FormularzStrony(array $r, bool $nowa): void
{
    $checked = ((int) $r['status'] === 1) ? ' checked' : '';

    echo '<form method="post" action="admin.php" class="formularz">';
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf_admin']) . '">';

    if ($nowa) {
        echo '<input type="hidden" name="akcja" value="nowa">';
        echo '<label for="alias">Alias</label>';
        echo '<input type="text" id="alias" name="alias" maxlength="20" required value="' . e($r['alias']) . '">';
    } else {
        echo '<input type="hidden" name="akcja" value="edytuj">';
        echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '">';
        echo '<p>Alias: <strong>' . e($r['alias']) . '</strong></p>';
    }

    echo '<label for="tytul">Tytuł</label>';
    echo '<input type="text" id="tytul" name="tytul" maxlength="255" required value="' . e($r['page_title']) . '">';

    echo '<label for="tresc">Treść HTML</label>';
    echo '<textarea id="tresc" name="tresc" rows="15" required>' . e($r['page_content']) . '</textarea>';

    echo '<label for="opublikowana">Opublikowana</label>';
    echo '<input type="checkbox" id="opublikowana" name="opublikowana" value="1"' . $checked . '>';

    echo '<button type="submit">Zapisz</button> ';
    echo '<a href="admin.php">Anuluj</a>';
    echo '</form>';
}

function EdytujPodstrone(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = WalidujId($_POST['id'] ?? null);
        if ($id === null) {
            Odmow(400, 'Błędne dane');
        }
        [$tytul, $tresc, $status] = WalidujDaneStrony();

        $r = PobierzStrone($pdo, $id);
        if ($r === null) {
            Odmow(404, 'Nie znaleziono');
        }
        if ($r['alias'] === 'glowna' && $status !== 1) {
            Odmow(409, 'Strony głównej nie można wyłączyć');
        }

        $stmt = $pdo->prepare(
            'UPDATE page_list SET page_title = :tytul, page_content = :tresc, status = :status WHERE id = :id'
        );
        $stmt->execute([
            ':tytul'  => $tytul,
            ':tresc'  => $tresc,
            ':status' => $status,
            ':id'     => $id,
        ]);

        header('Location: admin.php?msg=zapisano', true, 303);
        exit;
    }

    $r = PobierzStroneLubOdmow($pdo, $_GET['id'] ?? null);
    FormularzStrony($r, false);
}

function DodajNowaPodstrone(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $alias = $_POST['alias'] ?? null;
        if (!is_string($alias) || preg_match('/^[a-z0-9-]{1,20}$/', $alias) !== 1) {
            Odmow(400, 'Błędne dane');
        }
        [$tytul, $tresc, $status] = WalidujDaneStrony();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO page_list (alias, page_title, page_content, status) VALUES (:alias, :tytul, :tresc, :status)'
            );
            $stmt->execute([
                ':alias'  => $alias,
                ':tytul'  => $tytul,
                ':tresc'  => $tresc,
                ':status' => $status,
            ]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                Odmow(409, 'Taki alias już istnieje');
            }
            throw $e;
        }

        header('Location: admin.php?msg=dodano', true, 303);
        exit;
    }

    FormularzStrony(['id' => 0, 'alias' => '', 'page_title' => '', 'page_content' => '', 'status' => 0], true);
}

function UsunPodstrone(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $r = PobierzStroneLubOdmow($pdo, $_POST['id'] ?? null);
        if ($r['alias'] === 'glowna') {
            Odmow(409, 'Strony głównej nie można usunąć');
        }

        $stmt = $pdo->prepare('DELETE FROM page_list WHERE id = :id');
        $stmt->execute([':id' => (int) $r['id']]);

        header('Location: admin.php?msg=usunieto', true, 303);
        exit;
    }

    $r = PobierzStroneLubOdmow($pdo, $_GET['id'] ?? null);

    echo '<form method="post" action="admin.php" class="formularz">';
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf_admin']) . '">';
    echo '<input type="hidden" name="akcja" value="usun">';
    echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '">';
    echo '<p>Czy usunąć podstronę <strong>#' . (int) $r['id'] . ' ' . e($r['page_title']) . '</strong>?</p>';
    echo '<button type="submit">Usuń</button> ';
    echo '<a href="admin.php">Anuluj</a>';
    echo '</form>';
}

$komunikat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!TokenPoprawny()) {
        Odmow(403, 'Brak dostępu');
    }

    $akcja = $_POST['akcja'] ?? null;
    if (!is_string($akcja) || !in_array($akcja, ['login', 'logout', 'edytuj', 'nowa', 'usun'], true)) {
        Odmow(400, 'Błędne dane');
    }

    if ($akcja === 'login') {
        $login = $_POST['login'] ?? null;
        $haslo = $_POST['haslo'] ?? null;

        if (!is_string($login) || !is_string($haslo)) {
            Odmow(400, 'Błędne dane');
        }

        try {
            $stmt = PolaczenieAuth()->prepare(
                'SELECT id, password_hash, session_version FROM admin_accounts WHERE login = :login'
            );
            $stmt->execute([':login' => $login]);
            $konto = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            Odmow(500, 'Błąd serwera');
        }

        if ($konto !== false && password_verify($haslo, $konto['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_zalogowany'] = true;
            $_SESSION['admin_id'] = (int) $konto['id'];
            $_SESSION['admin_wersja'] = (int) $konto['session_version'];
            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
            header('Location: admin.php', true, 303);
            exit;
        }
        $komunikat = 'Nieprawidłowy login lub hasło';
    } elseif ($akcja === 'logout') {
        if (!Zalogowany()) {
            Odmow(403, 'Brak dostępu');
        }
        unset($_SESSION['admin_zalogowany'], $_SESSION['admin_id'], $_SESSION['admin_wersja'], $_SESSION['csrf_admin']);
        header('Location: admin.php', true, 303);
        exit;
    } else {
        if (!Zalogowany()) {
            Odmow(403, 'Brak dostępu');
        }
        try {
            $pdo = PolaczenieAdmina();
            match ($akcja) {
                'edytuj' => EdytujPodstrone($pdo),
                'nowa'   => DodajNowaPodstrone($pdo),
                'usun'   => UsunPodstrone($pdo),
            };
        } catch (PDOException $e) {
            error_log($e->getMessage());
            Odmow(500, 'Błąd serwera');
        }
    }
}

$widok = $_GET['akcja'] ?? 'lista';
if (!is_string($widok) || !in_array($widok, ['lista', 'nowa', 'edytuj', 'usun'], true)) {
    $widok = 'lista';
}

$wiadomosci = [
    'zapisano' => 'Zapisano zmiany.',
    'dodano'   => 'Dodano nową podstronę.',
    'usunieto' => 'Usunięto podstronę.',
];
$msg  = $_GET['msg'] ?? '';
$info = (is_string($msg) && isset($wiadomosci[$msg])) ? $wiadomosci[$msg] : '';
?>
<!doctype html>
<html lang="pl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Panel CMS</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>
  <main>
    <h1>Panel CMS</h1>
<?php if (!Zalogowany()): ?>
    <?php FormularzLogowania($komunikat); ?>
<?php else: ?>
    <?php if ($info !== ''): ?>
    <p role="status"><?= e($info) ?></p>
    <?php endif; ?>
    <?php
    try {
        $pdo = PolaczenieAdmina();
        match ($widok) {
            'nowa'   => DodajNowaPodstrone($pdo),
            'edytuj' => EdytujPodstrone($pdo),
            'usun'   => UsunPodstrone($pdo),
            default  => ListaPodstron($pdo),
        };
    } catch (PDOException $e) {
        error_log($e->getMessage());
        Odmow(500, 'Błąd serwera');
    }
    ?>
    <?php if ($widok === 'lista'): ?>
    <form method="post" action="admin.php" class="formularz">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_admin']) ?>">
      <input type="hidden" name="akcja" value="logout">
      <button type="submit">Wyloguj</button>
    </form>
    <?php endif; ?>
<?php endif; ?>
    <p><a href="../index.php">Wróć do sklepu</a></p>
  </main>
</body>
</html>