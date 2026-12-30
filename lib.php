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
 * Library functions for mod_selfcompare.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_selfcompare\local\manager;

/**
 * Supported features.
 *
 * @param string $feature
 * @return mixed
 */
function selfcompare_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ASSESSMENT;
        default:
            return null;
    }
}

/**
 * Collect criteria arrays from form data.
 *
 * @param stdClass $data
 * @return array [names, levelstexts, ids]
 */
function selfcompare_criteria_from_form(stdClass $data): array {
    $names = isset($data->criterionname) ? (array)$data->criterionname : [];
    $levels = isset($data->criterionlevels) ? (array)$data->criterionlevels : [];
    $ids = isset($data->criterionid) ? (array)$data->criterionid : [];
    return [$names, $levels, $ids];
}

/**
 * Add an instance.
 *
 * @param stdClass $data
 * @param mod_selfcompare_mod_form|null $mform
 * @return int
 */
function selfcompare_add_instance(stdClass $data, $mform = null) {
    global $DB;
    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    $data->allowresubmit = empty($data->allowresubmit) ? 0 : 1;
    $data->showpoints = empty($data->showpoints) ? 0 : 1;
    $data->id = $DB->insert_record('selfcompare', $data);

    // A new instance has no criteria yet, so ids from the form are ignored.
    [$names, $levels] = selfcompare_criteria_from_form($data);
    manager::save_criteria($data->id, $names, $levels);

    $instance = $DB->get_record('selfcompare', ['id' => $data->id]);
    $instance->cmidnumber = $data->cmidnumber ?? '';
    selfcompare_grade_item_update($instance);
    return $data->id;
}

/**
 * Update an instance.
 *
 * @param stdClass $data
 * @param mod_selfcompare_mod_form|null $mform
 * @return bool
 */
function selfcompare_update_instance(stdClass $data, $mform = null) {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    $data->allowresubmit = empty($data->allowresubmit) ? 0 : 1;
    $data->showpoints = empty($data->showpoints) ? 0 : 1;
    $DB->update_record('selfcompare', $data);

    [$names, $levels, $ids] = selfcompare_criteria_from_form($data);
    manager::save_criteria($data->id, $names, $levels, $ids);

    $instance = $DB->get_record('selfcompare', ['id' => $data->id]);
    $instance->cmidnumber = $data->cmidnumber ?? '';
    selfcompare_grade_item_update($instance);
    selfcompare_update_grades($instance);
    return true;
}

/**
 * Delete an instance.
 *
 * @param int $id
 * @return bool
 */
function selfcompare_delete_instance($id) {
    global $DB;
    $instance = $DB->get_record('selfcompare', ['id' => $id]);
    if (!$instance) {
        return false;
    }
    foreach ($DB->get_fieldset_select('selfcompare_criteria', 'id', 'selfcompareid = ?', [$id]) as $criterionid) {
        manager::delete_criterion((int)$criterionid);
    }
    $DB->delete_records('selfcompare_ratings', ['selfcompareid' => $id]);
    $DB->delete_records('selfcompare', ['id' => $id]);
    selfcompare_grade_item_delete($instance);
    return true;
}

/**
 * Create or update the grade item.
 *
 * @param stdClass $instance
 * @param mixed $grades
 * @return int
 */
function selfcompare_grade_item_update($instance, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $params = ['itemname' => $instance->name];
    if (isset($instance->cmidnumber)) {
        $params['idnumber'] = $instance->cmidnumber;
    }

    $max = manager::max_total(manager::get_criteria($instance->id));
    if ((int)$instance->gradesource === manager::GRADE_NONE || $max <= 0) {
        $params['gradetype'] = GRADE_TYPE_NONE;
    } else {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = $max;
        $params['grademin'] = 0;
    }

    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }

    return grade_update('mod/selfcompare', $instance->course, 'mod', 'selfcompare', $instance->id, 0, $grades, $params);
}

/**
 * Delete the grade item.
 *
 * @param stdClass $instance
 * @return int
 */
function selfcompare_grade_item_delete($instance) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/selfcompare', $instance->course, 'mod', 'selfcompare', $instance->id, 0, null, ['deleted' => 1]);
}

/**
 * Calculate grades.
 *
 * @param stdClass $instance
 * @param int $userid 0 for all users
 * @return array userid => grade object
 */
function selfcompare_get_user_grades($instance, $userid = 0) {
    global $DB;
    $criteria = manager::get_criteria($instance->id);
    $self = manager::get_all_ratings($instance->id, manager::ROLE_SELF);
    $teacher = manager::get_all_ratings($instance->id, manager::ROLE_TEACHER);
    if ($userid) {
        $userids = [$userid];
    } else {
        // Participants who still have a grade but no ratings any more get a null grade, so the old grade is cleared.
        $graded = $DB->get_fieldset_sql(
            "SELECT gg.userid
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid
              WHERE gi.itemtype = 'mod' AND gi.itemmodule = 'selfcompare'
                    AND gi.iteminstance = :instanceid AND gi.itemnumber = 0
                    AND gg.rawgrade IS NOT NULL",
            ['instanceid' => $instance->id]
        );
        $userids = array_unique(array_merge(array_keys($self), array_keys($teacher), array_map('intval', $graded)));
    }

    $grades = [];
    foreach ($userids as $uid) {
        $value = manager::grade_value($instance, $criteria, $self[$uid] ?? [], $teacher[$uid] ?? []);
        $grades[$uid] = (object)['userid' => $uid, 'rawgrade' => $value];
    }
    return $grades;
}

/**
 * Push grades to the gradebook.
 *
 * @param stdClass $instance
 * @param int $userid
 * @param bool $nullifnone
 */
function selfcompare_update_grades($instance, $userid = 0, $nullifnone = true) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    if ((int)$instance->gradesource === manager::GRADE_NONE) {
        selfcompare_grade_item_update($instance);
        return;
    }
    $grades = selfcompare_get_user_grades($instance, $userid);
    if ($grades) {
        selfcompare_grade_item_update($instance, $grades);
    } else if ($userid && $nullifnone) {
        selfcompare_grade_item_update($instance, (object)['userid' => $userid, 'rawgrade' => null]);
    } else {
        selfcompare_grade_item_update($instance);
    }
}

/**
 * Reset form elements for course reset.
 *
 * @param MoodleQuickForm $mform
 */
function selfcompare_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'selfcompareheader', get_string('modulenameplural', 'selfcompare'));
    $mform->addElement('advcheckbox', 'reset_selfcompare', get_string('resetratings', 'selfcompare'));
}

/**
 * Reset defaults.
 *
 * @param stdClass $course
 * @return array
 */
function selfcompare_reset_course_form_defaults($course) {
    return ['reset_selfcompare' => 1];
}

/**
 * Reset user data.
 *
 * @param stdClass $data
 * @return array
 */
function selfcompare_reset_userdata($data) {
    global $DB;
    $status = [];
    if (!empty($data->reset_selfcompare)) {
        $instances = $DB->get_records('selfcompare', ['course' => $data->courseid]);
        foreach ($instances as $instance) {
            $DB->delete_records('selfcompare_ratings', ['selfcompareid' => $instance->id]);
            selfcompare_grade_item_update($instance, 'reset');
        }
        $status[] = [
            'component' => get_string('modulenameplural', 'selfcompare'),
            'item' => get_string('resetratings', 'selfcompare'),
            'error' => false,
        ];
    }
    return $status;
}

/**
 * Render a point difference with a sign and colour.
 *
 * @param float $diff Self minus teacher.
 * @return string
 */
function selfcompare_format_difference(float $diff): string {
    if (abs($diff) < 0.001) {
        return html_writer::span('±0', 'text-success');
    }
    $text = ($diff > 0 ? '+' : '−') . format_float(abs($diff), -1);
    return html_writer::span($text, 'text-warning fw-bold', ['title' => get_string('differencehelp', 'selfcompare')]);
}
