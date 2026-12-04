async function confirmNewsletterAction(message, options) {
    if (typeof window.Toaster?.confirm !== 'function') {
        window.Toaster?.warning('La confirmation est indisponible; action annulée.');
        return false;
    }

    return Boolean(await window.Toaster.confirm(message, {
        cancelText: 'Annuler',
        ...options,
    }));
}

document.addEventListener('alpine:init', () => {
    Alpine.store('newsletter', {
        rows: [],
        totalItems: 0,
        loading: false,
        categories: [],
        filters: { status: '', category_id: '' },
        bulkCategoryId: '',

        async query(ctx = {}) {
            this.loading = true;
            try {
                const result = await window.api.get('/dashboard/newsletter/data', {
                    params: {
                        search: ctx.search || '',
                        sort: ctx.sort?.key || 'created_at',
                        direction: ctx.sort?.dir || 'desc',
                        status: this.filters.status,
                        category_id: this.filters.category_id,
                        page: ctx.page || 1,
                        per_page: ctx.pageSize || 25,
                    },
                    toast: false,
                    signal: ctx.signal,
                });
                const data = result.data;
                if (!result.success || !data || !Array.isArray(data.items)) {
                    throw new Error(result.message || 'Impossible de charger les abonnés.');
                }
                this.rows = data.items;
                this.totalItems = Number(data.total || 0);
            } finally {
                this.loading = false;
            }
        },

        async loadCategories() {
            const result = await window.api.get('/dashboard/newsletter/categories', { toast: false });
            if (!result.success || !Array.isArray(result.data)) {
                throw new Error(result.message || 'Impossible de charger les catégories.');
            }
            this.categories = result.data;
        },

        async refresh() {
            try {
                const table = Alpine.store('tables')?.get('newsletter-subscribers-table');
                if (table) await table.reload();
                else await this.query();
            } catch (error) {
                window.Toaster?.warning(error.message || 'Impossible d’actualiser la liste.');
            }
        },

        async applyFilters() {
            const table = Alpine.store('tables')?.get('newsletter-subscribers-table');
            if (table) {
                table.page = 1;
                await table.reload();
            } else {
                await this.query({ page: 1 });
            }
        },

        statusLabel(status) {
            return {
                active: 'Actif',
                pending: 'En attente',
                unsubscribed: 'Désinscrit',
                deleted: 'Supprimé',
            }[status] || status || 'Inconnu';
        },

        statusClass(status) {
            return {
                active: 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300',
                pending: 'bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300',
                unsubscribed: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
                deleted: 'bg-rose-50 text-rose-800 dark:bg-rose-500/10 dark:text-rose-300',
            }[status] || 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300';
        },

        async requestBulk(action, ids, extra = {}) {
            const result = await window.api.post('/dashboard/newsletter/subscribers/bulk', {
                action,
                ids,
                ...extra,
            }, { toast: false });
            if (!result.success) throw new Error(result.message || 'L’action n’a pas pu être effectuée.');
            window.Toaster?.success(result.message || 'Action effectuée.');
            await this.refresh();
            const table = Alpine.store('tables')?.get('newsletter-subscribers-table');
            table?.clearSelection();
            return result;
        },

        async bulk(action, ids) {
            if (!Array.isArray(ids) || ids.length === 0) return;
            if (action === 'thank-selected') {
                this.openComposer('thanks', 'selected', ids);
                return;
            }
            if (action === 'categorize' && !this.bulkCategoryId) {
                window.Toaster?.warning('Choisissez une catégorie.');
                return;
            }
            try {
                if (['delete', 'deactivate'].includes(action)) {
                    const deleting = action === 'delete';
                    const prompt = deleting
                        ? 'Supprimer définitivement les abonnés sélectionnés et leurs données associées ?'
                        : 'Désactiver les abonnés sélectionnés ?';
                    const confirmed = await confirmNewsletterAction(prompt, {
                        type: deleting ? 'danger' : 'warning',
                        title: deleting ? 'Supprimer la sélection' : 'Désactiver la sélection',
                        confirmText: deleting ? 'Supprimer' : 'Désactiver',
                    });
                    if (!confirmed) return;
                }
                await this.requestBulk(action, ids, action === 'categorize'
                    ? { category_id: Number(this.bulkCategoryId) }
                    : {});
            } catch (error) {
                window.Toaster?.warning(error.message || 'L’action n’a pas pu être effectuée.');
            }
        },

        openComposer(kind = 'message', target = null, ids = []) {
            if (!window.Form || !window.api) {
                window.Toaster?.warning('Le formulaire d’envoi est indisponible.');
                return;
            }
            const selectedIds = Array.isArray(ids) ? [...new Set(ids.map(Number).filter(Number.isInteger))] : [];
            const initialTarget = target || (selectedIds.length ? 'selected' : 'period');
            if (initialTarget === 'selected' && selectedIds.length === 0) {
                window.Toaster?.warning('Sélectionnez au moins un abonné.');
                return;
            }
            const today = new Date().toISOString().slice(0, 10);
            const from = new Date(Date.now() - 29 * 86400000).toISOString().slice(0, 10);
            const isThanks = kind === 'thanks';
            const targetOptions = [];
            if (selectedIds.length) {
                targetOptions.push({ value: 'selected', label: 'Abonnés sélectionnés' });
            }
            targetOptions.push({ value: 'period', label: 'Abonnés inscrits pendant une période' });
            const fields = [
                { name: 'target', label: 'Destinataires', type: 'select', required: true, options: targetOptions },
                { name: 'date_from', label: 'Inscrits depuis le', type: 'date', required: true, showIf: { field: 'target', eq: 'period' } },
                { name: 'date_to', label: 'Jusqu’au', type: 'date', required: true, showIf: { field: 'target', eq: 'period' } },
                { name: 'subject', label: 'Objet', type: 'text', required: true, maxLength: 190, fullWidth: true },
                {
                    name: 'body',
                    label: 'Contenu du message',
                    type: 'richtext',
                    required: true,
                    minHeight: 300,
                    maxLength: 50000,
                    fullWidth: true,
                },
            ];
            window.Form.open({
                variant: 'new',
                title: isThanks ? 'Remercier les abonnés' : 'Nouvel envoi',
                confirmText: 'Envoyer',
                cancelText: 'Annuler',
                size: '4xl',
                closeOnEsc: false,
                values: {
                    target: initialTarget,
                    date_from: from,
                    date_to: today,
                    subject: isThanks ? 'Merci pour votre abonnement' : '',
                    body: isThanks
                        ? '<p>Bonjour,</p><p>Merci pour votre abonnement à notre newsletter. Nous sommes heureux de vous compter parmi nos abonnés.</p><p>À très bientôt !</p>'
                        : '',
                },
                fields,
                onSubmit: async (values, form) => {
                    const payload = {
                        target: values.target,
                        date_from: values.date_from,
                        date_to: values.date_to,
                        subject: values.subject,
                        body: values.body,
                    };
                    if (values.target === 'selected') payload.ids = selectedIds;
                    const result = await window.api.post('/dashboard/newsletter/subscribers/send', payload, { toast: false });
                    if (!result.success) throw new Error(result.message || 'Le message n’a pas pu être envoyé.');
                    window.Toaster?.success(result.message || 'Message envoyé.');
                    form.close();
                    await this.refresh();
                    Alpine.store('tables')?.get('newsletter-subscribers-table')?.clearSelection();
                },
            }).catch((error) => {
                window.Toaster?.warning(error.message || 'Le formulaire d’envoi est indisponible.');
            });
        },

        async createSubscriber() {
            if (!window.Form || !window.api) {
                window.Toaster?.warning('Le formulaire d’abonné est indisponible.');
                return;
            }
            await window.Form.open({
                variant: 'new',
                title: 'Ajouter un abonné',
                confirmText: 'Ajouter',
                cancelText: 'Annuler',
                fields: [
                    { name: 'email', label: 'Adresse e-mail', type: 'email', required: true, maxLength: 254, fullWidth: true },
                    { name: 'first_name', label: 'Prénom', type: 'text', maxLength: 80, fullWidth: true },
                    { name: 'consent', label: 'La personne a consenti à recevoir la newsletter', type: 'checkbox', required: true, fullWidth: true },
                ],
                onSubmit: async (values, form) => {
                    const result = await window.api.post('/dashboard/newsletter/subscribers', values, { toast: false });
                    if (!result.success) throw new Error(result.message || 'Impossible d’ajouter cet abonné.');
                    window.Toaster?.success(result.message || 'Abonné ajouté.');
                    form.close();
                    await this.refresh();
                },
            }).catch((error) => {
                window.Toaster?.warning(error.message || 'Impossible d’ouvrir le formulaire.');
            });
        },

        async assign(id, categoryId) {
            try {
                await this.requestBulk('categorize', [id], { category_id: Number(categoryId) });
            } catch (error) {
                window.Toaster?.warning(error.message || 'Impossible de modifier la catégorie.');
            }
        },

        async deactivate(id) {
            try {
                const confirmed = await confirmNewsletterAction('Désactiver cet abonné ?', {
                    type: 'warning',
                    title: 'Désactiver l’abonné',
                    confirmText: 'Désactiver',
                });
                if (!confirmed) return;
                const result = await window.api.post(`/dashboard/newsletter/subscribers/${id}/deactivate`, {}, { toast: false });
                if (!result.success) throw new Error(result.message || 'Impossible de désactiver cet abonné.');
                window.Toaster?.success(result.message || 'Abonné désactivé.');
                await this.refresh();
            } catch (error) {
                window.Toaster?.warning(error.message || 'Impossible de désactiver cet abonné.');
            }
        },

        async remove(id) {
            try {
                const confirmed = await confirmNewsletterAction(
                    'Supprimer définitivement cet abonné et ses données associées ?',
                    {
                        type: 'danger',
                        title: 'Supprimer l’abonné',
                        confirmText: 'Supprimer',
                    }
                );
                if (!confirmed) return;
                const result = await window.api.post(`/dashboard/newsletter/subscribers/${id}/delete`, {}, { toast: false });
                if (!result.success) throw new Error(result.message || 'Impossible de supprimer cet abonné.');
                window.Toaster?.success(result.message || 'Abonné supprimé.');
                await this.refresh();
            } catch (error) {
                window.Toaster?.warning(error.message || 'Impossible de supprimer cet abonné.');
            }
        },
    });

    Alpine.store('newsletter').loadCategories().catch((error) => {
        window.Toaster?.warning(error.message || 'Impossible de charger les catégories.');
    });

    Alpine.store('newsletterStats', {
        open: false,
        loading: false,
        dateFrom: new Date(Date.now() - 29 * 86400000).toISOString().slice(0, 10),
        dateTo: new Date().toISOString().slice(0, 10),
        summary: { active: 0, unsubscribed: 0, new_in_period: 0, unsubscribed_in_period: 0 },
        daily: [],

        async show() {
            this.open = true;
            await this.refresh();
        },

        async refresh() {
            this.loading = true;
            try {
                const result = await window.api.get('/dashboard/newsletter/statistics', {
                    params: { date_from: this.dateFrom, date_to: this.dateTo },
                    toast: false,
                });
                if (!result.success || !result.data) {
                    throw new Error(result.message || 'Impossible de charger les statistiques.');
                }
                this.summary = result.data.summary;
                this.daily = result.data.daily;
            } catch (error) {
                window.Toaster?.warning(error.message || 'Impossible de charger les statistiques.');
            } finally {
                this.loading = false;
            }
        },

        chartPath(key) {
            if (!this.daily.length) return '';
            const values = this.daily.map((day) => Number(day[key] || 0));
            const max = Math.max(1, ...this.daily.flatMap((day) => [
                Number(day.new || 0),
                Number(day.unsubscribed || 0),
            ]));
            return values.map((value, index) => {
                const x = values.length === 1 ? 360 : 20 + (index * 680 / (values.length - 1));
                const y = 220 - (value / max * 180);
                return `${index === 0 ? 'M' : 'L'} ${x.toFixed(1)} ${y.toFixed(1)}`;
            }).join(' ');
        },
    });
});

document.addEventListener('DOMContentLoaded', () => {
    if (!window.api) return;

    const dialog = document.querySelector('[data-newsletter-categories-dialog]');
    const form = document.querySelector('[data-newsletter-category-form]');
    const list = document.querySelector('[data-newsletter-category-list]');
    const cancel = document.querySelector('[data-newsletter-category-cancel]');
    if (!dialog || !form || !list) return;

    const refresh = async () => {
        await Alpine.store('newsletter').loadCategories();
        list.replaceChildren();
        for (const category of Alpine.store('newsletter').categories) {
            const row = document.createElement('li');
            row.className = 'flex items-center justify-between gap-3 py-3';
            const name = document.createElement('span');
            name.className = 'font-medium';
            name.textContent = category.name;
            const actions = document.createElement('div');
            actions.className = 'flex shrink-0 gap-2';
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700';
            edit.textContent = 'Modifier';
            edit.addEventListener('click', () => {
                form.elements.id.value = category.id;
                form.elements.name.value = category.name;
                cancel.hidden = false;
                form.elements.name.focus();
            });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'rounded-lg border border-red-300 px-3 py-2 text-sm text-red-700 dark:text-red-300';
            remove.textContent = 'Supprimer';
            remove.addEventListener('click', async () => {
                try {
                    const confirmed = await confirmNewsletterAction(
                        `Supprimer « ${category.name} » ? Les abonnés resteront sans catégorie.`,
                        {
                            type: 'danger',
                            title: 'Supprimer la catégorie',
                            confirmText: 'Supprimer',
                        }
                    );
                    if (!confirmed) return;
                    const result = await window.api.post(`/dashboard/newsletter/categories/${category.id}/delete`, {}, { toast: false });
                    if (!result.success) throw new Error(result.message || 'Impossible de supprimer cette catégorie.');
                    window.Toaster?.success(result.message || 'Catégorie supprimée.');
                    form.reset();
                    cancel.hidden = true;
                    await refresh();
                    await Alpine.store('newsletter').refresh();
                } catch (error) {
                    window.Toaster?.warning(error.message || 'Impossible de supprimer cette catégorie.');
                }
            });
            actions.append(edit, remove);
            row.append(name, actions);
            list.appendChild(row);
        }
    };

    const resetForm = () => {
        form.reset();
        form.elements.id.value = '';
        cancel.hidden = true;
    };

    document.querySelector('[data-newsletter-categories]')?.addEventListener('click', async () => {
        try {
            await refresh();
            dialog.showModal();
        } catch (error) {
            window.Toaster?.warning(error.message || 'Impossible de charger les catégories.');
        }
    });
    document.querySelector('[data-newsletter-categories-close]')?.addEventListener('click', () => dialog.close());
    cancel?.addEventListener('click', resetForm);
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const result = await window.api.post('/dashboard/newsletter/categories', {
                id: form.elements.id.value || undefined,
                name: form.elements.name.value.trim(),
            }, { toast: false });
            if (!result.success) throw new Error(result.message || 'Impossible d’enregistrer la catégorie.');
            window.Toaster?.success(result.message || 'Catégorie enregistrée.');
            resetForm();
            await refresh();
        } catch (error) {
            window.Toaster?.warning(error.message || 'Impossible d’enregistrer la catégorie.');
        }
    });
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-newsletter-send]').forEach((button) => {
        button.addEventListener('click', () => {
            const table = Alpine.store('tables')?.get('newsletter-subscribers-table');
            const selectedIds = table?.selectedRows?.map((row) => row.id) || [];
            Alpine.store('newsletter').openComposer(
                'message',
                selectedIds.length ? 'selected' : 'period',
                selectedIds
            );
        });
    });
    document.querySelector('[data-newsletter-thanks]')?.addEventListener('click', () => {
        Alpine.store('newsletter').openComposer('thanks', 'period');
    });
    document.querySelector('[data-newsletter-create]')?.addEventListener('click', () => {
        Alpine.store('newsletter').createSubscriber();
    });
});
