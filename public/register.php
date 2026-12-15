<?php
declare(strict_types=1);

/**
 * Public registration page (docs/03-diseno.md §5.3 & §6.3).
 * Redirects to index.php if the user already has an active session.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . public_url('index.php'), true, 302);
    exit;
}

$pageTitle = 'Crear cuenta';
$activeNav = '';
$pageScripts = ['auth-pages.js'];
$pageStyles = ['auth.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content">
        <div class="container">
            <section class="auth-page" aria-labelledby="register-heading">
                <div class="auth-shell">
                    <!-- Panel decorativo (solo escritorio). Es solo visual, por eso aria-hidden. -->
                    <aside class="auth-showcase" aria-hidden="true">
                        <p class="auth-showcase__eyebrow">Plataforma de Eventos</p>
                        <h2 class="auth-showcase__title">Únete a la comunidad</h2>
                        <p class="auth-showcase__text">Crear tu cuenta es gratis y toma menos de un minuto.</p>
                        <ul class="auth-showcase__list">
                            <li class="auth-showcase__item">Descubre eventos presenciales y en línea</li>
                            <li class="auth-showcase__item">Recibe tu entrada digital con código QR</li>
                            <li class="auth-showcase__item">Organiza tus propios eventos y mira tus ingresos</li>
                        </ul>
                    </aside>

                    <div class="auth-card">
                        <div class="auth-card__header">
                            <h1 class="auth-card__title" id="register-heading">Crear cuenta</h1>
                            <p class="auth-card__subtitle">Regístrate para descubrir eventos, inscribirte y publicar los tuyos.</p>
                            <p class="form-help">Los campos marcados con * son obligatorios.</p>
                        </div>

                        <div id="auth-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                        <form
                            id="register-form"
                            class="form"
                            novalidate
                            data-login-url="<?= e(public_url('login.php')) ?>"
                        >
                            <div class="form-group">
                                <label class="form-label" for="register-full-name">
                                    Nombre completo<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="register-full-name"
                                    name="full_name"
                                    class="form-control"
                                    autocomplete="name"
                                    placeholder="Ana María Quispe"
                                    minlength="2"
                                    maxlength="120"
                                    required
                                    aria-describedby="register-full-name-error"
                                >
                                <p id="register-full-name-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="register-email">
                                    Correo electrónico<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="email"
                                    id="register-email"
                                    name="email"
                                    class="form-control"
                                    autocomplete="email"
                                    placeholder="correo@ejemplo.com"
                                    maxlength="191"
                                    required
                                    aria-describedby="register-email-error"
                                >
                                <p id="register-email-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="register-password">
                                    Contraseña (mín. 8 caracteres)<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <div class="input-password">
                                    <input
                                        type="password"
                                        id="register-password"
                                        name="password"
                                        class="form-control input-password__field"
                                        autocomplete="new-password"
                                        minlength="8"
                                        required
                                        aria-describedby="register-password-error"
                                    >
                                    <button
                                        type="button"
                                        class="btn btn--secondary btn--sm input-password__toggle"
                                        data-toggle-password="register-password"
                                        aria-pressed="false"
                                        aria-controls="register-password"
                                    >Ver</button>
                                </div>
                                <p id="register-password-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="register-password-confirmation">
                                    Confirmar contraseña<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <div class="input-password">
                                    <input
                                        type="password"
                                        id="register-password-confirmation"
                                        name="password_confirmation"
                                        class="form-control input-password__field"
                                        autocomplete="new-password"
                                        minlength="8"
                                        required
                                        aria-describedby="register-password-confirmation-error"
                                    >
                                    <button
                                        type="button"
                                        class="btn btn--secondary btn--sm input-password__toggle"
                                        data-toggle-password="register-password-confirmation"
                                        aria-pressed="false"
                                        aria-controls="register-password-confirmation"
                                    >Ver</button>
                                </div>
                                <p id="register-password-confirmation-error" class="form-error is-hidden"></p>
                            </div>

                            <button type="submit" id="register-submit" class="btn btn--primary btn--block">
                                Crear cuenta
                            </button>
                        </form>

                        <p class="auth-card__footer">
                            ¿Ya tienes cuenta?
                            <a href="<?= e(public_url('login.php')) ?>">Inicia sesión aquí</a>
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </main>
<?php
require ROOT_PATH . '/src/partials/footer.php';
