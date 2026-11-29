/**
 * GH-09 V2: global mixed operational sequencing (Manager).
 * - Task identity: order_id + task_type (PICKUP|DELIVERY)
 * - Optional driver filter (slot-preserving merge server-side)
 * - Group drag disabled while filtered
 */
import Sortable from 'sortablejs';

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function setStatus(root, text, isError = false) {
    const el = root.querySelector('[data-seq-status]');
    if (! el) {
        return;
    }
    el.textContent = text || '';
    el.classList.toggle('text-danger', Boolean(isError));
}

function collectGroups(root) {
    return Array.from(root.querySelectorAll('.gh-sequence-group[data-group-key]')).map((groupEl) => ({
        group_key: groupEl.dataset.groupKey,
        tasks: Array.from(groupEl.querySelectorAll(':scope [data-gh-sortable] > [data-sort-item]')).map((el) => ({
            order_id: Number(el.dataset.orderId),
            task_type: el.dataset.taskType,
        })).filter((t) => t.order_id > 0 && (t.task_type === 'PICKUP' || t.task_type === 'DELIVERY')),
    })).filter((g) => g.tasks.length > 0);
}

function renumber(root) {
    let n = 1;
    root.querySelectorAll('[data-sort-item] [data-sort-position]').forEach((badge) => {
        badge.textContent = String(n++);
    });
}

function endpointUrl(raw) {
    const url = String(raw || '').trim();
    if (! url || url === 'undefined' || url === 'null') {
        return '';
    }

    return url;
}

async function persist(root) {
    if (root.dataset.saving === '1') {
        root.dataset.needsSave = '1';

        return;
    }
    const applyUrl = endpointUrl(root.dataset.applyUrl);
    if (! applyUrl) {
        setStatus(root, root.dataset.errorMessage || 'Save failed', true);

        return;
    }
    root.dataset.saving = '1';
    root.dataset.needsSave = '0';
    setStatus(root, root.dataset.savingLabel || 'Saving…');

    const body = {
        expected_revision: Number(root.dataset.revision || 0),
        groups: collectGroups(root),
    };
    const filterDriver = root.dataset.filterDriver;
    if (filterDriver) {
        body.filter_driver_user_id = Number(filterDriver);
    }

    try {
        const response = await fetch(applyUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(body),
        });
        if (response.status === 409) {
            setStatus(root, root.dataset.staleMessage || 'Stale', true);
            window.setTimeout(() => window.location.reload(), 800);

            return;
        }
        if (! response.ok) {
            throw new Error(String(response.status));
        }
        const json = await response.json();
        root.dataset.revision = String(json.revision ?? Number(root.dataset.revision || 0) + 1);
        const undoBtn = root.parentElement?.querySelector('[data-gh-sequence-undo]')
            || document.querySelector('[data-gh-sequence-undo]');
        if (undoBtn) {
            undoBtn.disabled = ! json.undo_available;
        }
        setStatus(root, root.dataset.savedLabel || 'Saved');
        window.setTimeout(() => {
            if (root.querySelector('[data-seq-status]')?.textContent === (root.dataset.savedLabel || 'Saved')) {
                setStatus(root, '');
            }
        }, 1500);
    } catch (error) {
        setStatus(root, root.dataset.errorMessage || 'Save failed', true);
        window.setTimeout(() => window.location.reload(), 700);
    } finally {
        root.dataset.saving = '0';
        if (root.dataset.needsSave === '1') {
            persist(root);
        }
    }
}

async function undo(root) {
    if (root.dataset.saving === '1') {
        return;
    }
    const undoUrl = endpointUrl(root.dataset.undoUrl);
    if (! undoUrl) {
        setStatus(root, root.dataset.errorMessage || 'Save failed', true);

        return;
    }
    root.dataset.saving = '1';
    setStatus(root, root.dataset.savingLabel || 'Saving…');
    try {
        const response = await fetch(undoUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                expected_revision: Number(root.dataset.revision || 0),
            }),
        });
        if (response.status === 409) {
            setStatus(root, root.dataset.staleMessage || 'Stale', true);
            window.setTimeout(() => window.location.reload(), 800);

            return;
        }
        if (! response.ok) {
            throw new Error(String(response.status));
        }
        window.location.reload();
    } catch (error) {
        setStatus(root, root.dataset.errorMessage || 'Save failed', true);
        window.setTimeout(() => window.location.reload(), 700);
    } finally {
        root.dataset.saving = '0';
    }
}

function moveItem(item, direction) {
    const list = item.parentElement;
    if (! list) {
        return;
    }
    if (direction < 0 && item.previousElementSibling) {
        list.insertBefore(item, item.previousElementSibling);
    } else if (direction > 0 && item.nextElementSibling) {
        list.insertBefore(item.nextElementSibling, item);
    }
}

function bindGlobalRoot(root) {
    if (root.dataset.ready === '1') {
        return;
    }
    if (! endpointUrl(root.dataset.applyUrl) || ! endpointUrl(root.dataset.undoUrl)) {
        setStatus(root, root.dataset.errorMessage || 'Save failed', true);

        return;
    }
    root.dataset.ready = '1';
    const allowGroupDrag = root.dataset.groupDrag === '1';
    const groupsHost = root.querySelector('[data-gh-sequence-groups]');

    if (allowGroupDrag && groupsHost && groupsHost.dataset.groupSortableReady !== '1') {
        groupsHost.dataset.groupSortableReady = '1';
        Sortable.create(groupsHost, {
            animation: 160,
            handle: '[data-group-handle]',
            draggable: '[data-sort-group]',
            forceFallback: true,
            fallbackOnBody: true,
            delay: 120,
            delayOnTouchOnly: true,
            onEnd() {
                renumber(root);
                persist(root);
            },
        });
    }

    root.querySelectorAll('[data-gh-sortable]').forEach((list) => {
        if (list.dataset.sortableReady === '1') {
            return;
        }
        list.dataset.sortableReady = '1';
        Sortable.create(list, {
            animation: 160,
            handle: '[data-sort-handle]',
            draggable: '[data-sort-item]',
            forceFallback: true,
            fallbackOnBody: true,
            delay: 120,
            delayOnTouchOnly: true,
            group: { name: 'gh-ops-global-tasks', pull: true, put: true },
            onEnd() {
                root.querySelectorAll('[data-sort-group]').forEach((g) => {
                    if (! g.querySelector('[data-sort-item]')) {
                        g.remove();
                    }
                });
                renumber(root);
                persist(root);
            },
        });
    });

    root.querySelectorAll('[data-sort-up]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const item = btn.closest('[data-sort-item]');
            if (item) {
                moveItem(item, -1);
                renumber(root);
                persist(root);
            }
        });
    });
    root.querySelectorAll('[data-sort-down]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const item = btn.closest('[data-sort-item]');
            if (item) {
                moveItem(item, 1);
                renumber(root);
                persist(root);
            }
        });
    });

    const undoBtn = document.querySelector('[data-gh-sequence-undo]');
    if (undoBtn && undoBtn.dataset.bound !== '1') {
        undoBtn.dataset.bound = '1';
        undoBtn.addEventListener('click', (event) => {
            event.preventDefault();
            undo(root);
        });
    }

    renumber(root);
}

export function initRouteSequence() {
    document.querySelectorAll('[data-gh-sequence-root][data-gh-global-mixed]').forEach(bindGlobalRoot);

    // Legacy multi-lane roots (if any remain) — no-op when V2-only UI is used.
    document.querySelectorAll('[data-gh-sequence-root]:not([data-gh-global-mixed])').forEach((root) => {
        if (root.dataset.ready === '1') {
            return;
        }
        root.dataset.ready = '1';
    });
}
