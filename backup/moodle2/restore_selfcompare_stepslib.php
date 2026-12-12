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
 * Restore structure.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore structure step.
 */
class restore_selfcompare_activity_structure_step extends restore_activity_structure_step {
    /**
     * Define paths.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [];
        $paths[] = new restore_path_element('selfcompare', '/activity/selfcompare');
        $paths[] = new restore_path_element('selfcompare_criterion', '/activity/selfcompare/criteria/criterion');
        $paths[] = new restore_path_element('selfcompare_level', '/activity/selfcompare/criteria/criterion/levels/level');
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('selfcompare_rating', '/activity/selfcompare/ratings/rating');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore instance.
     *
     * @param array $data
     */
    protected function process_selfcompare($data) {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        $newid = $DB->insert_record('selfcompare', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * Restore criterion.
     *
     * @param array $data
     */
    protected function process_selfcompare_criterion($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->selfcompareid = $this->get_new_parentid('selfcompare');
        $newid = $DB->insert_record('selfcompare_criteria', $data);
        $this->set_mapping('selfcompare_criterion', $oldid, $newid);
    }

    /**
     * Restore level.
     *
     * @param array $data
     */
    protected function process_selfcompare_level($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->criterionid = $this->get_new_parentid('selfcompare_criterion');
        $newid = $DB->insert_record('selfcompare_levels', $data);
        $this->set_mapping('selfcompare_level', $oldid, $newid);
    }

    /**
     * Restore rating.
     *
     * @param array $data
     */
    protected function process_selfcompare_rating($data) {
        global $DB;
        $data = (object)$data;
        $data->selfcompareid = $this->get_new_parentid('selfcompare');
        $data->userid = $this->get_mappingid('user', $data->userid);
        $data->raterid = $this->get_mappingid('user', $data->raterid, 0);
        $data->criterionid = $this->get_mappingid('selfcompare_criterion', $data->criterionid);
        $data->levelid = $this->get_mappingid('selfcompare_level', $data->levelid);
        if (!$data->userid || !$data->criterionid || !$data->levelid) {
            return;
        }
        $DB->insert_record('selfcompare_ratings', $data);
    }

    /**
     * Restore intro files.
     */
    protected function after_execute() {
        $this->add_related_files('mod_selfcompare', 'intro', null);
    }
}
