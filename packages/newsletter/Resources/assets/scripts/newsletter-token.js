document.addEventListener('DOMContentLoaded', async () => {
    const main = document.querySelector('[data-mode]');
    if (!main || !window.api) return;
    const mode = main.dataset.mode;
    const token = new URLSearchParams(location.hash.replace(/^#/, '')).get('t') || '';
    history.replaceState(null, '', location.pathname);
    if (!token) {
        main.textContent = 'Lien invalide ou expiré.';
        return;
    }
    try {
        const endpoint = mode === 'unsubscribe' ? '/api/newsletter/unsubscribe' : '/api/newsletter/confirm';
        const response = await window.api.post(endpoint, { token }, { toast: false });
        main.textContent = response.success
            ? (mode === 'unsubscribe' ? 'Votre désinscription est enregistrée.' : 'Votre inscription est confirmée.')
            : 'Lien invalide ou expiré.';
    } catch (_error) {
        main.textContent = 'Lien invalide ou expiré.';
    }
});
