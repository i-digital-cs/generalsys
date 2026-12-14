/**
 * GH-09 V2: global mixed operational sequencing (Manager).
 * - Task identity: order_id + task_type (PICKUP|DELIVERY)
 * - Optional driver filter (slot-preserving merge server-side)
 * - Group drag disabled while filtered
 */
import Sortable from 'sortablejs';
import {
    buildSequenceApplyPayload,
    sequenceApplyErrorMessage,
    sequencePayloadBlockReason,
} from './gh-route-sequence-payload.js';

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function setStatus(root, text, isError = false) {
    const el = root.querySelector('[data-seq-status]');
    if (! el) {
        return;
    }
    el.textContent = text || '';
    el.classList.toggle('text-danger', Boolean(isError));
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

    const body = buildSequenceApplyPayload(root);
    const block = sequencePayloadBlockReason(root, body);
    if (block) {
        const message = block === 'pending'
            ? (root.dataset.pendingPlaceMessage || root.dataset.errorMessage || 'Place pending tasks first')
            : (root.dataset.emptySaveMessage || root.dataset.errorMessage || 'Nothing to save');
        setStatus(root, message, true);

        return;
    }

    root.dataset.saving = '1';
    root.dataset.needsSave = '0';
    setStatus(root, root.dataset.savingLabel || 'Saving…');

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
            let errorPayload = null;
            try {
                errorPayload = await response.json();
            } catch (parseError) {
                errorPayload = null;
            }
            setStatus(
                root,
                sequenceApplyErrorMessage(errorPayload, root.dataset.errorMessage || 'Save failed'),
                true,
            );

            return;
        }
        const json = await response.json();
        root.dataset.revision = String(json.revision ?? Number(root.dataset.revision || 0) + 1);
        clearPersistedPending(root, body.arranged_pending_keys || []);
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
    } finally {
        root.dataset.saving = '0';
    }
}

function clearPersistedPending(root, arrangedKeys) {
    const keys = new Set((arrangedKeys || []).map((key) => String(key)));
    if (keys.size === 0) {
        return;
    }
    root.querySelectorAll('[data-sort-item][data-pending="1"]').forEach((item) => {
        if (! keys.has(String(item.dataset.taskKey || ''))) {
            return;
        }
        item.removeAttribute('data-pending');
        item.classList.remove('is-pending-arrangement');
        item.querySelectorAll('.is-pending-arrangement').forEach((el) => el.classList.remove('is-pending-arrangement'));
        item.querySelector('[data-pending-place]')?.remove();
        item.querySelector('.gh-pending-arrangement-badge')?.remove();
        item.querySelector('.badge.text-bg-warning')?.remove();
    });
    const tray = root.querySelector('[data-gh-pending-tray]');
    if (tray && tray.querySelectorAll('[data-sort-item]').length === 0) {
        tray.remove();
    }
}

export function placePendingTask(root, item, atStart = false) {
    const groupKey = String(item?.dataset.groupKey || '').trim();
    if (! groupKey) {
        return false;
    }
    const list = root.querySelector(`.gh-sequence-group[data-group-key="${groupKey}"] [data-gh-sortable]`);
    if (! list) {
        return false;
    }
    list.querySelector('.gh-sequence-drop-hint')?.remove();
    if (atStart && list.querySelector(':scope > [data-sort-item]')) {
        list.insertBefore(item, list.querySelector(':scope > [data-sort-item]'));
    } else {
        list.appendChild(item);
    }

    return true;
}

export function commitSequenceMove(root) {
    root.querySelectorAll('[data-gh-sequence-drop]').forEach((list) => {
        if (list.querySelector(':scope > [data-sort-item]')) {
            list.querySelector('.gh-sequence-drop-hint')?.remove();
        }
    });
    root.querySelectorAll('[data-sort-group]').forEach((group) => {
        if (! group.querySelector('[data-sort-item]')) {
            group.remove();
        }
    });
    renumber(root);
    persist(root);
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
        const pendingTray = Boolean(list.closest('[data-gh-pending-tray]'));
        Sortable.create(list, {
            animation: 160,
            handle: '[data-sort-handle]',
            draggable: '[data-sort-item]',
            forceFallback: true,
            fallbackOnBody: true,
            delay: 120,
            delayOnTouchOnly: true,
            group: { name: 'gh-ops-global-tasks', pull: true, put: ! pendingTray },
            onAdd() {
                list.querySelector('.gh-sequence-drop-hint')?.remove();
            },
            onEnd() {
                commitSequenceMove(root);
            },
        });
    });

    root.querySelectorAll('[data-pending-place]').forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.preventDefault();
            const item = btn.closest('[data-sort-item]');
            if (item && placePendingTask(root, item)) {
                commitSequenceMove(root);
            }
        });
    });
    root.querySelectorAll('[data-sort-up]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const item = btn.closest('[data-sort-item]');
            if (! item) {
                return;
            }
            if (item.dataset.pending === '1' && placePendingTask(root, item, true)) {
                commitSequenceMove(root);

                return;
            }
            moveItem(item, -1);
            renumber(root);
            persist(root);
        });
    });
    root.querySelectorAll('[data-sort-down]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const item = btn.closest('[data-sort-item]');
            if (! item) {
                return;
            }
            if (item.dataset.pending === '1' && placePendingTask(root, item, false)) {
                commitSequenceMove(root);

                return;
            }
            moveItem(item, 1);
            renumber(root);
            persist(root);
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
