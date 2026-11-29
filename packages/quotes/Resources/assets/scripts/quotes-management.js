(() => {
    'use strict';

    document.querySelectorAll('[data-quotes-dashboard]').forEach((root) => {
        const rows = root.querySelector('[data-quotes-rows]');
        const search = root.querySelector('[data-quotes-search]');
        const statusFilter = root.querySelector('[data-quotes-status]');
        const feedback = root.querySelector('[data-quotes-feedback]');
        const empty = root.querySelector('[data-quotes-empty]');
        const errorBox = root.querySelector('[data-quotes-error]');
        const total = root.querySelector('[data-quotes-total]');
        const pageLabel = root.querySelector('[data-quotes-page-label]');
        const currentPageLabel = root.querySelector('[data-quotes-page-current]');
        const previousButton = root.querySelector('[data-quotes-previous]');
        const nextButton = root.querySelector('[data-quotes-next]');
        const dialog = root.querySelector('[data-quote-dialog]');
        const detailPanel = root.querySelector('[data-quote-detail-panel]');
        const editForm = root.querySelector('[data-quote-edit-form]');
        const emailForm = root.querySelector('[data-quote-email-form]');
        const canUpdate = root.dataset.canUpdate === '1';
        const canManageItems = root.dataset.canManageItems === '1';
        const canManageStatus = root.dataset.canManageStatus === '1';
        const canManageInternalNotes = root.dataset.canManageInternalNotes === '1';
        let page = 1;
        let pages = 1;
        let currentQuote = null;
        let currentItems = [];
        let searchTimer = 0;

        const statusLabels = {
            pending: 'En attente',
            processing: 'En préparation',
            sent: 'Envoyé',
            accepted: 'Accepté',
            rejected: 'Refusé',
            expired: 'Expiré',
            converted: 'Converti',
            cancelled: 'Annulé',
        };
        const statusStyles = {
            pending: 'bg-amber-100 text-amber-900',
            processing: 'bg-sky-100 text-sky-900',
            sent: 'bg-indigo-100 text-indigo-900',
            accepted: 'bg-emerald-100 text-emerald-900',
            rejected: 'bg-red-100 text-red-900',
            expired: 'bg-slate-200 text-slate-800',
            converted: 'bg-teal-100 text-teal-900',
            cancelled: 'bg-slate-200 text-slate-800',
        };

        const formatDate = (value) => {
            if (!value) return '—';
            const date = new Date(value);
            return Number.isNaN(date.getTime()) ? String(value) : new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' }).format(date);
        };

        const formatMoney = (value, currency) => {
            const amount = Number(value);
            try {
                return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: currency || 'MAD' }).format(Number.isFinite(amount) ? amount : 0);
            } catch {
                return (Number.isFinite(amount) ? amount.toFixed(2) : '0.00') + ' ' + (currency || '');
            }
        };

        const setMessage = (element, message, isError = false) => {
            if (!element) return;
            element.textContent = message;
            element.classList.toggle('text-red-700', isError);
            element.classList.toggle('text-emerald-700', !isError && Boolean(message));
            element.classList.toggle('dark:text-red-300', isError);
        };

        const apiPost = async (url, payload) => {
            if (!window.api || typeof window.api.post !== 'function') {
                throw new Error('Le client API est indisponible. Actualisez la page puis réessayez.');
            }
            return window.api.post(url, payload, { toast: false });
        };

        const appendCell = (row, value, className = '') => {
            const cell = document.createElement('td');
            cell.className = 'px-4 py-3 ' + className;
            cell.textContent = value == null ? '' : String(value);
            row.append(cell);
            return cell;
        };

        const renderList = (quotes) => {
            rows.replaceChildren();
            quotes.forEach((quote) => {
                const row = document.createElement('tr');
                row.className = 'transition hover:bg-slate-50 dark:hover:bg-slate-950';
                const reference = appendCell(row, quote.reference || '—', 'font-bold text-slate-950 dark:text-white');
                reference.classList.add('whitespace-nowrap');
                const clientCell = document.createElement('td');
                clientCell.className = 'px-4 py-3';
                const client = document.createElement('p');
                client.className = 'font-semibold text-slate-900 dark:text-white';
                client.textContent = quote.customer_name || '—';
                const email = document.createElement('p');
                email.className = 'mt-0.5 text-xs text-slate-500';
                email.textContent = quote.customer_email || '';
                clientCell.append(client, email);
                row.append(clientCell);
                appendCell(row, formatDate(quote.created_at), 'whitespace-nowrap text-slate-600 dark:text-slate-400');
                const statusCell = document.createElement('td');
                statusCell.className = 'px-4 py-3';
                const badge = document.createElement('span');
                badge.className = 'inline-flex rounded-full px-2.5 py-1 text-xs font-bold ' + (statusStyles[quote.status] || 'bg-slate-200 text-slate-800');
                badge.textContent = statusLabels[quote.status] || quote.status || '—';
                statusCell.append(badge);
                row.append(statusCell);
                appendCell(row, formatMoney(quote.total, quote.currency), 'text-right font-semibold tabular-nums');
                const actionCell = document.createElement('td');
                actionCell.className = 'px-4 py-3 text-right';
                const openButton = document.createElement('button');
                openButton.type = 'button';
                openButton.className = 'rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-bold text-slate-800 transition hover:border-[#10302c] hover:text-[#10302c] dark:border-slate-700 dark:text-slate-200';
                openButton.textContent = 'Ouvrir';
                openButton.addEventListener('click', () => loadDetail(quote.id));
                actionCell.append(openButton);
                row.append(actionCell);
                rows.append(row);
            });
            if (empty) empty.hidden = quotes.length !== 0;
        };

        const loadList = async () => {
            if (!rows) return;
            if (errorBox) errorBox.hidden = true;
            if (empty) empty.hidden = true;
            setMessage(feedback, 'Chargement…');
            const params = new URLSearchParams({
                status: statusFilter?.value || 'all',
                term: (search?.value || '').trim(),
                page: String(page),
                per_page: '20',
            });
            try {
                const response = await fetch('/dashboard/quotes/data?' + params, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const payload = await response.json();
                if (!response.ok || !payload.success) {
                    throw new Error(payload.error || 'Impossible de charger les devis.');
                }
                const quotes = Array.isArray(payload.data) ? payload.data : [];
                const meta = payload.meta || {};
                pages = Math.max(1, Number(meta.pages) || 1);
                page = Math.min(page, pages);
                renderList(quotes);
                if (total) total.textContent = String(meta.total ?? quotes.length);
                if (pageLabel) pageLabel.textContent = page + ' / ' + pages;
                if (currentPageLabel) currentPageLabel.textContent = 'Page ' + page;
                if (previousButton) previousButton.disabled = page <= 1;
                if (nextButton) nextButton.disabled = page >= pages;
                setMessage(feedback, '');
            } catch (error) {
                rows.replaceChildren();
                if (empty) empty.hidden = true;
                if (errorBox) {
                    errorBox.textContent = error?.message || 'Impossible de charger les devis.';
                    errorBox.hidden = false;
                }
                setMessage(feedback, '');
            }
        };

        const setDetailText = (selector, value) => {
            const element = dialog?.querySelector(selector);
            if (element) element.textContent = value == null || value === '' ? '—' : String(value);
        };

        const renderQuoteLines = (items) => {
            const target = dialog?.querySelector('[data-quote-lines]');
            if (!target) return;
            target.replaceChildren();
            items.forEach((item) => {
                const row = document.createElement('tr');
                const nameCell = document.createElement('td');
                nameCell.className = 'px-3 py-2';
                const name = document.createElement('p');
                name.className = 'font-semibold';
                name.textContent = item.item_name || 'Article';
                const reference = document.createElement('p');
                reference.className = 'text-xs text-slate-500';
                reference.textContent = item.item_reference || '';
                nameCell.append(name, reference);
                row.append(nameCell);
                appendCell(row, String(item.quantity ?? ''), 'text-right tabular-nums');
                appendCell(row, formatMoney(item.unit_price, currentQuote?.currency), 'text-right tabular-nums');
                appendCell(row, formatMoney(item.line_total ?? item.total, currentQuote?.currency), 'text-right font-bold tabular-nums');
                target.append(row);
            });
            if (items.length === 0) {
                const row = document.createElement('tr');
                appendCell(row, 'Aucune ligne', 'px-3 py-5 text-center text-slate-500');
                target.append(row);
            }
        };

        const renderHistory = (history) => {
            const target = dialog?.querySelector('[data-quote-history]');
            if (!target) return;
            target.replaceChildren();
            history.forEach((entry) => {
                const item = document.createElement('li');
                const action = document.createElement('p');
                action.className = 'font-bold';
                action.textContent = entry.description || entry.action || entry.event || 'Mise à jour';
                const date = document.createElement('p');
                date.className = 'mt-0.5 text-xs text-slate-500';
                date.textContent = formatDate(entry.created_at || entry.happened_at || entry.at);
                item.append(action, date);
                target.append(item);
            });
            if (history.length === 0) {
                const item = document.createElement('li');
                item.className = 'text-sm text-slate-500';
                item.textContent = 'Aucun événement enregistré.';
                target.append(item);
            }
        };

        const dateInputValue = (value) => {
            if (!value) return '';
            const datePart = String(value).match(/^\d{4}-\d{2}-\d{2}/);
            return datePart ? datePart[0] : '';
        };

        const renderEditableLines = () => {
            const target = dialog?.querySelector('[data-quote-edit-lines]');
            if (!target) return;
            target.replaceChildren();
            currentItems.forEach((line, index) => {
                const card = document.createElement('fieldset');
                card.className = 'rounded-xl border border-slate-200 p-3 dark:border-slate-800';
                const title = document.createElement('legend');
                title.className = 'px-1 text-sm font-bold';
                title.textContent = (line.item_name || 'Nouvel article') + (line.item_reference ? ' · ' + line.item_reference : '');
                card.append(title);
                const grid = document.createElement('div');
                grid.className = 'grid gap-2 sm:grid-cols-2 lg:grid-cols-5';
                [
                    ['quantity', 'Quantité', 'number', '0.000001'],
                    ['unit_price', 'Prix unitaire', 'number', '0.01'],
                    ['discount_value', 'Remise', 'number', '0.01'],
                    ['tax_rate', 'Taxe (%)', 'number', '0.01'],
                ].forEach(([field, label, type, step]) => {
                    const wrapper = document.createElement('label');
                    wrapper.className = 'grid gap-1 text-xs font-semibold';
                    const labelElement = document.createElement('span');
                    labelElement.textContent = label;
                    const input = document.createElement('input');
                    input.type = type;
                    input.step = step;
                    input.min = '0';
                    input.value = String(line[field] ?? (field === 'quantity' ? 1 : 0));
                    input.dataset.lineIndex = String(index);
                    input.dataset.lineField = field;
                    input.className = 'w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-950';
                    input.addEventListener('input', () => {
                        currentItems[index][field] = input.value;
                    });
                    wrapper.append(labelElement, input);
                    grid.append(wrapper);
                });
                const discountWrapper = document.createElement('label');
                discountWrapper.className = 'grid gap-1 text-xs font-semibold';
                const discountLabel = document.createElement('span');
                discountLabel.textContent = 'Type de remise';
                const discountType = document.createElement('select');
                discountType.dataset.lineIndex = String(index);
                discountType.dataset.lineField = 'discount_type';
                discountType.className = 'w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-950';
                [['none', 'Aucune'], ['fixed', 'Montant'], ['percent', 'Pourcentage']].forEach(([value, label]) => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = label;
                    discountType.append(option);
                });
                discountType.value = line.discount_type || 'none';
                discountType.addEventListener('change', () => {
                    currentItems[index].discount_type = discountType.value;
                });
                discountWrapper.append(discountLabel, discountType);
                grid.append(discountWrapper);
                const footer = document.createElement('div');
                footer.className = 'mt-2 flex justify-end';
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'rounded-lg px-3 py-1.5 text-sm font-bold text-red-700 hover:bg-red-50';
                remove.textContent = 'Supprimer cette ligne';
                remove.addEventListener('click', () => {
                    currentItems.splice(index, 1);
                    renderEditableLines();
                });
                footer.append(remove);
                card.append(grid, footer);
                target.append(card);
            });
        };

        const showDetail = (quote, items, history) => {
            currentQuote = quote;
            currentItems = items;
            setDetailText('[data-quote-title]', quote.reference || 'Devis');
            setDetailText('[data-quote-customer]', quote.customer_name);
            setDetailText('[data-quote-email]', quote.customer_email);
            setDetailText('[data-quote-phone]', quote.customer_phone);
            setDetailText('[data-quote-company]', quote.customer_company);
            setDetailText('[data-quote-address]', quote.customer_address);
            setDetailText('[data-quote-created]', formatDate(quote.created_at));
            setDetailText('[data-quote-expires]', formatDate(quote.expires_at));
            setDetailText('[data-quote-total]', formatMoney(quote.total, quote.currency));
            setDetailText('[data-quote-customer-note]', quote.customer_note);
            if (canManageInternalNotes) {
                setDetailText('[data-quote-internal-note]', quote.internal_note);
            } else {
                const internalPanel = dialog?.querySelector('[data-quote-internal-note-panel]');
                if (internalPanel) internalPanel.hidden = true;
            }
            const statusControl = dialog?.querySelector('[data-quote-status]');
            if (statusControl) statusControl.value = quote.status || 'pending';
            setDetailText('[data-quote-status-label]', statusLabels[quote.status] || quote.status);
            setMessage(dialog?.querySelector('[data-quote-status-feedback]'), '');
            const applyStatus = dialog?.querySelector('[data-quote-save-status]');
            if (applyStatus) applyStatus.hidden = !canManageStatus;
            if (statusControl) statusControl.disabled = !canManageStatus;
            renderQuoteLines(items);
            renderHistory(history);

            dialog?.querySelectorAll('[data-quote-edit-field]').forEach((field) => {
                const key = field.dataset.quoteEditField;
                field.value = key === 'expires_at' ? dateInputValue(quote[key]) : (quote[key] ?? '');
            });
            const pdfLink = dialog?.querySelector('[data-quote-pdf]');
            if (pdfLink) pdfLink.href = '/dashboard/quotes/pdf?id=' + encodeURIComponent(quote.id);
            const csvLink = dialog?.querySelector('[data-quote-csv]');
            if (csvLink) csvLink.href = '/dashboard/quotes/csv?id=' + encodeURIComponent(quote.id);
            const recipient = dialog?.querySelector('[data-quote-email-recipient]');
            if (recipient) recipient.textContent = quote.customer_email || '—';
            const subject = emailForm?.querySelector('[name="subject"]');
            if (subject) subject.value = 'Votre devis ' + (quote.reference || '');
            if (detailPanel) detailPanel.hidden = false;
            if (editForm) editForm.hidden = true;
            if (emailForm) emailForm.hidden = true;
            if (dialog && !dialog.open) dialog.showModal();
        };

        const loadDetail = async (id) => {
            try {
                const response = await fetch('/dashboard/quotes/detail?id=' + encodeURIComponent(id), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const payload = await response.json();
                if (!response.ok || !payload.success) throw new Error(payload.error || 'Impossible de charger le devis.');
                showDetail(payload.data.quote, payload.data.items || [], payload.data.history || []);
            } catch (error) {
                if (errorBox) {
                    errorBox.textContent = error?.message || 'Impossible de charger le devis.';
                    errorBox.hidden = false;
                }
            }
        };

        const beginEdit = () => {
            if (!currentQuote || !canUpdate) return;
            currentItems = currentItems.map((item) => ({ ...item }));
            if (detailPanel) detailPanel.hidden = true;
            if (emailForm) emailForm.hidden = true;
            if (editForm) editForm.hidden = false;
            renderEditableLines();
        };

        dialog?.querySelector('[data-quote-edit-toggle]')?.addEventListener('click', beginEdit);
        dialog?.querySelectorAll('[data-quote-cancel-edit]').forEach((button) => {
            button.addEventListener('click', () => {
                if (detailPanel) detailPanel.hidden = false;
                if (editForm) editForm.hidden = true;
                if (currentQuote) loadDetail(currentQuote.id);
            });
        });
        dialog?.querySelector('[data-quote-close]')?.addEventListener('click', () => dialog.close());
        dialog?.querySelector('[data-quote-email-toggle]')?.addEventListener('click', () => {
            if (detailPanel) detailPanel.hidden = true;
            if (editForm) editForm.hidden = true;
            if (emailForm) emailForm.hidden = false;
        });
        dialog?.querySelector('[data-quote-cancel-email]')?.addEventListener('click', () => {
            if (detailPanel) detailPanel.hidden = false;
            if (emailForm) emailForm.hidden = true;
        });

        editForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!currentQuote) return;
            const button = editForm.querySelector('[type="submit"]');
            button.disabled = true;
            setMessage(editForm.querySelector('[data-quote-edit-feedback]'), 'Enregistrement…');
            try {
                const payload = { id: currentQuote.id };
                editForm.querySelectorAll('[data-quote-edit-field]').forEach((field) => {
                    payload[field.dataset.quoteEditField] = field.value;
                });
                if (canManageItems) {
                    payload.items = currentItems.map((item) => {
                        const line = {
                            item_id: item.item_id,
                            item_name: item.item_name,
                            item_reference: item.item_reference,
                            quantity: item.quantity,
                            unit_price: item.unit_price,
                            discount_type: item.discount_type || 'none',
                            discount_value: item.discount_value || 0,
                            tax_rate: item.tax_rate || 0,
                        };
                        if (item.id) line.quote_item_id = item.id;
                        return line;
                    });
                }
                const result = await apiPost('/dashboard/quotes/update', payload);
                if (!result.success) throw new Error(result.error || 'Impossible d’enregistrer les modifications.');
                await loadDetail(currentQuote.id);
                await loadList();
            } catch (error) {
                setMessage(editForm.querySelector('[data-quote-edit-feedback]'), error?.message || 'Impossible d’enregistrer les modifications.', true);
                button.disabled = false;
                return;
            }
            button.disabled = false;
        });

        emailForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!currentQuote) return;
            const button = emailForm.querySelector('[type="submit"]');
            button.disabled = true;
            setMessage(emailForm.querySelector('[data-quote-email-feedback]'), 'Envoi en cours…');
            try {
                const formData = new FormData(emailForm);
                const result = await apiPost('/dashboard/quotes/email', {
                    id: currentQuote.id,
                    subject: formData.get('subject'),
                    message: formData.get('message'),
                });
                if (!result.success) throw new Error(result.error || 'Le courriel n’a pas pu être envoyé.');
                await loadDetail(currentQuote.id);
                setMessage(feedback, result.message || 'Courriel envoyé.');
            } catch (error) {
                setMessage(emailForm.querySelector('[data-quote-email-feedback]'), error?.message || 'Le courriel n’a pas pu être envoyé.', true);
            } finally {
                button.disabled = false;
            }
        });

        dialog?.querySelector('[data-quote-save-status]')?.addEventListener('click', async () => {
            if (!currentQuote || !canManageStatus) return;
            const control = dialog.querySelector('[data-quote-status]');
            try {
                const result = await apiPost('/dashboard/quotes/status', {
                    id: currentQuote.id,
                    status: control.value,
                });
                if (!result.success) throw new Error(result.error || 'Impossible de modifier le statut.');
                await loadDetail(currentQuote.id);
                await loadList();
            } catch (error) {
                setMessage(dialog.querySelector('[data-quote-status-feedback]'), error?.message || 'Impossible de modifier le statut.', true);
            }
        });

        const productSearch = dialog?.querySelector('[data-quote-product-search]');
        const productResults = dialog?.querySelector('[data-quote-product-results]');
        let productSearchTimer = 0;
        let productSearchController = null;
        const searchProducts = async () => {
            productSearchController?.abort();
            productSearchController = new AbortController();
            const term = (productSearch?.value || '').trim();
            if (!term) {
                productResults?.replaceChildren();
                return;
            }
            try {
                const response = await fetch('/api/quotes/catalog-search?' + new URLSearchParams({ term, limit: '20' }), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: productSearchController.signal,
                });
                const payload = await response.json();
                if (!response.ok || !payload.success) throw new Error(payload.error || 'Recherche indisponible.');
                productResults.replaceChildren();
                (payload.data || []).forEach((product) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'flex w-full items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2 text-left text-sm hover:border-[#10302c] dark:border-slate-800';
                    const label = document.createElement('span');
                    label.textContent = product.name + (product.reference ? ' · ' + product.reference : '');
                    const price = document.createElement('span');
                    price.className = 'shrink-0 font-bold';
                    price.textContent = formatMoney(product.unit_price, currentQuote?.currency);
                    button.append(label, price);
                    button.addEventListener('click', () => {
                        currentItems.push({
                            item_id: product.id,
                            item_name: product.name,
                            item_reference: product.reference || '',
                            item_type: product.type || 'product',
                            quantity: 1,
                            unit_price: product.unit_price,
                            discount_type: 'none',
                            discount_value: 0,
                            tax_rate: 0,
                        });
                        renderEditableLines();
                        productSearch.value = '';
                        productResults.replaceChildren();
                    });
                    productResults.append(button);
                });
                if ((payload.data || []).length === 0) {
                    const noResults = document.createElement('p');
                    noResults.className = 'text-sm text-slate-500';
                    noResults.textContent = 'Aucun produit trouvé.';
                    productResults.append(noResults);
                }
            } catch (error) {
                if (error?.name !== 'AbortError' && productResults) {
                    productResults.replaceChildren();
                    const message = document.createElement('p');
                    message.className = 'text-sm text-red-700';
                    message.textContent = error?.message || 'Impossible de rechercher les produits.';
                    productResults.append(message);
                }
            }
        };
        productSearch?.addEventListener('input', () => {
            window.clearTimeout(productSearchTimer);
            productSearchTimer = window.setTimeout(searchProducts, 300);
        });

        search?.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => {
                page = 1;
                loadList();
            }, 300);
        });
        statusFilter?.addEventListener('change', () => {
            page = 1;
            loadList();
        });
        root.querySelector('[data-quotes-refresh]')?.addEventListener('click', loadList);
        previousButton?.addEventListener('click', () => {
            if (page > 1) {
                page -= 1;
                loadList();
            }
        });
        nextButton?.addEventListener('click', () => {
            if (page < pages) {
                page += 1;
                loadList();
            }
        });

        loadList();
    });
})();
