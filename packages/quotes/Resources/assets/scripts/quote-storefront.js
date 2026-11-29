(() => {
    'use strict';

    const readJson = async (response) => {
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

    const csrfToken = () => document.querySelector('[name="csrf_token"]')?.value
        || document.querySelector('meta[name="csrf_token"]')?.content
        || '';

    document.querySelectorAll('[data-quote-detail-form]').forEach((form) => {
        const status = form.querySelector('[data-quote-detail-status]');
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!form.reportValidity()) return;

            const button = form.querySelector('[type="submit"]');
            const optionIds = Array.from(form.querySelectorAll('[data-quote-option]:checked'))
                .map((input) => Number(input.value))
                .filter((id) => Number.isInteger(id) && id > 0);
            button.disabled = true;
            if (status) status.textContent = 'Ajout en cours…';
            try {
                const response = await fetch('/api/quotes/cart', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({
                        csrf_token: csrfToken(),
                        catalog_item_id: Number(form.querySelector('[name="catalog_item_id"]')?.value),
                        quantity: form.querySelector('[name="quantity"]')?.value,
                        option_ids: optionIds,
                    }),
                });
                await readJson(response);
                if (status) {
                    status.textContent = 'Offre ajoutée au panier.';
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
        const csrf = csrfToken();
        cart.querySelectorAll('[data-cart-line]').forEach((line) => {
            const lineId = line.dataset.cartLine;
            line.querySelector('[data-cart-quantity]')?.addEventListener('change', async (event) => {
                const input = event.currentTarget;
                try {
                    const response = await fetch('/api/quotes/cart/' + encodeURIComponent(lineId), {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                        body: JSON.stringify({ csrf_token: csrf, quantity: input.value }),
                    });
                    await readJson(response);
                    window.location.reload();
                } catch (error) {
                    if (feedback) {
                        feedback.textContent = error?.message || 'Impossible de modifier la quantité.';
                        feedback.classList.add('text-red-700');
                    }
                }
            });
            line.querySelector('[data-cart-remove]')?.addEventListener('click', async () => {
                try {
                    const response = await fetch('/api/quotes/cart/' + encodeURIComponent(lineId), {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    });
                    await readJson(response);
                    window.location.reload();
                } catch (error) {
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
            event.preventDefault();
            if (!form.reportValidity()) return;
            const button = form.querySelector('[type="submit"]');
            button.disabled = true;
            if (feedback) feedback.textContent = 'Envoi en cours…';
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    body: new FormData(form),
                });
                const payload = await readJson(response);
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
