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

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_courseinfo\local\service;

/**
 * Scan the course's activities for the Course Information page.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scan_activities extends external_api {
    use activity_trait;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * Scan the course and store the result.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [, $course, $courseinfo] = self::load_activity($cmid, true);
        \core\session\manager::write_close();
        $scan = service::scan($courseinfo, $course);
        $activities = [];
        foreach ($scan['activities'] ?? [] as $act) {
            $type = (string)($act['type'] ?? ($act['modname'] ?? 'other'));
            $activities[] = [
                'name' => (string)($act['name'] ?? ''),
                'type' => clean_param($type, PARAM_ALPHANUMEXT),
                'typelabel' => (string)($act['typeLabel'] ?? ''),
                'section' => (string)($act['section_name'] ?? ''),
                'minutes' => (int)($act['estimated_minutes'] ?? 0),
            ];
        }
        $env = $scan['environment'] ?? [];
        return [
            'total' => (int)($scan['summary']['total_activities'] ?? count($activities)),
            'aicourseformat' => !empty($env['ai_course_format']),
            'aitutor' => !empty($env['ai_tutor_enabled']),
            'aisupport' => !empty($env['ai_support_installed']),
            'activities' => $activities,
            'volumehtml' => !empty($courseinfo->enablevol) ? service::render_volume($scan['volume'] ?? null) : '',
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Number of activities found'),
            'aicourseformat' => new external_value(PARAM_BOOL, 'The course uses AI Course Format'),
            'aitutor' => new external_value(PARAM_BOOL, 'AI Tutor is on'),
            'aisupport' => new external_value(PARAM_BOOL, 'AI Support is installed'),
            'activities' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Activity name'),
                'type' => new external_value(PARAM_ALPHANUMEXT, 'Activity type'),
                'typelabel' => new external_value(PARAM_TEXT, 'Readable type, may be empty'),
                'section' => new external_value(PARAM_TEXT, 'Section name'),
                'minutes' => new external_value(PARAM_INT, 'Estimated minutes'),
            ])),
            'volumehtml' => new external_value(PARAM_RAW, 'Volume panel HTML or empty'), // Pipeline-ignore: PARAM_RAW HTML.
        ]);
    }
}
