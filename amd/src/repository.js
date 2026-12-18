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
 * Web service calls of the AI Course Information activity.
 *
 * @module     mod_courseinfo/repository
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/**
 * Call one web service.
 *
 * @param {String} methodname
 * @param {Object} args
 * @returns {Promise}
 */
const call = (methodname, args) => Ajax.call([{methodname, args}])[0];

export const scanActivities = (cmid) => call('mod_courseinfo_scan_activities', {cmid});

export const getCredits = (cmid) => call('mod_courseinfo_get_credits', {cmid});

export const startGeneration = (cmid, primarycolour, secondarycolour) =>
    call('mod_courseinfo_start_generation', {cmid, primarycolour, secondarycolour});

export const getGenerationStatus = (cmid, jobid) => call('mod_courseinfo_get_generation_status', {cmid, jobid});

export const saveContent = (cmid, html) => call('mod_courseinfo_save_content', {cmid, html});

export const getBoxes = (cmid) => call('mod_courseinfo_get_boxes', {cmid});

export const saveBoxes = (cmid, boxes) => call('mod_courseinfo_save_boxes', {cmid, boxes});

export const saveHeroColour = (cmid, colour) => call('mod_courseinfo_save_hero_colour', {cmid, colour});

export const acknowledge = (cmid) => call('mod_courseinfo_acknowledge', {cmid});
