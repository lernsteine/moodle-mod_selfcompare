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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_selfcompare\local\manager;

/**
 * Privacy provider for mod_selfcompare.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('selfcompare_ratings', [
            'userid' => 'privacy:metadata:selfcompare_ratings:userid',
            'raterrole' => 'privacy:metadata:selfcompare_ratings:raterrole',
            'criterionid' => 'privacy:metadata:selfcompare_ratings:criterionid',
            'levelid' => 'privacy:metadata:selfcompare_ratings:levelid',
            'raterid' => 'privacy:metadata:selfcompare_ratings:raterid',
            'timemodified' => 'privacy:metadata:selfcompare_ratings:timemodified',
        ], 'privacy:metadata:selfcompare_ratings');
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:core_grades');
        return $collection;
    }

    /**
     * Contexts with data for a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT DISTINCT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :ctxlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {selfcompare_ratings} r ON r.selfcompareid = cm.instance
                 WHERE r.userid = :userid OR r.raterid = :raterid";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'ctxlevel' => CONTEXT_MODULE,
            'modname' => 'selfcompare',
            'userid' => $userid,
            'raterid' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $params = ['cmid' => $context->instanceid, 'modname' => 'selfcompare'];
        $base = "FROM {course_modules} cm
                 JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 JOIN {selfcompare_ratings} r ON r.selfcompareid = cm.instance
                WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', "SELECT r.userid $base", $params);
        $userlist->add_from_sql('raterid', "SELECT r.raterid $base", $params);
    }

    /**
     * Get the instance id for a module context.
     *
     * @param \context $context
     * @return int|null
     */
    protected static function get_instanceid(\context $context): ?int {
        if (!$context instanceof \context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('selfcompare', $context->instanceid);
        return $cm ? (int)$cm->instance : null;
    }

    /**
     * Export user data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::get_instanceid($context);
            if (!$instanceid) {
                continue;
            }
            $sql = "SELECT r.id, r.raterrole, r.timemodified, c.name AS criterion, l.label, l.points
                      FROM {selfcompare_ratings} r
                      JOIN {selfcompare_criteria} c ON c.id = r.criterionid
                      JOIN {selfcompare_levels} l ON l.id = r.levelid
                     WHERE r.selfcompareid = :instanceid AND r.userid = :userid
                  ORDER BY r.raterrole, c.sortorder";
            $records = $DB->get_records_sql($sql, ['instanceid' => $instanceid, 'userid' => $userid]);
            $data = [];
            foreach ($records as $record) {
                $data[] = [
                    'by' => $record->raterrole ? get_string('teacherassessment', 'selfcompare')
                        : get_string('yourassessment', 'selfcompare'),
                    'criterion' => $record->criterion,
                    'level' => $record->label,
                    'points' => $record->points,
                    'timemodified' => transform::datetime($record->timemodified),
                ];
            }
            if ($data) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:ratings', 'selfcompare')],
                    (object)['ratings' => $data]
                );
            }

            // Assessments the user entered for other participants.
            $sql = "SELECT r.id, r.userid, r.timemodified, c.name AS criterion, l.label, l.points
                      FROM {selfcompare_ratings} r
                      JOIN {selfcompare_criteria} c ON c.id = r.criterionid
                      JOIN {selfcompare_levels} l ON l.id = r.levelid
                     WHERE r.selfcompareid = :instanceid AND r.raterid = :raterid AND r.raterrole = :role
                  ORDER BY r.userid, c.sortorder";
            $records = $DB->get_records_sql($sql, [
                'instanceid' => $instanceid,
                'raterid' => $userid,
                'role' => manager::ROLE_TEACHER,
            ]);
            $given = [];
            foreach ($records as $record) {
                $given[] = [
                    'participant' => transform::user($record->userid),
                    'criterion' => $record->criterion,
                    'level' => $record->label,
                    'points' => $record->points,
                    'timemodified' => transform::datetime($record->timemodified),
                ];
            }
            if ($given) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:ratingsgiven', 'selfcompare')],
                    (object)['ratings' => $given]
                );
            }
        }
    }

    /**
     * Delete all data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($instanceid = self::get_instanceid($context)) {
            $DB->delete_records('selfcompare_ratings', ['selfcompareid' => $instanceid]);
        }
    }

    /**
     * Delete one user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_for_users($context, [$userid]);
        }
    }

    /**
     * Delete data for several users.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_for_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete ratings about the users and anonymise ratings they gave.
     *
     * @param \context $context
     * @param array $userids
     */
    protected static function delete_for_users(\context $context, array $userids) {
        global $DB;
        $instanceid = self::get_instanceid($context);
        if (!$instanceid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['instanceid'] = $instanceid;
        $DB->delete_records_select('selfcompare_ratings', "selfcompareid = :instanceid AND userid $insql", $params);
        $DB->set_field_select('selfcompare_ratings', 'raterid', 0, "selfcompareid = :instanceid AND raterid $insql", $params);
    }
}
