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
 * Formatting toolbar for the page editor and the custom box editor.
 *
 * @module     mod_courseinfo/editor
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/**
 * Wire a toolbar (rendered from mod_courseinfo/editor_toolbar) to an editable element.
 *
 * @param {HTMLElement} toolbar
 * @param {HTMLElement} editable
 */
export const attach = (toolbar, editable) => {
    if (!toolbar || toolbar.dataset.attached) {
        return;
    }
    toolbar.dataset.attached = '1';
    let savedRange = null;

    const saveSelection = () => {
        const sel = window.getSelection();
        if (sel && sel.rangeCount > 0) {
            savedRange = sel.getRangeAt(0).cloneRange();
        }
    };
    const restoreSelection = () => {
        if (savedRange) {
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(savedRange);
        }
    };

    // Keep the selection in the editable area when a toolbar button is pressed.
    toolbar.addEventListener('mousedown', (e) => {
        if (e.target.closest('input, select')) {
            saveSelection();
            return;
        }
        e.preventDefault();
    });

    toolbar.addEventListener('click', async(e) => {
        const btn = e.target.closest('button[data-rte]');
        if (!btn) {
            return;
        }
        editable.focus();
        const cmd = btn.dataset.rte;
        if (cmd === 'createLink') {
            saveSelection();
            const prompt = await getString('rte_enterurl', 'mod_courseinfo');
            // eslint-disable-next-line no-alert
            const url = window.prompt(prompt, 'https://');
            restoreSelection();
            if (url && /^(https?:|mailto:)/i.test(url.trim())) {
                document.execCommand('createLink', false, url.trim());
            }
            return;
        }
        document.execCommand(cmd, false, null);
    });

    toolbar.querySelectorAll('select[data-rte]').forEach((select) => {
        select.addEventListener('change', () => {
            restoreSelection();
            editable.focus();
            if (select.dataset.rte === 'formatBlock') {
                document.execCommand('formatBlock', false, '<' + select.value + '>');
                select.value = 'p';
            } else {
                document.execCommand('fontSize', false, select.value);
                select.value = '3';
            }
        });
    });

    toolbar.querySelectorAll('input[data-rte-colour]').forEach((input) => {
        const bar = input.parentNode.querySelector('[data-region="colour-bar"]');
        input.addEventListener('input', () => {
            if (bar) {
                bar.style.background = input.value;
            }
            restoreSelection();
            document.execCommand(input.dataset.rteColour, false, input.value);
        });
    });
};
