/**
 * StillePost – Systemseite, Einstellungen: abhängige Felder und Rückfragen.
 * (Updates, Backup und Cleanup: updater.js)
 */

// Checkbox oder Radio mit data-toggles="<id>": abhängiges Fieldset ausblenden und nicht mitsenden.
// Am Formular lauschen, denn ein abgewähltes Radio löst selbst kein change aus.
document.querySelectorAll('input[data-toggles]').forEach((input) => {
    const target = document.getElementById(input.dataset.toggles);
    const update = () => {
        target.hidden = !input.checked;
        target.disabled = !input.checked;
    };
    input.form.addEventListener('change', update);
    update();
});

// Formulare mit data-confirm (z. B. „Domain-Profil löschen“) erst nach Rückfrage absenden
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});
