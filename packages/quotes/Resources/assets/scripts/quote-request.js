(() => {
    'use strict';

    document.querySelectorAll('[data-quote-request-root]').forEach((root) => {
        const dialog = root.querySelector('[data-quote-dialog]');
        const form = root.querySelector('[data-quote-form]');
        const search = root.querySelector('[data-quote-search]');
        const selectedList = root.querySelector('[data-quote-results]');
        const searchResults = root.querySelector('[data-quote-search-results]');
        const status = root.querySelector('[data-quote-status]');
        const successPanel = root.querySelector('[data-quote-success]');
        const successReference = root.querySelector('[data-quote-success-reference]');
        if (!dialog || !form || !selectedList || !searchResults || !status) return;

        const source = root.dataset.quoteSource || '';
        const initialCategory = Number(root.dataset.quoteCategory || 0) || null;
        const initialBrand = Number(root.dataset.quoteBrand || 0) || null;
        const initialItemId = Number(root.dataset.quoteItem || 0);
        const initialItems = initialItemId > 0
            ? [{
                item_id: initialItemId,
                item_name: root.dataset.quoteItemName || '',
                name: root.dataset.quoteItemName || 'Article sélectionné',
                quantity: 1,
            }]
            : [];
        let selected = [...initialItems];
        let debounce = 0;
        let activeRequest = null;
        let lastFocusedElement = null;

        root.querySelector('[data-quote-open]')?.addEventListener('click', (event) => {
            lastFocusedElement = event.currentTarget;
            dialog.showModal();
            form.querySelector('input[name="customer_name"]')?.focus();
        });

        root.querySelectorAll('[data-quote-close]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });

        dialog.addEventListener('close', () => {
            window.clearTimeout(debounce);
            activeRequest?.abort();
            lastFocusedElement?.focus();
        });

        const renderSelected = () => {
            selectedList.replaceChildren();
            if (selected.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'rounded-lg bg-slate-50 px-3 py-3 text-sm text-slate-500';
                empty.textContent = 'Aucun article sélectionné pour le moment.';
                selectedList.append(empty);
                return;
            }

            selected.forEach((item, index) => {
                const row = document.createElement('div');
                row.className = 'flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 px-3 py-2';
                const name = document.createElement('span');
                name.className = 'min-w-0 flex-1 text-sm font-semibold';
                name.textContent = item.name || item.item_name || 'Article sélectionné';

                const quantityLabel = document.createElement('label');
                quantityLabel.className = 'flex items-center gap-2 text-xs font-semibold text-slate-600';
                quantityLabel.append(document.createTextNode('Quantité'));
                const quantity = document.createElement('input');
                quantity.type = 'number';
                quantity.min = '0.000001';
                quantity.step = '0.000001';
                quantity.required = true;
                quantity.value = String(item.quantity || 1);
                quantity.className = 'w-24 rounded-md border border-slate-300 px-2 py-1.5 text-sm text-slate-900';
                quantity.addEventListener('change', () => {
                    selected[index].quantity = quantity.value;
                });
                quantityLabel.append(quantity);

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'rounded-md px-2 py-1 text-sm font-bold text-red-700 hover:bg-red-50';
                remove.textContent = 'Retirer';
                remove.setAttribute('aria-label', 'Retirer ' + (item.name || item.item_name || 'cet article'));
                remove.addEventListener('click', () => {
                    selected.splice(index, 1);
                    renderSelected();
                    searchCatalog();
                });

                row.append(name, quantityLabel, remove);
                selectedList.append(row);
            });
        };

        const searchCatalog = async () => {
            activeRequest?.abort();
            activeRequest = new AbortController();
            const term = (search?.value || '').trim();
            if (!term && source !== 'category' && source !== 'brand') {
                searchResults.replaceChildren();
                status.textContent = '';
                return;
            }

            const params = new URLSearchParams({ limit: '20' });
            if (term) params.set('term', term);
            if (initialCategory) params.set('category_id', String(initialCategory));
            if (initialBrand) params.set('brand_id', String(initialBrand));
            status.textContent = 'Recherche des articles…';
            try {
                const response = await fetch('/api/quotes/catalog-search?' + params, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: activeRequest.signal,
                });
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.error || 'Recherche indisponible.');
                }

                searchResults.replaceChildren();
                (data.data || []).forEach((item) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'flex w-full items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2 text-left text-sm transition hover:border-[#10302c] hover:bg-slate-50';
                    const label = document.createElement('span');
                    label.className = 'font-semibold';
                    label.textContent = item.name + (item.reference ? ' — ' + item.reference : '');
                    const add = document.createElement('span');
                    add.className = 'shrink-0 text-xs font-bold uppercase tracking-wide text-orange-700';
                    add.textContent = selected.some((entry) => Number(entry.item_id) === Number(item.id)) ? 'Ajouté' : 'Ajouter';
                    button.append(label, add);
                    button.disabled = selected.some((entry) => Number(entry.item_id) === Number(item.id));
                    button.addEventListener('click', () => {
                        if (!selected.some((entry) => Number(entry.item_id) === Number(item.id))) {
                            selected.push({
                                item_id: item.id,
                                item_name: item.name,
                                item_reference: item.reference || '',
                                name: item.name,
                                quantity: 1,
                            });
                            renderSelected();
                            searchCatalog();
                        }
                    });
                    searchResults.append(button);
                });
                status.textContent = (data.data || []).length ? '' : 'Aucun article trouvé.';
            } catch (error) {
                if (error?.name !== 'AbortError') {
                    status.textContent = error?.message || 'Impossible de rechercher les articles.';
                }
            }
        };

        search?.addEventListener('input', () => {
            window.clearTimeout(debounce);
            debounce = window.setTimeout(searchCatalog, 300);
        });

        if (source === 'category' || source === 'brand') searchCatalog();
        renderSelected();

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (selected.length === 0) {
                status.textContent = 'Sélectionnez au moins un article.';
                return;
            }
            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            status.textContent = 'Envoi de votre demande…';
            try {
                const payload = Object.fromEntries(new FormData(form).entries());
                payload.items = selected.map((item) => ({
                    item_id: item.item_id,
                    quantity: item.quantity,
                }));
                const response = await window.api.post('/api/quotes/submit', payload, { toast: false });
                form.hidden = true;
                if (successReference) successReference.textContent = response.reference || '—';
                if (successPanel) successPanel.hidden = false;
                status.textContent = '';
            } catch (error) {
                status.textContent = error?.message || 'Impossible d’enregistrer la demande.';
            } finally {
                submit.disabled = false;
            }
        });
    });
})();
