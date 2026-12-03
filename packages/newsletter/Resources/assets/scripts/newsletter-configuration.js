document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.querySelector('[data-newsletter-settings-dialog]');
    const form = dialog?.querySelector('[data-newsletter-settings-form]');
    if (dialog && form) {
        dialog.querySelectorAll('[data-newsletter-settings-close]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });

        const load = async () => {
            if (!window.api) return;
            const response = await window.api.get('/dashboard/newsletter/configuration', { toast: false });
            if (!response.success) return;
            const values = response.data.values || {};
            const pages = response.data.pages || {};
            for (const name of ['confirmation_ttl_hours', 'unsubscribe_ttl_hours', 'ip_limit_per_hour', 'email_limit_per_hour']) {
                const input = form.elements.namedItem(name);
                if (input) input.value = values[name] ?? '';
            }
            const container = form.querySelector('[data-newsletter-pages]');
            container.replaceChildren();
            for (const [value, page] of Object.entries(pages)) {
                const label = document.createElement('label');
                label.className = 'flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700';
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'pages';
                hidden.value = '';
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.name = 'pages';
                checkbox.value = value;
                checkbox.disabled = !page.available;
                checkbox.checked = (values.pages || []).includes(value);
                checkbox.className = 'mt-0.5 size-4 accent-indigo-600';
                const text = document.createElement('span');
                text.textContent = page.label + (!page.available ? ' (indisponible)' : '');
                label.append(hidden, checkbox, text);
                container.appendChild(label);
            }
        };

        dialog.addEventListener('close', () => {});
        const openObserver = new MutationObserver(() => {
            if (dialog.open) load();
        });
        openObserver.observe(dialog, { attributes: true, attributeFilter: ['open'] });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!window.api) return;
            const submit = form.querySelector('button[type="submit"]');
            if (submit) submit.disabled = true;
            const data = new FormData(form);
            const payload = {
                pages: data.getAll('pages').filter((value) => value !== ''),
                confirmation_ttl_hours: Number(data.get('confirmation_ttl_hours')),
                unsubscribe_ttl_hours: Number(data.get('unsubscribe_ttl_hours')),
                ip_limit_per_hour: Number(data.get('ip_limit_per_hour')),
                email_limit_per_hour: Number(data.get('email_limit_per_hour')),
            };
            try {
                const response = await window.api.post(form.action, payload, { toast: false });
                if (!response.success) throw new Error(response.message || 'Impossible d’enregistrer.');
                window.Toaster?.success(response.message || 'Configuration enregistrée.');
                dialog.close();
            } catch (error) {
                window.Toaster?.warning(error.message || 'Impossible d’enregistrer.');
            } finally {
                if (submit) submit.disabled = false;
            }
        });
    }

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
