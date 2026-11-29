/**
 * GH-06/07/12/13 — live customer browse + search; selecting a row loads order-create.
 * Empty query returns first page of ACTIVE customers; type filter All / B2C / B2B.
 */
(() => {
    const root = document.querySelector('[data-gh-customer-selector]');
    if (! root) {
        return;
    }

    const searchUrl = root.dataset.searchUrl || '';
    const createUrl = root.dataset.createUrl || '';
    const autoload = root.dataset.autoload === '1';
    const input = root.querySelector('#gh_customer_selector_q');
    const panel = root.querySelector('[data-gh-customer-selector-panel]');
    const results = root.querySelector('#gh_customer_selector_results');
    const status = root.querySelector('[data-gh-customer-selector-status]');
    const filterHost = root.querySelector('[data-gh-customer-type-filters]');
    let labels = {};
    try {
        labels = JSON.parse(root.dataset.i18n || '{}');
    } catch (e) {
        labels = {};
    }

    if (! searchUrl || ! input || ! results || ! panel) {
        return;
    }

    let timer = null;
    let seq = 0;
    let controller = null;
    let typeFilter = 'all';
    let highlightIndex = -1;

    const setExpanded = (open) => {
        input.setAttribute('aria-expanded', open ? 'true' : 'false');
        panel.classList.toggle('d-none', ! open);
        if (! open) {
            highlightIndex = -1;
        }
    };

    const setStatus = (text, visible) => {
        if (! status) {
            return;
        }
        status.textContent = text || '';
        status.classList.toggle('d-none', ! visible);
    };

    const typeLabel = (type) => {
        if (type === 'B2B') {
            return labels.type_b2b || 'Company';
        }

        return labels.type_b2c || 'Individual';
    };

    const typeBadgeClass = (type) => (type === 'B2B' ? 'text-bg-info' : 'text-bg-success');

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const optionButtons = () => Array.from(results.querySelectorAll('[data-id]'));

    const syncHighlight = () => {
        const buttons = optionButtons();
        buttons.forEach((btn, i) => {
            btn.classList.toggle('active', i === highlightIndex);
            if (i === highlightIndex) {
                btn.setAttribute('aria-selected', 'true');
                btn.scrollIntoView({ block: 'nearest' });
            } else {
                btn.removeAttribute('aria-selected');
            }
        });
    };

    const renderRows = (rows) => {
        if (! rows.length) {
            results.innerHTML = '';
            setExpanded(true);
            setStatus(labels.empty || '', true);
            highlightIndex = -1;

            return;
        }

        setStatus('', false);
        results.innerHTML = rows.map((row) => {
            const addressBits = [];
            if (row.address_label) {
                addressBits.push(row.address_label);
            }
            if (row.address_text) {
                addressBits.push(row.address_text);
            }
            const addressLine = addressBits.join(' — ');
            const countLabel = (labels.addresses || ':count').replace(':count', String(row.address_count ?? 0));
            const phoneLine = row.phone
                ? escapeHtml(row.phone)
                : escapeHtml(labels.no_phone || '');

            return `<button type="button" class="list-group-item list-group-item-action py-2"
                role="option"
                data-id="${escapeHtml(row.id)}"
                data-type="${escapeHtml(row.type)}"
                data-label="${escapeHtml(row.name)}${row.phone ? ` · ${escapeHtml(row.phone)}` : ''}">
                <div class="d-flex justify-content-between gap-2 align-items-start">
                    <span class="hp-value">${escapeHtml(row.name)}</span>
                    <span class="badge ${typeBadgeClass(row.type)}">${escapeHtml(typeLabel(row.type))}</span>
                </div>
                <div class="small text-body-secondary num-ltr">${phoneLine}</div>
                ${addressLine ? `<div class="small text-body-secondary text-break">${escapeHtml(addressLine)}</div>` : ''}
                <div class="small text-body-secondary">${escapeHtml(countLabel)}</div>
            </button>`;
        }).join('');
        highlightIndex = -1;
        setExpanded(true);
    };

    const selectRow = (btn) => {
        const id = btn.dataset.id || '';
        input.value = btn.dataset.label || '';
        setExpanded(false);
        setStatus('', false);
        if (autoload && createUrl && id) {
            const url = new URL(createUrl, window.location.origin);
            url.searchParams.set('customer_id', id);
            window.location.assign(url.toString());
        }
    };

    const runSearch = (q, { immediate } = {}) => {
        const term = String(q || '').trim();
        const mySeq = ++seq;
        if (controller) {
            controller.abort();
        }
        controller = new AbortController();
        setStatus(labels.loading || '', true);

        const params = new URLSearchParams({ limit: '25' });
        if (term !== '') {
            params.set('q', term);
        }
        if (typeFilter && typeFilter !== 'all') {
            params.set('type', typeFilter);
        }

        const execute = () => {
            fetch(`${searchUrl}?${params}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((res) => {
                    if (! res.ok) {
                        throw new Error('search failed');
                    }

                    return res.json();
                })
                .then((payload) => {
                    if (mySeq !== seq) {
                        return;
                    }
                    renderRows(Array.isArray(payload.data) ? payload.data : []);
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') {
                        return;
                    }
                    if (mySeq !== seq) {
                        return;
                    }
                    results.innerHTML = '';
                    setExpanded(true);
                    setStatus(labels.empty || '', true);
                });
        };

        if (immediate) {
            window.clearTimeout(timer);
            execute();
        } else {
            window.clearTimeout(timer);
            timer = window.setTimeout(execute, 300);
        }
    };

    const openBrowse = () => {
        runSearch(input.value, { immediate: true });
    };

    const setTypeFilter = (next) => {
        typeFilter = next || 'all';
        filterHost?.querySelectorAll('[data-gh-customer-type]').forEach((btn) => {
            const active = btn.dataset.ghCustomerType === typeFilter;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        runSearch(input.value, { immediate: true });
    };

    input.addEventListener('input', () => {
        runSearch(input.value, { immediate: false });
    });

    input.addEventListener('focus', () => {
        openBrowse();
    });

    input.addEventListener('click', () => {
        if (panel.classList.contains('d-none')) {
            openBrowse();
        }
    });

    input.addEventListener('keydown', (event) => {
        const buttons = optionButtons();
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (panel.classList.contains('d-none') || buttons.length === 0) {
                openBrowse();

                return;
            }
            highlightIndex = Math.min(buttons.length - 1, highlightIndex + 1);
            syncHighlight();
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (buttons.length === 0) {
                return;
            }
            highlightIndex = Math.max(0, highlightIndex - 1);
            syncHighlight();
        } else if (event.key === 'Enter') {
            if (highlightIndex >= 0 && buttons[highlightIndex]) {
                event.preventDefault();
                selectRow(buttons[highlightIndex]);
            }
        } else if (event.key === 'Escape') {
            setExpanded(false);
        }
    });

    results.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-id]');
        if (btn) {
            selectRow(btn);
        }
    });

    filterHost?.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-gh-customer-type]');
        if (! btn) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        setTypeFilter(btn.dataset.ghCustomerType || 'all');
        input.focus();
    });

    document.addEventListener('click', (event) => {
        if (! root.contains(event.target)) {
            setExpanded(false);
        }
    });
})();
