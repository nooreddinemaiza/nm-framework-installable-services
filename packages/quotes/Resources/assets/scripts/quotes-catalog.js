(() => {
    'use strict';

    document.querySelectorAll('[data-quote-catalog-admin]').forEach((root) => {
        const rows = root.querySelector('[data-catalog-rows]');
        const search = root.querySelector('[data-catalog-search]');
        const typeFilter = root.querySelector('[data-catalog-type]');
        const statusFilter = root.querySelector('[data-catalog-status]');
        const feedback = root.querySelector('[data-catalog-feedback]');
        const empty = root.querySelector('[data-catalog-empty]');
        const errorBox = root.querySelector('[data-catalog-error]');
        const itemDialog = document.querySelector('[data-catalog-item-dialog]');
        const itemForm = itemDialog?.querySelector('[data-catalog-item-form]');
        const categoryDialog = document.querySelector('[data-catalog-category-dialog]');
        const categoryForm = categoryDialog?.querySelector('[data-catalog-category-form]');
        const optionList = itemDialog?.querySelector('[data-option-list]');
        const categoryList = root.querySelector('[data-category-list]');
        let page = 1;
        let pages = 1;
        let categories = [];
        let timer = 0;

        const setMessage = (element, text, error = false) => {
            if (!element) return;
            element.textContent = text;
            element.classList.toggle('text-red-700', error);
            element.classList.toggle('text-emerald-700', !error && Boolean(text));
        };

        const api = async (url, options = {}) => {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', ...(options.headers || {}) },
                ...options,
            });
            let payload;
            try {
                payload = await response.json();
            } catch {
                throw new Error('La réponse du serveur est invalide.');
            }
            if (!response.ok || !payload.success) {
                throw new Error(payload.error || 'La demande n’a pas pu être traitée.');
            }
            return payload;
        };

        const send = (url, body) => api(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...body, csrf_token: root.dataset.csrf || '' }),
        });

        const cell = (row, value, className = '') => {
            const element = document.createElement('td');
            element.className = 'px-4 py-3 ' + className;
            element.textContent = value == null ? '' : String(value);
            row.append(element);
            return element;
        };

        const typeNames = { product: 'Produit', service: 'Service', bundle: 'Forfait' };
        const statusNames = { active: 'Actif', draft: 'Brouillon', archived: 'Archivé' };

        const renderRows = (items) => {
            rows.replaceChildren();
            items.forEach((item) => {
                const row = document.createElement('tr');
                row.className = 'transition hover:bg-zinc-50 dark:hover:bg-zinc-900';
                const offer = cell(row, '', 'font-semibold text-zinc-900 dark:text-white');
                const name = document.createElement('p');
                name.textContent = item.name || '—';
                const slug = document.createElement('p');
                slug.className = 'mt-1 break-all font-mono text-xs text-zinc-500';
                slug.textContent = item.slug || '';
                offer.append(name, slug);
                cell(row, typeNames[item.item_type] || item.item_type || '—');
                const price = item.price_mode === 'fixed' && item.indicative_price !== null
                    ? `${Number(item.indicative_price).toFixed(2)} ${item.currency || 'MAD'}`
                    : 'Sur demande';
                cell(row, price);
                cell(row, statusNames[item.status] || item.status || '—');
                const actions = document.createElement('td');
                actions.className = 'px-4 py-3 text-right';
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'rounded-md border border-zinc-300 px-3 py-1.5 text-xs font-bold dark:border-zinc-700';
                edit.textContent = 'Modifier';
                edit.addEventListener('click', () => editItem(item.id));
                const archive = document.createElement('button');
                archive.type = 'button';
                archive.className = 'ml-2 rounded-md border border-red-300 px-3 py-1.5 text-xs font-bold text-red-700 dark:border-red-900 dark:text-red-300';
                archive.textContent = item.status === 'archived' ? 'Archivé' : 'Archiver';
                archive.disabled = item.status === 'archived';
                archive.addEventListener('click', async () => {
                    if (!window.confirm(`Archiver « ${item.name} » ?`)) return;
                    try {
                        await send('/dashboard/quotes/catalog/items/archive', { id: item.id });
                        await load();
                        setMessage(feedback, 'Offre archivée.');
                    } catch (error) {
                        setMessage(feedback, error?.message || 'Impossible d’archiver cette offre.', true);
                    }
                });
                actions.append(edit, archive);
                row.append(actions);
                rows.append(row);
            });
            if (empty) empty.hidden = items.length !== 0;
        };

        const renderCategories = () => {
            const categorySelect = itemForm?.elements.namedItem('category_id');
            const parentSelect = categoryForm?.elements.namedItem('parent_id');
            [categorySelect, parentSelect].forEach((select) => {
                if (!select) return;
                const first = select.options[0];
                select.replaceChildren(first);
                categories.forEach((category) => {
                    const option = document.createElement('option');
                    option.value = String(category.id);
                    option.textContent = category.name + (category.status === 'archived' ? ' · Archivée' : '');
                    select.append(option);
                });
            });
            if (!categoryList) return;
            categoryList.replaceChildren();
            categories.forEach((category) => {
                const chip = document.createElement('span');
                chip.className = 'inline-flex items-center gap-2 rounded-md border border-zinc-200 px-3 py-1.5 text-sm dark:border-zinc-800';
                const label = document.createElement('span');
                label.textContent = category.name + (category.status === 'archived' ? ' · Archivée' : '');
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'font-bold text-orange-700';
                edit.textContent = 'Modifier';
                edit.addEventListener('click', () => openCategory(category));
                chip.append(label, edit);
                if (category.status !== 'archived') {
                    const archive = document.createElement('button');
                    archive.type = 'button';
                    archive.className = 'font-bold text-red-700';
                    archive.textContent = 'Archiver';
                    archive.addEventListener('click', async () => {
                        if (!window.confirm(`Archiver la catégorie « ${category.name} » ?`)) return;
                        try {
                            await send('/dashboard/quotes/catalog/categories/archive', { id: category.id });
                            await load();
                        } catch (error) {
                            setMessage(feedback, error?.message || 'Impossible d’archiver cette catégorie.', true);
                        }
                    });
                    chip.append(archive);
                }
                categoryList.append(chip);
            });
        };

        const load = async () => {
            if (!rows) return;
            if (errorBox) errorBox.hidden = true;
            if (empty) empty.hidden = true;
            setMessage(feedback, 'Chargement…');
            const params = new URLSearchParams({
                term: (search?.value || '').trim(),
                type: typeFilter?.value || 'all',
                status: statusFilter?.value || 'all',
                page: String(page),
                per_page: '30',
            });
            try {
                const payload = await api('/dashboard/quotes/catalog/data?' + params);
                categories = Array.isArray(payload.categories) ? payload.categories : [];
                renderCategories();
                const meta = payload.meta || {};
                pages = Math.max(1, Number(meta.pages) || 1);
                page = Math.min(page, pages);
                renderRows(Array.isArray(payload.data) ? payload.data : []);
                const pageLabel = root.querySelector('[data-catalog-page]');
                const previous = root.querySelector('[data-catalog-previous]');
                const next = root.querySelector('[data-catalog-next]');
                if (pageLabel) pageLabel.textContent = `Page ${page} / ${pages} · ${Number(meta.total) || 0} offre(s)`;
                if (previous) previous.disabled = page <= 1;
                if (next) next.disabled = page >= pages;
                setMessage(feedback, '');
            } catch (error) {
                rows.replaceChildren();
                if (errorBox) {
                    errorBox.textContent = error?.message || 'Impossible de charger le catalogue.';
                    errorBox.hidden = false;
                }
                setMessage(feedback, '');
            }
        };

        const addOptionRow = (option = {}) => {
            const row = document.createElement('fieldset');
            row.className = 'grid gap-2 rounded-md border border-zinc-200 p-3 dark:border-zinc-800 sm:grid-cols-[1fr_1fr_10rem_auto_auto_auto]';
            const fields = [
                ['group_name', 'Groupe', option.group_name || ''],
                ['label', 'Libellé', option.label || ''],
                ['price_impact', 'Impact prix', option.price_impact ?? '0.00'],
            ];
            fields.forEach(([name, label, value]) => {
                const wrapper = document.createElement('label');
                wrapper.className = 'grid gap-1 text-xs font-semibold';
                const caption = document.createElement('span');
                caption.textContent = label;
                const input = document.createElement('input');
                input.dataset.optionField = name;
                input.value = String(value);
                input.required = name !== 'price_impact';
                input.type = name === 'price_impact' ? 'number' : 'text';
                if (name === 'price_impact') {
                    input.step = '0.01';
                }
                input.className = 'min-w-0 rounded-md border border-zinc-300 px-2 py-2 text-sm font-normal dark:border-zinc-700 dark:bg-zinc-900';
                wrapper.append(caption, input);
                row.append(wrapper);
            });
            const requiredLabel = document.createElement('label');
            requiredLabel.className = 'flex items-center gap-2 text-xs font-semibold';
            const required = document.createElement('input');
            required.type = 'checkbox';
            required.dataset.optionRequired = '1';
            required.checked = Boolean(option.is_required);
            requiredLabel.append(required, document.createTextNode('Obligatoire'));
            row.append(requiredLabel);
            const activeLabel = document.createElement('label');
            activeLabel.className = 'flex items-center gap-2 text-xs font-semibold';
            const active = document.createElement('input');
            active.type = 'checkbox';
            active.dataset.optionActive = '1';
            active.checked = option.is_active === undefined ? true : Boolean(option.is_active);
            activeLabel.append(active, document.createTextNode('Active'));
            row.append(activeLabel);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'self-center text-sm font-bold text-red-700';
            remove.textContent = 'Retirer';
            remove.addEventListener('click', () => row.remove());
            row.append(remove);
            optionList.append(row);
        };

        const openItem = () => {
            itemForm.reset();
            itemForm.elements.namedItem('id').value = '';
            itemForm.elements.namedItem('currency').value = 'MAD';
            itemForm.querySelector('[data-item-dialog-title]').textContent = 'Nouvelle offre';
            optionList.replaceChildren();
            renderCategories();
            itemForm.querySelector('[data-price-mode]').dispatchEvent(new Event('change'));
            itemDialog.showModal();
        };

        const editItem = async (id) => {
            try {
                const payload = await api('/dashboard/quotes/catalog/item?id=' + encodeURIComponent(id));
                const item = payload.data;
                itemForm.reset();
                Object.entries(item).forEach(([key, value]) => {
                    const field = itemForm.elements.namedItem(key);
                    if (field && !['options'].includes(key)) field.value = value == null ? '' : String(value);
                });
                itemForm.querySelector('[data-item-dialog-title]').textContent = 'Modifier l’offre';
                optionList.replaceChildren();
                (payload.options || []).forEach(addOptionRow);
                renderCategories();
                itemForm.elements.namedItem('category_id').value = item.category_id == null ? '' : String(item.category_id);
                itemForm.querySelector('[data-price-mode]').dispatchEvent(new Event('change'));
                itemDialog.showModal();
            } catch (error) {
                setMessage(feedback, error?.message || 'Impossible de charger cette offre.', true);
            }
        };

        const openCategory = (category = null) => {
            categoryForm.reset();
            categoryForm.elements.namedItem('id').value = category?.id ? String(category.id) : '';
            categoryForm.elements.namedItem('name').value = category?.name || '';
            categoryForm.elements.namedItem('description').value = category?.description || '';
            categoryForm.elements.namedItem('status').value = category?.status || 'active';
            categoryForm.elements.namedItem('parent_id').value = category?.parent_id ? String(category.parent_id) : '';
            categoryForm.querySelector('[data-category-dialog-title]').textContent = category ? 'Modifier la catégorie' : 'Nouvelle catégorie';
            const error = categoryForm.querySelector('[data-category-form-error]');
            error.textContent = '';
            error.classList.add('hidden');
            categoryDialog.showModal();
        };

        root.querySelectorAll('[data-item-new]').forEach((button) => button.addEventListener('click', openItem));
        root.querySelectorAll('[data-category-new]').forEach((button) => button.addEventListener('click', () => openCategory()));
        document.querySelectorAll('[data-dialog-close]').forEach((button) => {
            button.addEventListener('click', () => button.closest('dialog')?.close());
        });
        itemDialog?.querySelector('[data-option-add]')?.addEventListener('click', () => addOptionRow());
        itemForm?.querySelector('[data-price-mode]')?.addEventListener('change', (event) => {
            const priceField = itemForm.querySelector('[data-price-field]');
            priceField.hidden = event.currentTarget.value !== 'fixed';
            itemForm.elements.namedItem('indicative_price').required = event.currentTarget.value === 'fixed';
        });
        itemForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!itemForm.reportValidity()) return;
            const button = itemForm.querySelector('[type="submit"]');
            const error = itemForm.querySelector('[data-item-form-error]');
            error.classList.add('hidden');
            button.disabled = true;
            const payload = Object.fromEntries(new FormData(itemForm).entries());
            payload.options = Array.from(optionList.querySelectorAll('fieldset')).map((row) => ({
                group_name: row.querySelector('[data-option-field="group_name"]').value,
                label: row.querySelector('[data-option-field="label"]').value,
                price_impact: row.querySelector('[data-option-field="price_impact"]').value,
                is_required: row.querySelector('[data-option-required]').checked,
                is_active: row.querySelector('[data-option-active]').checked,
            }));
            try {
                await send('/dashboard/quotes/catalog/items', payload);
                itemDialog.close();
                await load();
                setMessage(feedback, 'Offre enregistrée.');
            } catch (failure) {
                error.textContent = failure?.message || 'Impossible d’enregistrer cette offre.';
                error.classList.remove('hidden');
            } finally {
                button.disabled = false;
            }
        });
        categoryForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!categoryForm.reportValidity()) return;
            const button = categoryForm.querySelector('[type="submit"]');
            const error = categoryForm.querySelector('[data-category-form-error]');
            error.classList.add('hidden');
            button.disabled = true;
            const payload = Object.fromEntries(new FormData(categoryForm).entries());
            try {
                await send('/dashboard/quotes/catalog/categories', payload);
                categoryDialog.close();
                await load();
                setMessage(feedback, 'Catégorie enregistrée.');
            } catch (failure) {
                error.textContent = failure?.message || 'Impossible d’enregistrer cette catégorie.';
                error.classList.remove('hidden');
            } finally {
                button.disabled = false;
            }
        });
        root.querySelector('[data-catalog-previous]')?.addEventListener('click', () => {
            if (page > 1) {
                page--;
                load();
            }
        });
        root.querySelector('[data-catalog-next]')?.addEventListener('click', () => {
            if (page < pages) {
                page++;
                load();
            }
        });
        [search, typeFilter, statusFilter].forEach((control) => {
            control?.addEventListener('input', () => {
                window.clearTimeout(timer);
                timer = window.setTimeout(() => {
                    page = 1;
                    load();
                }, 250);
            });
            control?.addEventListener('change', () => {
                page = 1;
                load();
            });
        });
        itemForm?.querySelector('[data-price-mode]')?.dispatchEvent(new Event('change'));
        load();
    });
})();
