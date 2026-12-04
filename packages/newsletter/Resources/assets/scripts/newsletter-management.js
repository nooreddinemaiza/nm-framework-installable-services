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

        async notify(id) {
            try {
                const result = await window.api.post(`/dashboard/newsletter/subscribers/${id}/notify`, {}, { toast: false });
                if (!result.success) throw new Error(result.message || 'Le message n’a pas pu être envoyé.');
                window.Toaster?.success(result.message || 'Message de remerciement envoyé.');
            } catch (error) {
                window.Toaster?.warning(error.message || 'Le message n’a pas pu être envoyé.');
            }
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
    document.querySelector('[data-newsletter-send]')?.addEventListener('click', async () => {
        if (!window.Form || !window.api) return;
        await window.Form.new({
            title: 'Nouvel envoi',
            fields: [
                { name: 'subject', label: 'Objet', type: 'text', required: true, maxLength: 190 },
                { name: 'body', label: 'Contenu', type: 'textarea', required: true, rows: 10, maxLength: 50000 },
            ],
            onSubmit: async (values, form) => {
                const result = await window.api.post('/dashboard/newsletter/sends', values, { toast: false });
                if (!result.success) throw new Error(result.message || 'Impossible de préparer l’envoi.');
                window.Toaster?.success(result.message || 'Envoi préparé.');
                form.close();
            },
        });
    });
});
