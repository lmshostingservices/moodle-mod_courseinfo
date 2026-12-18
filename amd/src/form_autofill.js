// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Look up a unit's nominal hours in the activity settings form.
 *
 * @module     mod_courseinfo/form_autofill
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

let apiUrl = 'https://lms-labs.com';
let debounceTimer = null;
let hideTimer = null;

/**
 * Show a message under the hours field.
 *
 * @param {HTMLElement} field
 * @param {String} message
 * @param {String} type info, success or warning
 * @param {Number} hideAfter Milliseconds, 0 to keep it.
 */
const showStatus = (field, message, type, hideAfter = 0) => {
    let el = document.getElementById('nominalhours-lookup-status');
    if (!el) {
        el = document.createElement('div');
        el.id = 'nominalhours-lookup-status';
        el.setAttribute('role', 'status');
        field.parentNode.appendChild(el);
    }
    el.className = 'alert alert-' + type + ' py-1 px-2 mt-1 mb-0 small ci-lookup-status';
    el.textContent = message;
    clearTimeout(hideTimer);
    if (hideAfter) {
        hideTimer = setTimeout(() => el.classList.add('d-none'), hideAfter);
    }
};

/**
 * Look up the hours and fill the form.
 *
 * @param {String} unitcode
 * @param {HTMLElement|null} titleField
 * @param {HTMLElement} hoursField
 */
const lookup = async(unitcode, titleField, hoursField) => {
    const code = unitcode.toUpperCase().replace(/\s+/g, '');
    const btn = document.getElementById('btn-lookup-nominalhours');
    const buttonLabel = await getString('lookup_button', 'mod_courseinfo');
    showStatus(hoursField, await getString('lookup_running', 'mod_courseinfo', code), 'info');
    if (btn) {
        btn.disabled = true;
        btn.textContent = await getString('lookup_busy', 'mod_courseinfo');
    }
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 15000);
    try {
        const response = await fetch(apiUrl + '/api/moodle/course-info/nominal-hours/' + encodeURIComponent(code),
            {signal: controller.signal, credentials: 'omit'});
        if (!response.ok) {
            throw new Error(String(response.status));
        }
        const data = await response.json();
        if (titleField && data.unitTitle && !titleField.value.trim()) {
            titleField.value = data.unitTitle;
        }
        if (data.success && data.nominalHours) {
            hoursField.value = data.nominalHours;
            const source = await getString(data.source === 'database' ? 'lookup_source_rto' : 'lookup_source_ncver',
                'mod_courseinfo');
            showStatus(hoursField, await getString('lookup_found', 'mod_courseinfo', {hours: data.nominalHours, source}),
                'success', 5000);
        } else {
            const name = data.unitTitle ? code + ' (' + data.unitTitle + ')' : code;
            showStatus(hoursField, await getString('lookup_notfound', 'mod_courseinfo', name), 'warning', 6000);
        }
    } catch (e) {
        const key = e.name === 'AbortError' ? 'lookup_timeout' : 'lookup_failed';
        showStatus(hoursField, await getString(key, 'mod_courseinfo'), 'warning', 5000);
    } finally {
        clearTimeout(timeout);
        if (btn) {
            btn.disabled = false;
            btn.textContent = buttonLabel;
        }
    }
};

/**
 * Add the lookup button and automatic lookup to the form.
 *
 * @param {String} apiurl LMS Labs address.
 */
export const init = async(apiurl) => {
    apiUrl = apiurl || apiUrl;
    const codeField = document.getElementById('id_unitcode');
    const titleField = document.getElementById('id_unittitle');
    const hoursField = document.getElementById('id_nominalhours');
    if (!codeField || !hoursField || document.getElementById('btn-lookup-nominalhours')) {
        return;
    }
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'btn-lookup-nominalhours';
    btn.className = 'btn btn-primary btn-sm ml-2 ms-2';
    btn.textContent = await getString('lookup_button', 'mod_courseinfo');
    btn.addEventListener('click', async() => {
        const code = codeField.value.trim();
        if (!code) {
            showStatus(hoursField, await getString('lookup_needcode', 'mod_courseinfo'), 'warning', 4000);
            return;
        }
        lookup(code, titleField, hoursField);
    });
    hoursField.parentNode.appendChild(btn);

    codeField.addEventListener('blur', () => {
        if (codeField.value.trim().length >= 6) {
            lookup(codeField.value.trim(), titleField, hoursField);
        }
    });
    codeField.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        if (codeField.value.trim().length >= 6) {
            debounceTimer = setTimeout(() => lookup(codeField.value.trim(), titleField, hoursField), 800);
        }
    });
};
