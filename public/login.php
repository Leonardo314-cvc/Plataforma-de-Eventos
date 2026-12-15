<?php
declare(strict_types=1);

/**
 * Public login page (docs/03-diseno.md §5.3 & §6.3).
 * Redirects to index.php if the user already has an active session.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . public_url('index.php'), true, 302);
    exit;
}

$rawNext = isset($_GET['next']) && is_string($_GET['next']) ? $_GET['next'] : null;
$safeRedirectUrl = sanitize_next_url($rawNext) ?? public_url('index.php');

$pageTitle = 'Iniciar sesión';
$activeNav = '';
$pageScripts = ['auth-pages.js'];
$pageStyles = ['auth.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content">
        <div class="container">
            <section class="auth-page" aria-labelledby="login-heading">
                <div class="auth-shell">
                    <!-- Panel decorativo (solo escritorio). Es solo visual, por eso aria-hidden. -->
                    <aside class="auth-showcase" aria-hidden="true">
                        <p class="auth-showcase__eyebrow">Plataforma de Eventos</p>
                        <h2 class="auth-showcase__title">¡Qué bueno verte de nuevo!</h2>
                        <p class="auth-showcase__text">Inicia sesión y continúa donde lo dejaste.</p>
                        <ul class="auth-showcase__list">
                            <li class="auth-showcase__item">Inscríbete gratis o con pago simulado</li>
                            <li class="auth-showcase__item">Guarda tus eventos favoritos</li>
                            <li class="auth-showcase__item">Publica y gestiona tus propios eventos</li>
                        </ul>
                    </aside>

                    <div class="auth-card">
                        <div class="auth-card__header">
                            <h1 class="auth-card__title" id="login-heading">Iniciar sesión</h1>
                            <p class="auth-card__subtitle">Accede para inscribirte y crear eventos.</p>
                            <p class="form-help">Los campos marcados con * son obligatorios.</p>
                        </div>

                        <div id="auth-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                        <form
                            id="login-form"
                            class="form"
                            novalidate
                            data-redirect-url="<?= e($safeRedirectUrl) ?>"
                        >
                            <div class="form-group">
                                <label class="form-label" for="login-email">
                                    Correo electrónico<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="email"
                                    id="login-email"
                                    name="email"
                                    class="form-control"
                                    autocomplete="email"
                                    placeholder="correo@ejemplo.com"
                                    maxlength="191"
                                    required
                                    aria-describedby="login-email-error"
                                >
                                <p id="login-email-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="login-password">
                                    Contraseña<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <div class="input-password">
                                    <input
                                        type="password"
                                        id="login-password"
                                        name="password"
                                        class="form-control input-password__field"
                                        autocomplete="current-password"
                                        required
                                        aria-describedby="login-password-error"
                                    >
                                    <button
                                        type="button"
                                        class="btn btn--secondary btn--sm input-password__toggle"
                                        data-toggle-password="login-password"
                                        aria-pressed="false"
                                        aria-controls="login-password"
                                    >Ver</button>
                                </div>
                                <p id="login-password-error" class="form-error is-hidden"></p>
                            </div>

                            <button type="submit" id="login-submit" class="btn btn--primary btn--block">
                                Iniciar sesión
                            </button>
                        </form>

                        <p class="auth-card__footer">
                            ¿No tienes cuenta?
                            <a href="<?= e(public_url('register.php')) ?>">Regístrate aquí</a>
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </main>
<?php
require ROOT_PATH . '/src/partials/footer.php';
