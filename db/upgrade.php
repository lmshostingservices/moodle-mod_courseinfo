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
 * Upgrade script for mod_courseinfo.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Xmldb courseinfo upgrade.
 *
 * @param mixed $oldversion
 */
function xmldb_courseinfo_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026072300) {
        upgrade_mod_savepoint(true, 2026072300, 'courseinfo');
    }
    if ($oldversion < 2026110501) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('courseinfo');
        $framework = new xmldb_field('framework', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, 'vet', 'enableasqa');
        if (!$dbman->field_exists($table, $framework)) {
            $dbman->add_field($table, $framework);
        }
        $frameworkdata = new xmldb_field('frameworkdata', XMLDB_TYPE_TEXT, null, null, null, null, null, 'framework');
        if (!$dbman->field_exists($table, $frameworkdata)) {
            $dbman->add_field($table, $frameworkdata);
        }
        upgrade_mod_savepoint(true, 2026110501, 'courseinfo');
    }
    if ($oldversion < 2026121800) {
        // Custom boxes and the banner colour move from plugin config (keyed by course module) to the activity,
        // so they are backed up, duplicated and deleted with it.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('courseinfo');
        $boxes = new xmldb_field('customboxes', XMLDB_TYPE_TEXT, null, null, null, null, null, 'volumebreakdown');
        if (!$dbman->field_exists($table, $boxes)) {
            $dbman->add_field($table, $boxes);
        }
        $colour = new xmldb_field('herocolour', XMLDB_TYPE_CHAR, '9', null, null, null, null, 'customboxes');
        if (!$dbman->field_exists($table, $colour)) {
            $dbman->add_field($table, $colour);
        }
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'courseinfo']);
        $config = $DB->get_records_select(
            'config_plugins',
            "plugin = 'mod_courseinfo' AND (" . $DB->sql_like('name', ':boxes') . ' OR ' . $DB->sql_like('name', ':colour') . ')',
            ['boxes' => 'customboxes\_%', 'colour' => 'herocolor\_%']
        );
        foreach ($config as $row) {
            [$prefix, $cmid] = explode('_', $row->name, 2) + ['', ''];
            $instance = $moduleid
                ? $DB->get_field('course_modules', 'instance', ['id' => (int)$cmid, 'module' => $moduleid]) : false;
            if ($instance) {
                if ($prefix === 'customboxes') {
                    $DB->set_field('courseinfo', 'customboxes', $row->value, ['id' => $instance]);
                } else if (preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)$row->value)) {
                    $DB->set_field('courseinfo', 'herocolour', substr($row->value, 0, 9), ['id' => $instance]);
                }
            }
            unset_config($row->name, 'mod_courseinfo');
        }
        // Acknowledgements of activities that were deleted before 1.2.0 were left behind.
        $DB->delete_records_select('courseinfo_ack', 'courseinfoid NOT IN (SELECT id FROM {courseinfo})');
        upgrade_mod_savepoint(true, 2026121800, 'courseinfo');
    }
    return true;
}
