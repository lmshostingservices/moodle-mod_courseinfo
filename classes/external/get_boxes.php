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
 * Custom boxes on the Course Information page, for the teacher's editor.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_boxes extends external_api {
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
     * Read the boxes.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [, , $courseinfo] = self::load_activity($cmid, true);
        return ['boxes' => service::get_boxes($courseinfo)];
    }

    /**
     * One box.
     *
     * @return external_single_structure
     */
    public static function box_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_ALPHANUMEXT, 'Box id'),
            'icon' => new external_value(PARAM_ALPHANUMEXT, 'Font Awesome icon class, e.g. fa-star'),
            'heading' => new external_value(PARAM_TEXT, 'Heading'),
            'body' => new external_value(PARAM_RAW, 'Body HTML'), // Pipeline-ignore: PARAM_RAW HTML.
            'position' => new external_value(PARAM_INT, 'Sort order'),
        ]);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'boxes' => new external_multiple_structure(self::box_structure()),
        ]);
    }
}
