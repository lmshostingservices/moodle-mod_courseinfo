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

namespace mod_courseinfo\external;

/**
 * Loads and checks the activity a web service call is about.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait activity_trait {
    /**
     * Load the activity, validate its context and check the capability.
     *
     * @param int $cmid Course module id.
     * @param bool $manage true: teacher actions (mod/courseinfo:manage); false: mod/courseinfo:view.
     * @return array [cm, course, courseinfo, context]
     */
    protected static function load_activity(int $cmid, bool $manage): array {
        global $DB;
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'courseinfo');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        if ($manage) {
            if (!has_capability('moodle/course:manageactivities', $context)) {
                require_capability('mod/courseinfo:manage', $context);
            }
        } else {
            require_capability('mod/courseinfo:view', $context);
        }
        $courseinfo = $DB->get_record('courseinfo', ['id' => $cm->instance], '*', MUST_EXIST);
        return [$cm, $course, $courseinfo, $context];
    }
}
