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
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Record that the learner has read and understood the Course Information page.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class acknowledge extends external_api {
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
     * Save the acknowledgement (once per learner and activity).
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        global $DB, $USER;
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [, , $courseinfo] = self::load_activity($cmid, false);
        $ack = $DB->get_record('courseinfo_ack', ['courseinfoid' => $courseinfo->id, 'userid' => $USER->id]);
        if (!$ack) {
            $ack = (object)[
                'courseinfoid' => $courseinfo->id,
                'userid' => $USER->id,
                'timeacknowledged' => time(),
                'ipaddress' => getremoteaddr(''),
                'useragent' => \core_text::substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
            ];
            $ack->id = $DB->insert_record('courseinfo_ack', $ack);
        }
        return [
            'timeacknowledged' => (int)$ack->timeacknowledged,
            'date' => userdate($ack->timeacknowledged, get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'timeacknowledged' => new external_value(PARAM_INT, 'When the learner acknowledged'),
            'date' => new external_value(PARAM_TEXT, 'The same time, formatted for the learner'),
        ]);
    }
}
