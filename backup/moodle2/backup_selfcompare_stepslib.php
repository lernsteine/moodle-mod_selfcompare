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

/**
 * Backup structure.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup structure step.
 */
class backup_selfcompare_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $selfcompare = new backup_nested_element(
            'selfcompare',
            ['id'],
            ['name', 'intro', 'introformat', 'gradesource', 'allowresubmit', 'showpoints', 'timecreated', 'timemodified']
        );
        $criteria = new backup_nested_element('criteria');
        $criterion = new backup_nested_element('criterion', ['id'], ['sortorder', 'name']);
        $levels = new backup_nested_element('levels');
        $level = new backup_nested_element('level', ['id'], ['sortorder', 'label', 'points']);
        $ratings = new backup_nested_element('ratings');
        $rating = new backup_nested_element(
            'rating',
            ['id'],
            ['userid', 'raterrole', 'criterionid', 'levelid', 'raterid', 'timemodified']
        );

        $selfcompare->add_child($criteria);
        $criteria->add_child($criterion);
        $criterion->add_child($levels);
        $levels->add_child($level);
        $selfcompare->add_child($ratings);
        $ratings->add_child($rating);

        $selfcompare->set_source_table('selfcompare', ['id' => backup::VAR_ACTIVITYID]);
        $criterion->set_source_table('selfcompare_criteria', ['selfcompareid' => backup::VAR_PARENTID], 'sortorder ASC');
        $level->set_source_table('selfcompare_levels', ['criterionid' => backup::VAR_PARENTID], 'sortorder ASC');
        if ($userinfo) {
            $rating->set_source_table('selfcompare_ratings', ['selfcompareid' => backup::VAR_PARENTID]);
        }

        $rating->annotate_ids('user', 'userid');
        $rating->annotate_ids('user', 'raterid');
        $selfcompare->annotate_files('mod_selfcompare', 'intro', null);

        return $this->prepare_activity_structure($selfcompare);
    }
}
