/**
 * GH Order Board — active stage tab horizontal scroll + mobile filter toggle.
 * GH-10 Board Card Stack — expand/collapse (Admin Daily Movement only).
 */
import { scrollChildIntoScrollerX } from '../scroll-into-scroller';

function syncStackLayerInteractivity(stack) {
    const expanded = stack.getAttribute('data-expanded') === 'true';
    stack.querySelectorAll('.gh-card-stack__layer').forEach((layer) => {
        const isFront = layer.classList.contains('is-front');
        const interactive = expanded || isFront;
        if (interactive) {
            layer.removeAttribute('inert');
            layer.removeAttribute('aria-hidden');
        } else {
            layer.setAttribute('inert', '');
            layer.setAttribute('aria-hidden', 'true');
        }
    });
}

function initCardStacks(root = document) {
    // Never attach inside GH-09 sequencing roots.
    root.querySelectorAll('[data-gh-card-stack]').forEach((stack) => {
        if (stack.closest('[data-gh-sequence-root], [data-gh-sortable]')) {
            return;
        }
        if (stack.dataset.stackReady === '1') {
            return;
        }
        stack.dataset.stackReady = '1';
        const toggle = stack.querySelector('[data-gh-stack-toggle]');
        if (! toggle) {
            return;
        }
        const expandLabel = toggle.querySelector('[data-gh-stack-label-expand]');
        const collapseLabel = toggle.querySelector('[data-gh-stack-label-collapse]');
        const more = stack.querySelector('[data-gh-stack-more]');

        syncStackLayerInteractivity(stack);

        toggle.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const expanded = stack.getAttribute('data-expanded') === 'true';
            const next = ! expanded;
            stack.setAttribute('data-expanded', next ? 'true' : 'false');
            toggle.setAttribute('aria-expanded', next ? 'true' : 'false');
            if (expandLabel) {
                expandLabel.classList.toggle('d-none', next);
            }
            if (collapseLabel) {
                collapseLabel.classList.toggle('d-none', ! next);
            }
            if (more) {
                more.hidden = next;
            }
            syncStackLayerInteractivity(stack);
        });
    });
}

export function initGhOrderBoard() {
    const scrollActiveTab = () => {
        document.querySelectorAll('.gh-board-tabs-scroll').forEach((scroller) => {
            const active = scroller.querySelector('.gh-board-tab.is-active, [aria-current="page"]');
            if (! active) {
                return;
            }

            // Scroller-only — never scroll the document/window.
            scrollChildIntoScrollerX(scroller, active, 'center');
        });
    };

    scrollActiveTab();
    window.addEventListener('load', scrollActiveTab, { once: true });

    document.querySelectorAll('[data-gh-board-filters]').forEach((form) => {
        const toggle = form.querySelector('[data-gh-filters-toggle]');
        const secondary = form.querySelector('[data-gh-filters-secondary]');
        if (! toggle || ! secondary) {
            return;
        }

        toggle.addEventListener('click', () => {
            const open = ! secondary.classList.contains('is-open');
            secondary.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    initCardStacks();
}
