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

namespace mod_selfcompare\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Self-assessment form for participants.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class self_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $criteria = $this->_customdata['criteria'];
        $showpoints = !empty($this->_customdata['showpoints']);

        $mform->addElement('hidden', 'id', $this->_customdata['cmid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'edit', 1);
        $mform->setType('edit', PARAM_INT);

        foreach ($criteria as $criterion) {
            $options = ['' => get_string('choosedots')];
            foreach ($criterion->levels as $level) {
                $label = format_string($level->label);
                if ($showpoints) {
                    $label .= ' (' . get_string('pointsvalue', 'selfcompare', format_float($level->points, -1)) . ')';
                }
                $options[$level->id] = $label;
            }
            $field = 'c' . $criterion->id;
            $mform->addElement('select', $field, format_string($criterion->name), $options);
            $mform->setType($field, PARAM_INT);
            $mform->addRule($field, null, 'required', null, 'client');
        }

        $this->add_action_buttons(false, get_string('submitassessment', 'selfcompare'));
    }

    /**
     * Server-side validation: every criterion needs a valid level.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach ($this->_customdata['criteria'] as $criterion) {
            $field = 'c' . $criterion->id;
            if (empty($data[$field]) || !isset($criterion->levels[$data[$field]])) {
                $errors[$field] = get_string('required');
            }
        }
        return $errors;
    }
}
