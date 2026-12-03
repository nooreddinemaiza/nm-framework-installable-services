document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-newsletter-config]').forEach((button) => {
        button.addEventListener('click', async () => {
            if (!window.Form || !window.api) return;
            const response = await window.api.get('/dashboard/newsletter/configuration', { toast: false });
            if (!response.success) return;
            const values = response.data.values;
            const pages = response.data.pages;
            await window.Form.edit({
                title: 'Configuration de la newsletter',
                values,
                fields: [
                    { name: 'pages', label: 'Pages', type: 'checkbox', options: Object.entries(pages).map(([value, page]) => ({
                        value, label: page.label, disabled: !page.available,
                    })) },
                    { name: 'confirmation_ttl_hours', label: 'Expiration confirmation (heures)', type: 'number', required: true, min: 1, max: 168 },
                    { name: 'unsubscribe_ttl_hours', label: 'Expiration désinscription (heures)', type: 'number', required: true, min: 24, max: 8760 },
                    { name: 'ip_limit_per_hour', label: 'Limite par IP / heure', type: 'number', required: true, min: 1, max: 100 },
                    { name: 'email_limit_per_hour', label: 'Limite par adresse / heure', type: 'number', required: true, min: 1, max: 100 },
                ],
                onSubmit: async (data) => {
                    const result = await window.api.post('/dashboard/newsletter/configuration', data, { toast: false });
                    if (!result.success) throw new Error(result.message || 'Impossible d’enregistrer.');
                },
            });
        });
    });
});
