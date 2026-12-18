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
 * AI Course Information activity page: scan, generate, edit, custom boxes, acknowledgement and print.
 *
 * @module     mod_courseinfo/courseinfo
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import Notification from 'core/notification';
import {getString, getStrings} from 'core/str';
import * as Repository from 'mod_courseinfo/repository';
import * as Editor from 'mod_courseinfo/editor';

/** Activity types that have a readable label string. */
const TYPES = ['contentcreator', 'aiactivities', 'essaymaker', 'knowledgecheck', 'assignment', 'practicalassessment',
    'quiz', 'forum', 'resource', 'videoactivity', 'visuallearning', 'productexplainer', 'aisafetyhazards', 'aisoftskills',
    'aibranchedscenario', 'aianatomy', 'other'];

/** Milliseconds between generation status checks. */
const POLL_INTERVAL = 3000;

let root = null;
let cmid = 0;
let canManage = false;
let enableVol = false;
let primary = '#1a73e8';
let secondary = '#1a73e8';
let heroColour = '';
let activityName = '';
let customBoxes = [];
let editingBoxId = null;

/**
 * Find an element in the page by data-region.
 *
 * @param {String} name
 * @returns {HTMLElement|null}
 */
const region = (name) => root.querySelector('[data-region="' + name + '"]');

/**
 * Show or hide an element.
 *
 * @param {HTMLElement|null} el
 * @param {Boolean} visible
 */
const setVisible = (el, visible) => {
    if (el) {
        el.classList.toggle('d-none', !visible);
    }
};

/**
 * Show a status message (teachers).
 *
 * @param {String} html Message HTML (from language strings or templates).
 * @param {String} type info, success or danger.
 * @param {Boolean} spinner Show a spinner.
 */
const showStatus = (html, type = 'info', spinner = false) => {
    const status = region('status');
    if (!status) {
        return;
    }
    status.className = 'alert alert-' + type + ' mb-3';
    status.innerHTML = (spinner ? '<i class="fa fa-spinner fa-spin mr-2" aria-hidden="true"></i> ' : '') + html;
};

/**
 * Hide the status message.
 */
const hideStatus = () => setVisible(region('status'), false);

/**
 * Show an error from a web service call or a message.
 *
 * @param {Object|String} error
 */
const showError = (error) => {
    const message = typeof error === 'string' ? error : (error && (error.message || error.error)) || '';
    if (!message) {
        Notification.exception(error);
        return;
    }
    const div = document.createElement('div');
    div.textContent = message;
    showStatus('<i class="fa fa-exclamation-triangle mr-2" aria-hidden="true"></i> ' + div.innerHTML, 'danger');
};

/**
 * Remove text inside Font Awesome icons and force the icon font (AI output sometimes breaks icons).
 *
 * @param {HTMLElement|null} container
 */
const fixIcons = (container) => {
    if (!container) {
        return;
    }
    container.querySelectorAll('i.fa, i[class*="fa-"], span.fa').forEach((el) => {
        Array.from(el.childNodes).forEach((node) => {
            if (node.nodeType === Node.TEXT_NODE) {
                el.removeChild(node);
            }
        });
        el.style.setProperty('font-family', 'FontAwesome, "Font Awesome 6 Free", "Font Awesome 5 Free"', 'important');
        el.style.setProperty('font-weight', '900', 'important');
        el.style.setProperty('font-style', 'normal', 'important');
        el.style.setProperty('display', 'inline-block', 'important');
    });
    // Scroll-reveal cards start hidden and rely on a script that is never run here.
    container.querySelectorAll('.ci-reveal').forEach((el) => {
        el.style.setProperty('opacity', '1', 'important');
        el.style.setProperty('animation', 'none', 'important');
        el.style.setProperty('transform', 'none', 'important');
        el.style.setProperty('visibility', 'visible', 'important');
    });
};

/**
 * Clean generated HTML before it is shown: no document tags, scripts, narrow centring, negative margins,
 * text inside icons, or fonts in its style blocks.
 *
 * @param {String} html
 * @returns {String}
 */
const cleanGeneratedHtml = (html) => {
    if (!html) {
        return '';
    }
    return html
        .replace(/<!DOCTYPE[^>]*>/gi, '')
        .replace(/<\/?(html|body)[^>]*>/gi, '')
        .replace(/<head[^>]*>[\s\S]*?<\/head>/gi, '')
        .replace(/<meta[^>]*>/gi, '')
        .replace(/<script[^>]*>[\s\S]*?<\/script>/gi, '')
        .replace(/max-width\s*:\s*\d+(?:\.\d+)?px\s*;?\s*margin\s*:\s*0\s+auto/gi, 'width:100%')
        .replace(/margin\s*:\s*0\s+auto\s*;?\s*max-width\s*:\s*\d+(?:\.\d+)?px/gi, 'width:100%')
        .replace(/margin-(left|right)\s*:\s*-[\d.]+[a-z%]*/gi, 'margin-$1:0')
        .replace(/<i([^>]*class="[^"]*\bfa\b[^"]*"[^>]*)>([^<]*)<\/i>/gi, '<i$1></i>')
        .replace(/(<style[^>]*>)([\s\S]*?)(<\/style>)/gi, (match, open, css, close) =>
            open + css.replace(/font-family\s*:[^;!}]*(!important)?\s*;?/gi, '') + close)
        .trim();
};

/* -- Banner colour ------------------------------------------------------------------------------ */

/**
 * The generated page's banner.
 *
 * @returns {HTMLElement|null}
 */
const heroHeader = () => {
    const generated = region('generated');
    return generated ? generated.querySelector('.ci-header') : null;
};

/**
 * Paint the banner.
 *
 * @param {String} colour
 */
const applyHeroColour = (colour) => {
    if (!colour) {
        return;
    }
    // The stylesheet paints .ci-header from this variable, so nothing is written into the page HTML.
    root.style.setProperty('--ci-hero', colour);
    root.classList.add('ci-has-hero');
};

/**
 * Put a "Change colour" button on the banner (teachers).
 */
const addHeroButton = async() => {
    const header = heroHeader();
    if (!canManage || !header) {
        return;
    }
    const old = header.querySelector('[data-action="hero-pick"]');
    if (old) {
        old.remove();
    }
    if (window.getComputedStyle(header).position === 'static') {
        header.style.position = 'relative';
    }
    const {html} = await Templates.renderForPromise('mod_courseinfo/hero_edit_button', {});
    header.insertAdjacentHTML('beforeend', html);
};

/**
 * Remove the banner button, so it is not saved with the page.
 */
const removeHeroButton = () => {
    const btn = root.querySelector('[data-region="generated"] [data-action="hero-pick"]');
    if (btn) {
        btn.remove();
    }
};

/**
 * Wire the colour picker.
 */
const initHeroPicker = () => {
    const picker = region('hero-colour');
    if (!picker) {
        return;
    }
    picker.addEventListener('input', () => applyHeroColour(picker.value));
    picker.addEventListener('change', () => {
        heroColour = picker.value;
        applyHeroColour(heroColour);
        Repository.saveHeroColour(cmid, heroColour).catch(showError);
    });
};

/* -- Scan ---------------------------------------------------------------------------------------- */

/**
 * Format minutes as "45 min", "2h" or "1h 30m".
 *
 * @param {Number} mins
 * @returns {Promise<String>}
 */
const formatMinutes = (mins) => {
    if (!mins) {
        return Promise.resolve('-');
    }
    if (mins < 60) {
        return getString('minshort', 'mod_courseinfo', mins);
    }
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    return m > 0 ? getString('hm', 'mod_courseinfo', {h, m}) : getString('h', 'mod_courseinfo', h);
};

/**
 * Scan the course and show the result.
 */
const scan = async() => {
    showStatus(await getString('scanningactivities', 'mod_courseinfo'), 'info', true);
    try {
        const result = await Repository.scanActivities(cmid);
        const labels = await getStrings(TYPES.map((key) => ({key: 'type_' + key, component: 'mod_courseinfo'})));
        const untitled = await getString('untitled', 'mod_courseinfo');
        const activities = await Promise.all(result.activities.map(async(act, i) => {
            const idx = TYPES.indexOf(act.type);
            return {
                num: i + 1,
                name: act.name || untitled,
                type: act.type,
                typelabel: idx >= 0 ? labels[idx] : (act.typelabel || act.type),
                section: act.section,
                time: await formatMinutes(act.minutes),
            };
        }));
        const context = {
            total: result.total,
            hasenv: result.aicourseformat || result.aitutor || result.aisupport,
            aicourseformat: result.aicourseformat,
            aitutor: result.aitutor,
            aisupport: result.aisupport,
            hasactivities: activities.length > 0,
            activities,
            volumehtml: enableVol ? result.volumehtml : '',
        };
        const {html, js} = await Templates.renderForPromise('mod_courseinfo/scan_results', context);
        const target = region('scan-results');
        Templates.replaceNodeContents(target, html, js);
        setVisible(target, true);
        hideStatus();
    } catch (e) {
        showError(e);
    }
};

/* -- Generate ------------------------------------------------------------------------------------ */

/**
 * Ask the teacher to confirm, with the credit cost and balance, then generate.
 *
 * @param {HTMLElement} button
 */
const confirmAndGenerate = async(button) => {
    const label = button.querySelector('[data-region="generate-label"]');
    const original = label.textContent;
    button.disabled = true;
    label.textContent = await getString('checkingcredits', 'mod_courseinfo');
    let credits;
    try {
        credits = await Repository.getCredits(cmid);
    } catch (e) {
        credits = {success: false, cost: 100};
    }
    button.disabled = false;
    label.textContent = original;

    const [title, generate] = await getStrings([
        {key: 'generatecourseinfo', component: 'mod_courseinfo'},
        {key: 'generate', component: 'mod_courseinfo'},
    ]);
    let question;
    if (credits.byok) {
        question = await getString('ownaiconfirm', 'mod_courseinfo');
    } else if (!credits.success) {
        question = await getString('creditunknown', 'mod_courseinfo', credits.cost);
    } else if (credits.credits !== -1 && credits.credits < credits.cost) {
        showStatus(await getString('creditinsufficient', 'mod_courseinfo',
            {cost: credits.cost, balance: credits.credits}), 'danger');
        return;
    } else {
        const unlimited = await getString('creditunlimited', 'mod_courseinfo');
        const balance = credits.credits === -1 ? unlimited : await getString('credits', 'mod_courseinfo', credits.credits);
        const after = credits.credits === -1 ? unlimited
            : await getString('credits', 'mod_courseinfo', credits.credits - credits.cost);
        question = (await getString('creditcost', 'mod_courseinfo', credits.cost)) + '<br><br>' +
            (await getString('creditbalance', 'mod_courseinfo', balance)) + '<br>' +
            (await getString('creditafter', 'mod_courseinfo', after));
    }
    try {
        await Notification.saveCancelPromise(title, question, generate);
    } catch (e) {
        return; // Cancelled.
    }
    startGeneration(button);
};

/**
 * Start a generation job and wait for it.
 *
 * @param {HTMLElement} button
 */
const startGeneration = async(button) => {
    button.disabled = true;
    showStatus(await getString('generatingwait', 'mod_courseinfo'), 'info', true);
    const generated = region('generated');
    generated.classList.add('ci-fading');
    try {
        const start = await Repository.startGeneration(cmid, primary, secondary);
        if (!start.success) {
            throw new Error(start.error);
        }
        await pollJob(start.jobid, button);
    } catch (e) {
        generated.classList.remove('ci-fading');
        button.disabled = false;
        showError(e);
    }
};

/**
 * Wait for a job, then show the page.
 *
 * @param {String} jobid
 * @param {HTMLElement} button
 */
const pollJob = async(jobid, button) => {
    let status;
    do {
        await new Promise((resolve) => setTimeout(resolve, POLL_INTERVAL));
        status = await Repository.getGenerationStatus(cmid, jobid);
    } while (status.status === 'pending');
    if (status.status !== 'done') {
        throw new Error(status.error || await getString('generationfailed', 'mod_courseinfo'));
    }
    await showGenerated(status, button);
};

/**
 * Show a finished page.
 *
 * @param {Object} result get_generation_status result.
 * @param {HTMLElement} button
 */
const showGenerated = async(result, button) => {
    const generated = region('generated');
    generated.innerHTML = cleanGeneratedHtml(result.html);
    fixIcons(generated);
    if (heroColour) {
        applyHeroColour(heroColour);
    }
    await addHeroButton();
    generated.classList.remove('ci-fading');
    generated.scrollIntoView({behavior: 'smooth', block: 'start'});

    root.querySelectorAll('[data-needs-content]').forEach((el) => setVisible(el, true));
    if (enableVol && result.volumehtml) {
        region('volume').innerHTML = result.volumehtml;
    }
    const {html} = await Templates.renderForPromise('mod_courseinfo/generation_done', {
        compliancechecked: result.compliancechecked,
        compliant: result.compliant,
        score: result.score,
        missingcount: result.missing.length,
        missingtext: result.missing.join('; '),
    });
    showStatus(html, 'success');
    button.querySelector('[data-region="generate-label"]').textContent =
        await getString('regeneratecourseinfo', 'mod_courseinfo');
    button.disabled = false;
};

/* -- Edit the page ------------------------------------------------------------------------------- */

let originalHtml = '';

/**
 * Turn editing on or off.
 *
 * @param {Boolean} enable
 * @param {Boolean} restore Put back the page as it was (cancel).
 */
const toggleEdit = async(enable, restore = false) => {
    const generated = region('generated');
    if (enable) {
        removeHeroButton();
        originalHtml = generated.innerHTML;
        generated.contentEditable = 'true';
        generated.classList.add('ci-editing');
        if (!root.querySelector('[data-region="page-toolbar"]')) {
            const {html} = await Templates.renderForPromise('mod_courseinfo/editor_toolbar', {full: true});
            const wrap = document.createElement('div');
            wrap.dataset.region = 'page-toolbar';
            wrap.className = 'ci-page-toolbar';
            wrap.innerHTML = html;
            generated.parentNode.insertBefore(wrap, generated);
            Editor.attach(wrap.querySelector('[data-region="rte-toolbar"]'), generated);
        }
        generated.focus();
    } else {
        if (restore) {
            generated.innerHTML = originalHtml;
        }
        generated.contentEditable = 'false';
        generated.classList.remove('ci-editing');
        const toolbar = root.querySelector('[data-region="page-toolbar"]');
        if (toolbar) {
            toolbar.remove();
        }
        await addHeroButton();
    }
    ['edit', 'print', 'generate', 'scan', 'add-box'].forEach((action) =>
        setVisible(root.querySelector('[data-action="' + action + '"]'), !enable));
    ['save-edit', 'cancel-edit'].forEach((action) =>
        setVisible(root.querySelector('[data-action="' + action + '"]'), enable));
};

/**
 * Save the edited page.
 */
const saveEdit = async() => {
    showStatus(await getString('saving', 'mod_courseinfo'), 'info', true);
    try {
        await Repository.saveContent(cmid, region('generated').innerHTML);
        hideStatus();
        await toggleEdit(false);
    } catch (e) {
        showError(e);
    }
};

/* -- Custom boxes -------------------------------------------------------------------------------- */

/**
 * Boxes in display order.
 *
 * @returns {Array}
 */
const sortedBoxes = () => customBoxes.slice().sort((a, b) => a.position - b.position);

/**
 * Re-number positions 0, 10, 20 ... in display order.
 */
const normalisePositions = () => {
    customBoxes = sortedBoxes();
    customBoxes.forEach((box, i) => {
        box.position = i * 10;
    });
};

/**
 * Save the boxes and redraw them.
 */
const persistBoxes = async() => {
    const result = await Repository.saveBoxes(cmid, customBoxes.map((b) => ({
        id: b.id, icon: b.icon, heading: b.heading, body: b.body, position: b.position,
    })));
    customBoxes = result.boxes;
    await renderBoxes();
};

/**
 * Draw the boxes.
 */
const renderBoxes = async() => {
    const container = region('custom-boxes');
    let html = '';
    for (const box of sortedBoxes()) {
        const rendered = await Templates.renderForPromise('mod_courseinfo/custom_box', Object.assign({canmanage: true}, box));
        html += rendered.html;
    }
    container.innerHTML = html;
};

/**
 * Move a box up (-1) or down (1).
 *
 * @param {String} id
 * @param {Number} direction
 */
const moveBox = (id, direction) => {
    const sorted = sortedBoxes();
    const index = sorted.findIndex((b) => b.id === id);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= sorted.length) {
        return;
    }
    const tmp = sorted[index].position;
    sorted[index].position = sorted[target].position;
    sorted[target].position = tmp;
    customBoxes = sorted;
    normalisePositions();
    persistBoxes().catch(showError);
};

/**
 * Ask, then delete a box.
 *
 * @param {String} id
 */
const deleteBox = async(id) => {
    const [title, question, label] = await getStrings([
        {key: 'deletebox', component: 'mod_courseinfo'},
        {key: 'deleteboxconfirm', component: 'mod_courseinfo'},
        {key: 'delete', component: 'core'},
    ]);
    try {
        await Notification.deleteCancelPromise(title, question, label);
    } catch (e) {
        return;
    }
    customBoxes = customBoxes.filter((b) => b.id !== id);
    persistBoxes().catch(showError);
};

/**
 * Select an icon in the box editor.
 *
 * @param {String} icon
 */
const selectIcon = (icon) => {
    region('icon-picker').querySelectorAll('[data-icon]').forEach((btn) => {
        const selected = btn.dataset.icon === icon;
        btn.classList.toggle('ci-selected', selected);
        btn.setAttribute('aria-selected', selected ? 'true' : 'false');
    });
    region('icon-picker').dataset.selected = icon;
};

/**
 * Fill the position menu: first, after each other box, last.
 *
 * @param {Object|null} box The box being edited.
 */
const fillPositions = async(box) => {
    const select = region('box-position');
    select.innerHTML = '';
    const others = sortedBoxes().filter((b) => !box || b.id !== box.id);
    const add = (value, text) => {
        const option = document.createElement('option');
        option.value = value;
        option.textContent = text;
        select.appendChild(option);
    };
    if (!others.length) {
        add(0, await getString('positiononly', 'mod_courseinfo'));
        return;
    }
    add(-5, await getString('positionfirst', 'mod_courseinfo'));
    for (const [i, other] of others.entries()) {
        const name = other.heading || await getString('boxn', 'mod_courseinfo', i + 1);
        add(other.position + 5, await getString('positionafter', 'mod_courseinfo', name));
    }
    add(9999, await getString('positionlast', 'mod_courseinfo'));
    if (box) {
        // Pick the option nearest to the box's place.
        let best = select.options[0];
        Array.from(select.options).forEach((option) => {
            if (Math.abs(option.value - box.position) < Math.abs(best.value - box.position)) {
                best = option;
            }
        });
        best.selected = true;
    } else {
        select.value = '9999';
    }
};

/**
 * Open the box editor.
 *
 * @param {String|null} id Box to edit, or null for a new box.
 */
const openBoxModal = async(id) => {
    editingBoxId = id;
    const box = id ? customBoxes.find((b) => b.id === id) : null;
    region('box-modal-title').textContent = await getString(box ? 'editbox_title' : 'addbox_title', 'mod_courseinfo');
    selectIcon(box ? box.icon : 'fa-info-circle');
    const heading = region('box-heading');
    heading.value = box ? box.heading : '';
    heading.classList.remove('is-invalid');
    const body = region('box-body');
    body.innerHTML = box ? box.body : '';
    Editor.attach(region('box-modal').querySelector('[data-region="rte-toolbar"]'), body);
    await fillPositions(box);
    setVisible(region('box-modal'), true);
    document.body.classList.add('ci-modal-open');
    heading.focus();
};

/**
 * Close the box editor.
 */
const closeBoxModal = () => {
    setVisible(region('box-modal'), false);
    document.body.classList.remove('ci-modal-open');
    editingBoxId = null;
};

/**
 * Save the box being edited.
 */
const commitBox = async() => {
    const heading = region('box-heading');
    if (!heading.value.trim()) {
        heading.classList.add('is-invalid');
        heading.setAttribute('aria-invalid', 'true');
        heading.focus();
        return;
    }
    heading.classList.remove('is-invalid');
    heading.removeAttribute('aria-invalid');
    const values = {
        icon: region('icon-picker').dataset.selected || 'fa-info-circle',
        heading: heading.value.trim(),
        body: region('box-body').innerHTML,
        position: parseInt(region('box-position').value, 10) || 0,
    };
    const existing = editingBoxId ? customBoxes.find((b) => b.id === editingBoxId) : null;
    if (existing) {
        Object.assign(existing, values);
    } else {
        customBoxes.push(Object.assign({id: 'box-' + Date.now()}, values));
    }
    normalisePositions();
    try {
        await persistBoxes();
        closeBoxModal();
    } catch (e) {
        showError(e);
    }
};

/* -- Learner acknowledgement --------------------------------------------------------------------- */

/**
 * Record the learner's acknowledgement.
 *
 * @param {HTMLElement} button
 */
const acknowledge = async(button) => {
    const checkbox = region('ack-checkbox');
    const error = region('ack-error');
    if (!checkbox.checked) {
        error.textContent = await getString('acktickfirst', 'mod_courseinfo');
        setVisible(error, true);
        checkbox.focus();
        return;
    }
    setVisible(error, false);
    button.disabled = true;
    try {
        const result = await Repository.acknowledge(cmid);
        const {html, js} = await Templates.renderForPromise('mod_courseinfo/ack_confirmed',
            {ackdate: result.date, activityname: activityName});
        Templates.replaceNodeContents(region('ack'), html, js);
    } catch (e) {
        button.disabled = false;
        error.textContent = await getString('ackfailed', 'mod_courseinfo');
        setVisible(error, true);
    }
};

/* -- Print --------------------------------------------------------------------------------------- */

/**
 * Open the page and its boxes in a print window, styled with this site's own stylesheets.
 */
const printPage = async() => {
    const generated = region('generated');
    const boxes = region('custom-boxes');
    const title = await getString('printtitle', 'mod_courseinfo');
    const win = window.open('', '_blank');
    if (!win) {
        return;
    }
    const doc = win.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title></title></head><body class="ci-print"></body></html>');
    doc.close();
    doc.title = title;
    document.querySelectorAll('link[rel="stylesheet"]').forEach((link) => {
        const copy = doc.createElement('link');
        copy.rel = 'stylesheet';
        copy.href = link.href;
        doc.head.appendChild(copy);
    });
    const wrap = doc.createElement('div');
    wrap.id = 'courseinfo-app';
    wrap.className = root.className;
    wrap.setAttribute('style', root.getAttribute('style') || '');
    wrap.innerHTML = '<div id="courseinfo-generated">' + generated.innerHTML + '</div>' +
        (boxes ? '<div id="courseinfo-custom-boxes">' + boxes.innerHTML + '</div>' : '');
    wrap.querySelectorAll('[data-action], .ci-box-controls').forEach((el) => el.remove());
    doc.body.appendChild(wrap);
    setTimeout(() => win.print(), 600);
};

/* -- Init ---------------------------------------------------------------------------------------- */

/**
 * Handle clicks on the page.
 *
 * @param {Event} e
 */
const onClick = (e) => {
    const target = e.target.closest('[data-action]');
    if (!target || !root.contains(target)) {
        return;
    }
    const box = target.closest('[data-box-id]');
    const boxid = box ? box.dataset.boxId : null;
    switch (target.dataset.action) {
        case 'print': printPage(); break;
        case 'acknowledge': acknowledge(target); break;
        case 'scan': scan(); break;
        case 'generate': confirmAndGenerate(target); break;
        case 'edit': toggleEdit(true); break;
        case 'cancel-edit': toggleEdit(false, true); break;
        case 'save-edit': saveEdit(); break;
        case 'add-box': openBoxModal(null); break;
        case 'box-up': moveBox(boxid, -1); break;
        case 'box-down': moveBox(boxid, 1); break;
        case 'box-edit': openBoxModal(boxid); break;
        case 'box-delete': deleteBox(boxid); break;
        case 'box-close': closeBoxModal(); break;
        case 'box-save': commitBox(); break;
        case 'hero-pick': {
            e.stopPropagation();
            const picker = region('hero-colour');
            if (picker) {
                picker.click();
            }
            break;
        }
        default: return;
    }
    e.preventDefault();
};

/**
 * Start the page.
 *
 * @param {String} selector The page's root element.
 */
export const init = (selector) => {
    root = document.querySelector(selector);
    if (!root) {
        return;
    }
    cmid = parseInt(root.dataset.cmid, 10);
    canManage = root.dataset.canmanage === '1';
    enableVol = root.dataset.enablevol === '1';
    primary = root.dataset.primary || primary;
    secondary = root.dataset.secondary || primary;
    heroColour = root.dataset.herocolour || '';
    activityName = root.dataset.activityname || '';

    fixIcons(region('generated'));
    applyHeroColour(heroColour);
    root.addEventListener('click', onClick);

    if (!canManage) {
        return;
    }
    initHeroPicker();
    addHeroButton();

    const picker = region('icon-picker');
    picker.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-icon]');
        if (btn) {
            selectIcon(btn.dataset.icon);
        }
    });
    const modal = region('box-modal');
    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            closeBoxModal();
        }
    });
    modal.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeBoxModal();
        }
    });

    Repository.getBoxes(cmid).then((result) => {
        customBoxes = result.boxes;
        return customBoxes;
    }).catch(Notification.exception);
};
