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
 * Start writing the Course Information page (LMS Labs or the site's own AI).
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start_generation extends external_api {
    use activity_trait;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'primarycolour' => new external_value(PARAM_TEXT, 'Primary colour, hex', VALUE_DEFAULT, ''),
            'secondarycolour' => new external_value(PARAM_TEXT, 'Secondary colour, hex', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Start a generation job.
     *
     * @param int $cmid
     * @param string $primarycolour
     * @param string $secondarycolour
     * @return array
     */
    public static function execute(int $cmid, string $primarycolour = '', string $secondarycolour = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'primarycolour' => $primarycolour, 'secondarycolour' => $secondarycolour]
        );
        [$cm, $course, $courseinfo, $context] = self::load_activity($params['cmid'], true);
        \core\session\manager::write_close();

        if (!service::is_configured()) {
            return ['success' => false, 'jobid' => '', 'error' => get_string('configerror', 'courseinfo')];
        }
        $scanneddata = service::scanned_data($courseinfo, $course);
        if (empty($scanneddata['activities'])) {
            return ['success' => false, 'jobid' => '', 'error' => get_string('noactivities', 'courseinfo')];
        }
        [$themeprimary, $themesecondary] = service::theme_colours();
        $primary = service::is_hex_colour($params['primarycolour']) ? $params['primarycolour'] : $themeprimary;
        $secondary = service::is_hex_colour($params['secondarycolour']) ? $params['secondarycolour'] : $themesecondary;

        $payload = service::generation_payload($courseinfo, $course, $scanneddata, $primary, $secondary);
        $result = service::api_post('/api/moodle/course-info/generate/start', $payload);
        if (empty($result['ok']) || empty($result['jobId'])) {
            $error = $result['error'] ?? get_string('error_startfailed', 'courseinfo');
            return ['success' => false, 'jobid' => '', 'error' => (string)$error];
        }
        $jobid = clean_param((string)$result['jobId'], PARAM_ALPHANUMEXT);
        service::remember_job($jobid, (int)$cm->id);
        service::report_usage($context, $result, $jobid);
        return ['success' => true, 'jobid' => $jobid, 'error' => ''];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'The job started'),
            'jobid' => new external_value(PARAM_ALPHANUMEXT, 'Job id to poll'),
            'error' => new external_value(PARAM_TEXT, 'Error message when it did not start'),
        ]);
    }
}
