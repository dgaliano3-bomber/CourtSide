
<?php
/**
 * Autore :Damiano Calabrese 
 * 08-12-2026
*/

session_start();
require_once 'includes/db_connect.php';

// 1. Gestione Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_unset();
    session_destroy();
    header('Location: index.php');
    exit;
}

// 2. Se l'utente è già loggato, reindirizza all'Area Personale
if (isset($_SESSION['user_id'])) {
    header('Location: area_utente.php');
    exit;
}

$tab = ($_GET['tab'] ?? 'login') === 'registrazione' ? 'registrazione' : 'login';
$errori = [];
$messaggio_successo = '';

// Variabili per mantenere il form di registrazione "sticky"
$nome = '';
$cognome = '';
$email_reg = '';
$sport_preferito = 'calcetto';
$email_login = '';
// 3. Elaborazione Form POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo_form = $_POST['tipo_form'] ?? '';

    if ($tipo_form === 'login') {
        $tab = 'login';
        $email_login = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!filter_var($email_login, FILTER_VALIDATE_EMAIL) || $password === '') {
            $errori[] = 'Inserisci un indirizzo email valido e la password.';
        } else {
            $stmt = $pdo->prepare('SELECT id, nome, cognome, password_hash, ruolo FROM utenti WHERE email = :email');
            $stmt->execute(['email' => $email_login]);
            $utente = $stmt->fetch();

            if ($utente && password_verify($password, $utente['password_hash'])) {
                $_SESSION['user_id'] = $utente['id'];
                $_SESSION['nome'] = $utente['nome'];
                $_SESSION['cognome'] = $utente['cognome'];
                $_SESSION['ruolo'] = $utente['ruolo'];

                header('Location: ' . ($utente['ruolo'] === 'admin' ? 'admin.php' : 'area_utente.php'));
                exit;
            } else {
                $errori[] = 'Credenziali non valide. Controlla email e password.';
            }
             }
    } elseif ($tipo_form === 'registrazione') {
        $tab = 'registrazione';
        $nome = trim($_POST['nome'] ?? '');
        $cognome = trim($_POST['cognome'] ?? '');
        $email_reg = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $conferma_password = $_POST['conferma_password'] ?? '';
        $sport_preferito = $_POST['sport_preferito'] ?? 'calcetto';

        // Validazione lato server
        if ($nome === '' || strlen($nome) < 2) {
            $errori[] = 'Il nome deve contenere almeno 2 caratteri.';
        }
        if ($cognome === '' || strlen($cognome) < 2) {
            $errori[] = 'Il cognome deve contenere almeno 2 caratteri.';
        }
        if (!filter_var($email_reg, FILTER_VALIDATE_EMAIL)) {
            $errori[] = 'Inserisci un indirizzo email valido.';
        }
        if (strlen($password) < 6) {
            $errori[] = 'La password deve essere lunga almeno 6 caratteri.';
        }
        if ($password !== $conferma_password) {
            $errori[] = 'Le due password non coincidono.';
        }
        if (!in_array($sport_preferito, ['calcetto', 'tennis', 'padel'], true)) {
            $errori[] = 'Seleziona uno sport preferito valido.';
        }
        // Controllo email già presente nel database PostgreSQL
        if (empty($errori)) {
            $stmt = $pdo->prepare('SELECT id FROM utenti WHERE email = :email');
            $stmt->execute(['email' => $email_reg]);
            if ($stmt->fetch()) {
                $errori[] = 'Questa email risulta già registrata. Effettua il login oppure usane un\'altra.';
            }
        }

        // Inserimento nel database
        if (empty($errori)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO utenti (nome, cognome, email, password_hash, sport_preferito, ruolo)
                 VALUES (:nome, :cognome, :email, :hash, :sport, \'utente\') RETURNING id'
            );
            $stmt->execute([
                'nome' => $nome,
                'cognome' => $cognome,
                'email' => $email_reg,
                'hash' => $hash,
                'sport' => $sport_preferito
            ]);
              $nuovo_id = $stmt->fetchColumn();
            $_SESSION['user_id'] = $nuovo_id;
            $_SESSION['nome'] = $nome;
            $_SESSION['cognome'] = $cognome;
            $_SESSION['ruolo'] = 'utente';

            header('Location: area_utente.php');
            exit;
        }
    }
}

require_once 'includes/header.php';
?>

<section class="auth-section">
    <div class="auth-tabs">
        <a href="accesso.php?tab=login" class="<?= $tab === 'login' ? 'tab-attivo' : '' ?>">Accedi</a>
        <a href="accesso.php?tab=registrazione" class="<?= $tab === 'registrazione' ? 'tab-attivo' : '' ?>">Registrati</a>
    </div>

    <?php if (!empty($errori)): ?>
        <div class="box-errore" role="alert">
            <ul>
                <?php foreach ($errori as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'login'): ?>
        <article class="auth-card">
            <h1>Accedi a CourtSide</h1>
            <form id="form-login" method="POST" action="accesso.php?tab=login" novalidate>
                <input type="hidden" name="tipo_form" value="login">

                <label for="login-email">Email</label>
                <input type="email" id="login-email" name="email" value="<?= htmlspecialchars($email_login) ?>" required>

                <label for="login-password">Password</label>
                <input type="password" id="login-password" name="password" required>

                <button type="submit">Entra</button>
            </form>
        </article>
    <?php else: ?>
        <article class="auth-card">
            <h1>Crea il tuo account</h1>
            <form id="form-registrazione" method="POST" action="accesso.php?tab=registrazione" novalidate>
                <input type="hidden" name="tipo_form" value="registrazione">

                <label for="reg-nome">Nome</label>
                <input type="text" id="reg-nome" name="nome" value="<?= htmlspecialchars($nome) ?>" required minlength="2">

                <label for="reg-cognome">Cognome</label>
                <input type="text" id="reg-cognome" name="cognome" value="<?= htmlspecialchars($cognome) ?>" required minlength="2">

                <label for="reg-email">Email</label>
                <input type="email" id="reg-email" name="email" value="<?= htmlspecialchars($email_reg) ?>" required>
    
                <label for="reg-sport">Sport Preferito</label>
                <select id="reg-sport" name="sport_preferito">
                    <option value="calcetto" <?= $sport_preferito === 'calcetto' ? 'selected' : '' ?>>Calcetto</option>
                    <option value="tennis" <?= $sport_preferito === 'tennis' ? 'selected' : '' ?>>Tennis</option>
                    <option value="padel" <?= $sport_preferito === 'padel' ? 'selected' : '' ?>>Padel</option>
                </select>

                <label for="reg-password">Password (min. 6 caratteri)</label>
                <input type="password" id="reg-password" name="password" required minlength="6">

                <label for="reg-conferma">Conferma Password</label>
                <input type="password" id="reg-conferma" name="conferma_password" required minlength="6">

                <button type="submit">Completa Registrazione</button>
            </form>
        </article>
    <?php endif; ?>
</section>

<?php require_once 'includes/footer.php'; ?>
