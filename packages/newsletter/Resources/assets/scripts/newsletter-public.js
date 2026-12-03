document.addEventListener('DOMContentLoaded', async () => {
    if (!window.Form || !window.api) return;
    document.querySelectorAll('[data-newsletter-open]').forEach((button) => {
        button.addEventListener('click', async () => {
            await window.Form.new({
                title: 'Newsletter',
                fields: [
                    { name: 'email', label: 'Adresse e-mail', type: 'email', required: true, maxLength: 254 },
                    { name: 'first_name', label: 'Prénom', type: 'text', maxLength: 80 },
                    { name: 'consent', label: 'J’accepte de recevoir la newsletter', type: 'checkbox', required: true },
                    { name: 'website', label: '', type: 'text', hidden: true },
                ],
                onSubmit: async (values) => {
                    const response = await window.api.post('/api/newsletter/subscribe', values, { toast: false });
                    if (!response.success) throw new Error('Adresse ou consentement invalide.');
                    window.Toaster?.success(response.message);
                    return true;
                },
            });
        });
    });
});
