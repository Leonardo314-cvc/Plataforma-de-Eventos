<?php
declare(strict_types=1);

/**
 * Shared HTML footer and base JavaScript loader.
 *
 * Optional variable set by the including page before require:
 * - array $pageScripts Additional JS filenames under public/assets/js/
 */

$extraScripts = isset($pageScripts) && is_array($pageScripts) ? $pageScripts : [];
?>
    <footer class="footer">
        <div class="container footer__inner">
            <div class="footer__brand">
                <p class="footer__title"><?= e(APP_NAME) ?></p>
                <p class="footer__subtitle">Descubre, publica y gestiona eventos locales o en línea.</p>
            </div>
            <div class="footer__notice">
                <p class="footer__warning">
                    Plataforma de demostración local — Todos los pagos son 100 % simulados en S/ (PEN).
                </p>
                <p class="footer__meta">No se procesan tarjetas reales ni datos financieros.</p>
            </div>
        </div>
    </footer>

    <script src="<?= e(asset_url('js/api.js')) ?>" defer></script>
    <script src="<?= e(asset_url('js/layout.js')) ?>" defer></script>
<?php foreach ($extraScripts as $scriptFile): ?>
    <script src="<?= e(asset_url('js/' . ltrim((string) $scriptFile, '/'))) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
