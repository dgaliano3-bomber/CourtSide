<?php
/**
 * Autore: Damiano Calabrese
 * 08-12-2026
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/db_connect.php';

function lunghezzaTesto(string $testo): int {
    return function_exists('mb_strlen') ? mb_strlen($testo, 'UTF-8') : strlen($testo);
}

function normalizzaEmail(string $email): string {
    $email = trim($email);
    return function_exists('mb_strtolower') ? mb_strtolower($email, 'UTF-8') : strtolower($email);
}

// 1. Gestione Logout (solo POST con verifica CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['tipo_form'] ?? '') === 'logout') {
    $tokenLogout = (string) ($_POST['csrf_token'] ?? '');
    if (!empty($_SESSION['csrf_logout']) && hash_equals($_SESSION['csrf_logout'], $tokenLogout)) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }
    header('Location: index.php');
    exit;
}

// 2. Se l'utente è già loggato, reindirizza alla propria area
if (!empty($_SESSION['user_id'])) {
    $destinazione = (isset($_SESSION['ruolo']) && $_SESSION['ruolo'] === 'admin')
        ? 'admin.php'
        : 'area_utente.php';
    header('Location: ' . $destinazione);
    exit;
}

// Token CSRF per i form di login e registrazione
if (empty($_SESSION['csrf_accesso'])) {
    $_SESSION['csrf_accesso'] = bin2hex(random_bytes(32));
}
$csrfAccesso = $_SESSION['csrf_accesso'];

$tab = ($_GET['tab'] ?? 'login') === 'registrazione' ? 'registrazione' : 'login';
$errori = [];

// Variabili per mantenere il form "sticky"
$nome = '';
$cognome = '';
$email_reg = '';
$sport_preferito = 'calcetto';
$email_login = '';

// 3. Elaborazione Form POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo_form = $_POST['tipo_form'] ?? '';
    $tokenPost = (string) ($_POST['csrf_token'] ?? '');

    if ($tipo_form === 'registrazione') {
        $tab = 'registrazione';
    } elseif ($tipo_form === 'login') {
        $tab = 'login';
    }

    if (!hash_equals($csrfAccesso, $tokenPost)) {
        $errori[] = 'Sessione del modulo non valida. Riprova ad inviare i dati.';
    } elseif ($tipo_form === 'login') {
        $email_login = normalizzaEmail($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!filter_var($email_login, FILTER_VALIDATE_EMAIL) || $password === '') {
            $errori[] = 'Inserisci un indirizzo email valido e la password.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'SELECT id, nome, cognome, password_hash, ruolo
                     FROM utenti
                     WHERE LOWER(email) = :email'
                );
                $stmt->execute([':email' => $email_login]);
                $utente = $stmt->fetch();

                if ($utente && password_verify($password, $utente['password_hash'])) {
                    session_regenerate_id(true);
                    unset($_SESSION['csrf_accesso'], $_SESSION['csrf_logout']);
                    $_SESSION['user_id'] = (int) $utente['id'];
                    $_SESSION['nome'] = $utente['nome'];
                    $_SESSION['cognome'] = $utente['cognome'];
                    $_SESSION['ruolo'] = $utente['ruolo'];

                    header('Location: ' . ($utente['ruolo'] === 'admin' ? 'admin.php' : 'area_utente.php'));
                    exit;
                } else {
                    $errori[] = 'Credenziali non valide. Controlla email e password.';
                }
            } catch (PDOException $e) {
                error_log('Errore login CourtSide: ' . $e->getMessage());
                $errori[] = 'Errore temporaneo del servizio. Riprova tra poco.';
            }
        }
    } elseif ($tipo_form === 'registrazione') {
        $nome = trim($_POST['nome'] ?? '');
        $cognome = trim($_POST['cognome'] ?? '');
        $email_reg = normalizzaEmail($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $conferma_password = $_POST['conferma_password'] ?? '';
        $sport_preferito = $_POST['sport_preferito'] ?? 'calcetto';

        // Validazione lato server
        if (lunghezzaTesto($nome) < 2) {
            $errori[] = 'Il nome deve contenere almeno 2 caratteri.';
        }
        if (lunghezzaTesto($cognome) < 2) {
            $errori[] = 'Il cognome deve contenere almeno 2 caratteri.';
        }
        if (!filter_var($email_reg, FILTER_VALIDATE_EMAIL)) {
            $errori[] = 'Inserisci un indirizzo email valido.';
        }
        if (lunghezzaTesto($password) < 6) {
            $errori[] = 'La password deve essere lunga almeno 6 caratteri.';
        }
        if ($password !== $conferma_password) {
            $errori[] = 'Le due password non coincidono.';
        }
        if (!in_array($sport_preferito, ['calcetto', 'tennis', 'padel'], true)) {
            $errori[] = 'Seleziona uno sport preferito valido.';
        }

        // Controllo email e inserimento nel database PostgreSQL
        if (empty($errori)) {
            try {
                $stmt = $pdo->prepare('SELECT id FROM utenti WHERE LOWER(email) = :email');
                $stmt->execute([':email' => $email_reg]);

                if ($stmt->fetch()) {
                    $errori[] = 'Questa email risulta già registrata. Effettua il login oppure usane un\'altra.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare(
                        "INSERT INTO utenti (nome, cognome, email, password_hash, sport_preferito, ruolo)
                         VALUES (:nome, :cognome, :email, :hash, :sport, 'utente')
                         RETURNING id"
                    );
                    $stmt->execute([
                        ':nome' => $nome,
                        ':cognome' => $cognome,
                        ':email' => $email_reg,
                        ':hash' => $hash,
                        ':sport' => $sport_preferito,
                    ]);
                    $nuovo_id = (int) $stmt->fetchColumn();

                    session_regenerate_id(true);
                    unset($_SESSION['csrf_accesso'], $_SESSION['csrf_logout']);
                    $_SESSION['user_id'] = $nuovo_id;
                    $_SESSION['nome'] = $nome;
                    $_SESSION['cognome'] = $cognome;
                    $_SESSION['ruolo'] = 'utente';

                    header('Location: area_utente.php');
                    exit;
                }
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23505') {
                    $errori[] = 'Questa email risulta già registrata. Effettua il login oppure usane un\'altra.';
                } else {
                    error_log('Errore registrazione CourtSide: ' . $e->getMessage());
                    $errori[] = 'Errore temporaneo durante la registrazione. Riprova tra poco.';
                }
            }
        }
    }
}

$titoloPagina = $tab === 'registrazione' ? 'CourtSide — Registrazione' : 'CourtSide — Accedi';
$scriptPagina = ['js/validazione.js'];

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section">
    <div class="auth-tabs" role="tablist" aria-label="Scelta accesso o registrazione">
        <a href="accesso.php?tab=login"
           role="tab"
           aria-selected="<?= $tab === 'login' ? 'true' : 'false' ?>"
           class="<?= $tab === 'login' ? 'tab-attivo' : '' ?>">Accedi</a>
        <a href="accesso.php?tab=registrazione"
           role="tab"
           aria-selected="<?= $tab === 'registrazione' ? 'true' : 'false' ?>"
           class="<?= $tab === 'registrazione' ? 'tab-attivo' : '' ?>">Registrati</a>
    </div>

    <?php if (!empty($errori)): ?>
        <div class="alert alert-error" role="alert">
            <ul>
                <?php foreach ($errori as $err): ?>
                    <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'login'): ?>
        <article class="card auth-card">
            <h1>Accedi a CourtSide</h1>
            <form id="form-login" method="POST" action="accesso.php?tab=login" novalidate>
                <input type="hidden" name="tipo_form" value="login">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfAccesso, ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-group">
                    <label for="login-email">Email</label>
                    <input type="email" id="login-email" name="email"
                           value="<?= htmlspecialchars($email_login, ENT_QUOTES, 'UTF-8') ?>"
                           autocomplete="email" required>
                </div>

                <div class="form-group">
                    <label for="login-password">Password</label>
                    <input type="password" id="login-password" name="password"
                           autocomplete="current-password" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Entra</button>
            </form>
        </article>
    <?php else: ?>
        <article class="card auth-card">
            <h1>Crea il tuo account</h1>
            <form id="form-registrazione" method="POST" action="accesso.php?tab=registrazione" novalidate>
                <input type="hidden" name="tipo_form" value="registrazione">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfAccesso, ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-group">
                    <label for="reg-nome">Nome</label>
                    <input type="text" id="reg-nome" name="nome"
                           value="<?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?>"
                           autocomplete="given-name" required minlength="2">
                </div>

                <div class="form-group">
                    <label for="reg-cognome">Cognome</label>
                    <input type="text" id="reg-cognome" name="cognome"
                           value="<?= htmlspecialchars($cognome, ENT_QUOTES, 'UTF-8') ?>"
                           autocomplete="family-name" required minlength="2">
                </div>

                <div class="form-group">
                    <label for="reg-email">Email</label>
                    <input type="email" id="reg-email" name="email"
                           value="<?= htmlspecialchars($email_reg, ENT_QUOTES, 'UTF-8') ?>"
                           autocomplete="email" required>
                </div>

                <div class="form-group">
                    <label for="reg-sport">Sport Preferito</label>
                    <select id="reg-sport" name="sport_preferito">
                        <option value="calcetto" <?= $sport_preferito === 'calcetto' ? 'selected' : '' ?>>Calcetto</option>
                        <option value="tennis" <?= $sport_preferito === 'tennis' ? 'selected' : '' ?>>Tennis</option>
                        <option value="padel" <?= $sport_preferito === 'padel' ? 'selected' : '' ?>>Padel</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="reg-password">Password (min. 6 caratteri)</label>
                    <input type="password" id="reg-password" name="password"
                           autocomplete="new-password" required minlength="6">
                </div>

                <div class="form-group">
                    <label for="reg-conferma">Conferma Password</label>
                    <input type="password" id="reg-conferma" name="conferma_password"
                           autocomplete="new-password" required minlength="6">
                </div>

                <button type="submit" class="btn btn-primary btn-block">Completa Registrazione</button>
            </form>
        </article>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>