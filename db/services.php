<?php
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Web services of the AI Course Information activity.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_courseinfo_scan_activities' => [
        'classname' => \mod_courseinfo\external\scan_activities::class,
        'description' => 'Scan the course activities for the Course Information page.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_start_generation' => [
        'classname' => \mod_courseinfo\external\start_generation::class,
        'description' => 'Start writing the Course Information page.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_get_generation_status' => [
        'classname' => \mod_courseinfo\external\get_generation_status::class,
        'description' => 'Check a generation job and save the page when it is finished.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_save_content' => [
        'classname' => \mod_courseinfo\external\save_content::class,
        'description' => 'Save edits to the Course Information page.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_get_boxes' => [
        'classname' => \mod_courseinfo\external\get_boxes::class,
        'description' => 'Custom boxes on the Course Information page.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_save_boxes' => [
        'classname' => \mod_courseinfo\external\save_boxes::class,
        'description' => 'Save the custom boxes on the Course Information page.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_get_credits' => [
        'classname' => \mod_courseinfo\external\get_credits::class,
        'description' => 'Credit balance and the cost of one generation.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_save_hero_colour' => [
        'classname' => \mod_courseinfo\external\save_hero_colour::class,
        'description' => 'Save the banner colour of the Course Information page.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:manage',
    ],
    'mod_courseinfo_acknowledge' => [
        'classname' => \mod_courseinfo\external\acknowledge::class,
        'description' => 'Record that the learner has read the Course Information page.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/courseinfo:view',
    ],
];
