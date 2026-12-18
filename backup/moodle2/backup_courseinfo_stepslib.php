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
 * mod_courseinfo file.
 *
 * @package    mod_courseinfo
 * @copyright  2026 LMS-Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup courseinfo activity structure step.
 */
class backup_courseinfo_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define structure.
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $courseinfo = new backup_nested_element('courseinfo', ['id'], [
            'name', 'intro', 'introformat', 'unitcode', 'unittitle', 'nominalhours',
            'enablevol', 'enableasqa', 'framework', 'frameworkdata',
            'generatedhtml', 'generatedjson', 'scanneddata', 'volumebreakdown',
            'customboxes', 'herocolour', 'lastgenerated', 'timecreated', 'timemodified',
        ]);
        $acks = new backup_nested_element('acknowledgements');
        $ack = new backup_nested_element('acknowledgement', ['id'], [
            'userid', 'timeacknowledged', 'ipaddress', 'useragent',
        ]);
        $courseinfo->add_child($acks);
        $acks->add_child($ack);

        $courseinfo->set_source_table('courseinfo', ['id' => backup::VAR_ACTIVITYID]);
        if ($userinfo) {
            $ack->set_source_table('courseinfo_ack', ['courseinfoid' => backup::VAR_PARENTID]);
        }
        $ack->annotate_ids('user', 'userid');
        $courseinfo->annotate_files('mod_courseinfo', 'intro', null);

        return $this->prepare_activity_structure($courseinfo);
    }
}
