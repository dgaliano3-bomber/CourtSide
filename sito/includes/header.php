<!--Autore: Simone Giordano, 08/12/26-->
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$pagina_corrente = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CourtSide — Centro Sportivo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header id="main-header">
        <div class="header-container">
            <div class="logo">
                <a href="index.php"><strong>CourtSide</strong></a>
            </div>

            <nav aria-label="Navigazione principale">
                <ul>
                    <li><a href="index.php" class="<?= $pagina_corrente === 'index.php' ? 'attivo' : '' ?>">Home</a></li>
                    <li><a href="prenota.php" class="<?= $pagina_corrente === 'prenota.php' ? 'attivo' : '' ?>">Campi e Prenotazioni</a></li>
                    <li><a href="area_utente.php" class="<?= $pagina_corrente === 'area_utente.php' ? 'attivo' : '' ?>">Partite Aperte e Profilo</a></li>
                    <?php if (isset($_SESSION['ruolo']) && $_SESSION['ruolo'] === 'admin'): ?>
                        <li><a href="admin.php" class="<?= $pagina_corrente === 'admin.php' ? 'attivo' : '' ?>">Pannello Admin</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="auth-widget">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <span class="utente-info">
                        Ciao, <strong><?= htmlspecialchars($_SESSION['nome'] . ' ' . $_SESSION['cognome']) ?></strong>
                        <?php if ($_SESSION['ruolo'] === 'admin'): ?>
                            <span class="badge-admin">Admin</span>
                        <?php endif; ?>
                    </span>
                    <a href="accesso.php?action=logout" class="btn-logout">Logout</a>
                <?php else: ?>
                    <a href="accesso.php?tab=login" class="btn-login">Accedi</a>
                    <a href="accesso.php?tab=registrazione" class="btn-register">Registrati</a>
                <?php endif; ?>
            </div>
        </div>
    </header>
    <main class="container">
        