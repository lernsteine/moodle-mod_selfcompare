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
 * Teacher page: enter assessments for all participants and see their self-assessments.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_selfcompare\local\manager;

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'selfcompare');
$instance = $DB->get_record('selfcompare', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/selfcompare:rate', $context);

$url = new moodle_url('/mod/selfcompare/rate.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($instance->name) . ': ' . get_string('rateparticipants', 'selfcompare'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->activityheader->disable();

$criteria = manager::get_criteria($instance->id);
$currentgroup = groups_get_activity_group($cm, true);
$groupmode = groups_get_activity_groupmode($cm);
// In separate groups mode, a user without access to all groups only sees the members of a group they belong to.
$nogroupaccess = $groupmode == SEPARATEGROUPS && !$currentgroup
    && !has_capability('moodle/site:accessallgroups', $context);
if ($nogroupaccess) {
    $participants = [];
} else {
    $participants = get_enrolled_users(
        $context,
        'mod/selfcompare:submit',
        $currentgroup ?: 0,
        'u.*',
        'u.lastname ASC, u.firstname ASC',
        0,
        0,
        true
    );
}

// Save.
if (data_submitted() && confirm_sesskey()) {
    // Field keys are "userid_criterionid".
    $input = optional_param_array('r', [], PARAM_INT);
    $changed = 0;
    foreach ($participants as $user) {
        $values = [];
        foreach ($criteria as $criterion) {
            $key = $user->id . '_' . $criterion->id;
            if (array_key_exists($key, $input)) {
                $values[$criterion->id] = (int)$input[$key];
            }
        }
        if (!$values) {
            continue;
        }
        manager::save_ratings($instance->id, $user->id, manager::ROLE_TEACHER, $values, $USER->id);
        $changed++;
    }
    if ($changed) {
        selfcompare_update_grades($instance);
    }
    redirect($url, get_string('ratingssaved', 'selfcompare'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($instance->name) . ': ' . get_string('rateparticipants', 'selfcompare'));

echo html_writer::div(
    html_writer::link(new moodle_url('/mod/selfcompare/view.php', ['id' => $cm->id]), '« ' . get_string('back')),
    'mb-3'
);

groups_print_activity_menu($cm, $url);

if (!$criteria) {
    echo $OUTPUT->notification(get_string('nocriteria', 'selfcompare'), 'info');
    echo $OUTPUT->footer();
    exit;
}
if ($nogroupaccess) {
    echo $OUTPUT->notification(get_string('notingroup', 'selfcompare'), 'info');
    echo $OUTPUT->footer();
    exit;
}
if (!$participants) {
    echo $OUTPUT->notification(get_string('noparticipants', 'selfcompare'), 'info');
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('rateinstructions', 'selfcompare'));

$self = manager::get_all_ratings($instance->id, manager::ROLE_SELF);
$teacher = manager::get_all_ratings($instance->id, manager::ROLE_TEACHER);
$max = format_float(manager::max_total($criteria), -1);

$table = new html_table();
$table->attributes['class'] = 'generaltable selfcompare-rate';
$table->head = [get_string('participant', 'selfcompare')];
foreach ($criteria as $criterion) {
    $table->head[] = format_string($criterion->name);
}
$table->head[] = get_string('total', 'selfcompare');
$table->head[] = get_string('status', 'selfcompare');

foreach ($participants as $user) {
    $selfr = $self[$user->id] ?? [];
    $teacherr = $teacher[$user->id] ?? [];
    $row = [$OUTPUT->user_picture($user, ['size' => 24, 'courseid' => $course->id]) . ' ' . fullname($user)];

    foreach ($criteria as $criterion) {
        $options = [0 => get_string('choosedots')];
        foreach ($criterion->levels as $level) {
            $options[$level->id] = format_string($level->label) . ' (' . format_float($level->points, -1) . ')';
        }
        $selectid = 'selfcompare-r-' . $user->id . '-' . $criterion->id;
        $cell = html_writer::label(
            fullname($user) . ': ' . format_string($criterion->name),
            $selectid,
            false,
            ['class' => 'visually-hidden sr-only']
        );
        $cell .= html_writer::select(
            $options,
            'r[' . $user->id . '_' . $criterion->id . ']',
            $teacherr[$criterion->id] ?? 0,
            false,
            [
                'class' => 'custom-select form-select',
                'style' => 'min-width: 14rem',
                'id' => $selectid,
            ]
        );
        $selfpoints = manager::points($criterion, $selfr);
        if ($selfpoints !== null) {
            $level = $criterion->levels[$selfr[$criterion->id]];
            $cell .= html_writer::div(get_string(
                'selfshort',
                'selfcompare',
                format_string($level->label) . ' (' . format_float($selfpoints, -1) . ')'
            ), 'small text-muted');
        }
        $row[] = $cell;
    }

    $st = manager::total($criteria, $selfr);
    $tt = manager::total($criteria, $teacherr);
    $row[] = get_string('totalsummary', 'selfcompare', [
        'teacher' => $tt === null ? '–' : format_float($tt, -1),
        'self' => $st === null ? '–' : format_float($st, -1),
        'max' => $max,
    ]);
    $row[] = manager::is_complete($criteria, $selfr)
        ? html_writer::span(get_string('submitted', 'selfcompare'), 'badge bg-success text-white')
        : html_writer::span(get_string('notsubmitted', 'selfcompare'), 'badge bg-secondary text-white');
    $table->data[] = $row;
}

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
    'value' => get_string('saveratings', 'selfcompare')]);
echo html_writer::end_tag('form');

echo $OUTPUT->footer();
