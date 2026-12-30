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

namespace mod_selfcompare\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_selfcompare\local\manager;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Privacy provider tests.
 *
 * @package    mod_selfcompare
 * @category   test
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_selfcompare\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var \stdClass */
    protected $instance;

    /** @var \context_module */
    protected $context;

    /** @var \stdClass */
    protected $student;

    /** @var \stdClass */
    protected $teacher;

    /**
     * Set up an activity with ratings for one student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $this->student = $gen->create_and_enrol($course, 'student');
        $this->teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->instance = $gen->create_module('selfcompare', ['course' => $course->id]);
        $this->context = \context_module::instance($this->instance->cmid);
        $values = [];
        foreach (manager::get_criteria($this->instance->id) as $criterion) {
            $values[$criterion->id] = array_key_first($criterion->levels);
        }
        manager::save_ratings($this->instance->id, $this->student->id, manager::ROLE_SELF, $values, $this->student->id);
        manager::save_ratings($this->instance->id, $this->student->id, manager::ROLE_TEACHER, $values, $this->teacher->id);
    }

    /**
     * Contexts and users are found.
     */
    public function test_contexts_and_users(): void {
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($this->student->id)->get_contextids());
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($this->teacher->id)->get_contextids());
        $userlist = new userlist($this->context, 'mod_selfcompare');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->student->id, $this->teacher->id], $userlist->get_userids());
    }

    /**
     * Export contains self and teacher ratings.
     */
    public function test_export_user_data(): void {
        $this->export_context_data_for_user($this->student->id, $this->context, 'mod_selfcompare');
        $data = writer::with_context($this->context)->get_data([get_string('privacy:ratings', 'mod_selfcompare')]);
        $this->assertCount(6, $data->ratings);
    }

    /**
     * Export for the teacher contains the assessments they entered for others.
     */
    public function test_export_ratings_given(): void {
        $this->export_context_data_for_user($this->teacher->id, $this->context, 'mod_selfcompare');
        $writer = writer::with_context($this->context);
        $this->assertEmpty($writer->get_data([get_string('privacy:ratings', 'mod_selfcompare')]));
        $data = $writer->get_data([get_string('privacy:ratingsgiven', 'mod_selfcompare')]);
        $this->assertCount(3, $data->ratings);
        $this->assertEquals($this->student->id, $data->ratings[0]['participant']);
    }

    /**
     * Deleting a student removes ratings about them; deleting a teacher anonymises their ratings.
     */
    public function test_delete(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->teacher, 'mod_selfcompare', [$this->context->id]));
        $this->assertEquals(6, $DB->count_records('selfcompare_ratings', ['selfcompareid' => $this->instance->id]));
        $this->assertFalse($DB->record_exists('selfcompare_ratings', ['raterid' => $this->teacher->id]));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_selfcompare', [$this->student->id]));
        $this->assertEquals(0, $DB->count_records('selfcompare_ratings', ['selfcompareid' => $this->instance->id]));
    }

    /**
     * Deleting everything in a context.
     */
    public function test_delete_all_in_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertEquals(0, $DB->count_records('selfcompare_ratings', ['selfcompareid' => $this->instance->id]));
    }
}
