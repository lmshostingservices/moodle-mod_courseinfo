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

namespace mod_courseinfo\local;

use mod_courseinfo\manifest_storage;
use mod_courseinfo\scanner;
use mod_courseinfo\volume_calculator;

/**
 * Shared logic behind the activity's web services: LMS Labs calls, scans, saving results.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class service {
    /** Credits one generation costs on LMS Labs. */
    const GENERATION_COST = 100;

    /** Icons a teacher can pick for a custom box. */
    const BOX_ICONS = [
        'fa-info-circle', 'fa-star', 'fa-check-circle', 'fa-exclamation-triangle', 'fa-lightbulb-o', 'fa-book',
        'fa-graduation-cap', 'fa-pencil', 'fa-comments', 'fa-users', 'fa-user', 'fa-heart', 'fa-thumbs-up', 'fa-trophy',
        'fa-certificate', 'fa-shield', 'fa-lock', 'fa-unlock', 'fa-globe', 'fa-map-marker', 'fa-clock-o', 'fa-calendar',
        'fa-bell', 'fa-envelope', 'fa-phone', 'fa-laptop', 'fa-desktop', 'fa-mobile', 'fa-file-text', 'fa-folder',
        'fa-download', 'fa-upload', 'fa-cog', 'fa-wrench', 'fa-search', 'fa-eye', 'fa-bullhorn', 'fa-flag', 'fa-tag',
        'fa-list', 'fa-table', 'fa-bar-chart', 'fa-pie-chart', 'fa-line-chart', 'fa-money', 'fa-credit-card', 'fa-bank',
        'fa-briefcase', 'fa-medkit', 'fa-stethoscope', 'fa-home', 'fa-building',
    ];

    /**
     * LMS Labs connection settings from LMS Labs Central Config.
     *
     * @return array siteid, apikey, apiurl
     */
    public static function api_config(): array {
        global $DB;
        $config = ['siteid' => '', 'apikey' => '', 'apiurl' => 'https://lms-labs.com'];
        try {
            if ($DB->get_manager()->table_exists('local_aiconfig')) {
                $aiconfig = $DB->get_record('local_aiconfig', ['id' => 1]);
                if ($aiconfig) {
                    $config['siteid'] = $aiconfig->siteid ?? '';
                    $config['apikey'] = $aiconfig->apikey ?? '';
                    if (!empty($aiconfig->apiurl)) {
                        $config['apiurl'] = $aiconfig->apiurl;
                    }
                }
            }
        } catch (\Exception $e) {
            debugging($e->getMessage(), DEBUG_DEVELOPER);
        }
        if (empty($config['siteid'])) {
            $config['siteid'] = get_config('local_aiconfig', 'siteid') ?: '';
            $config['apikey'] = get_config('local_aiconfig', 'apikey') ?: '';
        }
        return $config;
    }

    /**
     * Is the site able to generate (own AI on, or an LMS Labs account set)?
     *
     * @return bool
     */
    public static function is_configured(): bool {
        if (byok::enabled()) {
            return true;
        }
        $config = self::api_config();
        return !empty($config['siteid']) && !empty($config['apikey']);
    }

    /**
     * POST JSON to an LMS Labs endpoint, or answer it on the site's own AI.
     *
     * @param string $path Path under the LMS Labs address, e.g. /api/moodle/course-info/generate/start.
     * @param array $data Payload.
     * @return array Decoded reply; on failure success false and a translated error.
     */
    public static function api_post(string $path, array $data): array {
        $config = self::api_config();
        $url = rtrim($config['apiurl'], '/') . $path;
        if (($local = byok::handle($url, $data)) !== null) {
            return $local;
        }
        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => 120, 'CURLOPT_CONNECTTIMEOUT' => 15]);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        $postdata = json_encode(array_merge($data, ['siteId' => $config['siteid'], 'apiKey' => $config['apikey']]));
        $response = $curl->post($url, $postdata, ['CURLOPT_HTTPHEADER' => $headers]);
        $httpcode = (int)($curl->get_info()['http_code'] ?? 0);
        $decoded = json_decode((string)$response, true);
        if ($httpcode === 0) {
            return ['success' => false, 'error' => get_string('error_apiunreachable', 'courseinfo')];
        }
        if ($httpcode >= 400) {
            $detail = is_array($decoded) ? ($decoded['error'] ?? $decoded['message'] ?? '') : '';
            return ['success' => false, 'error' => get_string(
                'error_api',
                'courseinfo',
                $detail !== '' ? s($detail) : 'HTTP ' . $httpcode
            )];
        }
        return is_array($decoded) ? $decoded : ['success' => false, 'error' => get_string('error_badresponse', 'courseinfo')];
    }

    /**
     * Tell Client Portal (when installed) what a generation cost, so the site owner can bill the client.
     *
     * @param \context $context
     * @param array $reply
     * @param string $ref job id, so a job is counted once
     */
    public static function report_usage(\context $context, array $reply, string $ref = ''): void {
        global $USER;
        if (!empty($reply['byok'])) {
            return;
        }
        if (method_exists('\\local_clientportal\\api', 'record_lmslabs_call')) {
            \local_clientportal\api::record_lmslabs_call(
                (int)$USER->id,
                (int)$context->id,
                'mod_courseinfo',
                ['charged' => $reply['creditsCharged'] ?? ($reply['creditsUsed'] ?? self::GENERATION_COST)],
                self::GENERATION_COST,
                get_string('usagedescription', 'courseinfo'),
                $ref
            );
        }
    }

    /**
     * Scan the course and store the result on the activity.
     *
     * @param \stdClass $courseinfo
     * @param \stdClass $course
     * @return array Scan result (activities, summary, environment, volume).
     */
    public static function scan(\stdClass $courseinfo, \stdClass $course): array {
        global $DB;
        $scanresult = (new scanner($course->id))->scan_complete();
        $volresult = null;
        if (!empty($courseinfo->enablevol) && !empty($courseinfo->nominalhours)) {
            $volresult = (new volume_calculator($courseinfo->nominalhours, $scanresult['activities']))->calculate();
            $scanresult['volume'] = $volresult;
        }
        $DB->update_record('courseinfo', (object)[
            'id' => $courseinfo->id,
            'scanneddata' => manifest_storage::compress(json_encode($scanresult)),
            'volumebreakdown' => $volresult ? manifest_storage::compress(json_encode($volresult)) : null,
            'timemodified' => time(),
        ]);
        return $scanresult;
    }

    /**
     * The last scan, or a fresh one.
     *
     * @param \stdClass $courseinfo
     * @param \stdClass $course
     * @return array
     */
    public static function scanned_data(\stdClass $courseinfo, \stdClass $course): array {
        if (!empty($courseinfo->scanneddata)) {
            $data = json_decode(manifest_storage::decompress($courseinfo->scanneddata), true);
            if (is_array($data) && !empty($data['activities'])) {
                return $data;
            }
        }
        return self::scan($courseinfo, $course);
    }

    /**
     * Build the generation request sent to LMS Labs (or the site's own AI).
     *
     * @param \stdClass $courseinfo
     * @param \stdClass $course
     * @param array $scanneddata
     * @param string $primary Hex colour.
     * @param string $secondary Hex colour.
     * @return array
     */
    public static function generation_payload(
        \stdClass $courseinfo,
        \stdClass $course,
        array $scanneddata,
        string $primary,
        string $secondary
    ): array {
        $enablevol = !empty($courseinfo->enablevol);
        $frameworkdata = !empty($courseinfo->frameworkdata) ? (json_decode($courseinfo->frameworkdata, true) ?: []) : [];
        return [
            'courseName' => $course->fullname,
            'courseShortName' => $course->shortname,
            'courseSummary' => strip_tags((string)$course->summary),
            'framework' => $courseinfo->framework ?? 'vet',
            'frameworkdata' => $frameworkdata,
            'unitCode' => $enablevol ? ($courseinfo->unitcode ?: '') : '',
            'unitTitle' => $enablevol ? ($courseinfo->unittitle ?: '') : '',
            'nominalHours' => $enablevol ? (int)($courseinfo->nominalhours ?: 0) : 0,
            'enableVol' => $enablevol,
            'activities' => $scanneddata['activities'],
            'volume' => $enablevol ? ($scanneddata['volume'] ?? null) : null,
            'activitySummary' => $scanneddata['summary'] ?? null,
            'environment' => $scanneddata['environment'] ?? null,
            'primaryColour' => $primary,
            'secondaryColour' => $secondary,
            'enableAsqa' => isset($courseinfo->enableasqa) ? !empty($courseinfo->enableasqa) : true,
        ];
    }

    /**
     * Remember which activity a generation job belongs to, so only that activity can read it.
     *
     * @param string $jobid
     * @param int $cmid
     */
    public static function remember_job(string $jobid, int $cmid): void {
        self::jobcache()->set(self::jobkey($jobid), $cmid);
    }

    /**
     * Does this job belong to this activity?
     *
     * @param string $jobid
     * @param int $cmid
     * @return bool
     */
    public static function job_belongs_to(string $jobid, int $cmid): bool {
        return (int)self::jobcache()->get(self::jobkey($jobid)) === $cmid;
    }

    /**
     * Forget a finished job.
     *
     * @param string $jobid
     */
    public static function forget_job(string $jobid): void {
        self::jobcache()->delete(self::jobkey($jobid));
    }

    /**
     * Cache key for a job id.
     *
     * @param string $jobid
     * @return string
     */
    private static function jobkey(string $jobid): string {
        return 'j' . sha1($jobid);
    }

    /**
     * Job owners, kept for two hours.
     *
     * @return \cache
     */
    private static function jobcache(): \cache {
        return \cache::make_from_params(
            \cache_store::MODE_APPLICATION,
            'mod_courseinfo',
            'jobowners',
            [],
            ['simplekeys' => true, 'simpledata' => true, 'ttl' => 2 * HOURSECS]
        );
    }

    /**
     * Read a generation job's status from LMS Labs (or the site's own AI).
     *
     * @param string $jobid
     * @return array ok, status (pending|processing|done|error), result, error
     */
    public static function job_status(string $jobid): array {
        if (($local = byok::poll($jobid)) !== null) {
            return $local;
        }
        $config = self::api_config();
        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => 10, 'CURLOPT_CONNECTTIMEOUT' => 5]);
        $response = $curl->get(rtrim($config['apiurl'], '/') . '/api/jobs/' . rawurlencode($jobid));
        $result = json_decode((string)$response, true);
        return is_array($result) ? $result
            : ['ok' => false, 'status' => 'error', 'error' => get_string('error_jobstatus', 'courseinfo')];
    }

    /**
     * Strip document-level tags and narrow centring from generated HTML.
     *
     * @param string $html
     * @return string
     */
    public static function clean_generated_html(string $html): string {
        $html = preg_replace([
            '/<!DOCTYPE[^>]*>/i', '/<html[^>]*>/i', '/<\/html>/i', '/<head[^>]*>.*?<\/head>/si',
            '/<body[^>]*>/i', '/<\/body>/i', '/<meta[^>]*>/i', '/<script\b[^>]*>.*?<\/script>/si',
        ], '', $html);
        $html = preg_replace('/max-width\s*:\s*\d+(?:\.\d+)?px\s*;?\s*margin\s*:\s*0\s+auto/i', 'width:100%', $html);
        $html = preg_replace('/margin\s*:\s*0\s+auto\s*;?\s*max-width\s*:\s*\d+(?:\.\d+)?px/i', 'width:100%', $html);
        return trim($html);
    }

    /**
     * Save a finished generation on the activity.
     *
     * @param \stdClass $courseinfo
     * @param array $result The service's result (html, structured, data).
     * @param array $scanneddata
     * @return array html, compliance (or null), volume (or null)
     */
    public static function save_generation(\stdClass $courseinfo, array $result, array $scanneddata): array {
        global $DB;
        $html = self::clean_generated_html((string)($result['html'] ?? ''));
        $structured = (!empty($result['structured']) && is_array($result['structured'])) ? $result['structured'] : null;
        $compliance = $structured ? \mod_courseinfo\courseinfo_compliance::validate($structured) : null;
        $jsontosave = $structured ?: ($result['data'] ?? []);
        $volume = $scanneddata['volume'] ?? null;
        $DB->update_record('courseinfo', (object)[
            'id' => $courseinfo->id,
            'generatedhtml' => manifest_storage::compress($html),
            'generatedjson' => manifest_storage::compress(json_encode($jsontosave)),
            'volumebreakdown' => $volume ? manifest_storage::compress(json_encode($volume)) : null,
            'lastgenerated' => time(),
            'timemodified' => time(),
        ]);
        return ['html' => $html, 'compliance' => $compliance, 'volume' => $volume];
    }

    /**
     * Keep only well-formed custom boxes.
     *
     * @param array $boxes Raw boxes (id, icon, heading, body, position).
     * @return array
     */
    public static function clean_boxes(array $boxes): array {
        $clean = [];
        foreach ($boxes as $box) {
            $box = (array)$box;
            $clean[] = [
                'id' => preg_replace('/[^a-z0-9\-]/', '', (string)($box['id'] ?? '')) ?: 'box-' . random_string(8),
                'icon' => preg_replace('/[^a-z0-9\-]/', '', (string)($box['icon'] ?? '')) ?: 'fa-info-circle',
                'heading' => clean_param((string)($box['heading'] ?? ''), PARAM_TEXT),
                'body' => clean_text((string)($box['body'] ?? ''), FORMAT_HTML),
                'position' => (int)($box['position'] ?? 9999),
            ];
        }
        usort($clean, function ($a, $b) {
            return $a['position'] <=> $b['position'];
        });
        return $clean;
    }

    /**
     * Custom boxes stored on the activity.
     *
     * @param \stdClass $courseinfo
     * @return array
     */
    public static function get_boxes(\stdClass $courseinfo): array {
        $boxes = !empty($courseinfo->customboxes) ? json_decode($courseinfo->customboxes, true) : [];
        return is_array($boxes) ? self::clean_boxes($boxes) : [];
    }

    /**
     * Is this a hex colour (#rgb, #rrggbb or #rrggbbaa)?
     *
     * @param string $colour
     * @return bool
     */
    public static function is_hex_colour(string $colour): bool {
        return (bool)preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3}(?:[0-9a-fA-F]{2})?)?$/', $colour);
    }

    /**
     * Mix a hex colour with white.
     *
     * @param string $hex #rrggbb
     * @param float $strength 0 (white) to 1 (the colour)
     * @return string
     */
    public static function tint(string $hex, float $strength): string {
        $c = ltrim($hex, '#');
        if (strlen($c) !== 6) {
            return $hex;
        }
        $out = '#';
        foreach ([0, 2, 4] as $i) {
            $v = (int)round(255 + (hexdec(substr($c, $i, 2)) - 255) * $strength);
            $out .= str_pad(dechex(max(0, min(255, $v))), 2, '0', STR_PAD_LEFT);
        }
        return $out;
    }

    /**
     * The theme's brand colours.
     *
     * @return array [primary, secondary]
     */
    public static function theme_colours(): array {
        global $CFG;
        $primary = '#1a73e8';
        $secondary = '';
        try {
            $settings = \theme_config::load($CFG->theme)->settings;
            if (!empty($settings->brandcolor) && self::is_hex_colour($settings->brandcolor)) {
                $primary = $settings->brandcolor;
            }
            foreach (['secondarybrandcolor', 'navbarbrandcolor'] as $name) {
                if (!$secondary && !empty($settings->$name) && self::is_hex_colour($settings->$name)) {
                    $secondary = $settings->$name;
                }
            }
        } catch (\Exception $e) {
            debugging($e->getMessage(), DEBUG_DEVELOPER);
        }
        return [$primary, $secondary ?: $primary];
    }

    /**
     * Template context for the Volume of Learning panel.
     *
     * @param array $vol volume_calculator result
     * @return array
     */
    public static function volume_context(array $vol): array {
        $catorder = ['contentcreator', 'aiactivities', 'essaymaker', 'knowledgecheck', 'assignment',
            'practicalassessment', 'other'];
        $totalhours = $vol['total_hours'] ?? $vol['adjusted_total_hours'] ?? 0;
        $nominalhours = $vol['nominal_hours'] ?? 0;
        $compliant = !empty($vol['compliant']);
        $gaphours = $vol['gap_hours'] ?? max(0, $nominalhours - $totalhours);
        $row = function (string $cat, array $d, bool $indent): array {
            return ['category' => $cat, 'label' => get_string($cat . 'hours', 'courseinfo'), 'count' => (int)($d['count'] ?? 0),
                'hours' => $d['hours'] ?? 0, 'indent' => $indent];
        };
        $sections = [];
        if (!empty($vol['sections_breakdown'])) {
            foreach ($vol['sections_breakdown'] as $sect) {
                $rows = [];
                foreach ($catorder as $cat) {
                    if (!empty($sect['categories'][$cat]['count'])) {
                        $rows[] = $row($cat, $sect['categories'][$cat], true);
                    }
                }
                if ($rows) {
                    $sections[] = ['name' => (string)($sect['name'] ?? ''), 'rows' => $rows];
                }
            }
        } else if (!empty($vol['breakdown'])) {
            $rows = [];
            foreach ($catorder as $cat) {
                $d = $vol['breakdown'][$cat] ?? null;
                if ($d && (($d['minutes'] ?? 0) > 0 || ($d['count'] ?? 0) > 0)) {
                    $rows[] = $row($cat, $d, false);
                }
            }
            if ($rows) {
                $sections[] = ['name' => '', 'rows' => $rows];
            }
        }
        return [
            'totalhours' => $totalhours,
            'nominalhours' => $nominalhours,
            'compliant' => $compliant,
            'showgap' => !$compliant && $gaphours > 0,
            'gap' => ['gap' => $gaphours, 'nominal' => $nominalhours],
            'sections' => $sections,
        ];
    }

    /**
     * Render the Volume of Learning panel.
     *
     * @param array|null $vol
     * @return string HTML, or '' when there is nothing to show.
     */
    public static function render_volume(?array $vol): string {
        global $OUTPUT;
        if (empty($vol)) {
            return '';
        }
        return $OUTPUT->render_from_template('mod_courseinfo/volume_panel', self::volume_context($vol));
    }
}
