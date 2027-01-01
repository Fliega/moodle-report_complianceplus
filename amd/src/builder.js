// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Report builder: fields are dragged or clicked into columns and filters, and a preview shows the first rows.
 *
 * The state is one plain object. Every change goes through it, then the lists are drawn again.
 *
 * @module     report_complianceplus/builder
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {render} from 'core/templates';
import {getString, getStrings} from 'core/str';
import {isLoggedOut, request} from 'report_complianceplus/request';

const COMPONENT = 'report_complianceplus';

/** @type {string[]} Conditions that need no value. */
const NOVALUE = ['empty', 'notempty', 'yes', 'no'];

/** @type {string[]} Conditions of dates that count days. */
const DAYS = ['last', 'next', 'olderthan'];

/** @type {number} Pause after the last change before the preview is loaded, in milliseconds. */
const PAUSE = 500;

/**
 * The builder.
 */
class Builder {
    /**
     * Reads the state from the page.
     *
     * @param {HTMLElement} root
     */
    constructor(root) {
        this.root = root;
        this.contextid = Number(root.dataset.contextid);
        this.state = JSON.parse(root.dataset.definition);
        this.groups = [];
        this.fields = new Map();
        this.names = {};
        this.dragged = null;
        this.changed = false;
        this.saving = false;
        this.request = 0;
        this.rowtype = this.state.rowtype;
    }

    /**
     * What a failed request means for the person. Only messages that the web service wrote for people are shown as they are.
     *
     * @param {object} error
     * @param {string} unanswered Name of the text for a server that did not answer
     * @returns {string}
     */
    explain(error, unanswered = 'noanswer') {
        if (isLoggedOut(error)) {
            return this.names.loggedout;
        }
        return error.errorcode ? error.message : this.names[unanswered];
    }

    /**
     * Shows a problem above the buttons.
     *
     * @param {string} message
     */
    complain(message) {
        const box = this.region('error');
        box.textContent = message;
        box.hidden = false;
        box.scrollIntoView({block: 'center'});
    }

    /**
     * Element of a region.
     *
     * @param {string} name
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Loads names and fields, then draws everything.
     */
    async start() {
        const ops = ['contains', 'notcontains', 'is', 'isnot', 'starts', 'empty', 'notempty', 'last', 'next', 'olderthan', 'before',
            'after', 'yes', 'no', 'any', 'none', 'atleast', 'atmost', 'equals'];
        // The last ones are needed when the server cannot be asked any more.
        const texts = await getStrings([...ops.map((op) => ({key: `op_${op}`, component: COMPONENT})),
            ...['error_loggedout', 'error_noanswer', 'error_unsaved'].map((key) => ({key, component: COMPONENT}))]);
        ops.forEach((op, index) => {
            this.names[op] = texts[index];
        });
        [this.names.loggedout, this.names.noanswer, this.names.unsaved] = texts.slice(ops.length);
        await this.loadFields();
        this.listen();
        await this.draw();
        await this.preview();
    }

    /**
     * Loads the fields of the chosen kind of row.
     *
     * @returns {Promise<boolean>} False when another kind was chosen in the meantime
     */
    async loadFields() {
        const rowtype = this.state.rowtype;
        const {groups} = await request('list_fields', {contextid: this.contextid, rowtype});
        if (rowtype !== this.state.rowtype) {
            return false;
        }
        this.groups = groups;
        this.fields = new Map(groups.flatMap((group) => group.fields.map((field) => [field.key, field])));
        this.rowtype = rowtype;
        return true;
    }

    /**
     * Name of a field. Reports of other people can hold fields that this person may not use.
     *
     * @param {string} key
     * @returns {string}
     */
    label(key) {
        return this.fields.get(key)?.label ?? key;
    }

    /**
     * Draws all lists.
     */
    async draw() {
        const pending = new Pending(`${COMPONENT}/draw`);
        await Promise.all([this.drawPalette(), this.drawColumns(), this.drawFilters()]);
        await this.drawChoices();
        pending.resolve();
    }

    /**
     * Draws the fields that match the search.
     */
    async drawPalette() {
        const search = this.root.querySelector('#cplus-search').value.trim().toLowerCase();
        const used = new Set(this.state.columns.map((column) => column.key));
        const groups = this.groups.map((group) => ({
            label: group.label,
            fields: group.fields
                .filter((field) => `${field.label} ${group.label}`.toLowerCase().includes(search))
                .map((field) => ({key: field.key, label: field.label, used: used.has(field.key)})),
        })).filter((group) => group.fields.length);
        const html = await render(`${COMPONENT}/palette`, {groups});
        const palette = this.region('palette');
        const closed = [...palette.querySelectorAll('details:not([open])')].map((details) =>
            details.querySelector('summary').textContent);
        palette.innerHTML = html;
        palette.querySelectorAll('details').forEach((details) => {
            details.open = search !== '' || !closed.includes(details.querySelector('summary').textContent);
        });
        palette.removeAttribute('aria-busy');
    }

    /**
     * Draws the chosen columns.
     */
    async drawColumns() {
        const last = this.state.columns.length - 1;
        this.region('columns').innerHTML = await render(`${COMPONENT}/columns`, {
            hascolumns: last >= 0,
            columns: this.state.columns.map((column, index) => ({key: column.key, label: this.label(column.key),
                heading: column.label ?? '', first: index === 0, last: index === last})),
        });
    }

    /**
     * Draws the conditions.
     */
    async drawFilters() {
        const days = await getString('days');
        this.region('filters').innerHTML = await render(`${COMPONENT}/filters`, {
            filters: this.state.filters.map((filter, index) => {
                const field = this.fields.get(filter.key);
                const type = field?.type ?? 'text';
                const choice = ['any', 'none'].includes(filter.op);
                const counted = ['number', 'percent', 'duration', 'days'].includes(type) || DAYS.includes(filter.op);
                const values = [filter.value].flat().map(String);
                const input = type === 'date' ? 'date' : 'text';
                let unit = '';
                if (DAYS.includes(filter.op) || type === 'days') {
                    unit = days;
                } else if (type === 'duration') {
                    unit = this.names.minutes;
                } else if (type === 'percent') {
                    unit = '%';
                }
                const text = !choice && !NOVALUE.includes(filter.op);
                return {
                    index, choice, text, step: counted, label: this.label(filter.key),
                    type: counted ? 'number' : input,
                    value: choice ? '' : values[0] ?? '',
                    unit: text ? unit : '',
                    ops: (field?.operators ?? [filter.op]).map((op) => ({key: op, name: this.names[op] ?? op,
                        selected: op === filter.op})),
                    options: choice ? (field?.options ?? []).map((option) => ({...option,
                        selected: values.includes(option.value)})) : [],
                };
            }),
        });
    }

    /**
     * Fills the lists for a new filter and for the order.
     */
    async drawChoices() {
        const [add, none] = await getStrings([{key: 'builder_addfilter', component: COMPONENT},
            {key: 'builder_nosort', component: COMPONENT}]);
        const fill = (select, first, chosen) => {
            const groups = this.groups.map((group) => {
                const element = document.createElement('optgroup');
                element.label = group.label;
                element.append(...group.fields.map((field) => new Option(field.label, field.key, false, field.key === chosen)));
                return element;
            });
            select.replaceChildren(new Option(first, ''), ...groups);
            select.value = chosen;
        };
        const sort = this.state.sort[0];
        fill(this.region('addfilter'), add, '');
        fill(this.region('sort'), none, sort && this.fields.has(sort.key) ? sort.key : '');
        this.region('dir').value = sort?.dir ?? 'asc';
    }

    /**
     * Adds a column, or removes it when it is there.
     *
     * @param {string} key
     * @param {number} position
     * @param {boolean} toggle
     */
    async addColumn(key, position = this.state.columns.length, toggle = false) {
        const index = this.state.columns.findIndex((column) => column.key === key);
        const column = index >= 0 ? this.state.columns.splice(index, 1)[0] : {key, label: ''};
        if (index < 0 || !toggle) {
            this.state.columns.splice(index >= 0 && index < position ? position - 1 : position, 0, column);
        }
        await this.update();
        this.say(index >= 0 && toggle ? 'builder_removed' : 'builder_added', this.label(key));
    }

    /**
     * Adds a condition with a sensible start.
     *
     * @param {string} key
     */
    async addFilter(key) {
        const field = this.fields.get(key);
        if (!field) {
            return;
        }
        const op = field.operators[0];
        const start = {date: '30', number: '1', percent: '50', duration: '60', days: '30'};
        this.state.filters.push({key, op, value: op === 'any' ? [] : start[field.type] ?? ''});
        await this.update();
        this.region('filters').querySelector(`[data-filter="${this.state.filters.length - 1}"] [data-part="op"]`)?.focus();
    }

    /**
     * Announces a change to screen readers.
     *
     * @param {string} key
     * @param {string} name
     */
    async say(key, name) {
        this.region('status').textContent = await getString(key, COMPONENT, name);
    }

    /**
     * Draws the lists after a change and plans a new preview.
     */
    async update() {
        this.changed = true;
        await this.draw();
        this.plan();
    }

    /**
     * Loads the preview when nothing changes for a moment.
     */
    plan() {
        this.changed = true;
        window.clearTimeout(this.timer);
        this.waiting ??= new Pending(`${COMPONENT}/preview`);
        this.timer = window.setTimeout(() => this.preview(), PAUSE);
    }

    /**
     * Definition for the preview. Conditions without a value are left out until they have one.
     *
     * @returns {string}
     */
    definition() {
        const filters = this.state.filters.filter((filter) => NOVALUE.includes(filter.op) || filter.value.length > 0);
        return JSON.stringify({...this.state, filters});
    }

    /**
     * Loads and shows the first rows.
     */
    async preview() {
        const pending = this.waiting ?? new Pending(`${COMPONENT}/preview`);
        this.waiting = null;
        const region = this.region('preview');
        // Only the answer to the last question counts.
        const number = ++this.request;
        try {
            if (!this.state.columns.length) {
                region.textContent = await getString('builder_nocolumns', COMPONENT);
            } else {
                region.setAttribute('aria-busy', 'true');
                const data = await request('preview_report', {contextid: this.contextid, definition: this.definition()});
                const count = await getString('rows', COMPONENT, data.total);
                const html = await render(`${COMPONENT}/preview`, {count, columns: data.columns, rows: data.rows,
                    hasrows: data.rows.length > 0, missing: data.missing.length > 0});
                if (number === this.request) {
                    region.innerHTML = html;
                }
            }
        } catch (error) {
            if (number === this.request) {
                region.textContent = this.explain(error);
            }
        }
        if (number === this.request) {
            region.removeAttribute('aria-busy');
        }
        pending.resolve();
    }

    /**
     * Saves the report and opens it.
     */
    async save() {
        const box = this.region('error');
        const button = this.root.querySelector('[data-action="save"]');
        const value = (name) => this.root.querySelector(`[data-field="${name}"]`);
        box.hidden = true;
        if (this.saving) {
            return;
        }
        const open = this.state.filters.find((filter) => !NOVALUE.includes(filter.op) && !filter.value.length);
        if (open) {
            // The preview leaves such a condition out. Saved like this, the report would show more than intended.
            this.complain(await getString('builder_incomplete', COMPONENT, this.label(open.key)));
            return;
        }
        this.saving = true;
        button.disabled = true;
        const pending = new Pending(`${COMPONENT}/save`);
        try {
            const {id, url} = await request('save_report', {
                contextid: this.contextid,
                id: Number(this.root.dataset.id),
                name: value('name').value,
                description: value('description').value,
                shared: value('shared').checked,
                definition: JSON.stringify(this.state),
            });
            this.changed = false;
            // Who comes back with the button of the browser goes on with this report instead of making a second one.
            this.root.dataset.id = id;
            window.location.href = url;
        } catch (error) {
            this.complain(this.explain(error, 'unsaved'));
            this.saving = false;
            button.disabled = false;
        }
        pending.resolve();
    }

    /**
     * Listens to clicks, input and dragging.
     */
    listen() {
        this.root.addEventListener('click', (event) => this.click(event));
        this.root.addEventListener('change', (event) => this.change(event));
        this.root.addEventListener('input', (event) => this.input(event));
        this.listenDrag();
        window.addEventListener('pageshow', (event) => {
            // The browser can bring the page back as it was left, with the button still off.
            if (event.persisted) {
                this.saving = false;
                this.root.querySelector('[data-action="save"]').disabled = false;
            }
        });
        window.addEventListener('beforeunload', (event) => {
            if (this.changed) {
                event.preventDefault();
            }
        });
    }

    /**
     * Handles a click.
     *
     * @param {Event} event
     */
    async click(event) {
        const target = event.target.closest('[data-add], [data-move], [data-removefilter], [data-action]');
        if (!target) {
            return;
        }
        if (target.dataset.add) {
            const key = target.dataset.add;
            await this.addColumn(key, this.state.columns.length, true);
            this.region('palette').querySelector(`[data-add="${key}"]`)?.focus();
        } else if (target.dataset.move) {
            await this.move(target.closest('[data-column]').dataset.column, target.dataset.move);
        } else if (target.dataset.removefilter) {
            const item = target.closest('[data-filter]');
            const [filter] = this.state.filters.splice(Number(item.dataset.filter), 1);
            // The list is drawn again in a moment. Until then a second click must not hit the next condition.
            item.remove();
            this.region('filters').querySelectorAll('[data-filter]').forEach((other, index) => {
                other.dataset.filter = index;
            });
            await this.update();
            this.region('addfilter').focus();
            this.say('builder_removed', this.label(filter.key));
        } else if (target.dataset.action === 'save') {
            this.save();
        } else if (target.dataset.action === 'cancel') {
            this.changed = false;
        }
    }

    /**
     * Moves or removes a column with a button and keeps the focus.
     *
     * @param {string} key
     * @param {string} where
     */
    async move(key, where) {
        const index = this.state.columns.findIndex((column) => column.key === key);
        if (index < 0) {
            // A second click before the list was drawn again.
            return;
        }
        const [column] = this.state.columns.splice(index, 1);
        if (where !== 'remove') {
            this.state.columns.splice(where === 'up' ? index - 1 : index + 1, 0, column);
        }
        await this.update();
        const list = this.region('columns');
        const item = list.querySelector(`[data-column="${key}"]`);
        const button = item?.querySelector(`[data-move="${where}"]:not(:disabled)`)
            ?? item?.querySelector('[data-move]:not(:disabled)')
            ?? list.querySelector('[data-move="remove"]') ?? this.root.querySelector('#cplus-search');
        button.focus();
        this.say(where === 'remove' ? 'builder_removed' : 'builder_moved', this.label(key));
    }

    /**
     * Handles a new choice.
     *
     * @param {Event} event
     */
    async change(event) {
        const target = event.target;
        const field = target.dataset.field;
        if (target.name === 'cplus-rowtype') {
            await this.changeRowtype(target.value);
        } else if (target.dataset.region === 'addfilter') {
            await this.addFilter(target.value);
        } else if (target.dataset.region === 'sort' || target.dataset.region === 'dir') {
            const key = this.region('sort').value;
            this.state.sort = key ? [{key, dir: this.region('dir').value}] : [];
            this.plan();
        } else if (target.dataset.part === 'op') {
            await this.changeOperator(target);
        } else if (target.dataset.part === 'choice') {
            this.filterOf(target).value = [...target.selectedOptions].map((option) => option.value);
            this.plan();
        } else if (field === 'cohortid' || field === 'match' || field === 'learnersonly') {
            this.state[field] = field === 'cohortid' ? Number(target.value) : target.value;
            if (field === 'learnersonly') {
                this.state[field] = target.checked;
            }
            this.plan();
        } else if (field) {
            this.changed = true;
        }
    }

    /**
     * Condition that an element belongs to.
     *
     * @param {HTMLElement} element
     * @returns {object}
     */
    filterOf(element) {
        return this.state.filters[Number(element.closest('[data-filter]').dataset.filter)];
    }

    /**
     * Changes a condition. The value stays when the new one takes the same kind.
     *
     * @param {HTMLSelectElement} select
     */
    async changeOperator(select) {
        const filter = this.filterOf(select);
        const kind = (op) => {
            if (DAYS.includes(op)) {
                return 'days';
            }
            return ['before', 'after'].includes(op) ? 'day' : 'value';
        };
        const index = this.state.filters.indexOf(filter);
        if (kind(filter.op) !== kind(select.value)) {
            filter.value = kind(select.value) === 'days' ? '30' : '';
        }
        filter.op = select.value;
        await this.update();
        this.region('filters').querySelector(`[data-filter="${index}"] [data-part="op"]`).focus();
    }

    /**
     * Changes what a row stands for. Columns that the new kind does not know are dropped.
     *
     * @param {string} rowtype
     */
    async changeRowtype(rowtype) {
        this.state.rowtype = rowtype;
        this.region('error').hidden = true;
        try {
            if (!await this.loadFields()) {
                return;
            }
        } catch (error) {
            if (rowtype === this.state.rowtype) {
                this.state.rowtype = this.rowtype;
                this.root.querySelector(`[name="cplus-rowtype"][value="${this.rowtype}"]`).checked = true;
                this.complain(this.explain(error));
            }
            return;
        }
        const known = (item) => this.fields.has(item.key);
        this.state.columns = this.state.columns.filter(known);
        this.state.filters = this.state.filters.filter(known);
        this.state.sort = this.state.sort.filter(known);
        await this.update();
    }

    /**
     * Handles typing.
     *
     * @param {Event} event
     */
    input(event) {
        const target = event.target;
        if (target.id === 'cplus-search') {
            this.drawPalette();
        } else if (target.dataset.heading) {
            this.state.columns.find((column) => column.key === target.dataset.heading).label = target.value;
            this.plan();
        } else if (target.dataset.part === 'value') {
            this.filterOf(target).value = target.value;
            this.plan();
        }
    }

    /**
     * Dragging fields into columns and filters, and columns to another place.
     */
    listenDrag() {
        this.root.addEventListener('dragstart', (event) => {
            const source = event.target.closest?.('[data-add], [data-column]');
            if (!source || event.target.closest('input')) {
                return;
            }
            this.dragged = source.dataset.add ?? source.dataset.column;
            event.dataTransfer.effectAllowed = 'copyMove';
            event.dataTransfer.setData('text/plain', this.dragged);
            source.classList.add('cplus-dragged');
        });
        this.root.addEventListener('dragover', (event) => {
            const area = event.target.closest('[data-drop]');
            this.clearMarks();
            if (!this.dragged || !area) {
                return;
            }
            event.preventDefault();
            area.classList.add('cplus-over');
            const {item, after} = this.place(event);
            item?.classList.add(after ? 'cplus-after' : 'cplus-before');
        });
        this.root.addEventListener('drop', async(event) => {
            const area = event.target.closest('[data-drop]');
            const key = this.dragged;
            if (!key || !area) {
                return;
            }
            event.preventDefault();
            const {item, after} = this.place(event);
            this.endDrag();
            if (area.dataset.drop === 'filters') {
                await this.addFilter(key);
                return;
            }
            const index = item ? this.state.columns.findIndex((column) => column.key === item.dataset.column) : -1;
            await this.addColumn(key, index < 0 ? this.state.columns.length : index + (after ? 1 : 0));
        });
        this.root.addEventListener('dragend', () => this.endDrag());
    }

    /**
     * Column below the pointer.
     *
     * @param {DragEvent} event
     * @returns {{item: HTMLElement|null, after: boolean}}
     */
    place(event) {
        const item = event.target.closest('[data-column]');
        const box = item?.getBoundingClientRect();
        return {item, after: Boolean(box) && event.clientY > box.top + box.height / 2};
    }

    /**
     * Removes the marks for the place of a drop.
     */
    clearMarks() {
        this.root.querySelectorAll('.cplus-over, .cplus-before, .cplus-after').forEach((element) =>
            element.classList.remove('cplus-over', 'cplus-before', 'cplus-after'));
    }

    /**
     * Ends dragging, also when nothing was dropped.
     */
    endDrag() {
        this.dragged = null;
        this.clearMarks();
        this.root.querySelectorAll('.cplus-dragged').forEach((element) => element.classList.remove('cplus-dragged'));
    }
}

/**
 * Starts the builder.
 */
export const init = async() => {
    const root = document.querySelector('[data-region="report_complianceplus-builder"]');
    if (!root) {
        return;
    }
    const pending = new Pending(`${COMPONENT}/start`);
    const builder = new Builder(root);
    try {
        [builder.names.minutes, builder.names.failed] = await getStrings([{key: 'minutes', component: 'core'},
            {key: 'builder_failed', component: COMPONENT}]);
        await builder.start();
    } catch (error) {
        // Without the list of fields nothing works here. Changing or saving would do nothing in silence.
        const failed = builder.names.failed ?? error.message;
        const palette = builder.region('palette');
        palette.textContent = failed;
        palette.removeAttribute('aria-busy');
        root.querySelector('[data-action="save"]').disabled = true;
        builder.complain(isLoggedOut(error) ? builder.names.loggedout : failed);
    }
    pending.resolve();
};
