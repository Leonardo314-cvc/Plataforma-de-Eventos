<?php
declare(strict_types=1);

/**
 * Authenticated Chat & Rooms page (Slice V2-C2 — V2).
 * Short polling every 3500 ms with recursive setTimeout, visibilitychange pause,
 * public/private rooms, invite codes, and owner member management.
 * Source of truth: docs/03-diseno.md §5.9, §6.9, §8.5 & docs/04-api.md §2.9, §3.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$currentUser = require_page_auth();

$pageTitle = 'Chat y salas';
$activeNav = 'chat';
$pageScripts = ['chat.js'];
$pageStyles = ['chat.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content main-content--chat">
        <div class="container container--chat">
            <div
                id="chat-app"
                class="chat-layout"
                data-current-user-id="<?= (int) $currentUser['id'] ?>"
                data-avatars-base="<?= e(asset_url('img/avatars/')) ?>"
                data-poll-interval="<?= (int) CHAT_POLL_INTERVAL_MS ?>"
                data-login-url="<?= e(public_url('login.php?next=chat.php')) ?>"
            >
                <!-- ========================================================
                     LEFT PANEL: ROOMS SIDEBAR
                     ======================================================== -->
                <aside class="chat-sidebar" id="chat-sidebar" aria-label="Salas de chat">
                    <div class="chat-sidebar__header">
                        <h1 class="chat-sidebar__title">Chat y salas</h1>
                        <div class="chat-sidebar__actions">
                            <button
                                type="button"
                                class="btn btn--primary btn--sm"
                                id="chat-open-create-btn"
                            >
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <line x1="12" y1="5" x2="12" y2="19"></line>
                                    <line x1="5" y1="12" x2="19" y2="12"></line>
                                </svg>
                                <span>Crear sala</span>
                            </button>
                            <button
                                type="button"
                                class="btn btn--secondary btn--sm"
                                id="chat-open-join-btn"
                            >
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                </svg>
                                <span>Unirse con código</span>
                            </button>
                        </div>
                    </div>

                    <!-- Rooms loading skeleton -->
                    <div id="chat-rooms-skeleton" class="chat-sidebar__skeleton" aria-hidden="true">
                        <div class="chat-skeleton-item"></div>
                        <div class="chat-skeleton-item"></div>
                        <div class="chat-skeleton-item"></div>
                        <div class="chat-skeleton-item"></div>
                    </div>

                    <!-- Rooms error state -->
                    <div id="chat-rooms-error" class="chat-sidebar__error is-hidden" role="alert">
                        <div class="alert alert--danger">
                            <p id="chat-rooms-error-msg">No pudimos cargar las salas de chat.</p>
                            <button type="button" class="btn btn--secondary btn--sm" id="chat-rooms-retry">Reintentar</button>
                        </div>
                    </div>

                    <!-- Rooms sections -->
                    <div id="chat-rooms-content" class="chat-sidebar__sections is-hidden">
                        <section class="chat-room-group" aria-labelledby="chat-group-general-title">
                            <h2 class="chat-room-group__title" id="chat-group-general-title">General</h2>
                            <ul class="chat-room-list" id="chat-list-general"></ul>
                        </section>

                        <section class="chat-room-group" aria-labelledby="chat-group-public-title">
                            <h2 class="chat-room-group__title" id="chat-group-public-title">Salas públicas</h2>
                            <ul class="chat-room-list" id="chat-list-public"></ul>
                            <p class="chat-room-group__empty is-hidden" id="chat-public-empty">
                                No hay salas públicas disponibles todavía.
                            </p>
                        </section>

                        <section class="chat-room-group" aria-labelledby="chat-group-private-title">
                            <h2 class="chat-room-group__title" id="chat-group-private-title">Mis salas privadas</h2>
                            <ul class="chat-room-list" id="chat-list-private"></ul>
                            <p class="chat-room-group__empty is-hidden" id="chat-private-empty">
                                Aún no perteneces a ninguna sala privada.
                            </p>
                        </section>
                    </div>
                </aside>

                <!-- ========================================================
                     RIGHT PANEL: ACTIVE CONVERSATION
                     ======================================================== -->
                <section class="chat-main" id="chat-conversation" aria-label="Conversación activa">
                    <!-- Conversation header -->
                    <header class="chat-main__header">
                        <div class="chat-main__header-left">
                            <button
                                type="button"
                                class="btn btn--ghost btn--sm chat-mobile-back"
                                id="chat-mobile-back"
                                aria-label="Volver a la lista de salas"
                            >
                                &lsaquo; Salas
                            </button>
                            <div class="chat-main__room-meta">
                                <div class="chat-main__room-title-row">
                                    <h2 class="chat-main__room-title" id="chat-room-title">Cargando sala...</h2>
                                    <span class="badge badge--neutral is-hidden" id="chat-room-type-badge"></span>
                                </div>
                                <p class="chat-main__room-desc is-hidden" id="chat-room-desc"></p>
                            </div>
                        </div>

                        <div class="chat-main__header-right">
                            <span class="chat-main__members-count is-hidden" id="chat-room-members-count"></span>
                            <button
                                type="button"
                                class="btn btn--secondary btn--sm is-hidden"
                                id="chat-toggle-manage-btn"
                                aria-expanded="false"
                                aria-controls="chat-manage-panel"
                            >
                                Gestionar sala
                            </button>
                        </div>
                    </header>

                    <!-- Non-blocking polling / network status banner -->
                    <div
                        id="chat-polling-status"
                        class="chat-status-banner is-hidden"
                        role="status"
                        aria-live="polite"
                    ></div>

                    <!-- Room details & Private owner management drawer -->
                    <section
                        id="chat-manage-panel"
                        class="chat-manage-panel is-hidden"
                        aria-label="Detalles y gestión de sala"
                    >
                        <div id="chat-owner-code-box" class="chat-owner-code is-hidden">
                            <div class="chat-owner-code__info">
                                <span class="chat-owner-code__label">Código de invitación</span>
                                <code class="chat-owner-code__value" id="chat-owner-code-value"></code>
                            </div>
                            <div class="chat-owner-code__actions">
                                <button type="button" class="btn btn--secondary btn--sm" id="chat-copy-code-btn">
                                    Copiar código
                                </button>
                                <button type="button" class="btn btn--secondary btn--sm" id="chat-regenerate-code-btn">
                                    Regenerar
                                </button>
                            </div>
                        </div>

                        <div class="chat-members-box">
                            <div class="chat-members-box__header">
                                <h3 class="chat-members-box__title">Miembros de la sala</h3>
                                <span class="chat-members-box__count" id="chat-members-panel-count"></span>
                            </div>
                            <div id="chat-members-loading" class="chat-members-box__loading is-hidden">
                                Cargando miembros...
                            </div>
                            <ul id="chat-members-list" class="chat-members-list"></ul>
                        </div>
                    </section>

                    <!-- Messages viewport -->
                    <div class="chat-messages" id="chat-messages-viewport">
                        <div id="chat-load-older-wrap" class="chat-load-older is-hidden">
                            <button type="button" class="btn btn--secondary btn--sm" id="chat-load-older-btn">
                                Cargar anteriores
                            </button>
                        </div>

                        <!-- Messages loading skeleton -->
                        <div id="chat-messages-skeleton" class="chat-messages__skeleton" aria-hidden="true">
                            <div class="chat-skeleton-bubble chat-skeleton-bubble--left"></div>
                            <div class="chat-skeleton-bubble chat-skeleton-bubble--right"></div>
                            <div class="chat-skeleton-bubble chat-skeleton-bubble--left"></div>
                        </div>

                        <!-- Messages error state -->
                        <div id="chat-messages-error" class="chat-messages__state is-hidden" role="alert">
                            <div class="alert alert--danger">
                                <p id="chat-messages-error-msg">No pudimos cargar los mensajes de esta sala.</p>
                                <button type="button" class="btn btn--secondary btn--sm" id="chat-messages-retry">Reintentar</button>
                            </div>
                        </div>

                        <!-- Messages empty state -->
                        <div id="chat-messages-empty" class="chat-messages__empty is-hidden">
                            <p class="chat-messages__empty-text">
                                Aún no hay mensajes en esta sala. ¡Inicia la conversación!
                            </p>
                        </div>

                        <!-- Rendered messages -->
                        <ol
                            id="chat-messages-list"
                            class="chat-messages__list is-hidden"
                            role="log"
                            aria-live="polite"
                            aria-relevant="additions"
                        ></ol>
                    </div>

                    <!-- Message composer -->
                    <form id="chat-composer-form" class="chat-composer" novalidate>
                        <div class="chat-composer__input-wrap">
                            <label class="sr-only" for="chat-message-input">Escribe tu mensaje</label>
                            <textarea
                                id="chat-message-input"
                                name="message"
                                class="form-control chat-composer__textarea"
                                rows="2"
                                maxlength="500"
                                placeholder="Escribe un mensaje... (Enter para enviar, Shift+Enter para salto de línea)"
                                aria-describedby="chat-char-counter"
                            ></textarea>
                        </div>
                        <div class="chat-composer__footer">
                            <span id="chat-char-counter" class="chat-composer__counter" aria-live="polite">
                                0 / 500
                            </span>
                            <button type="submit" id="chat-send-btn" class="btn btn--primary btn--sm chat-composer__send">
                                Enviar
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </main>

    <!-- ================================================================
         MODAL 1: CREATE ROOM
         ================================================================ -->
    <div
        id="chat-create-room-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="chat-create-modal-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="chat-create-modal-title">Crear sala de chat</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <form id="chat-create-room-form" novalidate>
                <div class="modal__body">
                    <div id="chat-create-room-alert" class="alert alert--danger is-hidden" role="alert"></div>

                    <div class="form-group">
                        <label class="form-label" for="chat-create-name">Nombre de la sala *</label>
                        <input
                            type="text"
                            id="chat-create-name"
                            name="name"
                            class="form-control"
                            minlength="3"
                            maxlength="120"
                            required
                            placeholder="Ej. Comunidad Frontend Lima"
                        >
                        <p class="form-help">Entre 3 y 120 caracteres.</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="chat-create-description">Descripción (opcional)</label>
                        <textarea
                            id="chat-create-description"
                            name="description"
                            class="form-control"
                            rows="3"
                            maxlength="500"
                            placeholder="¿De qué trata esta sala?"
                        ></textarea>
                        <p class="form-help">Máximo 500 caracteres.</p>
                    </div>

                    <fieldset class="form-group chat-radio-group">
                        <legend class="form-label">Tipo de sala *</legend>
                        <label class="chat-radio-option">
                            <input type="radio" name="room_type" value="public" checked>
                            <span>
                                <strong>Pública</strong>
                                <small>Visible en el directorio para todos los usuarios autenticados.</small>
                            </span>
                        </label>
                        <label class="chat-radio-option">
                            <input type="radio" name="room_type" value="private">
                            <span>
                                <strong>Privada</strong>
                                <small>Oculta del directorio. Solo accesible mediante código de invitación único.</small>
                            </span>
                        </label>
                    </fieldset>
                </div>
                <div class="modal__footer">
                    <button type="button" class="btn btn--secondary" data-modal-close>Cancelar</button>
                    <button type="submit" id="chat-create-submit" class="btn btn--primary">Crear sala</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================================================================
         MODAL 2: JOIN PRIVATE ROOM BY CODE
         ================================================================ -->
    <div
        id="chat-join-code-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="chat-join-modal-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="chat-join-modal-title">Unirse con código de invitación</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <form id="chat-join-code-form" novalidate>
                <div class="modal__body">
                    <div id="chat-join-code-alert" class="alert alert--danger is-hidden" role="alert"></div>

                    <div class="form-group">
                        <label class="form-label" for="chat-join-code-input">Código de invitación *</label>
                        <input
                            type="text"
                            id="chat-join-code-input"
                            name="invite_code"
                            class="form-control chat-code-input"
                            maxlength="32"
                            required
                            autocomplete="off"
                            placeholder="Ej. PRV-7X9K2M"
                        >
                        <p class="form-help">Solicita el código al creador de la sala privada.</p>
                    </div>
                </div>
                <div class="modal__footer">
                    <button type="button" class="btn btn--secondary" data-modal-close>Cancelar</button>
                    <button type="submit" id="chat-join-submit" class="btn btn--primary">Unirme a la sala</button>
                </div>
            </form>
        </div>
    </div>
<?php
require ROOT_PATH . '/src/partials/footer.php';
