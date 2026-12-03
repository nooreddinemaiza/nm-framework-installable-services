document.addEventListener('DOMContentLoaded', () => {
    const rows = document.querySelector('[data-newsletter-rows]');
    const search = document.querySelector('[data-newsletter-search]');
    const status = document.querySelector('[data-newsletter-status]');
    if (!rows || !search || !status || !window.api || !window.Form) return;

    const load = async () => {
        const response = await window.api.get('/dashboard/newsletter/data', {
            params: { search: search.value, status: status.value },
            toast: false,
        });
        rows.replaceChildren();
        for (const item of response.data || []) {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="p-3"></td><td class="p-3"></td><td class="p-3"></td>
                <td class="p-3"><button type="button" data-disable class="rounded-lg border px-3 py-2">Désactiver</button></td>`;
            tr.children[0].textContent = item.status;
            tr.children[1].textContent = item.confirmed_at || '—';
            tr.children[2].textContent = item.consent_at || '—';
            tr.querySelector('[data-disable]').addEventListener('click', async () => {
                await window.Form.delete({
                    title: 'Désactiver cet abonné',
                    message: 'Cette action retire ses données personnelles.',
                    onSubmit: async (_values, api) => {
                        const response = await window.api.post(
                            '/dashboard/newsletter/subscribers/' + encodeURIComponent(item.reference) + '/deactivate',
                            {},
                            { toast: false }
                        );
                        if (!response.success) throw new Error(response.message || 'Impossible de désactiver.');
                        api.close();
                        load();
                    },
                });
            });
            rows.appendChild(tr);
        }
    };
    search.addEventListener('input', load);
    status.addEventListener('change', load);
    document.querySelector('[data-newsletter-send]')?.addEventListener('click', async () => {
        await window.Form.new({
            title: 'Nouvel envoi',
            fields: [
                { name: 'subject', label: 'Objet', type: 'text', required: true, maxLength: 190 },
                { name: 'body', label: 'Contenu', type: 'textarea', required: true, rows: 10, maxLength: 50000 },
            ],
            onSubmit: async (values) => {
                const response = await window.api.post('/dashboard/newsletter/sends', values, { toast: false });
                if (!response.success) throw new Error(response.message || 'Impossible de préparer l’envoi.');
                return true;
            },
        });
    });
    load();
});
