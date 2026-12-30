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

#[\PHPUnit\Framework\Attributes\CoversClass(manager::class)]
/**
 * Tests for the manager class.
 *
 * @package    mod_selfcompare
 * @category   test
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_selfcompare\local\manager
 */
final class manager_test extends \advanced_testcase {
    /**
     * Parsing of the levels textarea.
     */
    public function test_parse_levels(): void {
        $levels = manager::parse_levels("0 | none\n\n2,5 | half \r\n 4|full");
        $this->assertCount(3, $levels);
        $this->assertSame(2.5, $levels[1]['points']);
        $this->assertSame('half', $levels[1]['label']);
        $this->assertSame(4.0, $levels[2]['points']);
        $this->assertNull(manager::parse_levels("abc | x"));
        $this->assertNull(manager::parse_levels("2 x"));
        $this->assertNull(manager::parse_levels("2 | "));
        $this->assertSame([], manager::parse_levels(''));
    }

    /**
     * Totals, completeness and grade values.
     */
    public function test_totals_and_grade_value(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('selfcompare', ['course' => $course->id]);
        $criteria = array_values(manager::get_criteria($instance->id));
        $this->assertCount(3, $criteria);
        $this->assertEquals(8, manager::max_total(manager::get_criteria($instance->id)));

        $all = manager::get_criteria($instance->id);
        $pick = fn(int $c, int $l) => array_values($criteria[$c]->levels)[$l]->id;
        $self = [$criteria[0]->id => $pick(0, 3), $criteria[1]->id => $pick(1, 1), $criteria[2]->id => $pick(2, 0)];
        $teacher = [$criteria[0]->id => $pick(0, 1), $criteria[1]->id => $pick(1, 2)];

        $this->assertTrue(manager::is_complete($all, $self));
        $this->assertFalse(manager::is_complete($all, $teacher));
        $this->assertEquals(6, manager::total($all, $self));
        $this->assertNull(manager::total($all, $teacher));

        $instance->gradesource = manager::GRADE_SELF;
        $this->assertEquals(6, manager::grade_value($instance, $all, $self, $teacher));
        $instance->gradesource = manager::GRADE_AVERAGE;
        $this->assertNull(manager::grade_value($instance, $all, $self, $teacher));
        $teacher[$criteria[2]->id] = $pick(2, 0);
        $this->assertEquals(5.5, manager::grade_value($instance, $all, $self, $teacher));
        $instance->gradesource = manager::GRADE_NONE;
        $this->assertNull(manager::grade_value($instance, $all, $self, $teacher));
    }

    /**
     * Saving and removing ratings, and editing criteria keeps ratings by position.
     */
    public function test_save_ratings_and_edit_criteria(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $instance = $this->getDataGenerator()->create_module('selfcompare', ['course' => $course->id]);
        $criteria = array_values(manager::get_criteria($instance->id));
        $levelid = array_values($criteria[0]->levels)[2]->id;

        manager::save_ratings(
            $instance->id,
            $user->id,
            manager::ROLE_SELF,
            [$criteria[0]->id => $levelid, $criteria[2]->id => array_values($criteria[2]->levels)[0]->id],
            $user->id
        );
        $this->assertCount(2, manager::get_ratings($instance->id, $user->id, manager::ROLE_SELF));

        // A level from another criterion is ignored and removes the rating.
        manager::save_ratings($instance->id, $user->id, manager::ROLE_SELF, [$criteria[2]->id => $levelid], $user->id);
        $this->assertCount(1, manager::get_ratings($instance->id, $user->id, manager::ROLE_SELF));

        // Rename first criterion, drop the third one.
        manager::save_criteria(
            $instance->id,
            ['Participation new', 'Reliability', ''],
            ["0 | a\n1 | b\n2 | c\n3 | d", "0 | x\n3 | y", ''],
            [$criteria[0]->id, $criteria[1]->id, $criteria[2]->id]
        );
        $after = array_values(manager::get_criteria($instance->id));
        $this->assertCount(2, $after);
        $this->assertSame('Participation new', $after[0]->name);
        $this->assertEquals($criteria[0]->id, $after[0]->id);
        $this->assertCount(2, $after[1]->levels);
        $this->assertSame(
            [$criteria[0]->id => (string)$levelid],
            array_map('strval', manager::get_ratings($instance->id, $user->id, manager::ROLE_SELF))
        );
        $this->assertFalse($DB->record_exists('selfcompare_criteria', ['id' => $criteria[2]->id]));
    }

    /**
     * Removing a category or a level in the middle keeps the ratings of the others.
     */
    public function test_edit_criteria_keeps_ratings_by_id(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $instance = $this->getDataGenerator()->create_module('selfcompare', ['course' => $course->id]);
        $criteria = array_values(manager::get_criteria($instance->id));
        $levels0 = array_values($criteria[0]->levels);
        $levels2 = array_values($criteria[2]->levels);

        // Rate the first category with "When asked" and the third with "Good".
        manager::save_ratings(
            $instance->id,
            $user->id,
            manager::ROLE_SELF,
            [$criteria[0]->id => $levels0[1]->id, $criteria[2]->id => $levels2[1]->id],
            $user->id
        );

        // Remove the second category, move the third one up, and remove the level "Rarely" from the first one.
        manager::save_criteria(
            $instance->id,
            ['Participation', '', 'Teamwork'],
            ["1 | When asked\n2 | Regularly\n3 | Actively", '', "1 | Weak\n2 | Good"],
            [$criteria[0]->id, $criteria[1]->id, $criteria[2]->id]
        );

        $after = array_values(manager::get_criteria($instance->id));
        $this->assertCount(2, $after);
        $this->assertEquals($criteria[0]->id, $after[0]->id);
        $this->assertEquals($criteria[2]->id, $after[1]->id);
        $this->assertCount(3, $after[0]->levels);
        $this->assertArrayNotHasKey($levels0[0]->id, $after[0]->levels);

        $ratings = manager::get_ratings($instance->id, $user->id, manager::ROLE_SELF);
        $this->assertEquals($levels0[1]->id, $ratings[$criteria[0]->id]);
        $this->assertEquals($levels2[1]->id, $ratings[$criteria[2]->id]);
        $this->assertSame('When asked', $after[0]->levels[$ratings[$criteria[0]->id]]->label);

        // An id of another instance is not taken over; the row becomes a new category.
        $other = $this->getDataGenerator()->create_module('selfcompare', ['course' => $course->id]);
        $foreign = array_key_first(manager::get_criteria($other->id));
        manager::save_criteria(
            $instance->id,
            ['Participation', 'New'],
            ["0 | a\n1 | b", "0 | a\n1 | b"],
            [$criteria[0]->id, $foreign]
        );
        $this->assertCount(3, manager::get_criteria($other->id));
        $this->assertArrayNotHasKey($foreign, manager::get_criteria($instance->id));
    }
}
