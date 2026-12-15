<?php
declare(strict_types=1);

/**
 * Private user profile and password management page (Slice A2 — docs/03-diseno.md §5.4 & §6.4).
 * Protected by require_page_auth(); dynamic data loaded via fetch from /api/profile/* and /api/events/gallery.php.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$currentUser = require_page_auth();

$pageTitle = 'Mi perfil';
$activeNav = '';
$pageScripts = ['profile.js'];
$pageStyles = ['profile.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content">
        <div class="container">
            <section class="page-header">
                <h1 class="page-header__title">Mi perfil</h1>
                <p class="page-header__subtitle">
                    Administra tus datos personales, tu avatar de galería y la seguridad de tu cuenta.
                </p>
            </section>

            <div id="profile-load-error" class="profile-state is-hidden" role="alert">
                <div class="alert alert--danger profile-state__alert">
                    <p id="profile-load-error-message">
                        No pudimos cargar tu perfil. Intenta nuevamente.
                    </p>
                    <button type="button" id="btn-retry-profile" class="btn btn--secondary btn--sm">
                        Reintentar
                    </button>
                </div>
            </div>

            <div id="profile-skeleton" class="profile-layout" aria-hidden="true">
                <div class="profile-card profile-card--skeleton">
                    <div class="profile-skeleton__header">
                        <div class="profile-skeleton__avatar"></div>
                        <div class="profile-skeleton__meta">
                            <div class="profile-skeleton__line profile-skeleton__line--md"></div>
                            <div class="profile-skeleton__line profile-skeleton__line--sm"></div>
                        </div>
                    </div>
                    <div class="profile-skeleton__line"></div>
                    <div class="profile-skeleton__line"></div>
                    <div class="profile-skeleton__line profile-skeleton__line--lg"></div>
                </div>
                <div class="profile-card profile-card--skeleton">
                    <div class="profile-skeleton__line profile-skeleton__line--md"></div>
                    <div class="profile-skeleton__line"></div>
                    <div class="profile-skeleton__line"></div>
                    <div class="profile-skeleton__line"></div>
                </div>
            </div>

            <div id="profile-content" class="profile-layout profile-layout--content is-hidden">
                <!-- Left panel: Personal data & preset avatar gallery -->
                <section class="profile-card" aria-labelledby="profile-data-heading">
                    <h2 class="profile-card__title" id="profile-data-heading">Datos personales y avatar</h2>
                    <p class="form-help">Los campos marcados con * son obligatorios.</p>

                    <div class="profile-summary">
                        <div class="profile-summary__avatar" id="profile-avatar-preview" aria-hidden="true">
                            <?= e(user_initials($currentUser['full_name'])) ?>
                        </div>
                        <div class="profile-summary__info">
                            <p class="profile-summary__name" id="profile-summary-name">
                                <?= e($currentUser['full_name']) ?>
                            </p>
                            <p class="profile-summary__email" id="profile-summary-email">
                                <?= e($currentUser['email']) ?>
                            </p>
                            <p class="profile-summary__since" id="profile-summary-since"></p>
                        </div>
                    </div>

                    <div id="profile-form-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                    <form id="profile-form" class="form" novalidate>
                        <fieldset class="profile-avatar-fieldset">
                            <legend class="form-label">Avatar de galería (opcional)</legend>
                            <label class="form-check" for="avatar-use-initials">
                                <input
                                    type="radio"
                                    id="avatar-use-initials"
                                    name="avatar_choice"
                                    value=""
                                    class="form-check__input"
                                    checked
                                >
                                <span>Usar mis iniciales por defecto</span>
                            </label>
                            <p id="avatar-gallery-empty" class="form-help is-hidden">
                                No hay avatares preestablecidos disponibles. Se usarán tus iniciales.
                            </p>
                            <div
                                id="avatar-gallery-grid"
                                class="avatar-gallery"
                                role="radiogroup"
                                aria-label="Avatares preestablecidos"
                            ></div>
                            <p id="profile-avatar-error" class="form-error is-hidden"></p>
                        </fieldset>

                        <div class="form-group">
                            <label class="form-label" for="profile-full-name">
                                Nombre completo<span class="form-label__required" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                id="profile-full-name"
                                name="full_name"
                                class="form-control"
                                autocomplete="name"
                                minlength="2"
                                maxlength="120"
                                required
                                aria-describedby="profile-full-name-error"
                            >
                            <p id="profile-full-name-error" class="form-error is-hidden"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="profile-email-readonly">Correo electrónico</label>
                            <input
                                type="email"
                                id="profile-email-readonly"
                                class="form-control"
                                readonly
                                disabled
                            >
                            <p class="form-help">El correo electrónico no puede modificarse.</p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="profile-phone">Teléfono (opcional)</label>
                            <input
                                type="tel"
                                id="profile-phone"
                                name="phone"
                                class="form-control"
                                autocomplete="tel"
                                maxlength="30"
                                placeholder="987654321"
                                aria-describedby="profile-phone-help profile-phone-error"
                            >
                            <p id="profile-phone-help" class="form-help">
                                Solo números, espacios y los símbolos + - ( ).
                            </p>
                            <p id="profile-phone-error" class="form-error is-hidden"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="profile-bio">
                                Biografía (opcional, máx. 500 caracteres)
                            </label>
                            <textarea
                                id="profile-bio"
                                name="bio"
                                class="form-control"
                                rows="4"
                                maxlength="500"
                                placeholder="Cuéntanos brevemente sobre ti o los eventos que organizas..."
                                aria-describedby="profile-bio-error"
                            ></textarea>
                            <p id="profile-bio-error" class="form-error is-hidden"></p>
                        </div>

                        <button type="submit" id="profile-submit" class="btn btn--primary btn--block">
                            Guardar cambios
                        </button>
                    </form>
                </section>

                <!-- Right panel: Change password -->
                <section class="profile-card" aria-labelledby="profile-password-heading">
                    <h2 class="profile-card__title" id="profile-password-heading">Cambiar contraseña</h2>
                    <p class="form-help">
                        Ingresa tu contraseña actual para autorizar el cambio. Mínimo 8 caracteres.
                    </p>

                    <div id="password-form-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                    <form id="password-form" class="form" novalidate>
                        <div class="form-group">
                            <label class="form-label" for="current-password">
                                Contraseña actual<span class="form-label__required" aria-hidden="true">*</span>
                            </label>
                            <div class="input-password">
                                <input
                                    type="password"
                                    id="current-password"
                                    name="current_password"
                                    class="form-control input-password__field"
                                    autocomplete="current-password"
                                    required
                                    aria-describedby="current-password-error"
                                >
                                <button
                                    type="button"
                                    class="btn btn--secondary btn--sm input-password__toggle"
                                    data-toggle-password="current-password"
                                    aria-pressed="false"
                                    aria-controls="current-password"
                                >Ver</button>
                            </div>
                            <p id="current-password-error" class="form-error is-hidden"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="new-password">
                                Nueva contraseña (mín. 8 caracteres)<span class="form-label__required" aria-hidden="true">*</span>
                            </label>
                            <div class="input-password">
                                <input
                                    type="password"
                                    id="new-password"
                                    name="new_password"
                                    class="form-control input-password__field"
                                    autocomplete="new-password"
                                    minlength="8"
                                    required
                                    aria-describedby="new-password-error"
                                >
                                <button
                                    type="button"
                                    class="btn btn--secondary btn--sm input-password__toggle"
                                    data-toggle-password="new-password"
                                    aria-pressed="false"
                                    aria-controls="new-password"
                                >Ver</button>
                            </div>
                            <p id="new-password-error" class="form-error is-hidden"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="new-password-confirmation">
                                Confirmar nueva contraseña<span class="form-label__required" aria-hidden="true">*</span>
                            </label>
                            <div class="input-password">
                                <input
                                    type="password"
                                    id="new-password-confirmation"
                                    name="new_password_confirmation"
                                    class="form-control input-password__field"
                                    autocomplete="new-password"
                                    minlength="8"
                                    required
                                    aria-describedby="new-password-confirmation-error"
                                >
                                <button
                                    type="button"
                                    class="btn btn--secondary btn--sm input-password__toggle"
                                    data-toggle-password="new-password-confirmation"
                                    aria-pressed="false"
                                    aria-controls="new-password-confirmation"
                                >Ver</button>
                            </div>
                            <p id="new-password-confirmation-error" class="form-error is-hidden"></p>
                        </div>

                        <button type="submit" id="password-submit" class="btn btn--primary btn--block profile-password-submit">
                            Actualizar contraseña
                        </button>
                    </form>
                </section>
            </div>
        </div>
    </main>
<?php
require ROOT_PATH . '/src/partials/footer.php';
