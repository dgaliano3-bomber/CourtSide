<?php
/* Autore: Simone Giordano, 08/12/26 */
?>
    </main>
    <footer id="main-footer">
        <p>&copy; <?= date('Y') ?> CourtSide — Prenotazione Campi Calcetto, Tennis e Padel | Progetto Tecnologie Web</p>
    </footer>
    <?php if (!empty($scriptPagina) && is_array($scriptPagina)): ?>
        <?php foreach ($scriptPagina as $script): ?>
            <script src="<?= htmlspecialchars($script, ENT_QUOTES, 'UTF-8') ?>" defer></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
