(() => {
    'use strict';

    const api = window.api;
    const formatPrice = (value, currency) => `${Number(value || 0).toLocaleString('fr-FR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })} ${currency || 'MAD'}`;

    const updateCartCount = (lines) => {
        document.querySelectorAll('[data-quote-cart-count]').forEach((counter) => {
            counter.textContent = String(lines.length);
        });
    };

    const renderCartState = (cart, lines) => {
        updateCartCount(lines);
        if (!cart) return;
        const rows = new Map(
            Array.from(cart.querySelectorAll('[data-cart-line]'))
                .map((row) => [row.dataset.cartLine, row]),
        );
        lines.forEach((line) => {
            const row = rows.get(line.line_id);
            if (!row) return;
            const quantity = row.querySelector('[data-cart-quantity]');
            const price = row.querySelector('[data-cart-price]');
            if (quantity) {
                quantity.value = String(line.quantity);
                quantity.disabled = Boolean(line.unavailable);
            }
            if (price) price.textContent = formatPrice(line.unit_price, line.currency);
        });

        const hasUnavailable = lines.some((line) => line.unavailable);
        const checkout = document.querySelector('[data-cart-checkout]');
        if (checkout) {
            const disabled = lines.length === 0 || hasUnavailable;
            checkout.classList.toggle('pointer-events-none', disabled);
            checkout.classList.toggle('opacity-40', disabled);
            checkout.setAttribute('aria-disabled', String(disabled));
            if (disabled) checkout.setAttribute('tabindex', '-1');
            else checkout.removeAttribute('tabindex');
        }

        let empty = cart.querySelector('[data-cart-empty]');
        if (lines.length === 0 && !empty) {
            empty = document.createElement('p');
            empty.dataset.cartEmpty = '';
            empty.className = 'rounded-xl border-2 border-dashed border-[#10302c]/40 bg-white p-10 text-center text-lg font-bold dark:bg-[#143632]';
            empty.textContent = cart.dataset.emptyMessage || 'Votre panier de devis est vide.';
            cart.append(empty);
        } else if (lines.length > 0) {
            empty?.remove();
        }
    };

    const dialog = document.querySelector('[data-quote-add-dialog]');
    const addForm = dialog?.querySelector('[data-quote-add-form]');
    const optionList = dialog?.querySelector('[data-quote-add-options]');
    const addStatus = dialog?.querySelector('[data-quote-add-status]');
    const addButton = dialog?.querySelector('[data-quote-add-submit]');
    const successActions = dialog?.querySelector('[data-quote-add-success]');

    const renderOptions = (options) => {
        optionList.replaceChildren();
        const groups = new Map();
        (Array.isArray(options) ? options : []).forEach((option) => {
            const name = String(option.group_name || '');
            if (!groups.has(name)) groups.set(name, []);
            groups.get(name).push(option);
        });

        Array.from(groups.entries()).forEach(([name, choices], groupIndex) => {
            const required = choices.some((choice) => Boolean(choice.is_required));
            const fieldset = document.createElement('fieldset');
            fieldset.className = 'rounded-lg border border-[#10302c]/25 p-4 dark:border-[#cfe8dc]/25';
            const legend = document.createElement('legend');
            legend.className = 'px-1 text-sm font-bold';
            legend.textContent = `${name}${required ? ' *' : ''}`;
            fieldset.append(legend);

            const choicesList = document.createElement('div');
            choicesList.className = 'grid gap-2 sm:grid-cols-2';
            choices.forEach((choice, choiceIndex) => {
                const label = document.createElement('label');
                label.className = 'flex cursor-pointer items-start gap-2 rounded-md border border-[#10302c]/15 bg-white/70 p-3 dark:bg-white/5';
                const input = document.createElement('input');
                input.type = 'radio';
                input.name = `option_group_${groupIndex}`;
                input.value = String(choice.id);
                input.dataset.quoteOption = '';
                input.required = required && choiceIndex === 0;
                const text = document.createElement('span');
                text.className = 'text-sm font-semibold';
                text.textContent = String(choice.label || '');
                const impact = Number(choice.price_impact || 0);
                if (impact !== 0) {
                    const amount = document.createElement('span');
                    amount.className = 'block text-xs text-slate-600 dark:text-[#cfe8dc]/70';
                    amount.textContent = `${impact > 0 ? '+' : ''}${formatPrice(impact, dialog.dataset.currency)}`;
                    text.append(amount);
                }
                label.append(input, text);
                choicesList.append(label);
            });
            fieldset.append(choicesList);
            optionList.append(fieldset);
        });
    };

    document.querySelectorAll('[data-quote-add-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', async (event) => {
            if (!api || !dialog || !addForm) return;
            event.preventDefault();
            const itemId = Number(trigger.dataset.itemId);
            const title = dialog.querySelector('[data-quote-add-title]');
            const description = dialog.querySelector('[data-quote-add-description]');
            addForm.reset();
            addForm.querySelector('[name="catalog_item_id"]').value = String(itemId);
            optionList.replaceChildren();
            successActions.hidden = true;
            addButton.hidden = false;
            addButton.disabled = true;
            addStatus.textContent = 'Chargement de l’offre…';
            addStatus.classList.remove('text-red-700', 'text-emerald-700');
            dialog.showModal();
            try {
                const result = await api.get(`/api/quotes/catalog-item/${encodeURIComponent(itemId)}`, { toast: false });
                const item = result?.data;
                if (!item) throw new Error('Les informations de cette offre sont indisponibles.');
                title.textContent = item.name;
                description.textContent = item.short_description || '';
                dialog.dataset.currency = item.currency || 'MAD';
                renderOptions(item.options);
                addStatus.textContent = '';
                addButton.disabled = false;
            } catch (error) {
                addStatus.textContent = error?.message || 'Impossible de charger cette offre.';
                addStatus.classList.add('text-red-700');
                addButton.hidden = true;
            }
        });
    });

    dialog?.querySelectorAll('[data-quote-add-close], [data-quote-add-continue]').forEach((button) => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog?.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    addForm?.addEventListener('submit', async (event) => {
        if (!api) return;
        event.preventDefault();
        if (!addForm.reportValidity()) return;
        addButton.disabled = true;
        addStatus.textContent = 'Ajout en cours…';
        try {
            const result = await api.post('/api/quotes/cart', {
                catalog_item_id: Number(addForm.querySelector('[name="catalog_item_id"]').value),
                quantity: addForm.querySelector('[name="quantity"]').value,
                option_ids: Array.from(addForm.querySelectorAll('[data-quote-option]:checked'))
                    .map((input) => Number(input.value)),
            }, { toast: false });
            renderCartState(document.querySelector('[data-quote-cart]'), result.data);
            addStatus.textContent = 'Offre ajoutée au panier de devis.';
            addStatus.classList.remove('text-red-700');
            addStatus.classList.add('text-emerald-700');
            successActions.hidden = false;
            addButton.hidden = true;
        } catch (error) {
            addStatus.textContent = error?.message || 'Impossible d’ajouter cette offre.';
            addStatus.classList.add('text-red-700');
        } finally {
            addButton.disabled = false;
        }
    });

    document.querySelectorAll('[data-quote-detail-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            if (!api) return;
            event.preventDefault();
            if (!form.reportValidity()) return;
            const button = form.querySelector('[type="submit"]');
            const status = form.querySelector('[data-quote-detail-status]');
            button.disabled = true;
            if (status) status.textContent = 'Ajout en cours…';
            try {
                const result = await api.post('/api/quotes/cart', {
                    catalog_item_id: Number(form.querySelector('[name="catalog_item_id"]').value),
                    quantity: form.querySelector('[name="quantity"]').value,
                    option_ids: Array.from(form.querySelectorAll('[data-quote-option]:checked'))
                        .map((input) => Number(input.value)),
                }, { toast: false });
                updateCartCount(result.data);
                if (status) {
                    status.textContent = 'Offre ajoutée au panier de devis.';
                    status.classList.remove('text-red-700');
                    status.classList.add('text-emerald-700');
                }
            } catch (error) {
                if (status) {
                    status.textContent = error?.message || 'Impossible d’ajouter cette offre.';
                    status.classList.add('text-red-700');
                }
            } finally {
                button.disabled = false;
            }
        });
    });

    document.querySelectorAll('[data-quote-cart]').forEach((cart) => {
        const feedback = document.querySelector('[data-cart-feedback]');
        cart.querySelectorAll('[data-cart-line]').forEach((line) => {
            const lineId = line.dataset.cartLine;
            line.querySelector('[data-cart-quantity]')?.addEventListener('change', async (event) => {
                const input = event.currentTarget;
                if (!api) return;
                try {
                    const result = await api.post(`/api/quotes/cart/${encodeURIComponent(lineId)}`, {
                        quantity: input.value,
                    }, { toast: false });
                    renderCartState(cart, result.data);
                    if (feedback) feedback.textContent = '';
                } catch (error) {
                    if (feedback) {
                        feedback.textContent = error?.message || 'Impossible de modifier la quantité.';
                        feedback.classList.add('text-red-700');
                    }
                }
            });
            line.querySelector('[data-cart-remove]')?.addEventListener('click', async (event) => {
                const button = event.currentTarget;
                if (!api) return;
                button.disabled = true;
                try {
                    const result = await api.delete(`/api/quotes/cart/${encodeURIComponent(lineId)}`, { toast: false });
                    line.remove();
                    renderCartState(cart, result.data);
                    if (feedback) feedback.textContent = '';
                } catch (error) {
                    button.disabled = false;
                    if (feedback) {
                        feedback.textContent = error?.message || 'Impossible de retirer cette offre.';
                        feedback.classList.add('text-red-700');
                    }
                }
            });
        });
    });

    document.querySelectorAll('[data-quote-request-form]').forEach((form) => {
        const feedback = form.querySelector('[data-request-feedback]');
        form.addEventListener('submit', async (event) => {
            if (!api) return;
            event.preventDefault();
            if (!form.reportValidity()) return;
            const button = form.querySelector('[type="submit"]');
            button.disabled = true;
            if (feedback) feedback.textContent = 'Envoi en cours…';
            try {
                const payload = await api.post(form.action, new FormData(form), { toast: false });
                if (!payload.confirmation_url) {
                    throw new Error('La demande a été enregistrée, mais la page de confirmation est introuvable.');
                }
                window.location.assign(payload.confirmation_url);
            } catch (error) {
                if (feedback) {
                    feedback.textContent = error?.message || 'Impossible d’envoyer la demande.';
                    feedback.classList.add('text-red-700');
                }
            } finally {
                button.disabled = false;
            }
        });
    });
})();
