/**
 * StillePost – auf allen Seiten: Theme- und Sprachumschalter,
 * in eingeloggten Ansichten zusätzlich die Sidebar als Drawer (Mobile).
 *
 * Das Theme wird bereits vor dem ersten Rendern durch ein Inline-Script im
 * <head> gesetzt (kein Aufblitzen). Hier werden nur die Schalter verdrahtet.
 */

import { config } from './core.js';

const THEME_KEY = 'ks-theme';
const root = document.documentElement;

function storedTheme() {
    try {
        const value = localStorage.getItem(THEME_KEY);
        return value === 'light' || value === 'dark' ? value : 'system';
    } catch {
        return 'system';
    }
}

function applyTheme(choice) {
    if (choice === 'light' || choice === 'dark') {
        root.setAttribute('data-theme', choice);
    } else {
        root.removeAttribute('data-theme');
    }
    document.querySelectorAll('[data-theme-choice]').forEach((button) => {
        button.setAttribute('aria-pressed', String(button.dataset.themeChoice === choice));
    });
}

function initThemeSwitcher() {
    applyTheme(storedTheme());
    document.querySelectorAll('[data-theme-choice]').forEach((button) => {
        button.addEventListener('click', () => {
            const choice = button.dataset.themeChoice;
            try {
                if (choice === 'system') {
                    localStorage.removeItem(THEME_KEY);
                } else {
                    localStorage.setItem(THEME_KEY, choice);
                }
            } catch {
                /* localStorage nicht verfügbar (z. B. privater Modus) – nur für diese Seite */
            }
            applyTheme(choice);
        });
    });

    // Änderungen in einem anderen Tab übernehmen
    window.addEventListener('storage', (event) => {
        if (event.key === THEME_KEY) applyTheme(storedTheme());
    });
}

function initLanguageSwitcher() {
    document.querySelectorAll('[data-lang]').forEach((button) => {
        button.addEventListener('click', () => {
            const lang = button.dataset.lang;
            if (!lang || lang === (config.langChoice || config.lang)) return;
            const secure = location.protocol === 'https:' ? '; Secure' : '';
            const path = config.basePath || '/';
            document.cookie = `ks_lang=${encodeURIComponent(lang)}; path=${path}; max-age=31536000; SameSite=Lax${secure}`;
            // reload() erhält Query-String und #key-Fragment (Schlüssel geht nicht verloren)
            location.reload();
        });
    });
}

/**
 * Sidebar-Drawer (< 960px): Menü-Button öffnet, Schließen-Button, Backdrop und Escape
 * schließen. Solange der Drawer offen ist, ist der übrige Inhalt inert (nicht fokussierbar).
 * Ab 960px ist die Sidebar fest sichtbar und der Drawer-Zustand wird zurückgesetzt.
 */
function initSidebar() {
    const sidebar = document.querySelector('[data-sidebar]');
    const openBtn = document.querySelector('[data-sidebar-open]');
    if (!sidebar || !openBtn) return;

    const inertTargets = document.querySelectorAll('[data-sidebar-inert]');
    const desktop = window.matchMedia('(min-width: 960px)');
    const OPEN_CLASS = 'is-sidebar-open';

    function setOpen(open, { restoreFocus = true } = {}) {
        root.classList.toggle(OPEN_CLASS, open);
        openBtn.setAttribute('aria-expanded', String(open));
        inertTargets.forEach((node) => { node.inert = open; });
        if (open) {
            sidebar.querySelector('[data-sidebar-close]')?.focus();
        } else if (restoreFocus) {
            openBtn.focus();
        }
    }

    const isOpen = () => root.classList.contains(OPEN_CLASS);

    openBtn.addEventListener('click', () => setOpen(true));
    document.querySelectorAll('[data-sidebar-close]').forEach((node) => {
        node.addEventListener('click', () => setOpen(false));
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) setOpen(false);
    });
    desktop.addEventListener('change', (event) => {
        if (event.matches && isOpen()) setOpen(false, { restoreFocus: false });
    });
}

/** Version 26.12.14 merkte sich auf Wunsch das Master-Passwort im Tab – Reste entfernen. */
function forgetMasterPasswords() {
    try {
        Object.keys(sessionStorage)
            .filter((key) => key.startsWith('ks-drop-master:'))
            .forEach((key) => sessionStorage.removeItem(key));
    } catch {
        /* sessionStorage nicht verfügbar */
    }
}

forgetMasterPasswords();
initThemeSwitcher();
initLanguageSwitcher();
initSidebar();
