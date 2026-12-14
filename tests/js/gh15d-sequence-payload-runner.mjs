import fs from 'node:fs';
import { JSDOM } from 'jsdom';
import {
    buildSequenceApplyPayload,
    sequencePayloadBlockReason,
} from '../../resources/js/pages/gh-route-sequence-payload.js';

const htmlPath = process.argv[2];
const action = process.argv[3] || 'collect';
if (! htmlPath) {
    console.error('html path required');
    process.exit(1);
}

const html = fs.readFileSync(htmlPath, 'utf8');
const document = new JSDOM(html).window.document;
const root = document.querySelector('[data-gh-sequence-root]');
if (! root) {
    console.error('sequence root missing');
    process.exit(1);
}

function firstGroupList() {
    return root.querySelector('.gh-sequence-group[data-group-key] [data-gh-sortable]');
}

if (action === 'move-pending-into-group') {
    const pending = root.querySelector('[data-gh-pending-tray] [data-sort-item][data-pending="1"]');
    const list = firstGroupList();
    if (! pending || ! list) {
        console.error('pending item or group list missing');
        process.exit(1);
    }
    list.appendChild(pending);
} else if (action === 'move-down') {
    const list = firstGroupList();
    const items = list ? Array.from(list.querySelectorAll(':scope > [data-sort-item]')) : [];
    if (items.length < 2) {
        console.error('need two arranged tasks to move down');
        process.exit(1);
    }
    list.insertBefore(items[1], items[0]);
} else if (action === 'drag-reorder') {
    const list = firstGroupList();
    const items = list ? Array.from(list.querySelectorAll(':scope > [data-sort-item]')) : [];
    if (items.length < 2) {
        console.error('need two arranged tasks to drag');
        process.exit(1);
    }
    list.appendChild(items[0]);
} else if (action !== 'collect') {
    console.error('unknown action '+action);
    process.exit(1);
}

const payload = buildSequenceApplyPayload(root);
const result = {
    payload,
    block: sequencePayloadBlockReason(root, payload),
    pending_in_tray: root.querySelectorAll('[data-gh-pending-tray] [data-sort-item]').length,
    pending_styled: root.querySelectorAll('.is-pending-arrangement, [data-pending="1"]').length,
};

process.stdout.write(JSON.stringify(result));
