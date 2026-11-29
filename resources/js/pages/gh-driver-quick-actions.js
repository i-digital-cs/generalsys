/**
 * GH-11 — Driver quick pickup/delivery confirm modals (board CTAs).
 * Reuses existing confirm endpoints; payment collection only for unpaid issued invoices.
 */
import * as bootstrap from 'bootstrap';

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function moneyLabel(amount, currency = 'AED') {
    if (amount === null || amount === undefined || amount === '') {
        return '—';
    }

    return `${currency} ${amount}`;
}

function setHidden(el, hidden) {
    if (! el) {
        return;
    }
    el.classList.toggle('d-none', !! hidden);
}

function clearFieldErrors(root) {
    root.querySelectorAll('[data-gh-quick-field-error]').forEach((node) => {
        node.textContent = '';
        node.classList.add('d-none');
    });
}

function showFieldErrors(root, errors) {
    clearFieldErrors(root);
    Object.entries(errors || {}).forEach(([field, messages]) => {
        const node = root.querySelector(`[data-gh-quick-field-error="${field}"]`);
        if (! node) {
            return;
        }
        node.textContent = Array.isArray(messages) ? messages[0] : String(messages);
        node.classList.remove('d-none');
    });
}

function syncCashVisibility(form) {
    const wrap = form.querySelector('[data-gh-quick-cash-wrap]');
    const amount = form.querySelector('#gh-quick-cash-amount');
    const cash = form.querySelector('input[name="payment_method"][value="CASH"]');
    const on = !!(cash && cash.checked);
    setHidden(wrap, ! on);
    if (amount) {
        amount.required = on;
        if (! on) {
            amount.removeAttribute('required');
        }
    }
}

function adjustTabCount(tabKey, delta) {
    if (! tabKey || ! delta) {
        return;
    }
    const countEl = document.querySelector(`[data-gh-tab-count="${tabKey}"]`);
    if (! countEl) {
        return;
    }
    const current = Number.parseInt(countEl.textContent || '0', 10);
    if (Number.isNaN(current)) {
        return;
    }
    countEl.textContent = String(Math.max(0, current + delta));
}

/**
 * Pickup leaves pickup → working; delivery leaves delivery → complete.
 * Active tab is always decremented; destination incremented when present.
 */
function syncBoardTabCountsAfterConfirm(taskType) {
    const active = document.querySelector('.gh-board-tab.is-active[data-gh-tab-key]');
    const activeKey = active?.getAttribute('data-gh-tab-key') || '';
    if (activeKey) {
        adjustTabCount(activeKey, -1);
    }

    const destKey = taskType === 'delivery' ? 'complete' : 'working';
    if (destKey !== activeKey) {
        adjustTabCount(destKey, 1);
    }
}

export function initGhDriverQuickActions() {
    const modalEl = document.querySelector('[data-gh-quick-modal]');
    if (! modalEl || modalEl.dataset.ready === '1') {
        return;
    }
    modalEl.dataset.ready = '1';

    const form = modalEl.querySelector('[data-gh-quick-form]');
    const submitBtn = modalEl.querySelector('[data-gh-quick-submit]');
    const submitLabel = modalEl.querySelector('[data-gh-quick-submit-label]');
    const submitLoading = modalEl.querySelector('[data-gh-quick-submit-loading]');
    const errorBox = modalEl.querySelector('[data-gh-quick-error]');
    const unavailableBox = modalEl.querySelector('[data-gh-quick-unavailable]');
    const paymentBox = modalEl.querySelector('[data-gh-quick-payment]');
    const alreadyPaidBox = modalEl.querySelector('[data-gh-quick-already-paid]');
    const pendingHint = modalEl.querySelector('[data-gh-quick-pending-hint]');
    const detailLink = modalEl.querySelector('[data-gh-quick-detail]');
    const titleEl = modalEl.querySelector('[data-gh-quick-title]');
    const expectedRemainingInput = form?.querySelector('[data-gh-quick-expected-remaining]');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

    let activeCardItem = null;
    let confirmUrl = '';
    let taskType = 'pickup';
    let busy = false;
    let reviewedRemainingDue = null;

    const rootBoard = document.querySelector('.gh-order-board');
    const i18n = {
        titlePickup: rootBoard?.dataset.quickTitlePickup || 'Confirm pickup',
        titleDelivery: rootBoard?.dataset.quickTitleDelivery || 'Confirm delivery',
        loadFailed: rootBoard?.dataset.quickLoadFailed || 'Could not load task details.',
        genericError: rootBoard?.dataset.quickGenericError || 'Could not confirm.',
        pendingHint: rootBoard?.dataset.quickPendingHint || '',
    };

    form?.querySelectorAll('input[name="payment_method"]').forEach((el) => {
        el.addEventListener('change', () => syncCashVisibility(form));
    });

    function setBusy(next) {
        busy = next;
        if (submitBtn) {
            submitBtn.disabled = next;
        }
        setHidden(submitLabel, next);
        setHidden(submitLoading, ! next);
    }

    function resetUi() {
        clearFieldErrors(modalEl);
        setHidden(errorBox, true);
        setHidden(unavailableBox, true);
        setHidden(paymentBox, true);
        setHidden(alreadyPaidBox, true);
        setHidden(pendingHint, true);
        reviewedRemainingDue = null;
        if (expectedRemainingInput) {
            expectedRemainingInput.value = '';
        }
        if (form) {
            form.reset();
        }
        syncCashVisibility(form);
        setBusy(false);
    }

    async function openFromButton(button) {
        resetUi();
        activeCardItem = button.closest('.gh-board-area-item') || button.closest('[data-gh-order-card]')?.closest('.gh-board-area-item');
        taskType = button.dataset.taskType || 'pickup';
        confirmUrl = button.dataset.confirmUrl || '';
        const contextUrl = button.dataset.contextUrl || '';
        const detailUrl = button.dataset.detailUrl || '#';

        if (titleEl) {
            titleEl.textContent = taskType === 'delivery' ? i18n.titleDelivery : i18n.titlePickup;
        }
        modalEl.querySelector('[data-gh-quick-reference]').textContent = button.dataset.reference || '—';
        modalEl.querySelector('[data-gh-quick-customer]').textContent = button.dataset.customer || '—';
        modalEl.querySelector('[data-gh-quick-time]').textContent = '…';
        if (detailLink) {
            detailLink.href = detailUrl;
        }

        modal.show();
        setBusy(true);

        try {
            const res = await fetch(contextUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            if (! res.ok) {
                throw new Error(String(res.status));
            }
            const data = await res.json();
            applyContext(data);
        } catch {
            setHidden(errorBox, false);
            if (errorBox) {
                errorBox.textContent = i18n.loadFailed;
            }
            if (submitBtn) {
                submitBtn.disabled = true;
            }
        } finally {
            setBusy(false);
            if (submitBtn && unavailableBox && ! unavailableBox.classList.contains('d-none')) {
                submitBtn.disabled = true;
            }
        }
    }

    function applyContext(data) {
        modalEl.querySelector('[data-gh-quick-reference]').textContent = data.reference || '—';
        modalEl.querySelector('[data-gh-quick-customer]').textContent = data.customer_name || '—';
        modalEl.querySelector('[data-gh-quick-time]').textContent = data.confirm_time_label || '—';
        confirmUrl = data.confirm_url || confirmUrl;
        if (detailLink && data.detail_url) {
            detailLink.href = data.detail_url;
        }

        if (! data.can_confirm) {
            setHidden(unavailableBox, false);
            if (unavailableBox) {
                unavailableBox.textContent = data.unavailable_notice || i18n.genericError;
            }
            if (submitBtn) {
                submitBtn.disabled = true;
            }

            return;
        }

        const showPay = !! data.show_payment_collection;
        setHidden(paymentBox, ! showPay);
        setHidden(alreadyPaidBox, ! data.already_paid);

        if (showPay) {
            reviewedRemainingDue = data.remaining_due != null ? String(data.remaining_due) : null;
            if (expectedRemainingInput && reviewedRemainingDue != null) {
                expectedRemainingInput.value = reviewedRemainingDue;
            }
            modalEl.querySelector('[data-gh-quick-remaining]').textContent = moneyLabel(
                data.remaining_due,
                data.currency || 'AED',
            );
            const cashInput = form.querySelector('#gh-quick-cash-amount');
            if (cashInput && data.remaining_due != null) {
                cashInput.value = data.remaining_due;
            }
            const cashRadio = form.querySelector('#gh-quick-pay-cash');
            if (cashRadio) {
                cashRadio.checked = true;
            }
            form.querySelectorAll('input[name="payment_method"]').forEach((el) => {
                el.required = true;
            });
            syncCashVisibility(form);

            const pending = Number.parseFloat(data.pending_total || '0');
            if (pendingHint && pending > 0) {
                pendingHint.textContent = i18n.pendingHint;
                setHidden(pendingHint, false);
            }
        } else {
            reviewedRemainingDue = null;
            if (expectedRemainingInput) {
                expectedRemainingInput.value = '';
            }
            form.querySelectorAll('input[name="payment_method"]').forEach((el) => {
                el.required = false;
                el.checked = false;
            });
            const cashInput = form.querySelector('#gh-quick-cash-amount');
            if (cashInput) {
                cashInput.required = false;
                cashInput.value = '';
            }
        }
    }

    function removeCardFromBoard(orderId) {
        const selector = `[data-order-id="${orderId}"]`;
        const card = document.querySelector(`article.gh-order-card${selector}, article[data-gh-order-card]${selector}`);
        const item = card?.closest('.gh-board-area-item') || activeCardItem;
        const area = item?.closest('.gh-board-area');
        item?.remove();
        if (area) {
            const countEl = area.querySelector('.gh-board-area-count');
            const remainingCards = area.querySelectorAll('.gh-board-area-item').length;
            if (countEl) {
                countEl.textContent = String(remainingCards);
            }
            if (remainingCards === 0) {
                area.remove();
            }
        }
    }

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || ! confirmUrl) {
            return;
        }
        setBusy(true);
        setHidden(errorBox, true);
        clearFieldErrors(modalEl);

        const body = new FormData(form);
        // Server-now timestamp — do not send editable occurred_at from quick modal.
        body.delete('occurred_at');
        if (! paymentBox || paymentBox.classList.contains('d-none')) {
            body.delete('payment_method');
            body.delete('cash_collected_amount');
            body.delete('expected_remaining_due');
        } else {
            const method = form.querySelector('input[name="payment_method"]:checked')?.value;
            if (method !== 'CASH') {
                body.delete('cash_collected_amount');
            }
            if (reviewedRemainingDue != null && expectedRemainingInput) {
                expectedRemainingInput.value = reviewedRemainingDue;
                body.set('expected_remaining_due', reviewedRemainingDue);
            }
        }

        try {
            const res = await fetch(confirmUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                credentials: 'same-origin',
                body,
            });

            if (res.status === 422) {
                const payload = await res.json();
                showFieldErrors(modalEl, payload.errors || {});
                setHidden(errorBox, false);
                if (errorBox) {
                    const stale = payload.errors?.expected_remaining_due?.[0];
                    errorBox.textContent = stale || payload.message || i18n.genericError;
                }
                setBusy(false);

                return;
            }

            if (! res.ok) {
                throw new Error(String(res.status));
            }

            const payload = await res.json();
            removeCardFromBoard(payload.order_id);
            syncBoardTabCountsAfterConfirm(payload.task_type || taskType);
            modal.hide();

            const toastHost = document.querySelector('[data-gh-quick-toast-host]');
            if (toastHost && payload.message) {
                toastHost.textContent = payload.message;
                toastHost.classList.remove('d-none');
                window.setTimeout(() => toastHost.classList.add('d-none'), 4000);
            }
        } catch {
            setHidden(errorBox, false);
            if (errorBox) {
                errorBox.textContent = i18n.genericError;
            }
            setBusy(false);
        }
    });

    document.querySelectorAll('[data-gh-quick-action]').forEach((button) => {
        if (button.dataset.quickBound === '1') {
            return;
        }
        button.dataset.quickBound = '1';
        button.addEventListener('click', (event) => {
            event.preventDefault();
            openFromButton(button);
        });
    });
}
