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
 * Main view: self-assessment form and comparison.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_selfcompare\local\manager;

$id = required_param('id', PARAM_INT);
$edit = optional_param('edit', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'selfcompare');
$instance = $DB->get_record('selfcompare', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/selfcompare:view', $context);

$PAGE->set_url('/mod/selfcompare/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$criteria = manager::get_criteria($instance->id);
$cansubmit = has_capability('mod/selfcompare:submit', $context, null, false);
$canrate = has_capability('mod/selfcompare:rate', $context);

// Self-assessment form handling.
$mform = null;
if ($cansubmit && $criteria) {
    $selfratings = manager::get_ratings($instance->id, $USER->id, manager::ROLE_SELF);
    $submitted = manager::is_complete($criteria, $selfratings);

    if (!$submitted || ($edit && $instance->allowresubmit)) {
        $mform = new \mod_selfcompare\form\self_form(null, [
            'cmid' => $cm->id,
            'criteria' => $criteria,
            'showpoints' => $instance->showpoints,
        ]);
        $defaults = ['id' => $cm->id];
        foreach ($selfratings as $criterionid => $levelid) {
            $defaults['c' . $criterionid] = $levelid;
        }
        $mform->set_data($defaults);

        if ($data = $mform->get_data()) {
            $values = [];
            foreach ($criteria as $criterion) {
                $values[$criterion->id] = (int)($data->{'c' . $criterion->id} ?? 0);
            }
            manager::save_ratings($instance->id, $USER->id, manager::ROLE_SELF, $values, $USER->id);
            selfcompare_update_grades($instance, $USER->id);
            \mod_selfcompare\event\assessment_submitted::create([
                'objectid' => $instance->id,
                'context' => $context,
            ])->trigger();
            redirect(
                new moodle_url('/mod/selfcompare/view.php', ['id' => $cm->id]),
                get_string('assessmentsaved', 'selfcompare'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
    }
}

// Log view and completion.
$event = \mod_selfcompare\event\course_module_viewed::create([
    'objectid' => $instance->id,
    'context' => $context,
]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('selfcompare', $instance);
$event->trigger();
$completion = new completion_info($course);
$completion->set_module_viewed($cm);

echo $OUTPUT->header();

if ($canrate) {
    echo html_writer::div(
        $OUTPUT->single_button(
            new moodle_url('/mod/selfcompare/rate.php', ['id' => $cm->id]),
            get_string('rateparticipants', 'selfcompare'),
            'get',
            ['type' => 'primary']
        ),
        'mb-3'
    );
}

if (!$criteria) {
    echo $OUTPUT->notification(get_string('nocriteria', 'selfcompare'), 'info');
} else if ($cansubmit) {
    if ($mform) {
        echo html_writer::tag('p', get_string('selfinstructions', 'selfcompare'));
        $mform->display();
    } else {
        $teacherratings = manager::get_ratings($instance->id, $USER->id, manager::ROLE_TEACHER);
        echo $OUTPUT->heading(get_string('comparison', 'selfcompare'), 3);

        $table = new html_table();
        $table->attributes['class'] = 'generaltable selfcompare-comparison';
        $table->head = [
            get_string('criterion', 'selfcompare'),
            get_string('yourassessment', 'selfcompare'),
            get_string('teacherassessment', 'selfcompare'),
        ];
        if ($instance->showpoints) {
            $table->head[] = get_string('difference', 'selfcompare');
        }

        $leveltext = function (stdClass $criterion, array $ratings) use ($instance): string {
            $levelid = $ratings[$criterion->id] ?? 0;
            if (!isset($criterion->levels[$levelid])) {
                return html_writer::span(get_string('notyetrated', 'selfcompare'), 'text-muted');
            }
            $level = $criterion->levels[$levelid];
            $out = format_string($level->label);
            if ($instance->showpoints) {
                $out .= ' ' . html_writer::span(
                    get_string('pointsvalue', 'selfcompare', format_float($level->points, -1)),
                    'badge bg-secondary text-white ms-1'
                );
            }
            return $out;
        };

        foreach ($criteria as $criterion) {
            $row = [
                format_string($criterion->name),
                $leveltext($criterion, $selfratings),
                $leveltext($criterion, $teacherratings),
            ];
            if ($instance->showpoints) {
                $s = manager::points($criterion, $selfratings);
                $t = manager::points($criterion, $teacherratings);
                $row[] = ($s === null || $t === null) ? '–' : selfcompare_format_difference($s - $t);
            }
            $table->data[] = $row;
        }

        if ($instance->showpoints) {
            $selftotal = manager::total($criteria, $selfratings);
            $teachertotal = manager::total($criteria, $teacherratings);
            $max = format_float(manager::max_total($criteria), -1);
            $fmt = fn($v) => $v === null ? '–' : get_string(
                'pointsofmax',
                'selfcompare',
                ['points' => format_float($v, -1), 'max' => $max]
            );
            $totalrow = new html_table_row([
                html_writer::tag('strong', get_string('total', 'selfcompare')),
                html_writer::tag('strong', $fmt($selftotal)),
                html_writer::tag('strong', $fmt($teachertotal)),
                ($selftotal === null || $teachertotal === null) ? '–' : selfcompare_format_difference($selftotal - $teachertotal),
            ]);
            $table->data[] = $totalrow;
        }

        echo html_writer::table($table);

        if (!manager::is_complete($criteria, $teacherratings)) {
            echo $OUTPUT->notification(get_string('teachernotyet', 'selfcompare'), 'info');
        }
        if ($instance->allowresubmit) {
            echo $OUTPUT->single_button(
                new moodle_url('/mod/selfcompare/view.php', ['id' => $cm->id, 'edit' => 1]),
                get_string('changeassessment', 'selfcompare'),
                'get'
            );
        }
    }
} else if (!$canrate) {
    echo $OUTPUT->notification(get_string('cannotsubmit', 'selfcompare'), 'info');
}

echo $OUTPUT->footer();
