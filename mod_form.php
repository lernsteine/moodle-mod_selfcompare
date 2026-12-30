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
 * Settings form for mod_selfcompare.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use mod_selfcompare\local\manager;

/**
 * Activity settings form.
 */
class mod_selfcompare_mod_form extends moodleform_mod {
    /** @var array|null Existing criteria, loaded once. */
    protected $existingcriteria = null;

    /**
     * Existing criteria of the instance being edited.
     *
     * @return array
     */
    protected function get_existing_criteria(): array {
        if ($this->existingcriteria === null) {
            $this->existingcriteria = $this->_instance ? manager::get_criteria((int)$this->_instance) : [];
        }
        return $this->existingcriteria;
    }

    /**
     * Form definition.
     */
    public function definition() {
        global $DB;
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        // Criteria.
        $mform->addElement('header', 'criteriahdr', get_string('criteria', 'selfcompare'));
        $mform->setExpanded('criteriahdr');

        if ($this->_instance && $DB->record_exists('selfcompare_ratings', ['selfcompareid' => $this->_instance])) {
            $mform->addElement(
                'static',
                'ratingswarning',
                '',
                html_writer::div(get_string('ratingsexistwarning', 'selfcompare'), 'alert alert-warning')
            );
        }

        $repeat = [];
        $repeat[] = $mform->createElement('hidden', 'criterionid', 0);
        $repeat[] = $mform->createElement('text', 'criterionname', get_string('criterionname', 'selfcompare'), ['size' => 50]);
        $repeat[] = $mform->createElement(
            'textarea',
            'criterionlevels',
            get_string('criterionlevels', 'selfcompare'),
            ['rows' => 5, 'cols' => 60]
        );
        $options = [
            'criterionid' => ['type' => PARAM_INT],
            'criterionname' => ['type' => PARAM_TEXT],
            'criterionlevels' => ['type' => PARAM_RAW, 'helpbutton' => ['criterionlevels', 'selfcompare']],
        ];
        $count = max(3, count($this->get_existing_criteria()));
        $this->repeat_elements(
            $repeat,
            $count,
            $options,
            'criterion_repeats',
            'criterion_add',
            1,
            get_string('addcriterion', 'selfcompare'),
            true
        );

        // Options.
        $mform->addElement('header', 'optionshdr', get_string('options', 'selfcompare'));
        $mform->addElement('advcheckbox', 'showpoints', get_string('showpoints', 'selfcompare'));
        $mform->setDefault('showpoints', 1);
        $mform->addHelpButton('showpoints', 'showpoints', 'selfcompare');
        $mform->addElement('advcheckbox', 'allowresubmit', get_string('allowresubmit', 'selfcompare'));
        $mform->setDefault('allowresubmit', 0);
        $mform->addHelpButton('allowresubmit', 'allowresubmit', 'selfcompare');

        // Grade.
        $mform->addElement('header', 'modstandardgrade', get_string('gradenoun'));
        $mform->addElement('select', 'gradesource', get_string('gradesource', 'selfcompare'), [
            manager::GRADE_NONE => get_string('gradesource_none', 'selfcompare'),
            manager::GRADE_TEACHER => get_string('gradesource_teacher', 'selfcompare'),
            manager::GRADE_SELF => get_string('gradesource_self', 'selfcompare'),
            manager::GRADE_AVERAGE => get_string('gradesource_average', 'selfcompare'),
        ]);
        $mform->setDefault('gradesource', manager::GRADE_TEACHER);
        $mform->addHelpButton('gradesource', 'gradesource', 'selfcompare');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Load existing criteria into the repeated fields.
     *
     * @param array $defaultvalues
     */
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $i = 0;
        foreach ($this->get_existing_criteria() as $criterion) {
            $defaultvalues['criterionid[' . $i . ']'] = $criterion->id;
            $defaultvalues['criterionname[' . $i . ']'] = $criterion->name;
            $defaultvalues['criterionlevels[' . $i . ']'] = manager::format_levels($criterion->levels);
            $i++;
        }
        if (!$this->_instance) {
            $defaultvalues['criterionlevels[0]'] = get_string('examplelevels', 'selfcompare');
        }
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $found = 0;
        $names = $data['criterionname'] ?? [];
        $levels = $data['criterionlevels'] ?? [];
        foreach ($names as $key => $name) {
            $name = trim((string)$name);
            $text = trim((string)($levels[$key] ?? ''));
            if ($name === '' && $text === '') {
                continue;
            }
            if ($name === '') {
                $errors['criterionname[' . $key . ']'] = get_string('required');
                continue;
            }
            $parsed = manager::parse_levels($text);
            if ($parsed === null) {
                $errors['criterionlevels[' . $key . ']'] = get_string('invalidlevels', 'selfcompare');
            } else if (count($parsed) < 2) {
                $errors['criterionlevels[' . $key . ']'] = get_string('atleasttwolevels', 'selfcompare');
            }
            $found++;
        }
        if (!$found) {
            $errors['criterionname[0]'] = get_string('atleastonecriterion', 'selfcompare');
        }
        return $errors;
    }
}
