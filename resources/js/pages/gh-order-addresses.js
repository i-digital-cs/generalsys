/**
 * GH-07 — order-create address cards + AJAX add reusable address.
 */
(() => {
    const root = document.querySelector('[data-gh-order-addresses]');
    if (! root) {
        return;
    }

    const storeUrl = root.dataset.storeUrl || '';
    const hasCustomer = root.dataset.hasCustomer === '1';
    const hidden = root.querySelector('#gh_order_address_id');
    const cardsWrap = root.querySelector('[data-gh-address-cards]');
    const newPanel = root.querySelector('[data-gh-address-new]');
    const toggleBtn = root.querySelector('[data-gh-address-add-toggle]');
    const saveBtn = root.querySelector('[data-gh-address-save]');
    const cancelBtn = root.querySelector('[data-gh-address-cancel]');
    const errorBox = root.querySelector('[data-gh-address-error]');
    const emptyEl = root.querySelector('[data-gh-address-empty]');
    let labels = {};
    try {
        labels = JSON.parse(root.dataset.i18n || '{}');
    } catch (e) {
        labels = {};
    }

    let seq = 0;
    let controller = null;

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const setSelected = (id) => {
        if (hidden) {
            hidden.value = id ? String(id) : '';
        }
        root.querySelectorAll('[data-gh-address-radio]').forEach((radio) => {
            const on = String(radio.value) === String(id);
            radio.checked = on;
            const card = radio.closest('.gh-address-card');
            if (card) {
                card.classList.toggle('is-selected', on);
            }
        });
    };

    const showNew = (open) => {
        if (! newPanel || ! hasCustomer) {
            return;
        }
        newPanel.classList.toggle('d-none', ! open);
    };

    const setError = (text) => {
        if (! errorBox) {
            return;
        }
        errorBox.textContent = text || '';
        errorBox.classList.toggle('d-none', ! text);
    };

    const cardHtml = (card, selectedId) => {
        const disabled = ! card.serviceable;
        const selected = String(selectedId) === String(card.id);
        const badges = [];
        if (card.is_default) {
            badges.push(`<span class="badge text-bg-primary">${escapeHtml(labels.default || '')}</span>`);
        }
        if (disabled) {
            badges.push(`<span class="badge text-bg-warning">${escapeHtml(labels.unserviceable || '')}</span>`);
        }
        if (card.has_location) {
            badges.push(`<span class="badge text-bg-success">${escapeHtml(labels.location_saved || '')}</span>`);
        } else {
            badges.push(`<span class="badge text-bg-secondary">${escapeHtml(labels.location_missing || '')}</span>`);
        }

        return `<div class="col-12 col-md-6">
            <label class="gh-address-card ${selected ? 'is-selected' : ''} ${disabled ? 'is-disabled' : ''}">
                <input type="radio" class="form-check-input mt-1" name="address_id_radio"
                       value="${escapeHtml(card.id)}"
                       ${selected ? 'checked' : ''}
                       ${disabled ? 'disabled' : ''}
                       data-gh-address-radio>
                <span class="gh-address-card__body">
                    <span class="d-flex flex-wrap align-items-center gap-2">
                        <span class="hp-value">${escapeHtml(card.label)}</span>
                        ${badges.join('')}
                    </span>
                    ${card.geo_path ? `<span class="small text-body-secondary d-block">${escapeHtml(card.geo_path)}</span>` : ''}
                    <span class="small text-break d-block">${escapeHtml(card.full_address || '')}</span>
                </span>
            </label>
        </div>`;
    };

    const renderCards = (addresses, preferredId) => {
        if (! cardsWrap) {
            return;
        }
        if (! addresses.length) {
            cardsWrap.innerHTML = `<div class="col-12"><p class="small text-body-secondary mb-0" data-gh-address-empty>${escapeHtml(labels.empty || '')}</p></div>`;
            setSelected('');
            showNew(true);

            return;
        }
        cardsWrap.innerHTML = addresses.map((card) => cardHtml(card, preferredId)).join('');
        setSelected(preferredId || '');
        if (emptyEl) {
            emptyEl.remove();
        }
    };

    root.addEventListener('change', (event) => {
        const radio = event.target.closest('[data-gh-address-radio]');
        if (! radio || radio.disabled) {
            return;
        }
        setSelected(radio.value);
        // Choosing a saved address closes the add panel (customer path).
        if (hasCustomer) {
            showNew(false);
            setError('');
        }
    });

    toggleBtn?.addEventListener('click', () => {
        showNew(true);
        setError('');
        root.querySelector('#new_address_label')?.focus();
    });

    cancelBtn?.addEventListener('click', () => {
        showNew(false);
        setError('');
    });

    saveBtn?.addEventListener('click', () => {
        if (! hasCustomer || ! storeUrl) {
            return;
        }
        const label = (root.querySelector('[data-field="label"]')?.value || '').trim();
        const zoneId = root.querySelector('#new_address_zone')?.value || '';
        const fullAddress = (root.querySelector('[data-field="full_address"]')?.value || '').trim();
        const isDefault = !! root.querySelector('[data-field="is_default"]')?.checked;
        const picker = root.querySelector('[data-gh-location-picker]');
        const latitude = (picker?.querySelector('[data-gh-loc-lat]')?.value || '').trim();
        const longitude = (picker?.querySelector('[data-gh-loc-lng]')?.value || '').trim();

        if (! label || ! zoneId || ! fullAddress) {
            setError(labels.save_error || '');

            return;
        }

        const mySeq = ++seq;
        if (controller) {
            controller.abort();
        }
        controller = new AbortController();
        setError('');
        if (saveBtn) {
            saveBtn.disabled = true;
            saveBtn.textContent = labels.saving || saveBtn.textContent;
        }

        const body = new FormData();
        body.append('label', label);
        body.append('zone_id', zoneId);
        body.append('full_address', fullAddress);
        if (isDefault) {
            body.append('is_default', '1');
        }
        if (latitude !== '' && longitude !== '') {
            body.append('latitude', latitude);
            body.append('longitude', longitude);
        }

        fetch(storeUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf(),
            },
            credentials: 'same-origin',
            signal: controller.signal,
            body,
        })
            .then(async (res) => {
                const payload = await res.json().catch(() => ({}));
                if (! res.ok) {
                    const first = payload?.errors
                        ? Object.values(payload.errors).flat()[0]
                        : (payload?.message || labels.save_error || '');
                    throw new Error(first || labels.save_error || '');
                }

                return payload;
            })
            .then((payload) => {
                if (mySeq !== seq) {
                    return;
                }
                const addresses = Array.isArray(payload.addresses) ? payload.addresses : [];
                const preferred = payload.data?.id || payload.preferred_address_id || '';
                renderCards(addresses, preferred);
                showNew(false);
                // Clear add form.
                const labelInput = root.querySelector('[data-field="label"]');
                const fullInput = root.querySelector('[data-field="full_address"]');
                const zoneSelect = root.querySelector('#new_address_zone');
                const defaultCb = root.querySelector('[data-field="is_default"]');
                if (labelInput) {
                    labelInput.value = '';
                }
                if (fullInput) {
                    fullInput.value = '';
                }
                if (zoneSelect) {
                    zoneSelect.value = '';
                }
                if (defaultCb) {
                    defaultCb.checked = false;
                }
                const clearBtn = picker?.querySelector('[data-gh-loc-clear]');
                clearBtn?.click();
            })
            .catch((err) => {
                if (err && err.name === 'AbortError') {
                    return;
                }
                if (mySeq !== seq) {
                    return;
                }
                setError(err?.message || labels.save_error || '');
            })
            .finally(() => {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = saveBtn.dataset.originalLabel || saveBtn.textContent;
                }
            });
    });

    if (saveBtn) {
        saveBtn.dataset.originalLabel = saveBtn.textContent;
    }
})();
