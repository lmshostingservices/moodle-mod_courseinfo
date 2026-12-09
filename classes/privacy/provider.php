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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Privacy Subsystem implementation for mod_courseinfo.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_courseinfo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: learner acknowledgements, and the course content sent to LMS Labs to write the page.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the data this plugin stores and sends.
     *
     * @param collection $collection The collection to add metadata to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('courseinfo_ack', [
            'userid' => 'privacy:metadata:courseinfo_ack:userid',
            'timeacknowledged' => 'privacy:metadata:courseinfo_ack:timeacknowledged',
            'ipaddress' => 'privacy:metadata:courseinfo_ack:ipaddress',
            'useragent' => 'privacy:metadata:courseinfo_ack:useragent',
        ], 'privacy:metadata:courseinfo_ack');
        $collection->add_external_location_link('lmslabs', [
            'coursecontent' => 'privacy:metadata:lmslabs:coursecontent',
            'supportemail' => 'privacy:metadata:lmslabs:supportemail',
        ], 'privacy:metadata:lmslabs');
        return $collection;
    }

    /**
     * Get the contexts where a user acknowledged course information.
     *
     * @param int $userid The user ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {courseinfo_ack} a
                  JOIN {courseinfo} ci ON ci.id = a.courseinfoid
                  JOIN {modules} m ON m.name = :modname
                  JOIN {course_modules} cm ON cm.instance = ci.id AND cm.module = m.id
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :ctxlevel
                 WHERE a.userid = :userid";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, ['modname' => 'courseinfo', 'ctxlevel' => CONTEXT_MODULE, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Get the users who acknowledged in a context.
     *
     * @param userlist $userlist The userlist to fill.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = "SELECT a.userid
                  FROM {courseinfo_ack} a
                  JOIN {course_modules} cm ON cm.instance = a.courseinfoid
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $sql, ['modname' => 'courseinfo', 'cmid' => $context->instanceid]);
    }

    /**
     * Find the courseinfo instance id for a module context.
     *
     * @param \context $context The context.
     * @return int|null
     */
    protected static function instance_id(\context $context): ?int {
        if (!$context instanceof \context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('courseinfo', $context->instanceid);
        return $cm ? (int)$cm->instance : null;
    }

    /**
     * Export a user's acknowledgements.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if (!$instanceid) {
                continue;
            }
            $ack = $DB->get_record('courseinfo_ack', ['courseinfoid' => $instanceid, 'userid' => $userid]);
            if (!$ack) {
                continue;
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:path:acknowledgement', 'mod_courseinfo')],
                (object)[
                    'timeacknowledged' => transform::datetime($ack->timeacknowledged),
                    'ipaddress' => $ack->ipaddress,
                    'useragent' => $ack->useragent,
                ]
            );
        }
    }

    /**
     * Delete all acknowledgements in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $instanceid = self::instance_id($context);
        if ($instanceid) {
            $DB->delete_records('courseinfo_ack', ['courseinfoid' => $instanceid]);
        }
    }

    /**
     * Delete one user's acknowledgements in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if ($instanceid) {
                $DB->delete_records('courseinfo_ack', ['courseinfoid' => $instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Delete several users' acknowledgements in one context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $instanceid = self::instance_id($userlist->get_context());
        if (!$instanceid || !$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $params['instanceid'] = $instanceid;
        $DB->delete_records_select('courseinfo_ack', "courseinfoid = :instanceid AND userid $insql", $params);
    }
}
