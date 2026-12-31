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
 * Loads the figures of the start page. They can take a moment on a large site, so the page does not wait for them.
 *
 * @module     report_complianceplus/overview
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import Pending from 'core/pending';
import {render} from 'core/templates';
import {getString} from 'core/str';

/**
 * Shows figures and the next step.
 */
export const init = async() => {
    const root = document.querySelector('[data-region="report_complianceplus-overview"]');
    if (!root) {
        return;
    }
    const pending = new Pending('report_complianceplus/overview');
    const tiles = root.querySelector('[data-region="tiles"]');
    try {
        const data = await Promise.resolve(fetchMany([{
            methodname: 'report_complianceplus_get_overview',
            args: {contextid: Number(root.dataset.contextid)},
        }])[0]);
        tiles.innerHTML = await render('report_complianceplus/tiles', data);
        const next = root.querySelector('[data-region="next"]');
        next.hidden = false;
        const text = document.createElement(data.next.url ? 'a' : 'span');
        if (data.next.url) {
            text.href = data.next.url;
        }
        text.textContent = data.next.text;
        next.replaceChildren(text);
    } catch (error) {
        const item = document.createElement('p');
        item.className = 'cplus-tile';
        item.textContent = await getString('overview_failed', 'report_complianceplus');
        tiles.replaceChildren(item);
        window.console.error(error);
    }
    tiles.removeAttribute('aria-busy');
    pending.resolve();
};
