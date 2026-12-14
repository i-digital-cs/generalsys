/**
 * GH-09 V2 sequence save payload builder.
 * Reads the live sequence DOM and emits the backend apply contract.
 */

export function collectSequenceGroups(root) {
    return Array.from(root.querySelectorAll('.gh-sequence-group[data-group-key]')).map((groupEl) => {
        const list = groupEl.querySelector('[data-gh-sortable]');
        const items = list ? Array.from(list.querySelectorAll(':scope > [data-sort-item]')) : [];

        return {
            group_key: String(groupEl.dataset.groupKey || ''),
            tasks: items.map((el) => ({
                order_id: Number(el.dataset.orderId),
                task_type: String(el.dataset.taskType || ''),
            })).filter((task) => task.order_id > 0 && (task.task_type === 'PICKUP' || task.task_type === 'DELIVERY')),
        };
    }).filter((group) => group.group_key !== '' && group.tasks.length > 0);
}

export function collectArrangedPendingKeys(root) {
    return Array.from(root.querySelectorAll('.gh-sequence-groups [data-sort-item][data-pending="1"]'))
        .map((el) => String(el.dataset.taskKey || ''))
        .filter((key) => key !== '');
}

export function buildSequenceApplyPayload(root) {
    const body = {
        expected_revision: Number(root.dataset.revision || 0),
        groups: collectSequenceGroups(root),
        arranged_pending_keys: collectArrangedPendingKeys(root),
    };
    const filterDriver = String(root.dataset.filterDriver || '').trim();
    if (filterDriver) {
        body.filter_driver_user_id = Number(filterDriver);
    }

    return body;
}

/**
 * Empty groups fail Laravel `required` ("حقل groups مطلوب.").
 * Do not POST those payloads.
 *
 * @returns {'pending'|'empty'|null}
 */
export function sequencePayloadBlockReason(root, payload) {
    if (Array.isArray(payload?.groups) && payload.groups.length > 0) {
        return null;
    }
    const pendingCount = root.querySelectorAll('[data-gh-pending-tray] [data-sort-item]').length;

    return pendingCount > 0 ? 'pending' : 'empty';
}

export function sequenceApplyErrorMessage(payload, fallback) {
    const grouped = payload?.errors?.groups;
    if (Array.isArray(grouped) && grouped[0]) {
        return String(grouped[0]);
    }
    if (payload?.message) {
        return String(payload.message);
    }

    return fallback;
}
