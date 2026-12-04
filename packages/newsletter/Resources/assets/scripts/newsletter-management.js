document.addEventListener('DOMContentLoaded', () => {
    const rows = document.querySelector('[data-newsletter-rows]');
    const search = document.querySelector('[data-newsletter-search]');
    const status = document.querySelector('[data-newsletter-status]');
    if (!rows || !search || !status || !window.api || !window.Form) return;

    const load = async () => {
        try {
            const response = await window.api.get('/dashboard/newsletter/data', {
                params: { search: search.value, status: status.value },
                toast: false,
            });
            rows.replaceChildren();
            if (!(response.data || []).length) {
                const empty = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 5;
                cell.className = 'p-6 text-center text-slate-500';
                cell.textContent = search.value.trim()
                    ? 'Aucune inscription ne correspond à cette recherche.'
                    : 'Aucune inscription pour le moment.';
                empty.appendChild(cell);
                rows.appendChild(empty);
            }
            for (const item of response.data || []) {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="p-3 font-medium"></td><td class="p-3"></td><td class="p-3"></td>
                    <td class="p-3"></td>
                    <td class="p-3"><button type="button" data-disable class="rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">Désactiver</button></td>`;
                tr.children[0].textContent = item.email;
                tr.children[1].textContent = item.status;
                tr.children[2].textContent = item.confirmed_at || '—';
                tr.children[3].textContent = item.consent_at || '—';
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
                            window.Toaster?.success(response.message || 'Abonné désactivé.');
                            load();
                        },
                    });
                });
                rows.appendChild(tr);
            }
        } catch (error) {
            const empty = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 5;
            cell.className = 'p-6 text-center text-rose-700 dark:text-rose-300';
            cell.textContent = 'Impossible de charger les inscriptions.';
            rows.replaceChildren();
            empty.appendChild(cell);
            rows.appendChild(empty);
            window.Toaster?.warning(error.message || 'Impossible de charger les inscriptions.');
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
            onSubmit: async (values, form) => {
                const response = await window.api.post('/dashboard/newsletter/sends', values, {
                    toast: {
                        success: (result) => result.message || 'Envoi préparé.',
                    },
                });
                if (!response.success) throw new Error(response.message || 'Impossible de préparer l’envoi.');
                form.close();
            },
        });
    });
    load();
});
