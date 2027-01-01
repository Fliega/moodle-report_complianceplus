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
 * Asks the web services of the plugin, so that an outage or an ended login never costs anybody their work.
 *
 * Moodle opens the sign-in page when a request finds the login ended, and waits without limit for a server that does not
 * answer. Here such a request fails instead, and the page can say what has happened.
 *
 * @module     report_complianceplus/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import Config from 'core/config';

/** @type {number} Longest wait for an answer in milliseconds. Reports on a large site take their time. */
const PATIENCE = 120000;

/** @type {boolean} Whether the last request found the login ended. */
let ended = false;

/**
 * Whether a request failed because the login has ended.
 *
 * @param {object} error
 * @returns {boolean}
 */
export const isLoggedOut = (error) => ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'].includes(error?.errorcode);

/**
 * Takes over the key of a new login. Somebody who logs in again in another tab can go on in this one.
 *
 * It counts only when the same person has logged in: at a shared computer, nothing may be saved in the name of the next one.
 */
const renew = async() => {
    const page = await fetch(window.location.href, {credentials: 'same-origin'});
    const text = await page.text();
    const key = text.match(/"sesskey":"(\w+)"/)?.[1];
    const user = text.match(/"userId":(\d+)/)?.[1];
    if (!key || Number(user) !== Number(Config.userId)) {
        throw Object.assign(new Error('The login has ended'), {errorcode: 'servicerequireslogin'});
    }
    Config.sesskey = key;
};

/**
 * Calls a web service.
 *
 * @param {string} name Without the name of the plugin
 * @param {object} args
 * @returns {Promise<object>}
 */
export const request = async(name, args) => {
    let timer = 0;
    const late = new Promise((resolve, reject) => {
        timer = window.setTimeout(() => reject(new Error('timeout')), PATIENCE);
    });
    const ask = async() => {
        if (ended) {
            await renew();
        }
        // The fourth value keeps Moodle from leaving the page when the login has ended.
        return fetchMany([{methodname: `report_complianceplus_${name}`, args}], true, true, true, PATIENCE)[0];
    };
    try {
        const data = await Promise.race([ask(), late]);
        ended = false;
        return data;
    } catch (error) {
        ended = isLoggedOut(error);
        throw error;
    } finally {
        window.clearTimeout(timer);
    }
};
