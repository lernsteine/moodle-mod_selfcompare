<?php
// This file is part of Moodle - https://moodle.org/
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

namespace mod_selfcompare;

use mod_selfcompare\local\manager;

#[\PHPUnit\Framework\Attributes\CoversFunction('selfcompare_update_grades')]
#[\PHPUnit\Framework\Attributes\CoversFunction('selfcompare_grade_item_update')]
#[\PHPUnit\Framework\Attributes\CoversFunction('selfcompare_delete_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('selfcompare_reset_userdata')]
#[\PHPUnit\Framework\Attributes\CoversFunction('selfcompare_add_instance')]
/**
 * Tests for lib.php: gradebook, deletion, course reset, backup and restore.
 *
 * @package    mod_selfcompare
 * @category   test
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::selfcompare_update_grades
 * @covers     ::selfcompare_grade_item_update
 * @covers     ::selfcompare_delete_instance
 * @covers     ::selfcompare_reset_userdata
 * @covers     ::selfcompare_add_instance
 */
final class lib_test extends \advanced_testcase {
    /**
     * Load required libraries.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/selfcompare/lib.php');
        require_once($CFG->libdir . '/gradelib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Create a course with an activity, a participant and full ratings.
     *
     * @param int $gradesource
     * @return array [course, instance, student, teacher]
     */
    protected function setup_rated(int $gradesource): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $instance = $gen->create_module('selfcompare', ['course' => $course->id, 'gradesource' => $gradesource]);
        $criteria = array_values(manager::get_criteria($instance->id));
        $self = $teacherr = [];
        foreach ($criteria as $criterion) {
            $levels = array_values($criterion->levels);
            $self[$criterion->id] = end($levels)->id;
            $teacherr[$criterion->id] = $levels[0]->id;
        }
        manager::save_ratings($instance->id, $student->id, manager::ROLE_SELF, $self, $student->id);
        manager::save_ratings($instance->id, $student->id, manager::ROLE_TEACHER, $teacherr, $teacher->id);
        selfcompare_update_grades($instance);
        return [$course, $instance, $student, $teacher];
    }

    /**
     * Grade sources pass the right values to the gradebook.
     */
    public function test_gradebook(): void {
        $this->resetAfterTest();
        foreach ([manager::GRADE_TEACHER => 1, manager::GRADE_SELF => 8, manager::GRADE_AVERAGE => 4.5] as $source => $expected) {
            [$course, $instance, $student] = $this->setup_rated($source);
            $grades = grade_get_grades($course->id, 'mod', 'selfcompare', $instance->id, $student->id);
            $this->assertEquals(8, $grades->items[0]->grademax);
            $this->assertEquals($expected, $grades->items[0]->grades[$student->id]->grade);
        }
        [$course, $instance, $student] = $this->setup_rated(manager::GRADE_NONE);
        $item = \grade_item::fetch(['courseid' => $course->id, 'itemtype' => 'mod', 'itemmodule' => 'selfcompare',
            'iteminstance' => $instance->id]);
        $this->assertTrue(!$item || (int)$item->gradetype === GRADE_TYPE_NONE);
    }

    /**
     * Removing the last rating of a participant clears their grade.
     */
    public function test_grade_cleared_when_ratings_removed(): void {
        $this->resetAfterTest();
        [$course, $instance, $student, $teacher] = $this->setup_rated(manager::GRADE_TEACHER);
        $grades = grade_get_grades($course->id, 'mod', 'selfcompare', $instance->id, $student->id);
        $this->assertEquals(1, $grades->items[0]->grades[$student->id]->grade);

        $values = [];
        foreach (manager::get_criteria($instance->id) as $criterion) {
            $values[$criterion->id] = 0;
        }
        manager::save_ratings($instance->id, $student->id, manager::ROLE_TEACHER, $values, $teacher->id);
        manager::save_ratings($instance->id, $student->id, manager::ROLE_SELF, $values, $student->id);
        selfcompare_update_grades($instance);

        $grades = grade_get_grades($course->id, 'mod', 'selfcompare', $instance->id, $student->id);
        $this->assertNull($grades->items[0]->grades[$student->id]->grade);
    }

    /**
     * Deleting an instance removes all its data.
     */
    public function test_delete_instance(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance] = $this->setup_rated(manager::GRADE_TEACHER);
        $this->assertTrue(selfcompare_delete_instance($instance->id));
        $this->assertFalse($DB->record_exists('selfcompare', ['id' => $instance->id]));
        $this->assertFalse($DB->record_exists('selfcompare_criteria', ['selfcompareid' => $instance->id]));
        $this->assertFalse($DB->record_exists('selfcompare_ratings', ['selfcompareid' => $instance->id]));
    }

    /**
     * Course reset deletes ratings and keeps the categories.
     */
    public function test_reset_userdata(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $instance] = $this->setup_rated(manager::GRADE_TEACHER);
        selfcompare_reset_userdata((object)['courseid' => $course->id, 'reset_selfcompare' => 1]);
        $this->assertFalse($DB->record_exists('selfcompare_ratings', ['selfcompareid' => $instance->id]));
        $this->assertEquals(3, $DB->count_records('selfcompare_criteria', ['selfcompareid' => $instance->id]));
    }

    /**
     * Backup and restore with user data keeps categories, levels and ratings consistent.
     */
    public function test_backup_restore(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance] = $this->setup_rated(manager::GRADE_TEACHER);

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $instance->cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'selfcompare_test';
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));

        $newcourse = $this->getDataGenerator()->create_course();
        $rc = new \restore_controller(
            $backupid,
            $newcourse->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $new = $DB->get_record('selfcompare', ['course' => $newcourse->id], '*', MUST_EXIST);
        $this->assertEquals(3, $DB->count_records('selfcompare_criteria', ['selfcompareid' => $new->id]));
        $this->assertEquals(6, $DB->count_records('selfcompare_ratings', ['selfcompareid' => $new->id]));
        $mismatch = $DB->count_records_sql("SELECT COUNT(1)
                                              FROM {selfcompare_ratings} r
                                              JOIN {selfcompare_levels} l ON l.id = r.levelid
                                              JOIN {selfcompare_criteria} c ON c.id = l.criterionid
                                             WHERE r.selfcompareid = ? AND (c.selfcompareid <> r.selfcompareid
                                                   OR c.id <> r.criterionid)", [$new->id]);
        $this->assertEquals(0, $mismatch);
    }
}
