// Scripts d'ergonomie / accessibilité communs à toutes les pages.
document.addEventListener('DOMContentLoaded', () => {
    // ---------- Menu principal repliable sur petit écran (bouton « Menu ») ----------
    const toggle = document.querySelector('.menu-toggle');
    const nav = document.getElementById(toggle?.getAttribute('aria-controls') ?? '');

    if (toggle && nav) {
        const setOpen = (open) => {
            toggle.setAttribute('aria-expanded', String(open));
            nav.classList.toggle('is-open', open);
        };

        toggle.addEventListener('click', () => {
            setOpen(toggle.getAttribute('aria-expanded') !== 'true');
        });

        // Échap referme le menu et rend le focus au bouton
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
                setOpen(false);
                toggle.focus();
            }
        });
    }

    // ---------- Bascule thème sombre / clair (thème initial posé par le script de <head>) ----------
    const themeToggle = document.querySelector('.theme-toggle');
    if (themeToggle) {
        const root = document.documentElement;
        const label = themeToggle.querySelector('.theme-toggle__label');

        // Le bouton indique l'action proposée : « Activer le thème clair » quand on est en sombre
        const refresh = () => {
            const light = root.getAttribute('data-theme') === 'light';
            const text = light ? 'Activer le thème sombre' : 'Activer le thème clair';
            themeToggle.setAttribute('aria-pressed', String(light));
            themeToggle.title = text;
            if (label) {
                label.textContent = text;
            }
        };

        themeToggle.addEventListener('click', () => {
            const next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            root.setAttribute('data-theme', next);
            try {
                localStorage.setItem('theme', next);
            } catch (e) {
                // stockage indisponible (navigation privée…) : le choix vaut pour la page en cours
            }
            refresh();
        });

        refresh();
    }

    // ---------- Formulaire renvoyé avec des erreurs : focus sur le premier champ invalide ----------
    const firstInvalid = document.querySelector('form [aria-invalid="true"]');
    if (firstInvalid) {
        firstInvalid.focus();
    }
});
