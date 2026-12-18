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
 * Check a generation job and, once it is finished, save the page.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_generation_status extends external_api {
    use activity_trait;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'jobid' => new external_value(PARAM_ALPHANUMEXT, 'Job id from start_generation'),
        ]);
    }

    /**
     * Poll the job. Requires the same capability as starting it, and the job must belong to this activity.
     *
     * @param int $cmid
     * @param string $jobid
     * @return array
     */
    public static function execute(int $cmid, string $jobid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'jobid' => $jobid]);
        [$cm, $course, $courseinfo] = self::load_activity($params['cmid'], true);
        \core\session\manager::write_close();
        $empty = ['status' => 'error', 'error' => '', 'html' => '', 'volumehtml' => '',
            'compliancechecked' => false, 'compliant' => false, 'score' => 0, 'missing' => []];

        if (!service::job_belongs_to($params['jobid'], (int)$cm->id)) {
            return ['error' => get_string('error_jobnotfound', 'courseinfo')] + $empty;
        }
        $status = service::job_status($params['jobid']);
        if (empty($status['ok'])) {
            return ['error' => (string)($status['error'] ?? get_string('error_jobstatus', 'courseinfo'))] + $empty;
        }
        $state = (string)($status['status'] ?? 'pending');
        if ($state === 'error') {
            service::forget_job($params['jobid']);
            return ['error' => (string)($status['error'] ?? get_string('generationfailed', 'courseinfo'))] + $empty;
        }
        if ($state !== 'done') {
            return ['status' => 'pending'] + $empty;
        }
        $result = is_array($status['result'] ?? null) ? $status['result'] : [];
        if (empty($result['html'])) {
            service::forget_job($params['jobid']);
            return ['error' => (string)($result['error'] ?? get_string('generationfailed', 'courseinfo'))] + $empty;
        }
        $saved = service::save_generation($courseinfo, $result, service::scanned_data($courseinfo, $course));
        service::forget_job($params['jobid']);
        $compliance = $saved['compliance'];
        return [
            'status' => 'done',
            'error' => '',
            'html' => $saved['html'],
            'volumehtml' => !empty($courseinfo->enablevol) ? service::render_volume($saved['volume']) : '',
            'compliancechecked' => is_array($compliance),
            'compliant' => !empty($compliance['compliant']),
            'score' => (int)($compliance['score'] ?? 0),
            'missing' => array_map('strval', array_values((array)($compliance['missing'] ?? []))),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'pending, done or error'),
            'error' => new external_value(PARAM_TEXT, 'Error message'),
            'html' => new external_value(PARAM_RAW, 'Generated page HTML when done'), // Pipeline-ignore: PARAM_RAW HTML.
            'volumehtml' => new external_value(PARAM_RAW, 'Volume panel HTML or empty'), // Pipeline-ignore: PARAM_RAW HTML.
            'compliancechecked' => new external_value(PARAM_BOOL, 'A compliance check ran'),
            'compliant' => new external_value(PARAM_BOOL, 'Every required disclosure is present'),
            'score' => new external_value(PARAM_INT, 'Compliance score, percent'),
            'missing' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Missing disclosure')),
        ]);
    }
}
