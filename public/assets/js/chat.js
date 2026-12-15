/**
 * Chat & Rooms client (Slice V2-C2 — V2).
 * Implements recursive setTimeout short polling (3500 ms), visibilitychange pause
 * with AbortController, backoff (5 s -> 10 s), deduplication by message.id,
 * smart autoscroll, older history (before_id), create/join rooms, and private owner tools.
 * Security: uses textContent exclusively for all dynamic/user content (zero innerHTML).
 */

(function () {
    'use strict';

    const app = document.getElementById('chat-app');
    if (!app || !window.AppAPI) {
        return;
    }

    const currentUserId = Number(app.dataset.currentUserId || 0);
    const avatarsBase = app.dataset.avatarsBase || '';
    const defaultPollMs = Number(app.dataset.pollInterval || 3500);
    const loginUrl =
        app.dataset.loginUrl ||
        window.AppAPI.getPublicBaseUrl() + '/login.php?next=chat.php';

    // Sidebar elements
    const roomsSkeleton = document.getElementById('chat-rooms-skeleton');
    const roomsError = document.getElementById('chat-rooms-error');
    const roomsErrorMsg = document.getElementById('chat-rooms-error-msg');
    const roomsRetryBtn = document.getElementById('chat-rooms-retry');
    const roomsContent = document.getElementById('chat-rooms-content');
    const listGeneral = document.getElementById('chat-list-general');
    const listPublic = document.getElementById('chat-list-public');
    const listPrivate = document.getElementById('chat-list-private');
    const publicEmpty = document.getElementById('chat-public-empty');
    const privateEmpty = document.getElementById('chat-private-empty');

    // Conversation header & manage panel
    const mobileBackBtn = document.getElementById('chat-mobile-back');
    const roomTitleEl = document.getElementById('chat-room-title');
    const roomTypeBadgeEl = document.getElementById('chat-room-type-badge');
    const roomDescEl = document.getElementById('chat-room-desc');
    const roomMembersCountEl = document.getElementById('chat-room-members-count');
    const toggleManageBtn = document.getElementById('chat-toggle-manage-btn');
    const pollingStatusEl = document.getElementById('chat-polling-status');
    const managePanel = document.getElementById('chat-manage-panel');
    const ownerCodeBox = document.getElementById('chat-owner-code-box');
    const ownerCodeValue = document.getElementById('chat-owner-code-value');
    const copyCodeBtn = document.getElementById('chat-copy-code-btn');
    const regenerateCodeBtn = document.getElementById('chat-regenerate-code-btn');
    const membersPanelCount = document.getElementById('chat-members-panel-count');
    const membersLoadingEl = document.getElementById('chat-members-loading');
    const membersListEl = document.getElementById('chat-members-list');

    // Messages viewport & composer
    const messagesViewport = document.getElementById('chat-messages-viewport');
    const loadOlderWrap = document.getElementById('chat-load-older-wrap');
    const loadOlderBtn = document.getElementById('chat-load-older-btn');
    const messagesSkeleton = document.getElementById('chat-messages-skeleton');
    const messagesError = document.getElementById('chat-messages-error');
    const messagesErrorMsg = document.getElementById('chat-messages-error-msg');
    const messagesRetryBtn = document.getElementById('chat-messages-retry');
    const messagesEmpty = document.getElementById('chat-messages-empty');
    const messagesList = document.getElementById('chat-messages-list');
    const composerForm = document.getElementById('chat-composer-form');
    const messageInput = document.getElementById('chat-message-input');
    const charCounter = document.getElementById('chat-char-counter');
    const sendBtn = document.getElementById('chat-send-btn');

    // Modals
    const openCreateBtn = document.getElementById('chat-open-create-btn');
    const openJoinBtn = document.getElementById('chat-open-join-btn');
    const createRoomForm = document.getElementById('chat-create-room-form');
    const createRoomAlert = document.getElementById('chat-create-room-alert');
    const createNameInput = document.getElementById('chat-create-name');
    const createDescInput = document.getElementById('chat-create-description');
    const createSubmitBtn = document.getElementById('chat-create-submit');
    const joinCodeForm = document.getElementById('chat-join-code-form');
    const joinCodeAlert = document.getElementById('chat-join-code-alert');
    const joinCodeInput = document.getElementById('chat-join-code-input');
    const joinSubmitBtn = document.getElementById('chat-join-submit');

    const state = {
        general: null,
        publicRooms: [],
        privateRooms: [],
        activeRoomId: null,
        activeRoom: null,
        activeRoomDetail: null,
        activeMembers: null,
        lastId: 0,
        oldestId: null,
        hasMoreHistory: false,
        renderedIds: new Set(),
        pollIntervalMs: defaultPollMs,
        pollTimerId: null,
        pollAbortController: null,
        loadAbortController: null,
        consecutiveErrors: 0,
        isSending: false,
        isLoadingOlder: false,
        isManageOpen: false,
        stoppedPermanently: false,
    };

    function showToast(message, type) {
        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
            window.AppUI.showToast(message, type || 'info');
        }
    }

    function openModal(id) {
        if (window.AppUI && typeof window.AppUI.openModal === 'function') {
            window.AppUI.openModal(id);
        }
    }

    function closeModal() {
        if (window.AppUI && typeof window.AppUI.closeModal === 'function') {
            window.AppUI.closeModal();
        }
    }

    function clearElement(el) {
        while (el.firstChild) {
            el.removeChild(el.firstChild);
        }
    }

    function getInitials(name) {
        const parts = String(name || '')
            .trim()
            .split(/\s+/)
            .filter(Boolean);
        if (parts.length === 0) {
            return '?';
        }
        if (parts.length === 1) {
            return parts[0].slice(0, 2).toUpperCase();
        }
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function formatTime(mysqlDatetime) {
        if (!mysqlDatetime) {
            return '';
        }
        const match = String(mysqlDatetime).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        if (!match) {
            return String(mysqlDatetime);
        }
        const months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        const day = Number(match[3]);
        const month = months[Number(match[2]) - 1] || match[2];
        return day + ' ' + month + ', ' + match[4] + ':' + match[5];
    }

    function roomTypeLabel(roomType) {
        if (roomType === 'general') {
            return 'General';
        }
        if (roomType === 'private') {
            return 'Privada';
        }
        return 'Pública';
    }

    function roomTypeBadgeClass(roomType) {
        if (roomType === 'general') {
            return 'badge badge--info';
        }
        if (roomType === 'private') {
            return 'badge badge--warning';
        }
        return 'badge badge--success';
    }

    function isNearBottom() {
        const threshold = 80;
        return (
            messagesViewport.scrollHeight -
                messagesViewport.scrollTop -
                messagesViewport.clientHeight <=
            threshold
        );
    }

    function scrollToBottom() {
        messagesViewport.scrollTop = messagesViewport.scrollHeight;
    }

    function setPollingStatus(text, isError) {
        if (!text) {
            pollingStatusEl.textContent = '';
            pollingStatusEl.classList.add('is-hidden');
            pollingStatusEl.classList.remove('chat-status-banner--error');
            return;
        }
        pollingStatusEl.textContent = text;
        pollingStatusEl.classList.remove('is-hidden');
        pollingStatusEl.classList.toggle('chat-status-banner--error', Boolean(isError));
    }

    function stopPolling() {
        if (state.pollTimerId !== null) {
            window.clearTimeout(state.pollTimerId);
            state.pollTimerId = null;
        }
        if (state.pollAbortController) {
            state.pollAbortController.abort();
            state.pollAbortController = null;
        }
    }

    function cancelRoomLoad() {
        if (state.loadAbortController) {
            state.loadAbortController.abort();
            state.loadAbortController = null;
        }
    }

    function scheduleNextPoll(delayMs) {
        stopPolling();
        if (
            state.stoppedPermanently ||
            !state.activeRoomId ||
            document.visibilityState === 'hidden'
        ) {
            return;
        }
        const waitMs = typeof delayMs === 'number' ? delayMs : state.pollIntervalMs;
        state.pollTimerId = window.setTimeout(function () {
            state.pollTimerId = null;
            runPoll();
        }, waitMs);
    }

    function findRoomById(roomId) {
        const id = Number(roomId);
        if (state.general && Number(state.general.id) === id) {
            return state.general;
        }
        for (let i = 0; i < state.publicRooms.length; i++) {
            if (Number(state.publicRooms[i].id) === id) {
                return state.publicRooms[i];
            }
        }
        for (let i = 0; i < state.privateRooms.length; i++) {
            if (Number(state.privateRooms[i].id) === id) {
                return state.privateRooms[i];
            }
        }
        return null;
    }

    function handleAuthOrSuspendedError(err) {
        if (!err) {
            return false;
        }
        if (err.status === 401 || err.code === 'UNAUTHENTICATED') {
            state.stoppedPermanently = true;
            stopPolling();
            window.location.href = loginUrl;
            return true;
        }
        if (err.code === 'ACCOUNT_SUSPENDED') {
            state.stoppedPermanently = true;
            stopPolling();
            setPollingStatus('Tu cuenta se encuentra suspendida. Contacta al administrador.', true);
            sendBtn.disabled = true;
            messageInput.disabled = true;
            return true;
        }
        return false;
    }

    // =========================================================================
    // SIDEBAR RENDERING
    // =========================================================================

    function buildRoomItem(room) {
        const li = document.createElement('li');
        li.className = 'chat-room-item';
        if (Number(room.id) === Number(state.activeRoomId)) {
            li.classList.add('is-active');
        }

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'chat-room-item__btn';
        btn.dataset.roomId = String(room.id);
        if (Number(room.id) === Number(state.activeRoomId)) {
            btn.setAttribute('aria-current', 'true');
        }

        const prefix = document.createElement('span');
        prefix.className = 'chat-room-item__prefix';
        prefix.setAttribute('aria-hidden', 'true');
        prefix.textContent = room.room_type === 'private' ? '🔒' : '#';

        const textWrap = document.createElement('span');
        textWrap.className = 'chat-room-item__text';

        const nameSpan = document.createElement('span');
        nameSpan.className = 'chat-room-item__name';
        nameSpan.textContent = room.name;

        const metaSpan = document.createElement('span');
        metaSpan.className = 'chat-room-item__meta';
        if (room.room_type === 'general') {
            metaSpan.textContent = 'Abierta a toda la comunidad';
        } else {
            const count = Number(room.member_count || 0);
            metaSpan.textContent = count === 1 ? '1 miembro' : count + ' miembros';
        }

        textWrap.appendChild(nameSpan);
        textWrap.appendChild(metaSpan);
        btn.appendChild(prefix);
        btn.appendChild(textWrap);

        btn.addEventListener('click', function () {
            selectRoom(Number(room.id), true);
        });

        li.appendChild(btn);

        if (room.room_type === 'public' && !room.is_member) {
            const joinBtn = document.createElement('button');
            joinBtn.type = 'button';
            joinBtn.className = 'btn btn--ghost btn--sm chat-room-item__join';
            joinBtn.textContent = 'Unirme';
            joinBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                joinPublicRoom(Number(room.id), joinBtn);
            });
            li.appendChild(joinBtn);
        }

        return li;
    }

    function renderSidebar() {
        clearElement(listGeneral);
        clearElement(listPublic);
        clearElement(listPrivate);

        if (state.general) {
            listGeneral.appendChild(buildRoomItem(state.general));
        }

        if (state.publicRooms.length === 0) {
            publicEmpty.classList.remove('is-hidden');
        } else {
            publicEmpty.classList.add('is-hidden');
            state.publicRooms.forEach(function (room) {
                listPublic.appendChild(buildRoomItem(room));
            });
        }

        if (state.privateRooms.length === 0) {
            privateEmpty.classList.remove('is-hidden');
        } else {
            privateEmpty.classList.add('is-hidden');
            state.privateRooms.forEach(function (room) {
                listPrivate.appendChild(buildRoomItem(room));
            });
        }
    }

    async function loadRooms(keepCurrentSelection) {
        roomsError.classList.add('is-hidden');
        if (!keepCurrentSelection) {
            roomsSkeleton.classList.remove('is-hidden');
            roomsContent.classList.add('is-hidden');
        }

        try {
            const data = await window.AppAPI.get('api/chat/rooms.php');
            state.general = data.general || null;
            state.publicRooms = Array.isArray(data.public_rooms) ? data.public_rooms : [];
            state.privateRooms = Array.isArray(data.private_rooms) ? data.private_rooms : [];

            roomsSkeleton.classList.add('is-hidden');
            roomsContent.classList.remove('is-hidden');
            renderSidebar();

            if (!keepCurrentSelection) {
                const params = new URLSearchParams(window.location.search);
                const requestedId = Number(params.get('room_id') || 0);
                const requestedRoom = requestedId > 0 ? findRoomById(requestedId) : null;

                if (requestedRoom) {
                    selectRoom(Number(requestedRoom.id), false);
                } else if (state.general) {
                    selectRoom(Number(state.general.id), false);
                } else if (state.publicRooms.length > 0) {
                    selectRoom(Number(state.publicRooms[0].id), false);
                } else if (state.privateRooms.length > 0) {
                    selectRoom(Number(state.privateRooms[0].id), false);
                }
            }
        } catch (err) {
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            roomsSkeleton.classList.add('is-hidden');
            roomsErrorMsg.textContent =
                (err && err.message) || 'No pudimos cargar las salas de chat.';
            roomsError.classList.remove('is-hidden');
        }
    }

    // =========================================================================
    // ACTIVE ROOM HEADER & OWNER MANAGEMENT PANEL
    // =========================================================================

    function renderRoomHeader(room) {
        if (!room) {
            roomTitleEl.textContent = 'Selecciona una sala';
            roomTypeBadgeEl.classList.add('is-hidden');
            roomDescEl.classList.add('is-hidden');
            roomMembersCountEl.classList.add('is-hidden');
            toggleManageBtn.classList.add('is-hidden');
            return;
        }

        roomTitleEl.textContent = room.name;
        roomTypeBadgeEl.className = roomTypeBadgeClass(room.room_type);
        roomTypeBadgeEl.textContent = roomTypeLabel(room.room_type);

        if (room.description) {
            roomDescEl.textContent = room.description;
            roomDescEl.classList.remove('is-hidden');
        } else {
            roomDescEl.textContent = '';
            roomDescEl.classList.add('is-hidden');
        }

        if (room.room_type === 'general') {
            roomMembersCountEl.classList.add('is-hidden');
        } else {
            const count = Number(room.member_count || 0);
            roomMembersCountEl.textContent = count === 1 ? '1 miembro' : count + ' miembros';
            roomMembersCountEl.classList.remove('is-hidden');
        }

        if (room.is_member) {
            toggleManageBtn.classList.remove('is-hidden');
            toggleManageBtn.textContent =
                room.room_type === 'private' && room.my_role === 'owner'
                    ? 'Gestionar sala'
                    : 'Ver miembros';
        } else {
            toggleManageBtn.classList.add('is-hidden');
            setManagePanelOpen(false);
        }
    }

    function setManagePanelOpen(isOpen) {
        state.isManageOpen = Boolean(isOpen);
        managePanel.classList.toggle('is-hidden', !state.isManageOpen);
        toggleManageBtn.setAttribute('aria-expanded', state.isManageOpen ? 'true' : 'false');
    }

    function renderManagePanel() {
        const detail = state.activeRoomDetail;
        const members = state.activeMembers;

        if (!detail) {
            ownerCodeBox.classList.add('is-hidden');
            clearElement(membersListEl);
            membersPanelCount.textContent = '';
            return;
        }

        const isPrivateOwner = detail.room_type === 'private' && detail.my_role === 'owner';
        if (isPrivateOwner && detail.invite_code) {
            ownerCodeValue.textContent = detail.invite_code;
            ownerCodeBox.classList.remove('is-hidden');
        } else {
            ownerCodeValue.textContent = '';
            ownerCodeBox.classList.add('is-hidden');
        }

        clearElement(membersListEl);
        if (!Array.isArray(members) || members.length === 0) {
            membersPanelCount.textContent = '0 miembros';
            const emptyLi = document.createElement('li');
            emptyLi.className = 'chat-members-list__empty';
            emptyLi.textContent = 'Sin miembros registrados.';
            membersListEl.appendChild(emptyLi);
            return;
        }

        membersPanelCount.textContent =
            members.length === 1 ? '1 miembro' : members.length + ' miembros';

        members.forEach(function (member) {
            const li = document.createElement('li');
            li.className = 'chat-member-row';

            const info = document.createElement('div');
            info.className = 'chat-member-row__info';

            info.appendChild(buildAvatarElement(member.full_name, member.avatar, 'sm'));

            const nameSpan = document.createElement('span');
            nameSpan.className = 'chat-member-row__name';
            nameSpan.textContent = member.full_name;
            info.appendChild(nameSpan);

            const roleBadge = document.createElement('span');
            roleBadge.className =
                member.role === 'owner' ? 'badge badge--info' : 'badge badge--neutral';
            roleBadge.textContent = member.role === 'owner' ? 'Dueño' : 'Miembro';
            info.appendChild(roleBadge);

            li.appendChild(info);

            if (isPrivateOwner && member.role !== 'owner' && Number(member.id) !== currentUserId) {
                const kickBtn = document.createElement('button');
                kickBtn.type = 'button';
                kickBtn.className = 'btn btn--danger btn--sm';
                kickBtn.textContent = 'Expulsar';
                kickBtn.addEventListener('click', function () {
                    kickMember(Number(detail.id), Number(member.id), member.full_name, kickBtn);
                });
                li.appendChild(kickBtn);
            }

            membersListEl.appendChild(li);
        });
    }

    async function loadRoomDetails(roomId) {
        membersLoadingEl.classList.remove('is-hidden');
        clearElement(membersListEl);

        try {
            const data = await window.AppAPI.get('api/chat/room.php', { room_id: roomId });
            if (Number(state.activeRoomId) !== Number(roomId)) {
                return;
            }
            state.activeRoomDetail = data.room || null;
            state.activeMembers = Array.isArray(data.members) ? data.members : null;

            if (state.activeRoomDetail) {
                state.activeRoom = state.activeRoomDetail;
                renderRoomHeader(state.activeRoomDetail);
            }
            membersLoadingEl.classList.add('is-hidden');
            renderManagePanel();
        } catch (err) {
            membersLoadingEl.classList.add('is-hidden');
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            if (err && err.code === 'ROOM_ACCESS_DENIED') {
                handleKickedFromRoom(roomId);
                return;
            }
            showToast((err && err.message) || 'No se pudo cargar el detalle de la sala.', 'error');
        }
    }

    // =========================================================================
    // MESSAGE RENDERING & HISTORY
    // =========================================================================

    function buildAvatarElement(fullName, avatarFile, size) {
        const wrap = document.createElement('span');
        wrap.className =
            size === 'sm' ? 'chat-avatar chat-avatar--sm' : 'chat-avatar';
        wrap.setAttribute('aria-hidden', 'true');

        if (avatarFile && avatarsBase) {
            const img = document.createElement('img');
            img.className = 'chat-avatar__img';
            img.src = avatarsBase + encodeURIComponent(avatarFile);
            img.alt = '';
            img.addEventListener('error', function () {
                clearElement(wrap);
                wrap.textContent = getInitials(fullName);
            });
            wrap.appendChild(img);
        } else {
            wrap.textContent = getInitials(fullName);
        }

        return wrap;
    }

    function buildMessageElement(msg) {
        const isOwn = Boolean(msg.is_own) || Number(msg.user_id) === currentUserId;
        const li = document.createElement('li');
        li.className = isOwn ? 'chat-msg chat-msg--own' : 'chat-msg chat-msg--other';
        li.dataset.messageId = String(msg.id);

        if (!isOwn) {
            li.appendChild(buildAvatarElement(msg.full_name, msg.avatar, 'md'));
        }

        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble';

        const header = document.createElement('div');
        header.className = 'chat-bubble__meta';

        const author = document.createElement('span');
        author.className = 'chat-bubble__author';
        author.textContent = isOwn ? 'Tú' : msg.full_name;

        const time = document.createElement('time');
        time.className = 'chat-bubble__time';
        time.dateTime = String(msg.created_at || '');
        time.textContent = formatTime(msg.created_at);

        header.appendChild(author);
        header.appendChild(time);

        const body = document.createElement('p');
        body.className = 'chat-bubble__text';
        body.textContent = msg.message;

        bubble.appendChild(header);
        bubble.appendChild(body);
        li.appendChild(bubble);

        return li;
    }

    function appendMessages(messages, forceScroll) {
        if (!Array.isArray(messages) || messages.length === 0) {
            return;
        }

        const shouldScroll = Boolean(forceScroll) || isNearBottom();
        const fragment = document.createDocumentFragment();
        let addedCount = 0;

        messages.forEach(function (msg) {
            const id = Number(msg.id);
            if (!id || state.renderedIds.has(id)) {
                return;
            }
            state.renderedIds.add(id);
            if (state.oldestId === null || id < state.oldestId) {
                state.oldestId = id;
            }
            if (id > state.lastId) {
                state.lastId = id;
            }
            fragment.appendChild(buildMessageElement(msg));
            addedCount++;
        });

        if (addedCount > 0) {
            messagesEmpty.classList.add('is-hidden');
            messagesList.classList.remove('is-hidden');
            messagesList.appendChild(fragment);
            if (shouldScroll) {
                scrollToBottom();
            }
        }
    }

    function prependMessages(messages) {
        if (!Array.isArray(messages) || messages.length === 0) {
            return;
        }

        const prevHeight = messagesViewport.scrollHeight;
        const prevTop = messagesViewport.scrollTop;
        const fragment = document.createDocumentFragment();
        let addedCount = 0;

        messages.forEach(function (msg) {
            const id = Number(msg.id);
            if (!id || state.renderedIds.has(id)) {
                return;
            }
            state.renderedIds.add(id);
            if (state.oldestId === null || id < state.oldestId) {
                state.oldestId = id;
            }
            if (id > state.lastId) {
                state.lastId = id;
            }
            fragment.appendChild(buildMessageElement(msg));
            addedCount++;
        });

        if (addedCount > 0) {
            messagesList.insertBefore(fragment, messagesList.firstChild);
            const newHeight = messagesViewport.scrollHeight;
            messagesViewport.scrollTop = prevTop + (newHeight - prevHeight);
        }
    }

    function updateLoadOlderButton() {
        loadOlderWrap.classList.toggle('is-hidden', !state.hasMoreHistory);
        loadOlderBtn.disabled = state.isLoadingOlder;
        loadOlderBtn.textContent = state.isLoadingOlder ? 'Cargando...' : 'Cargar anteriores';
    }

    // =========================================================================
    // ROOM SWITCHING & SHORT POLLING LOOP
    // =========================================================================

    function handleKickedFromRoom(roomId) {
        stopPolling();
        state.privateRooms = state.privateRooms.filter(function (r) {
            return Number(r.id) !== Number(roomId);
        });
        renderSidebar();
        showToast('Ya no tienes acceso a esa sala privada.', 'warning');

        if (state.general && Number(state.general.id) !== Number(roomId)) {
            selectRoom(Number(state.general.id), false);
        } else {
            state.activeRoomId = null;
            state.activeRoom = null;
            renderRoomHeader(null);
        }
    }

    async function selectRoom(roomId, openOnMobile, autoOpenManage) {
        const targetId = Number(roomId);
        if (!targetId) {
            return;
        }

        stopPolling();
        cancelRoomLoad();

        state.activeRoomId = targetId;
        state.activeRoom = findRoomById(targetId);
        state.activeRoomDetail = null;
        state.activeMembers = null;
        state.lastId = 0;
        state.oldestId = null;
        state.hasMoreHistory = false;
        state.renderedIds = new Set();
        state.consecutiveErrors = 0;
        setPollingStatus('', false);
        setManagePanelOpen(Boolean(autoOpenManage));

        if (openOnMobile) {
            app.classList.add('is-conversation-open');
        }

        renderSidebar();
        renderRoomHeader(state.activeRoom);
        updateLoadOlderButton();

        clearElement(messagesList);
        messagesList.classList.add('is-hidden');
        messagesEmpty.classList.add('is-hidden');
        messagesError.classList.add('is-hidden');
        messagesSkeleton.classList.remove('is-hidden');
        sendBtn.disabled = false;
        messageInput.disabled = false;

        const controller = new AbortController();
        state.loadAbortController = controller;

        try {
            const data = await window.AppAPI.get(
                'api/chat/messages.php',
                { room_id: targetId },
                { signal: controller.signal }
            );

            if (Number(state.activeRoomId) !== targetId) {
                return;
            }

            messagesSkeleton.classList.add('is-hidden');
            state.pollIntervalMs = Number(data.poll_interval_ms || defaultPollMs);
            state.hasMoreHistory = Boolean(data.has_more_history);
            state.lastId = Number(data.last_id || 0);
            updateLoadOlderButton();

            const msgs = Array.isArray(data.messages) ? data.messages : [];
            if (msgs.length === 0) {
                messagesEmpty.classList.remove('is-hidden');
            } else {
                appendMessages(msgs, true);
            }

            if (autoOpenManage) {
                loadRoomDetails(targetId);
            }

            scheduleNextPoll(state.pollIntervalMs);
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            if (Number(state.activeRoomId) !== targetId) {
                return;
            }
            messagesSkeleton.classList.add('is-hidden');
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            if (err && err.code === 'ROOM_ACCESS_DENIED') {
                handleKickedFromRoom(targetId);
                return;
            }
            messagesErrorMsg.textContent =
                (err && err.message) || 'No pudimos cargar los mensajes de esta sala.';
            messagesError.classList.remove('is-hidden');
        } finally {
            if (state.loadAbortController === controller) {
                state.loadAbortController = null;
            }
        }
    }

    async function runPoll() {
        if (
            state.stoppedPermanently ||
            !state.activeRoomId ||
            document.visibilityState === 'hidden'
        ) {
            return;
        }

        const roomId = state.activeRoomId;
        const controller = new AbortController();
        state.pollAbortController = controller;

        try {
            const data = await window.AppAPI.get(
                'api/chat/messages.php',
                { room_id: roomId, since_id: state.lastId },
                { signal: controller.signal }
            );

            if (Number(state.activeRoomId) !== Number(roomId)) {
                return;
            }

            state.consecutiveErrors = 0;
            setPollingStatus('', false);
            state.pollIntervalMs = Number(data.poll_interval_ms || defaultPollMs);

            const msgs = Array.isArray(data.messages) ? data.messages : [];
            if (msgs.length > 0) {
                appendMessages(msgs, false);
            }

            const returnedLastId = Number(data.last_id || 0);
            if (returnedLastId > state.lastId) {
                state.lastId = returnedLastId;
            }

            if (data.has_more_new) {
                scheduleNextPoll(0);
            } else {
                scheduleNextPoll(state.pollIntervalMs);
            }
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            if (Number(state.activeRoomId) !== Number(roomId)) {
                return;
            }
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            if (err && err.code === 'ROOM_ACCESS_DENIED') {
                handleKickedFromRoom(roomId);
                return;
            }
            if (err && err.code === 'NOT_FOUND') {
                stopPolling();
                messagesErrorMsg.textContent =
                    err.message || 'Esta sala ya no está disponible.';
                messagesError.classList.remove('is-hidden');
                return;
            }

            // Network or 500 error: backoff 5 s -> 10 s with non-blocking notice
            state.consecutiveErrors += 1;
            const backoffMs = state.consecutiveErrors === 1 ? 5000 : 10000;
            setPollingStatus(
                'Conexión interrumpida. Reintentando automáticamente en ' +
                    backoffMs / 1000 +
                    ' s...',
                true
            );
            scheduleNextPoll(backoffMs);
        } finally {
            if (state.pollAbortController === controller) {
                state.pollAbortController = null;
            }
        }
    }

    async function loadOlderMessages() {
        if (!state.activeRoomId || !state.oldestId || state.isLoadingOlder) {
            return;
        }

        const roomId = state.activeRoomId;
        state.isLoadingOlder = true;
        updateLoadOlderButton();

        try {
            const data = await window.AppAPI.get('api/chat/messages.php', {
                room_id: roomId,
                before_id: state.oldestId,
            });
            if (Number(state.activeRoomId) !== Number(roomId)) {
                return;
            }
            const msgs = Array.isArray(data.messages) ? data.messages : [];
            prependMessages(msgs);
            state.hasMoreHistory = Boolean(data.has_more_history);
        } catch (err) {
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            showToast((err && err.message) || 'No se pudieron cargar mensajes anteriores.', 'error');
        } finally {
            state.isLoadingOlder = false;
            updateLoadOlderButton();
        }
    }

    // =========================================================================
    // SEND MESSAGE & ROOM ACTIONS
    // =========================================================================

    function updateCharCounter() {
        const len = messageInput.value.length;
        charCounter.textContent = len + ' / 500';
        charCounter.classList.toggle('is-limit', len >= 480);
    }

    async function handleSendSubmit(e) {
        e.preventDefault();
        if (!state.activeRoomId || state.isSending || state.stoppedPermanently) {
            return;
        }

        const text = messageInput.value.trim();
        if (text.length === 0) {
            showToast('Escribe un mensaje antes de enviar.', 'warning');
            return;
        }
        if (text.length > 500) {
            showToast('El mensaje no puede superar los 500 caracteres.', 'error');
            return;
        }

        const roomId = state.activeRoomId;
        state.isSending = true;
        sendBtn.disabled = true;

        try {
            const data = await window.AppAPI.post('api/chat/send.php', {
                room_id: roomId,
                message: text,
            });
            messageInput.value = '';
            updateCharCounter();

            if (Number(state.activeRoomId) === Number(roomId) && data && data.message) {
                appendMessages([data.message], true);
            }
        } catch (err) {
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            if (err && err.code === 'ROOM_ACCESS_DENIED') {
                handleKickedFromRoom(roomId);
                return;
            }
            showToast((err && err.message) || 'No se pudo enviar el mensaje.', 'error');
        } finally {
            state.isSending = false;
            if (!state.stoppedPermanently) {
                sendBtn.disabled = false;
            }
            messageInput.focus();
        }
    }

    async function joinPublicRoom(roomId, buttonEl) {
        buttonEl.disabled = true;
        try {
            const data = await window.AppAPI.post('api/chat/join_room.php', {
                room_id: roomId,
            });
            showToast((data && data.message) || 'Te uniste a la sala.', 'success');
            await loadRooms(true);
            selectRoom(roomId, true);
        } catch (err) {
            buttonEl.disabled = false;
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            showToast((err && err.message) || 'No fue posible unirse a la sala.', 'error');
        }
    }

    async function handleCreateRoomSubmit(e) {
        e.preventDefault();
        createRoomAlert.classList.add('is-hidden');

        const name = createNameInput.value.trim();
        const description = createDescInput.value.trim();
        const checkedRadio = createRoomForm.querySelector('input[name="room_type"]:checked');
        const roomType = checkedRadio ? checkedRadio.value : 'public';

        if (name.length < 3 || name.length > 120) {
            createRoomAlert.textContent = 'El nombre de la sala debe tener entre 3 y 120 caracteres.';
            createRoomAlert.classList.remove('is-hidden');
            return;
        }
        if (description.length > 500) {
            createRoomAlert.textContent = 'La descripción no puede superar los 500 caracteres.';
            createRoomAlert.classList.remove('is-hidden');
            return;
        }

        createSubmitBtn.disabled = true;
        try {
            const data = await window.AppAPI.post('api/chat/create_room.php', {
                name: name,
                description: description || null,
                room_type: roomType,
            });

            createRoomForm.reset();
            closeModal();

            const createdRoom = data && data.room ? data.room : null;
            if (createdRoom && createdRoom.room_type === 'private' && createdRoom.invite_code) {
                showToast(
                    'Sala privada creada. Código: ' + createdRoom.invite_code,
                    'success'
                );
            } else {
                showToast('Sala creada correctamente.', 'success');
            }

            await loadRooms(true);
            if (createdRoom) {
                selectRoom(
                    Number(createdRoom.id),
                    true,
                    createdRoom.room_type === 'private'
                );
            }
        } catch (err) {
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            createRoomAlert.textContent =
                (err && err.message) || 'No se pudo crear la sala.';
            createRoomAlert.classList.remove('is-hidden');
        } finally {
            createSubmitBtn.disabled = false;
        }
    }

    async function handleJoinCodeSubmit(e) {
        e.preventDefault();
        joinCodeAlert.classList.add('is-hidden');

        const code = joinCodeInput.value.trim();
        if (!code) {
            joinCodeAlert.textContent = 'Ingresa un código de invitación.';
            joinCodeAlert.classList.remove('is-hidden');
            return;
        }

        joinSubmitBtn.disabled = true;
        try {
            const data = await window.AppAPI.post('api/chat/join_room.php', {
                invite_code: code,
            });

            joinCodeForm.reset();
            closeModal();
            showToast((data && data.message) || 'Te uniste a la sala privada.', 'success');

            await loadRooms(true);
            if (data && data.room) {
                selectRoom(Number(data.room.id), true);
            }
        } catch (err) {
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            joinCodeAlert.textContent =
                (err && err.message) || 'Código de invitación inválido o sala no disponible.';
            joinCodeAlert.classList.remove('is-hidden');
        } finally {
            joinSubmitBtn.disabled = false;
        }
    }

    async function kickMember(roomId, targetUserId, memberName, btnEl) {
        btnEl.disabled = true;
        try {
            await window.AppAPI.post('api/chat/manage_member.php', {
                room_id: roomId,
                action: 'kick_member',
                target_user_id: targetUserId,
            });
            showToast(memberName + ' fue expulsado de la sala.', 'success');
            await loadRoomDetails(roomId);
            await loadRooms(true);
        } catch (err) {
            btnEl.disabled = false;
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            showToast((err && err.message) || 'No se pudo expulsar al miembro.', 'error');
        }
    }

    async function regenerateInviteCode() {
        if (!state.activeRoomId) {
            return;
        }
        const roomId = state.activeRoomId;
        regenerateCodeBtn.disabled = true;

        try {
            const data = await window.AppAPI.post('api/chat/manage_member.php', {
                room_id: roomId,
                action: 'regenerate_code',
            });
            if (data && data.invite_code) {
                ownerCodeValue.textContent = data.invite_code;
                if (state.activeRoomDetail) {
                    state.activeRoomDetail.invite_code = data.invite_code;
                }
            }
            showToast(
                'Nuevo código generado. El código anterior dejó de funcionar.',
                'success'
            );
        } catch (err) {
            if (handleAuthOrSuspendedError(err)) {
                return;
            }
            showToast((err && err.message) || 'No se pudo regenerar el código.', 'error');
        } finally {
            regenerateCodeBtn.disabled = false;
        }
    }

    async function copyInviteCode() {
        const code = ownerCodeValue.textContent.trim();
        if (!code) {
            return;
        }
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(code);
                showToast('Código copiado al portapapeles.', 'success');
            } else {
                showToast('Código: ' + code, 'info');
            }
        } catch (_err) {
            showToast('Código: ' + code, 'info');
        }
    }

    // =========================================================================
    // EVENT LISTENERS
    // =========================================================================

    roomsRetryBtn.addEventListener('click', function () {
        loadRooms(false);
    });

    messagesRetryBtn.addEventListener('click', function () {
        if (state.activeRoomId) {
            selectRoom(state.activeRoomId, false);
        }
    });

    mobileBackBtn.addEventListener('click', function () {
        app.classList.remove('is-conversation-open');
    });

    toggleManageBtn.addEventListener('click', function () {
        const nextOpen = !state.isManageOpen;
        setManagePanelOpen(nextOpen);
        if (nextOpen && state.activeRoomId) {
            loadRoomDetails(state.activeRoomId);
        }
    });

    copyCodeBtn.addEventListener('click', copyInviteCode);
    regenerateCodeBtn.addEventListener('click', regenerateInviteCode);
    loadOlderBtn.addEventListener('click', loadOlderMessages);

    composerForm.addEventListener('submit', handleSendSubmit);
    messageInput.addEventListener('input', updateCharCounter);
    messageInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            composerForm.requestSubmit();
        }
    });

    openCreateBtn.addEventListener('click', function () {
        createRoomAlert.classList.add('is-hidden');
        createRoomForm.reset();
        openModal('chat-create-room-modal');
    });

    openJoinBtn.addEventListener('click', function () {
        joinCodeAlert.classList.add('is-hidden');
        joinCodeForm.reset();
        openModal('chat-join-code-modal');
    });

    createRoomForm.addEventListener('submit', handleCreateRoomSubmit);
    joinCodeForm.addEventListener('submit', handleJoinCodeSubmit);

    // Pause polling when tab is hidden; abort active fetch; immediate poll on return
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            stopPolling();
        } else if (
            document.visibilityState === 'visible' &&
            state.activeRoomId &&
            !state.stoppedPermanently
        ) {
            stopPolling();
            runPoll();
        }
    });

    // Clean up on unload
    window.addEventListener('beforeunload', function () {
        stopPolling();
        cancelRoomLoad();
    });

    // Initial boot
    updateCharCounter();
    loadRooms(false);
})();
