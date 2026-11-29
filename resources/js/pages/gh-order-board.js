/**
 * GH Order Board — active stage tab horizontal scroll + mobile filter toggle.
 * GH-10 playing-card customer groups — show/hide (Daily Movement).
 */
import { scrollChildIntoScrollerX } from '../scroll-into-scroller';

function syncGroupToggleLabels(group, expanded) {
    const toggle = group.querySelector('[data-gh-group-toggle]');
    if (! toggle) {
        return;
    }
    const expand = toggle.querySelector('.gh-customer-group__toggle-expand');
    const collapse = toggle.querySelector('.gh-customer-group__toggle-collapse');
    toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    if (expand) {
        expand.classList.toggle('d-none', expanded);
    }
    if (collapse) {
        collapse.classList.toggle('d-none', ! expanded);
    }
}

function initCustomerGroups(root = document) {
    root.querySelectorAll('[data-gh-customer-group]').forEach((group) => {
        if (group.closest('[data-gh-sequence-root], [data-gh-sortable]')) {
            return;
        }
        if (group.dataset.groupReady === '1') {
            return;
        }
        group.dataset.groupReady = '1';

        // Reference design: collapsed by default; first card stays visible.
        if (! group.hasAttribute('data-expanded')) {
            group.setAttribute('data-expanded', 'false');
        }
        syncGroupToggleLabels(group, group.getAttribute('data-expanded') === 'true');

        const toggle = group.querySelector('[data-gh-group-toggle]');
        if (! toggle) {
            return;
        }

        toggle.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const expanded = group.getAttribute('data-expanded') === 'true';
            const next = ! expanded;
            group.setAttribute('data-expanded', next ? 'true' : 'false');
            syncGroupToggleLabels(group, next);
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

    initCustomerGroups();
}
