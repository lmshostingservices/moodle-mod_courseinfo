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

namespace mod_courseinfo;

use core_external\external_api;
use mod_courseinfo\external\acknowledge;
use mod_courseinfo\external\get_boxes;
use mod_courseinfo\external\get_generation_status;
use mod_courseinfo\external\save_boxes;
use mod_courseinfo\external\save_hero_colour;
use mod_courseinfo\external\scan_activities;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for the activity's web services, storage, deletion and backup.
 *
 * @package    mod_courseinfo
 * @category   test
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_courseinfo\external\save_boxes
 * @covers     \mod_courseinfo\external\get_boxes
 * @covers     \mod_courseinfo\external\save_hero_colour
 * @covers     \mod_courseinfo\external\acknowledge
 * @covers     \mod_courseinfo\external\get_generation_status
 * @covers     \mod_courseinfo\external\scan_activities
 */
final class external_test extends \externallib_advanced_testcase {
    /**
     * A course with a teacher, a learner and the activity.
     *
     * @return array [course, instance, teacher, student]
     */
    private function setup_activity(): array {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student = $gen->create_and_enrol($course, 'student');
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Task']);
        $instance = $gen->create_module('courseinfo', ['course' => $course->id, 'name' => 'Info']);
        return [$course, $instance, $teacher, $student];
    }

    /**
     * Teachers save boxes on the activity; unsafe HTML is cleaned; learners cannot change them.
     */
    public function test_boxes(): void {
        global $DB;
        [, $instance, $teacher, $student] = $this->setup_activity();
        $this->setUser($teacher);
        $result = save_boxes::execute($instance->cmid, [
            ['id' => 'box-2', 'icon' => 'fa-star', 'heading' => 'Second', 'body' => '<p>Two</p>', 'position' => 20],
            ['id' => 'box-1', 'icon' => 'fa-book', 'heading' => 'First', 'body' => '<p>One<script>alert(1)</script></p>',
                'position' => 10],
        ]);
        $result = external_api::clean_returnvalue(save_boxes::execute_returns(), $result);
        $this->assertSame(['First', 'Second'], array_column($result['boxes'], 'heading'));
        $this->assertStringNotContainsString('<script', $result['boxes'][0]['body']);
        $stored = json_decode($DB->get_field('courseinfo', 'customboxes', ['id' => $instance->id]), true);
        $this->assertCount(2, $stored);
        $read = external_api::clean_returnvalue(get_boxes::execute_returns(), get_boxes::execute($instance->cmid));
        $this->assertCount(2, $read['boxes']);
        $this->assertFalse(get_config('mod_courseinfo', 'customboxes_' . $instance->cmid));

        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        save_boxes::execute($instance->cmid, []);
    }

    /**
     * The banner colour is stored on the activity and must be a hex colour.
     */
    public function test_hero_colour(): void {
        global $DB;
        [, $instance, $teacher] = $this->setup_activity();
        $this->setUser($teacher);
        save_hero_colour::execute($instance->cmid, '#aa3355');
        $this->assertSame('#aa3355', $DB->get_field('courseinfo', 'herocolour', ['id' => $instance->id]));
        $this->expectException(\invalid_parameter_exception::class);
        save_hero_colour::execute($instance->cmid, 'red;background:url(x)');
    }

    /**
     * A learner acknowledges once; the record goes when the activity is deleted.
     */
    public function test_acknowledge_and_delete(): void {
        global $DB;
        [, $instance, , $student] = $this->setup_activity();
        $this->setUser($student);
        $first = external_api::clean_returnvalue(acknowledge::execute_returns(), acknowledge::execute($instance->cmid));
        $second = acknowledge::execute($instance->cmid);
        $this->assertSame($first['timeacknowledged'], $second['timeacknowledged']);
        $this->assertEquals(1, $DB->count_records('courseinfo_ack', ['courseinfoid' => $instance->id]));

        $this->setAdminUser();
        course_delete_module($instance->cmid);
        $this->assertEquals(0, $DB->count_records('courseinfo_ack', ['courseinfoid' => $instance->id]));
    }

    /**
     * A generation job can only be read from the activity that started it, by a teacher.
     */
    public function test_job_belongs_to_activity(): void {
        [$course, $instance, $teacher, $student] = $this->setup_activity();
        $other = $this->getDataGenerator()->create_module('courseinfo', ['course' => $course->id]);
        local\service::remember_job('byokabc123', (int)$other->cmid);

        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(
            get_generation_status::execute_returns(),
            get_generation_status::execute($instance->cmid, 'byokabc123')
        );
        $this->assertSame('error', $result['status']);
        $this->assertSame(get_string('error_jobnotfound', 'courseinfo'), $result['error']);

        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        get_generation_status::execute($other->cmid, 'byokabc123');
    }

    /**
     * Scanning lists the course's activities.
     */
    public function test_scan(): void {
        [, $instance, $teacher] = $this->setup_activity();
        $this->setUser($teacher);
        $result = external_api::clean_returnvalue(scan_activities::execute_returns(), scan_activities::execute($instance->cmid));
        $this->assertContains('Task', array_column($result['activities'], 'name'));
    }

    /**
     * Boxes, banner colour and (with user data) acknowledgements survive backup and restore.
     */
    public function test_backup_restore_keeps_boxes_colour_and_acks(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        [$course, $instance, , $student] = $this->setup_activity();
        $DB->update_record('courseinfo', (object)['id' => $instance->id, 'herocolour' => '#123456',
            'customboxes' => json_encode([['id' => 'box-1', 'icon' => 'fa-star', 'heading' => 'Kept', 'body' => '<p>x</p>',
                'position' => 0]])]);
        $DB->insert_record('courseinfo_ack', ['courseinfoid' => $instance->id, 'userid' => $student->id,
            'timeacknowledged' => 1000, 'ipaddress' => '10.0.0.1', 'useragent' => 'test']);

        $this->setAdminUser();
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'courseinfo_' . random_string(8);
        $file->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($backupid)
        );

        $newcourseid = \restore_dbops::create_new_course('Restored', 'restored', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('courseinfo', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('#123456', $restored->herocolour);
        $this->assertStringContainsString('Kept', $restored->customboxes);
        $this->assertTrue($DB->record_exists('courseinfo_ack', ['courseinfoid' => $restored->id, 'userid' => $student->id]));
    }
}
