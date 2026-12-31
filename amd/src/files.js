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
 * Loads the page again when a file that was ordered is finished.
 *
 * @module     report_complianceplus/files
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';

/** @type {number} First pause in milliseconds. It grows, because a large packet takes minutes. */
const PAUSE = 5000;

/** @type {number} Longest pause in milliseconds. */
const LONGEST = 60000;

/**
 * Asks for the state of the first file that is not finished.
 *
 * @param {number} id
 * @param {number} pause
 */
const watch = (id, pause) => {
    window.setTimeout(async() => {
        let finished = false;
        // A tab in the background asks nothing. Unfinished input in the form would be lost by a reload.
        const typing = document.activeElement?.closest('form');
        if (!document.hidden && !typing) {
            try {
                const file = await Promise.resolve(fetchMany([{methodname: 'report_complianceplus_get_packet', args: {id}}])[0]);
                finished = !['waiting', 'running'].includes(file.status);
            } catch (error) {
                // Signed out or offline: the page still shows the last state.
                window.console.warn(error);
            }
        }
        if (finished) {
            window.location.reload();
        } else {
            watch(id, Math.min(LONGEST, pause * 1.3));
        }
    }, pause);
};

/**
 * Starts to watch.
 */
export const init = () => {
    const item = document.querySelector('[data-region="report_complianceplus-files"] [data-waiting]');
    if (item) {
        watch(Number(item.dataset.waiting), PAUSE);
    }
};
