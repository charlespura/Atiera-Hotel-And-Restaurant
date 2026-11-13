const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const page = fs.readFileSync(path.join(__dirname, '../public/shift/assignShift.php'), 'utf8');
const expansion = page.slice(
    page.indexOf('      // Schedule expansion keeps'),
    page.indexOf('      // Event listeners for filter changes')
);

function fixture() {
    const body = node('body');
    function node(name) {
        return {
            name, children: [], parentNode: null, attrs: {}, scrollLeft: 0, scrollTop: 0,
            classes: new Set(['hidden']),
            get isConnected() { return this === body || !!this.parentNode?.isConnected; },
            get classList() {
                return { add: value => this.classes.add(value), remove: value => this.classes.delete(value) };
            },
            appendChild(child) { child.remove(); this.children.push(child); child.parentNode = this; return child; },
            before(child) {
                child.remove();
                this.parentNode.children.splice(this.parentNode.children.indexOf(this), 0, child);
                child.parentNode = this.parentNode;
            },
            remove() {
                if (this.parentNode) this.parentNode.children.splice(this.parentNode.children.indexOf(this), 1);
                this.parentNode = null;
            },
            replaceWith(child) { this.before(child); this.remove(); },
            setAttribute(name, value) { this.attrs[name] = value; },
            querySelector(selector) {
                for (const child of this.children) {
                    if (selector === '#scheduleTable' && child.name === 'table') return child;
                    const match = child.querySelector(selector);
                    if (match) return match;
                }
                return null;
            },
            closest(selector) {
                for (let current = this; current; current = current.parentNode) {
                    if (selector === '.schedule-table-scroll' && current.name === 'scroller') return current;
                }
                return null;
            },
            set innerHTML(value) { assert.equal(value, ''); while (this.children.length) this.children[0].remove(); }
        };
    }
    const main = body.appendChild(node('main'));
    const scheduleContainer = main.appendChild(node('scheduleContainer'));
    const heading = scheduleContainer.appendChild(node('heading'));
    const scroller = scheduleContainer.appendChild(node('scroller'));
    const table = scroller.appendChild(node('table'));
    const select = table.appendChild(node('select'));
    select.value = 'morning'; select.onchange = () => 'saved';
    const note = table.appendChild(node('note'));
    note.onclick = () => 'existing note';
    const legend = scheduleContainer.appendChild(node('legend'));
    const trigger = main.appendChild(node('trigger'));
    const zoomModal = main.appendChild(node('dialog'));
    const content = zoomModal.appendChild(node('content'));
    const noteModal = main.appendChild(node('noteDialog'));
    const window = {};
    const context = vm.createContext({
        window, scheduleContainer, zoomModal,
        document: { body, createComment: () => node('placeholder'), getElementById: id => id === 'noteModal' ? noteModal : content }
    });
    vm.runInContext(expansion, context);
    return { window, body, main, scheduleContainer, heading, scroller, table, select, note, legend, trigger, zoomModal, noteModal, content, node, clear: () => vm.runInContext('clearSchedule()', context) };
}

test('expanding a schedule preserves its live controls, scroll wrapper, and exact place before the legend', () => {
    const f = fixture();
    f.scroller.scrollLeft = 120;
    f.window.openZoom(f.trigger);
    assert.equal(f.zoomModal.parentNode, f.body);
    assert.equal(f.noteModal.parentNode, f.body);
    assert.ok(f.body.children.indexOf(f.noteModal) > f.body.children.indexOf(f.zoomModal));
    assert.equal(f.scroller.parentNode, f.content);
    assert.equal(f.table.parentNode, f.scroller);
    assert.equal(f.zoomModal.classes.has('hidden'), false);
    assert.equal(f.trigger.attrs['aria-expanded'], 'true');
    f.select.value = 'evening';
    assert.equal(f.select.onchange(), 'saved');
    assert.equal(f.note.onclick(), 'existing note');
    f.scroller.scrollLeft = 700;
    f.window.openZoom(f.trigger); // Opening twice cannot replace the original return marker.
    f.window.closeZoom();
    assert.deepEqual(f.scheduleContainer.children, [f.heading, f.scroller, f.legend]);
    assert.equal(f.select.value, 'evening');
    assert.equal(f.scroller.scrollLeft, 120);
    assert.equal(f.content.children.length, 0);
    assert.equal(f.zoomModal.classes.has('hidden'), true);
    assert.equal(f.trigger.attrs['aria-expanded'], 'false');
    f.window.closeZoom();
    f.window.openZoom(f.trigger);
    f.window.closeZoom();
    assert.deepEqual(f.scheduleContainer.children, [f.heading, f.scroller, f.legend]);
});

test('filter replacement closes expansion and later opens the current schedule instead of an old table', () => {
    const f = fixture();
    f.window.openZoom(f.trigger);
    f.clear();
    assert.equal(f.content.children.length, 0);
    assert.equal(f.scheduleContainer.children.length, 0);
    assert.equal(f.zoomModal.classes.has('hidden'), true);
    f.window.openZoom(f.trigger);
    assert.equal(f.zoomModal.classes.has('hidden'), true);
    const fresh = f.scheduleContainer.appendChild(f.node('scroller'));
    const freshTable = fresh.appendChild(f.node('table'));
    f.window.openZoom(f.trigger);
    assert.equal(f.content.children[0], fresh);
    assert.equal(f.content.querySelector('#scheduleTable'), freshTable);
    assert.equal(f.table.isConnected, false);
    f.window.closeZoom();
    assert.equal(f.scheduleContainer.children[0], fresh);
});

test('closing after an external schedule replacement cannot append stale controls to unrelated content', () => {
    const f = fixture();
    f.window.openZoom(f.trigger);
    f.scheduleContainer.innerHTML = '';
    f.window.closeZoom();
    assert.equal(f.content.children.length, 0);
    assert.equal(f.scheduleContainer.children.length, 0);
    assert.equal(f.table.isConnected, false);
});
