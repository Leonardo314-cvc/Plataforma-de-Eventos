/**
 * Apariencia Claro / Oscuro.
 *
 * Se carga en <head> SIN "defer" (ver src/partials/header.php) para poner
 * data-theme en <html> antes de que el navegador pinte la página; así no se
 * ve un "parpadeo" blanco al entrar en modo oscuro.
 *
 * - Si el usuario ya eligió un tema, se usa el guardado en localStorage.
 * - Si nunca eligió, se sigue la preferencia del sistema operativo.
 * - El botón #theme-toggle del navbar alterna entre "light" y "dark".
 *
 * Los colores viven en assets/css/theme.css; aquí solo se cambia el atributo.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'theme';
    var root = document.documentElement;
    var systemDark = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function getSavedTheme() {
        try {
            var value = window.localStorage.getItem(STORAGE_KEY);
            return value === 'light' || value === 'dark' ? value : null;
        } catch (err) {
            // localStorage puede estar bloqueado (modo privado estricto)
            return null;
        }
    }

    function saveTheme(theme) {
        try {
            window.localStorage.setItem(STORAGE_KEY, theme);
        } catch (err) {
            // Si no se puede guardar, el tema solo dura en esta página
        }
    }

    function getSystemTheme() {
        return systemDark && systemDark.matches ? 'dark' : 'light';
    }

    function updateButton(theme) {
        var button = document.getElementById('theme-toggle');
        if (!button) {
            return;
        }
        var isDark = theme === 'dark';
        button.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        button.setAttribute('title', isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
    }

    function applyTheme(theme) {
        root.setAttribute('data-theme', theme);
        updateButton(theme);
    }

    // 1) Aplicar el tema lo antes posible (todavía no existe el <body>)
    applyTheme(getSavedTheme() || getSystemTheme());

    // 2) Si el usuario no eligió nada, seguir los cambios del sistema
    if (systemDark) {
        var onSystemChange = function () {
            if (!getSavedTheme()) {
                applyTheme(getSystemTheme());
            }
        };
        if (systemDark.addEventListener) {
            systemDark.addEventListener('change', onSystemChange);
        } else if (systemDark.addListener) {
            systemDark.addListener(onSystemChange);
        }
    }

    // 3) Conectar el botón cuando el navbar ya está en la página
    document.addEventListener('DOMContentLoaded', function () {
        var button = document.getElementById('theme-toggle');
        if (!button) {
            return;
        }

        updateButton(root.getAttribute('data-theme'));

        var changeTimer = null;
        button.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';

            // Transición suave de colores solo durante el cambio
            root.classList.add('is-theme-changing');
            window.clearTimeout(changeTimer);
            changeTimer = window.setTimeout(function () {
                root.classList.remove('is-theme-changing');
            }, 400);

            saveTheme(next);
            applyTheme(next);
        });
    });
})();
