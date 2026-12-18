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
use mod_courseinfo\local\byok;
use mod_courseinfo\local\service;

/**
 * Credit balance and the cost of one generation, shown before the teacher confirms.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_credits extends external_api {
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
     * Read the balance from LMS Labs.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        self::load_activity($cmid, true);
        $reply = ['success' => false, 'byok' => false, 'credits' => 0, 'cost' => service::GENERATION_COST, 'error' => ''];
        if (byok::enabled()) {
            return ['success' => true, 'byok' => true] + $reply;
        }
        $config = service::api_config();
        if (empty($config['siteid']) || empty($config['apikey'])) {
            return ['error' => get_string('configerror', 'courseinfo')] + $reply;
        }
        // The key goes in the request body, never in the URL, so it is not written to server logs.
        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => 15]);
        $response = $curl->post(
            rtrim($config['apiurl'], '/') . '/api/credits',
            json_encode(['siteId' => $config['siteid'], 'apiKey' => $config['apikey']]),
            ['CURLOPT_HTTPHEADER' => ['Content-Type: application/json', 'Accept: application/json']]
        );
        $code = (int)($curl->get_info()['http_code'] ?? 0);
        $data = json_decode((string)$response, true);
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            return ['error' => get_string('error_credits', 'courseinfo')] + $reply;
        }
        $credits = $data['credits'] ?? $data['creditsRaw'] ?? $data['balance'] ?? $data['creditsRemaining'] ?? 0;
        return ['success' => true, 'credits' => (int)$credits] + $reply;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'The balance was read'),
            'byok' => new external_value(PARAM_BOOL, 'The site writes pages on its own AI; no credits are used'),
            'credits' => new external_value(PARAM_INT, 'Balance; -1 means unlimited'),
            'cost' => new external_value(PARAM_INT, 'Credits one generation costs'),
            'error' => new external_value(PARAM_TEXT, 'Error message'),
        ]);
    }
}
