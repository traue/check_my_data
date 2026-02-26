/**
 * CHECK MY DATA — Theme Toggle (Light/Dark)
 * Salva preferência no localStorage.
 * Auto-injeta o botão flutuante no body.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'cmd_theme';

    // Aplicar tema salvo ANTES do render (evita flash)
    var saved = localStorage.getItem(STORAGE_KEY);
    if (saved === 'dark') {
        document.documentElement.setAttribute('data-theme', 'dark');
    } else if (saved === 'light') {
        document.documentElement.removeAttribute('data-theme');
    } else {
        // Respeitar preferência do sistema
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    }

    // Criar botão quando DOM estiver pronto
    function init() {
        var btn = document.createElement('button');
        btn.className = 'theme-toggle';
        btn.setAttribute('aria-label', 'Alternar tema claro/escuro');
        btn.setAttribute('title', 'Alternar tema');
        btn.innerHTML = '<span class="icon-moon">🌙</span><span class="icon-sun">☀️</span>';

        btn.addEventListener('click', function () {
            var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            if (isDark) {
                document.documentElement.removeAttribute('data-theme');
                localStorage.setItem(STORAGE_KEY, 'light');
            } else {
                document.documentElement.setAttribute('data-theme', 'dark');
                localStorage.setItem(STORAGE_KEY, 'dark');
            }
        });

        document.body.appendChild(btn);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
