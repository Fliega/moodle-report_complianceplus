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
 * The start page with its figures, and the list of files that are being made.
 *
 * @module     report_complianceplus/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {load, page, seen, server, settle, template, text, type} from './kit/moodle.mjs';

const TILES = {tiles: [{key: 'overdue', label: 'Overdue', value: 3, url: '#', alert: true}], next: {text: 'A & B <img src=x>', url: '/view.php?preset=overdue'}};

/**
 * Opens the start page.
 *
 * @param {String} [state] How the server behaves
 * @returns {Promise<Object>}
 */
const start = async(state = 'ok') => {
    page(template('index', {contextid: 5}));
    // The console is for developers; here it would only fill the report of the tests.
    mock.method(console, 'error', () => undefined);
    server.state = state;
    server.answers({get_overview: TILES});
    const running = (await load('overview')).init();
    await settle();
    return {running, tiles: document.querySelector('[data-region="tiles"]'), next: document.querySelector('[data-region="next"]')};
};

test('the start page shows the figures and leads to the next step', async() => {
    const {tiles, next} = await start();
    assert.match(tiles.textContent, /3/);
    assert.equal(tiles.getAttribute('aria-busy'), null);
    assert.equal(next.hidden, false);
    assert.equal(next.querySelector('a').getAttribute('href'), '/view.php?preset=overdue');
    assert.equal(next.textContent, 'A & B <img src=x>');
    assert.equal(next.querySelector('img'), null);
});

for (const state of ['refused', 'down', 'garbage', 'loggedout']) {
    test(`the start page stays usable when the server is ${state}`, async() => {
        const {tiles, next} = await start(state);
        assert.equal(tiles.textContent.trim(), text('overview_failed'));
        assert.equal(tiles.getAttribute('aria-busy'), null);
        assert.equal(next.hidden, true);
        assert.deepEqual(seen.signin, [], 'nobody is sent away from the page');
    });
}

test('figures that never arrive end in a message', async() => {
    mock.timers.enable({apis: ['setTimeout']});
    try {
        const {tiles} = await start('hanging');
        assert.equal(tiles.getAttribute('aria-busy'), 'true');
        mock.timers.tick(121000);
        await settle();
        assert.equal(tiles.textContent.trim(), text('overview_failed'));
    } finally {
        mock.timers.reset();
    }
});

/**
 * Opens the page of the packets with one file that is being made. Time stands still until tick() is called.
 *
 * @param {Object} answers One state after the other
 * @returns {Promise<Object>}
 */
const files = async(answers) => {
    page(template('packets', {form: '<form id="order"><input name="title" type="text"></form>', hasfiles: true,
        files: [{id: 7, name: 'State board', open: true, status: 'Waiting'}, {id: 6, name: 'Older', status: 'Ready', url: '#'}]}));
    mock.method(console, 'warn', () => undefined);
    mock.timers.reset();
    mock.timers.enable({apis: ['setTimeout']});
    server.answers({get_packet: () => ({status: answers.length > 1 ? answers.shift() : answers[0]})});
    await (await load('files')).init();
    return {
        tick: async(time) => {
            mock.timers.tick(time);
            await settle();
        },
        asked: () => server.named('get_packet').length,
        pill: () => document.querySelector('[data-waiting] .cplus-pill').textContent,
    };
};

test('the page loads again when the file is finished, and asks less and less often', async(context) => {
    context.after(() => mock.timers.reset());
    const {tick, asked} = await files(['waiting', 'running', 'ready']);
    await tick(5000);
    await tick(5000);
    assert.equal(asked(), 1);
    await tick(1500);
    assert.equal(asked(), 2);
    assert.deepEqual(seen.went, []);
    await tick(8450);
    assert.deepEqual(seen.went, ['reload']);
    await tick(600000);
    assert.equal(asked(), 3);
    assert.deepEqual(server.requests[0].args, {id: 7});
});

test('a title that somebody has typed is not lost, also when the field was left', async(context) => {
    context.after(() => mock.timers.reset());
    const {tick, pill} = await files(['ready']);
    const field = document.querySelector('[name="title"]');
    type(field, 'Second packet');
    field.blur();
    await tick(5000);
    assert.deepEqual(seen.went, []);
    assert.equal(pill(), text('file_done'));
    assert.equal(field.value, 'Second packet');
});

test('an outage does not end the waiting, an ended login does, and neither leaves the page', async(context) => {
    context.after(() => mock.timers.reset());
    const {tick, asked} = await files(['ready']);
    server.state = 'hanging';
    await tick(5000);
    await tick(121000);
    server.state = 'down';
    await tick(6500);
    assert.equal(asked(), 2);
    server.state = 'ok';
    await tick(8450);
    assert.deepEqual(seen.went, ['reload']);

    const second = await files(['ready']);
    server.state = 'loggedout';
    await second.tick(5000);
    await second.tick(600000);
    assert.equal(second.asked(), 1);
    assert.deepEqual([seen.signin, seen.went], [[], []]);
});
