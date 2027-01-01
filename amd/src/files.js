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
 * Loads the page again when a file that was ordered is finished. Text that somebody is typing into the form is never lost.
 *
 * @module     report_complianceplus/files
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {isLoggedOut, request} from 'report_complianceplus/request';

/** @type {number} First pause in milliseconds. It grows, because a large packet takes minutes. */
const PAUSE = 5000;

/** @type {number} Longest pause in milliseconds. */
const LONGEST = 60000;

/** @type {string} Text for somebody whose form keeps the page from loading again. */
let done = '';

/**
 * Asks for the state of the first file that is not finished.
 *
 * @param {HTMLElement} item
 * @param {number} pause
 */
const watch = (item, pause) => {
    window.setTimeout(async() => {
        // A tab in the background asks nothing.
        if (!document.hidden) {
            try {
                const {status} = await request('get_packet', {id: Number(item.dataset.waiting)});
                if (!['waiting', 'running'].includes(status)) {
                    finish(item);
                    return;
                }
            } catch (error) {
                // The page still shows the last state. After the end of the login no further question helps.
                window.console.warn(error);
                if (isLoggedOut(error)) {
                    return;
                }
            }
        }
        watch(item, Math.min(LONGEST, pause * 1.3));
    }, pause);
};

/**
 * Shows the finished file. A form in use would lose its content with a new page, so there the person decides.
 *
 * @param {HTMLElement} item
 */
const finish = (item) => {
    if (document.querySelector('form[data-changed]') || document.activeElement?.closest('form')) {
        item.querySelector('.cplus-pill').textContent = done;
    } else {
        window.location.reload();
    }
};

/**
 * Starts to watch.
 */
export const init = async() => {
    const item = document.querySelector('[data-region="report_complianceplus-files"] [data-waiting]');
    if (!item) {
        return;
    }
    ['input', 'change'].forEach((name) => document.addEventListener(name, (event) => {
        event.target.closest('form')?.setAttribute('data-changed', '1');
    }));
    done = await getString('file_done', 'report_complianceplus');
    watch(item, PAUSE);
};
