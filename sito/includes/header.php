<?php
/* Autore: Simone Giordano, 08/12/26 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!empty($_SESSION['user_id']) && empty($_SESSION['csrf_logout'])) {
    $_SESSION['csrf_logout'] = bin2hex(random_bytes(32));
}
$pagina_corrente = basename($_SERVER['PHP_SELF'] ?? '');
$titolo = $titoloPagina ?? 'CourtSide — Centro Sportivo';
$nomeCompleto = trim(($_SESSION['nome'] ?? '') . ' ' . ($_SESSION['cognome'] ?? ''));
$isAdmin = isset($_SESSION['ruolo']) && $_SESSION['ruolo'] === 'admin';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titolo, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header id="main-header">
        <div class="header-inner">
            <div class="logo">
                <a href="index.php"><strong>CourtSide</strong></a>
            </div>

            <nav aria-label="Navigazione principale">
                <ul>
                    <li>
                        <a href="index.php"
                           class="<?= $pagina_corrente === 'index.php' ? 'attivo' : '' ?>"
                           <?= $pagina_corrente === 'index.php' ? 'aria-current="page"' : '' ?>>Home</a>
                    </li>
                    <li>
                        <a href="prenota.php"
                           class="<?= $pagina_corrente === 'prenota.php' ? 'attivo' : '' ?>"
                           <?= $pagina_corrente === 'prenota.php' ? 'aria-current="page"' : '' ?>>Campi e Prenotazioni</a>
                    </li>
                    <li>
                        <a href="area_utente.php"
                           class="<?= $pagina_corrente === 'area_utente.php' ? 'attivo' : '' ?>"
                           <?= $pagina_corrente === 'area_utente.php' ? 'aria-current="page"' : '' ?>>Partite Aperte e Profilo</a>
                    </li>
                    <?php if ($isAdmin): ?>
                        <li>
                            <a href="admin.php"
                               class="<?= $pagina_corrente === 'admin.php' ? 'attivo' : '' ?>"
                               <?= $pagina_corrente === 'admin.php' ? 'aria-current="page"' : '' ?>>Pannello Admin</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="auth-widget">
                <?php if (!empty($_SESSION['user_id'])): ?>
                    <span class="utente-info">
                        Ciao, <strong><?= htmlspecialchars($nomeCompleto !== '' ? $nomeCompleto : 'Utente', ENT_QUOTES, 'UTF-8') ?></strong>
                        <?php if ($isAdmin): ?>
                            <span class="badge-admin">Admin</span>
                        <?php endif; ?>
                    </span>
                    <form method="POST" action="accesso.php" class="form-logout">
                        <input type="hidden" name="tipo_form" value="logout">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_logout'], ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn-logout">Logout</button>
                    </form>
                <?php else: ?>
                    <a href="accesso.php?tab=login" class="btn-login">Accedi</a>
                    <a href="accesso.php?tab=registrazione" class="btn-register">Registrati</a>
                <?php endif; ?>
            </div>
        </div>
    </header>
    <main class="container">