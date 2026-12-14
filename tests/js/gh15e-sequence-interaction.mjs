import fs from 'node:fs';
import { JSDOM } from 'jsdom';

const htmlPath = process.argv[2];
const action = process.argv[3] || 'place-first';
const responseMode = process.argv[4] || 'ok';
if (! htmlPath) {
    console.error('html path required');
    process.exit(1);
}

const html = fs.readFileSync(htmlPath, 'utf8');
const dom = new JSDOM(html, { url: 'https://generalsys.idigital-cs.com/service/gh/orders?tab=daily&mode=sequence' });
globalThis.window = dom.window;
globalThis.self = dom.window;
globalThis.document = dom.window.document;
globalThis.navigator = dom.window.navigator;
globalThis.HTMLElement = dom.window.HTMLElement;
globalThis.Node = dom.window.Node;
globalThis.CustomEvent = dom.window.CustomEvent;
globalThis.getComputedStyle = dom.window.getComputedStyle.bind(dom.window);

const requests = [];
globalThis.fetch = async (url, options = {}) => {
    const body = options.body ? JSON.parse(options.body) : null;
    requests.push({ url: String(url), method: options.method || 'GET', body });
    if (responseMode === 'stale') {
        return {
            ok: false,
            status: 409,
            json: async () => ({ message: 'stale' }),
        };
    }
    if (responseMode === 'fail') {
        return {
            ok: false,
            status: 422,
            json: async () => ({ message: 'save failed', errors: { groups: ['save failed'] } }),
        };
    }

    return {
        ok: true,
        status: 200,
        json: async () => ({ ok: true, revision: 1, undo_available: true }),
    };
};

const { initRouteSequence, commitSequenceMove } = await import('../../resources/js/pages/gh-route-sequence.js');
initRouteSequence();

const root = document.querySelector('[data-gh-sequence-root]');
if (! root) {
    console.error('sequence root missing');
    process.exit(1);
}

function pendingItems() {
    return Array.from(root.querySelectorAll('[data-gh-pending-tray] [data-sort-item]'));
}

function firstGroupList() {
    return root.querySelector('.gh-sequence-group[data-group-key] [data-gh-sortable]');
}

if (action === 'place-first') {
    root.querySelector('[data-pending-place]')?.click();
} else if (action === 'place-all') {
    Array.from(root.querySelectorAll('[data-pending-place]')).forEach((btn) => btn.click());
} else if (action === 'move-down') {
    root.querySelector('[data-sort-down]')?.click();
} else if (action === 'pending-move-down') {
    root.querySelector('[data-gh-pending-tray] [data-sort-down]')?.click();
} else if (action === 'drag-reorder') {
    const list = firstGroupList();
    const items = list ? Array.from(list.querySelectorAll(':scope > [data-sort-item]')) : [];
    if (items.length < 2) {
        console.error('need two arranged tasks to drag');
        process.exit(1);
    }
    list.appendChild(items[0]);
    commitSequenceMove(root);
} else if (action === 'drag-pending-into-group') {
    const item = pendingItems()[0];
    const list = firstGroupList();
    if (! item || ! list) {
        console.error('pending item or drop list missing');
        process.exit(1);
    }
    list.appendChild(item);
    commitSequenceMove(root);
} else if (action === 'rapid-move-down') {
    root.querySelector('[data-sort-down]')?.click();
    root.querySelector('[data-sort-down]')?.click();
} else if (action !== 'collect') {
    console.error('unknown action '+action);
    process.exit(1);
}

await new Promise((resolve) => setTimeout(resolve, 30));

const pendingStyled = root.querySelectorAll('[data-sort-item][data-pending="1"]').length;
process.stdout.write(JSON.stringify({
    requests,
    pending_in_tray: pendingItems().length,
    pending_styled: pendingStyled,
    status: root.querySelector('[data-seq-status]')?.textContent || '',
    groups_present: root.querySelectorAll('.gh-sequence-group[data-group-key]').length,
    drop_targets: root.querySelectorAll('[data-gh-sequence-drop]').length,
}));
