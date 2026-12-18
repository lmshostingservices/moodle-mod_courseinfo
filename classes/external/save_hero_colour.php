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
use mod_courseinfo\local\service;

/**
 * Save the banner colour of the Course Information page.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_hero_colour extends external_api {
    use activity_trait;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'colour' => new external_value(PARAM_TEXT, 'Hex colour, or empty to use the generated one'),
        ]);
    }

    /**
     * Save the colour.
     *
     * @param int $cmid
     * @param string $colour
     * @return array
     */
    public static function execute(int $cmid, string $colour): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'colour' => $colour]);
        [, , $courseinfo] = self::load_activity($params['cmid'], true);
        $colour = trim($params['colour']);
        if ($colour !== '' && !service::is_hex_colour($colour)) {
            throw new \invalid_parameter_exception(get_string('error_badcolour', 'courseinfo'));
        }
        $DB->update_record('courseinfo', (object)[
            'id' => $courseinfo->id,
            'herocolour' => $colour === '' ? null : $colour,
            'timemodified' => time(),
        ]);
        return ['success' => true];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Saved'),
        ]);
    }
}
