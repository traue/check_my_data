<?php
/**
 * CHECK MY DATA — Dark Mode Toggle (inline)
 * Incluir antes de </body> em todas as páginas.
 * Compatível: Chrome, Safari, Firefox, Edge.
 */
?>
<script>
(function () {
    'use strict';

    var STORAGE_KEY = 'cmd_theme';
    var html = document.documentElement;

    /* ---- Aplicar tema salvo IMEDIATAMENTE (evita flash) ---- */
    try {
        var saved = localStorage.getItem(STORAGE_KEY);
        if (saved === 'dark') {
            html.setAttribute('data-theme', 'dark');
        } else if (saved === 'light') {
            html.removeAttribute('data-theme');
        } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            html.setAttribute('data-theme', 'dark');
        }
    } catch (e) { /* localStorage indisponível */ }

    /* ---- Atualizar ícone conforme tema atual ---- */
    function atualizarIcone(btn) {
        var isDark = html.getAttribute('data-theme') === 'dark';
        btn.textContent = isDark ? '\u2600\uFE0F' : '\uD83C\uDF19';
    }

    /* ---- Criar botão flutuante quando DOM estiver pronto ---- */
    function criarBotao() {
        if (document.getElementById('themeToggleBtn')) return;

        var btn = document.createElement('button');
        btn.type      = 'button';
        btn.id        = 'themeToggleBtn';
        btn.className = 'theme-toggle';
        btn.title     = 'Alternar tema claro / escuro';
        btn.setAttribute('aria-label', 'Alternar tema claro/escuro');

        atualizarIcone(btn);

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var isDark = html.getAttribute('data-theme') === 'dark';

            if (isDark) {
                html.removeAttribute('data-theme');
                try { localStorage.setItem(STORAGE_KEY, 'light'); } catch (ex) {}
            } else {
                html.setAttribute('data-theme', 'dark');
                try { localStorage.setItem(STORAGE_KEY, 'dark'); } catch (ex) {}
            }

            atualizarIcone(btn);
        });

        document.body.appendChild(btn);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', criarBotao);
    } else {
        criarBotao();
    }
})();
</script>
