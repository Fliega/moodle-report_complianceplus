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
 * The report builder: columns, conditions, names with odd characters, and a server that fails while somebody works.
 *
 * @module     report_complianceplus/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {choose, load, page, refusal, seen, send, server, settle, stub, template, text, type} from './kit/moodle.mjs';

const FIELDS = {
    enrolment: [
        {label: 'Learner', fields: [{key: 'u_fullname', label: 'Full name', type: 'text', operators: ['contains', 'is', 'empty'], options: []},
            {key: 'u_city', label: 'City <b>', type: 'text', operators: ['contains', 'is'], options: []}]},
        {label: 'Completion', fields: [{key: 'cc_timecompleted', label: 'Completed on', type: 'date', operators: ['last', 'before'], options: []},
            {key: 'cc_status', label: 'State', type: 'enum', operators: ['any', 'none'],
                options: [{value: 'completed', label: 'Completed'}, {value: 'inprogress', label: 'In progress'}]}]},
    ],
    user: [{label: 'Learner', fields: [{key: 'u_fullname', label: 'Full name', type: 'text', operators: ['contains'], options: []}]}],
    grade: [{label: 'Learner', fields: [{key: 'u_fullname', label: 'Full name', type: 'text', operators: ['contains'], options: []},
        {key: 'g_grade', label: 'Grade', type: 'number', operators: ['atleast'], options: []}]}],
};

const START = {rowtype: 'enrolment', columns: [{key: 'u_fullname', label: ''}, {key: 'cc_status', label: ''}], filters: [], sort: [], match: 'all',
    learnersonly: true, cohortid: 0};

/**
 * Opens the builder.
 *
 * @param {Object} [definition] What differs from a report with two columns
 * @param {Object} [answers] Other answers of the server
 * @returns {Promise<Object>}
 */
const open = async(definition = {}, answers = {}) => {
    page(template('builder', {id: 0, contextid: 5, name: 'Risk p<0.05 & more', description: '', definition: JSON.stringify({...START, ...definition}),
        rowtypes: Object.keys(FIELDS).map((key) => ({key, name: key, description: '', selected: key === 'enrolment'})), backurl: '#'}),
    {url: 'https://moodle.test/report/complianceplus/edit.php?contextid=5'});
    server.answers({
        list_fields: ({rowtype}) => ({groups: FIELDS[rowtype]}),
        preview_report: () => ({total: 1, columns: [{label: 'Full name'}], rows: [{values: ['<img src=x onerror=alert(1)> A & B']}], missing: []}),
        save_report: () => ({id: 12, url: 'https://moodle.test/report/complianceplus/view.php?id=12'}),
        ...answers,
    });
    // In Moodle this is the same object as M.cfg.
    stub('core/config', window.M.cfg);
    const module = await load('builder');
    const started = module.init();
    await settle();
    const root = document.querySelector('[data-region="report_complianceplus-builder"]');
    const part = (name) => root.querySelector(`[data-region="${name}"]`);
    return {
        root, part, started,
        columns: () => part('columns').querySelectorAll('[data-column]').map((one) => one.dataset.column),
        filters: () => part('filters').querySelectorAll('[data-filter] .cplus-columnname').map((one) => one.textContent),
        saved: () => server.named('save_report').map((one) => ({...one.args, definition: JSON.parse(one.args.definition)})),
        save: () => root.querySelector('[data-action="save"]'),
    };
};

test('columns are added, moved with the keyboard buttons, renamed and removed', async() => {
    const {root, part, columns, save, saved} = await open();
    assert.deepEqual(columns(), ['u_fullname', 'cc_status']);
    part('palette').querySelector('[data-add="u_city"]').click();
    await settle();
    assert.deepEqual(columns(), ['u_fullname', 'cc_status', 'u_city']);
    part('columns').querySelector('[data-column="u_city"] [data-move="up"]').click();
    await settle();
    assert.deepEqual(columns(), ['u_fullname', 'u_city', 'cc_status']);
    assert.equal(document.activeElement.closest('[data-column]').dataset.column, 'u_city', 'the focus stays with the column');
    type(part('columns').querySelector('[data-heading="u_city"]'), 'Place & <i>');
    part('columns').querySelector('[data-column="u_fullname"] [data-move="remove"]').click();
    await settle();
    assert.equal(part('status').textContent, text('builder_removed', undefined, 'Full name'));
    save().click();
    await settle();
    assert.deepEqual(saved()[0].definition.columns, [{key: 'u_city', label: 'Place & <i>'}, {key: 'cc_status', label: ''}]);
    assert.equal(saved()[0].name, 'Risk p<0.05 & more');
    assert.deepEqual(seen.went, ['https://moodle.test/report/complianceplus/view.php?id=12']);
    assert.equal(root.querySelectorAll('b, i, img').length, 0, 'names are text');
});

test('a condition without a value is not saved, because the report would show more than intended', async() => {
    const {part, save, saved} = await open();
    choose(part('addfilter'), 'u_fullname');
    await settle();
    save().click();
    await settle();
    assert.deepEqual(saved(), []);
    assert.equal(part('error').textContent, text('builder_incomplete', undefined, 'Full name'));
    type(part('filters').querySelector('[data-part="value"]'), 'p<0.05');
    save().click();
    await settle();
    assert.deepEqual(saved()[0].definition.filters, [{key: 'u_fullname', op: 'contains', value: 'p<0.05'}]);
    assert.equal(part('error').hidden, true);
});

test('a second click on "Remove" does not take the next condition as well', async() => {
    const filters = [{key: 'u_fullname', op: 'is', value: 'Ann'}, {key: 'u_city', op: 'is', value: 'Bern'}, {key: 'cc_timecompleted', op: 'last', value: '30'}];
    const {part, filters: names} = await open({filters});
    const button = part('filters').querySelectorAll('[data-removefilter]')[0];
    button.click();
    button.click();
    await settle();
    assert.deepEqual(names(), ['City <b>', 'Completed on']);
    // Two different conditions quickly one after the other.
    const [first, second] = part('filters').querySelectorAll('[data-removefilter]');
    first.click();
    second.click();
    await settle();
    assert.deepEqual(names(), []);
});

test('a second click on "Remove" does not take the last column as well', async() => {
    const {part, columns} = await open({columns: ['u_fullname', 'u_city', 'cc_status'].map((key) => ({key, label: ''}))});
    const button = part('columns').querySelector('[data-column="u_fullname"] [data-move="remove"]');
    button.click();
    button.click();
    await settle();
    assert.deepEqual(columns(), ['u_city', 'cc_status']);
});

test('two clicks on "Save" make one report', async() => {
    const {save, saved, root} = await open();
    save().click();
    save().click();
    await settle();
    assert.equal(saved().length, 1);
    // The page comes back with the button of the browser: it can be saved again, and changes the same report.
    window.dispatchEvent(Object.assign(new Event('pageshow'), {persisted: true}));
    assert.equal(save().disabled, false);
    assert.equal(root.dataset.id, '12');
    save().click();
    await settle();
    assert.equal(saved()[1].id, 12);
});

test('the login ends while somebody builds a report: nothing is lost, and saving works after a new login', async() => {
    const {root, part, save, saved} = await open();
    type(root.querySelector('[data-field="name"]'), 'Nurses 2027');
    server.state = 'loggedout';
    save().click();
    await settle();
    assert.deepEqual(seen.signin, [], 'the page is not left');
    assert.deepEqual(seen.went, []);
    assert.equal(part('error').textContent, text('error_loggedout'));
    assert.equal(part('error').hidden, false);
    assert.equal(root.querySelector('[data-field="name"]').value, 'Nurses 2027');
    // Logged in again in another tab: this page needs the key of the new login.
    server.state = 'ok';
    server.answers({'edit.php': `<script>M.cfg = {"wwwroot":"x","sesskey":"newkey","userId":${window.M.cfg.userId}}</script>`});
    save().click();
    await settle();
    assert.equal(window.M.cfg.sesskey, 'newkey');
    assert.equal(saved().at(-1).name, 'Nurses 2027');
    assert.equal(seen.went.length, 1);
});

test('somebody else logs in at a shared computer: the open page saves nothing in the name of this person', async() => {
    const {part, save, saved} = await open();
    server.state = 'loggedout';
    save().click();
    await settle();
    const before = saved().length;
    const key = window.M.cfg.sesskey;
    server.state = 'ok';
    server.answers({'edit.php': `<script>M.cfg = {"wwwroot":"x","sesskey":"otherkey","userId":${window.M.cfg.userId + 1}}</script>`});
    save().click();
    await settle();
    assert.equal(window.M.cfg.sesskey, key);
    assert.equal(saved().length, before);
    assert.equal(part('error').textContent, text('error_loggedout'));
    assert.deepEqual(seen.went, []);
});

for (const state of ['refused', 'down', 'garbage']) {
    test(`the server is ${state} while saving: the page says so, and saving can be tried again`, async() => {
        const {part, save, saved} = await open();
        server.state = state;
        save().click();
        await settle();
        assert.equal(part('error').textContent, text('error_unsaved'));
        assert.equal(save().disabled, false);
        server.state = 'ok';
        save().click();
        await settle();
        assert.equal(saved().at(-1).name, 'Risk p<0.05 & more');
        assert.equal(seen.went.length, 1);
        assert.equal(part('error').hidden, true);
    });
}

test('a server that never answers does not block the page for ever', async() => {
    const {part, save} = await open();
    mock.timers.enable({apis: ['setTimeout']});
    try {
        server.state = 'hanging';
        save().click();
        await settle();
        assert.equal(save().disabled, true);
        mock.timers.tick(121000);
        await settle();
        assert.equal(save().disabled, false);
        assert.equal(part('error').textContent, text('error_unsaved'));
    } finally {
        mock.timers.reset();
    }
});

test('what the server refuses is said in its own words', async() => {
    const {part, save} = await open({}, {save_report: () => refusal('error_noname', 'Enter a name.')});
    save().click();
    await settle();
    assert.equal(part('error').textContent, 'Enter a name.');
});

test('the preview shows names as text, and only the answer to the last question', async() => {
    const waiting = [];
    const answer = (name) => ({total: 1, columns: [{label: 'x'}], rows: [{values: [name]}], missing: []});
    mock.timers.enable({apis: ['setTimeout']});
    try {
        const {part, started} = await open({}, {preview_report: () => new Promise((resolve) => waiting.push(resolve))});
        choose(part('sort'), 'u_fullname');
        mock.timers.tick(500);
        await settle();
        waiting[1](answer('<img src=x onerror=alert(1)> new'));
        await settle();
        waiting[0](answer('old'));
        await settle();
        await started;
        assert.match(part('preview').textContent, /<img src=x onerror=alert\(1\)> new/);
        assert.doesNotMatch(part('preview').textContent, /old/);
        assert.equal(part('preview').querySelector('img'), null);
        assert.equal(part('preview').getAttribute('aria-busy'), null);
    } finally {
        mock.timers.reset();
    }
});

test('an outage in the preview is explained without technical words', async() => {
    const {part} = await open();
    mock.timers.enable({apis: ['setTimeout']});
    try {
        server.state = 'refused';
        choose(part('sort'), 'u_fullname');
        mock.timers.tick(500);
        await settle();
    } finally {
        mock.timers.reset();
    }
    assert.equal(part('preview').textContent, text('error_noanswer'));
});

test('two kinds of rows chosen quickly: the last one counts, whatever answer comes first', async() => {
    const waiting = {};
    let first = true;
    const {root, part, columns, save, saved} = await open({}, {list_fields: ({rowtype}) => {
        if (first) {
            first = false;
            return {groups: FIELDS[rowtype]};
        }
        return new Promise((resolve) => {
            waiting[rowtype] = () => resolve({groups: FIELDS[rowtype]});
        });
    }});
    const pick = (name) => {
        const radio = root.querySelector(`[name="cplus-rowtype"][value="${name}"]`);
        radio.checked = true;
        send(radio, 'change');
    };
    pick('user');
    pick('grade');
    waiting.grade();
    await settle();
    waiting.user();
    await settle();
    assert.ok(part('palette').querySelector('[data-add="g_grade"]'), 'the fields of the last choice');
    assert.deepEqual(columns(), ['u_fullname']);
    save().click();
    await settle();
    assert.equal(saved()[0].definition.rowtype, 'grade');
});

test('another kind of row during an outage: the old choice and all columns stay', async() => {
    const {root, part, columns} = await open();
    server.state = 'down';
    const radio = root.querySelector('[name="cplus-rowtype"][value="user"]');
    radio.checked = true;
    send(radio, 'change');
    await settle();
    assert.equal(root.querySelector('[name="cplus-rowtype"][value="enrolment"]').checked, true);
    assert.deepEqual(columns(), ['u_fullname', 'cc_status']);
    assert.equal(part('error').textContent, text('error_noanswer'));
});

test('without the list of fields the page says so instead of showing "Loading" for ever', async() => {
    const {part, save} = await open({}, {list_fields: () => {
        throw new TypeError('Failed to fetch');
    }});
    assert.equal(part('palette').textContent, text('builder_failed'));
    assert.equal(part('palette').getAttribute('aria-busy'), null);
    assert.equal(part('error').textContent, text('builder_failed'));
    assert.equal(save().disabled, true);
});

test('leaving asks only when something would be lost', async() => {
    const {part} = await open();
    const leave = () => {
        const event = new Event('beforeunload', {cancelable: true});
        window.dispatchEvent(event);
        return event.defaultPrevented;
    };
    assert.equal(leave(), false);
    part('palette').querySelector('[data-add="u_city"]').click();
    await settle();
    assert.equal(leave(), true);
});
