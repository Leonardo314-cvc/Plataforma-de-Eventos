<?php
declare(strict_types=1);

/**
 * Shared HTML document head and responsive navbar partial.
 *
 * Optional variables set by the including page before require:
 * - string $pageTitle   Document title suffix (default: 'Plataforma de Eventos')
 * - string $activeNav   Active navigation key ('explore'|'registrations'|'favorites'|'organizer'|'chat'|'admin')
 * - array  $currentUser Authenticated user array (if already loaded by require_page_auth)
 * - array  $pageStyles  Additional CSS filenames under public/assets/css/
 */

if (!defined('APP_BOOTSTRAPPED')) {
    require_once dirname(__DIR__) . '/bootstrap.php';
}

$resolvedTitle = isset($pageTitle) && is_string($pageTitle) && trim($pageTitle) !== ''
    ? trim($pageTitle) . ' — ' . APP_NAME
    : APP_NAME;

$resolvedActiveNav = isset($activeNav) && is_string($activeNav) ? $activeNav : '';

$isAuthenticated = !empty($_SESSION['user_id']);
$navUserName = '';
$navUserRole = 'user';

if ($isAuthenticated) {
    if (isset($currentUser) && is_array($currentUser)) {
        $navUserName = (string) ($currentUser['full_name'] ?? '');
        $navUserRole = (string) ($currentUser['role'] ?? 'user');
    } else {
        $navUserName = (string) ($_SESSION['full_name'] ?? 'Usuario');
        $navUserRole = (string) ($_SESSION['role'] ?? 'user');
    }
}

$csrfToken = get_csrf_token();
$extraStyles = isset($pageStyles) && is_array($pageStyles) ? $pageStyles : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <meta name="app-base" content="<?= e(BASE_URL) ?>">
    <meta name="public-base" content="<?= e(PUBLIC_BASE_URL) ?>">
    <title><?= e($resolvedTitle) ?></title>
    <!-- Sin defer a propósito: aplica el tema Claro/Oscuro antes de pintar (evita parpadeo) -->
    <script src="<?= e(asset_url('js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('css/variables.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/main.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/components.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/theme.css')) ?>">
<?php foreach ($extraStyles as $styleFile): ?>
    <link rel="stylesheet" href="<?= e(asset_url('css/' . ltrim((string) $styleFile, '/'))) ?>">
<?php endforeach; ?>
</head>
<body class="app-body">
    <a class="skip-link" href="#main-content">Saltar al contenido principal</a>

    <header class="navbar">
        <div class="container navbar__inner">
            <a class="navbar__brand" href="<?= e(public_url('index.php')) ?>">
                <svg class="navbar__brand-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="16" y1="2" x2="16" y2="6"></line>
                    <line x1="8" y1="2" x2="8" y2="6"></line>
                    <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
                <span>Eventos</span>
            </a>

            <button
                type="button"
                class="theme-toggle"
                id="theme-toggle"
                aria-label="Modo oscuro"
                aria-pressed="false"
                title="Cambiar a modo oscuro"
            >
                <svg class="theme-toggle__icon theme-toggle__icon--moon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                </svg>
                <svg class="theme-toggle__icon theme-toggle__icon--sun" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <circle cx="12" cy="12" r="5"></circle>
                    <line x1="12" y1="1" x2="12" y2="3"></line>
                    <line x1="12" y1="21" x2="12" y2="23"></line>
                    <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
                    <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
                    <line x1="1" y1="12" x2="3" y2="12"></line>
                    <line x1="21" y1="12" x2="23" y2="12"></line>
                    <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
                    <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
                </svg>
            </button>

            <button
                type="button"
                class="navbar__toggle"
                id="navbar-toggle"
                aria-expanded="false"
                aria-controls="navbar-menu"
                aria-label="Abrir menú de navegación"
            >
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>

            <nav class="navbar__menu" id="navbar-menu" aria-label="Navegación principal">
                <ul class="navbar__links">
                    <li>
                        <a
                            class="navbar__link<?= $resolvedActiveNav === 'explore' ? ' is-active' : '' ?>"
                            href="<?= e(public_url('index.php')) ?>"
                            <?= $resolvedActiveNav === 'explore' ? 'aria-current="page"' : '' ?>
                        >Explorar</a>
                    </li>
<?php if ($isAuthenticated): ?>
                    <li>
                        <a
                            class="navbar__link<?= $resolvedActiveNav === 'registrations' ? ' is-active' : '' ?>"
                            href="<?= e(public_url('my-registrations.php')) ?>"
                            <?= $resolvedActiveNav === 'registrations' ? 'aria-current="page"' : '' ?>
                        >Mis inscripciones</a>
                    </li>
                    <li>
                        <a
                            class="navbar__link<?= $resolvedActiveNav === 'favorites' ? ' is-active' : '' ?>"
                            href="<?= e(public_url('my-favorites.php')) ?>"
                            <?= $resolvedActiveNav === 'favorites' ? 'aria-current="page"' : '' ?>
                        >Favoritos</a>
                    </li>
                    <li>
                        <a
                            class="navbar__link<?= $resolvedActiveNav === 'organizer' ? ' is-active' : '' ?>"
                            href="<?= e(public_url('organizer-dashboard.php')) ?>"
                            <?= $resolvedActiveNav === 'organizer' ? 'aria-current="page"' : '' ?>
                        >Mis eventos</a>
                    </li>
                    <li>
                        <a
                            class="navbar__link<?= $resolvedActiveNav === 'chat' ? ' is-active' : '' ?>"
                            href="<?= e(public_url('chat.php')) ?>"
                            <?= $resolvedActiveNav === 'chat' ? 'aria-current="page"' : '' ?>
                        >Chat</a>
                    </li>
<?php endif; ?>
                </ul>

                <div class="navbar__actions">
<?php if ($isAuthenticated): ?>
                    <div class="user-menu" id="user-menu">
                        <button
                            type="button"
                            class="user-menu__trigger"
                            id="user-menu-toggle"
                            aria-expanded="false"
                            aria-haspopup="menu"
                            aria-controls="user-menu-dropdown"
                        >
                            <span class="user-menu__avatar" aria-hidden="true"><?= e(user_initials($navUserName)) ?></span>
                            <span class="user-menu__name"><?= e($navUserName) ?></span>
                            <svg class="user-menu__chevron" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>
                        <div class="user-menu__dropdown" id="user-menu-dropdown" role="menu">
                            <a class="user-menu__item" href="<?= e(public_url('profile.php')) ?>" role="menuitem">Mi perfil</a>
<?php if ($navUserRole === 'admin'): ?>
                            <a class="user-menu__item" href="<?= e(public_url('admin.php')) ?>" role="menuitem">Panel Admin</a>
<?php endif; ?>
                            <button type="button" class="user-menu__item user-menu__item--danger" id="btn-logout" role="menuitem">
                                Cerrar sesión
                            </button>
                        </div>
                    </div>
<?php else: ?>
                    <a class="btn btn--ghost btn--sm" href="<?= e(public_url('login.php')) ?>">Iniciar sesión</a>
                    <a class="btn btn--primary btn--sm" href="<?= e(public_url('register.php')) ?>">Crear cuenta</a>
<?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <div id="toast-container" class="toast-container" role="status" aria-live="polite" aria-atomic="true"></div>
