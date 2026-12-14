import { JSDOM } from 'jsdom';
import {
    buildSequenceApplyPayload,
    sequenceApplyErrorMessage,
    sequencePayloadBlockReason,
} from '../../resources/js/pages/gh-route-sequence-payload.js';

function rootFrom(html) {
    const document = new JSDOM(`<body>${html}</body>`).window.document;

    return document.querySelector('[data-gh-sequence-root]');
}

function assert(condition, message) {
    if (! condition) {
        throw new Error(message);
    }
}

const arranged = rootFrom(`
<div data-gh-sequence-root data-gh-global-mixed="1" data-revision="4" data-filter-driver="9">
  <section class="gh-pending-arrangement-tray" data-gh-pending-tray>
    <div data-gh-sortable>
      <div data-sort-item data-pending="1" data-task-key="11:PICKUP" data-order-id="11" data-task-type="PICKUP" class="is-pending-arrangement"></div>
    </div>
  </section>
  <div class="gh-sequence-groups">
    <section class="gh-sequence-group" data-group-key="z3">
      <div data-gh-sortable>
        <div data-sort-item data-task-key="21:PICKUP" data-order-id="21" data-task-type="PICKUP"></div>
        <div data-sort-item data-task-key="22:DELIVERY" data-order-id="22" data-task-type="DELIVERY"></div>
      </div>
    </section>
  </div>
</div>`);

const arrangedPayload = buildSequenceApplyPayload(arranged);
assert(arrangedPayload.expected_revision === 4, 'revision');
assert(arrangedPayload.filter_driver_user_id === 9, 'filter');
assert(arrangedPayload.groups.length === 1, 'groups present');
assert(arrangedPayload.groups[0].group_key === 'z3', 'group key');
assert(arrangedPayload.groups[0].tasks[0].order_id === 21, 'first task');
assert(arrangedPayload.groups[0].tasks[1].task_type === 'DELIVERY', 'mixed delivery');
assert(arrangedPayload.arranged_pending_keys.length === 0, 'unplaced pending not arranged');
assert(sequencePayloadBlockReason(arranged, arrangedPayload) === null, 'arranged payload submittable');

const pendingOnly = rootFrom(`
<div data-gh-sequence-root data-revision="0" data-filter-driver="9">
  <section data-gh-pending-tray>
    <div data-gh-sortable>
      <div data-sort-item data-pending="1" data-task-key="11:PICKUP" data-order-id="11" data-task-type="PICKUP" class="is-pending-arrangement"></div>
    </div>
  </section>
  <div class="gh-sequence-groups">
    <section class="gh-sequence-group" data-group-key="z3">
      <div data-gh-sortable></div>
    </section>
  </div>
</div>`);
const pendingPayload = buildSequenceApplyPayload(pendingOnly);
assert(pendingPayload.groups.length === 0, 'pending-only groups empty');
assert(sequencePayloadBlockReason(pendingOnly, pendingPayload) === 'pending', 'pending-only blocked');

const pendingItem = pendingOnly.querySelector('[data-pending="1"]');
pendingOnly.querySelector('.gh-sequence-group [data-gh-sortable]').appendChild(pendingItem);
const placedPayload = buildSequenceApplyPayload(pendingOnly);
assert(placedPayload.groups[0].tasks[0].order_id === 11, 'placed pending collected');
assert(placedPayload.arranged_pending_keys[0] === '11:PICKUP', 'placed pending key');
assert(sequencePayloadBlockReason(pendingOnly, placedPayload) === null, 'placed pending submittable');

const empty = rootFrom(`<div data-gh-sequence-root data-revision="1" data-filter-driver="9"><div class="gh-sequence-groups"></div></div>`);
const emptyPayload = buildSequenceApplyPayload(empty);
assert(emptyPayload.groups.length === 0, 'empty groups');
assert(sequencePayloadBlockReason(empty, emptyPayload) === 'empty', 'empty blocked');

const down = arranged.querySelector('[data-order-id="21"]');
down.parentElement.insertBefore(down.nextElementSibling, down);
const downPayload = buildSequenceApplyPayload(arranged);
assert(downPayload.groups[0].tasks[0].order_id === 22, 'up/down payload order');

assert(
    sequenceApplyErrorMessage({ message: 'حقل groups مطلوب.', errors: { groups: ['حقل groups مطلوب.'] } }, 'fallback')
        === 'حقل groups مطلوب.',
    'arabic 422 message',
);

console.log('ok');
