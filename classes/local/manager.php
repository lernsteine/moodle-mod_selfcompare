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

namespace mod_selfcompare\local;

/**
 * Data access and calculation helpers for mod_selfcompare.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var int Rating given by the participant. */
    public const ROLE_SELF = 0;

    /** @var int Rating given by the teacher. */
    public const ROLE_TEACHER = 1;

    /** @var int No grade is passed to the gradebook. */
    public const GRADE_NONE = 0;

    /** @var int The teacher's rating counts. */
    public const GRADE_TEACHER = 1;

    /** @var int The participant's self-assessment counts. */
    public const GRADE_SELF = 2;

    /** @var int The average of both counts. */
    public const GRADE_AVERAGE = 3;

    /**
     * Parse the levels textarea. One level per line: "points | description".
     *
     * @param string $text
     * @return array|null List of ['points' => float, 'label' => string], or null if a line is invalid.
     */
    public static function parse_levels(string $text): ?array {
        $levels = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode('|', $line, 2);
            if (count($parts) !== 2) {
                return null;
            }
            $points = str_replace(',', '.', trim($parts[0]));
            $label = trim($parts[1]);
            if (!is_numeric($points) || $label === '') {
                return null;
            }
            $levels[] = ['points' => (float)$points, 'label' => \core_text::substr($label, 0, 255)];
        }
        return $levels;
    }

    /**
     * Turn stored levels back into textarea format.
     *
     * @param array $levels
     * @return string
     */
    public static function format_levels(array $levels): string {
        $lines = [];
        foreach ($levels as $level) {
            $lines[] = format_float($level->points, -1, false) . ' | ' . $level->label;
        }
        return implode("\n", $lines);
    }

    /**
     * Save criteria and levels.
     *
     * Criteria are matched by their id from the form, so ratings stay with their category when
     * other categories are added, removed or reordered. Criteria of the instance that are not in
     * the form any more are deleted with their ratings. Levels are matched by their label first,
     * then by position for renamed levels; levels that are left over are deleted with their ratings.
     *
     * @param int $selfcompareid
     * @param array $names Criterion names (empty names are skipped).
     * @param array $levelstexts Levels textarea content per criterion, same keys as $names.
     * @param array $ids Criterion ids per row, same keys as $names; 0 or missing for a new criterion.
     */
    public static function save_criteria(int $selfcompareid, array $names, array $levelstexts, array $ids = []): void {
        global $DB;

        $existing = $DB->get_records('selfcompare_criteria', ['selfcompareid' => $selfcompareid], 'sortorder ASC, id ASC');
        $kept = [];

        $position = 0;
        foreach ($names as $key => $name) {
            $name = trim((string)$name);
            if ($name === '') {
                continue;
            }
            $levels = self::parse_levels($levelstexts[$key] ?? '') ?? [];

            $id = (int)($ids[$key] ?? 0);
            if ($id && isset($existing[$id]) && !isset($kept[$id])) {
                $criterion = $existing[$id];
                $criterion->name = $name;
                $criterion->sortorder = $position;
                $DB->update_record('selfcompare_criteria', $criterion);
            } else {
                $criterion = (object)['selfcompareid' => $selfcompareid, 'sortorder' => $position, 'name' => $name];
                $criterion->id = $DB->insert_record('selfcompare_criteria', $criterion);
            }
            $kept[$criterion->id] = true;

            self::save_levels((int)$criterion->id, $levels);
            $position++;
        }

        foreach ($existing as $criterion) {
            if (!isset($kept[$criterion->id])) {
                self::delete_criterion((int)$criterion->id);
            }
        }
    }

    /**
     * Save the levels of one criterion.
     *
     * A level keeps its id (and so its ratings) when a new line has the same label. Lines with a
     * new label take over the remaining old levels in order, which keeps ratings when a level is
     * only renamed. Old levels that are left over are deleted with their ratings.
     *
     * @param int $criterionid
     * @param array $levels Parsed levels, see parse_levels().
     */
    protected static function save_levels(int $criterionid, array $levels): void {
        global $DB;

        $old = $DB->get_records('selfcompare_levels', ['criterionid' => $criterionid], 'sortorder ASC, id ASC');
        $assigned = [];

        // First pass: same label.
        foreach ($levels as $i => $level) {
            foreach ($old as $record) {
                if (!isset($assigned[$record->id]) && $record->label === $level['label']) {
                    $assigned[$record->id] = $i;
                    $levels[$i]['id'] = (int)$record->id;
                    break;
                }
            }
        }
        // Second pass: remaining old levels in order, for renamed levels.
        $free = array_values(array_filter($old, fn($record) => !isset($assigned[$record->id])));
        foreach ($levels as $i => $level) {
            if (!isset($level['id']) && $free) {
                $record = array_shift($free);
                $assigned[$record->id] = $i;
                $levels[$i]['id'] = (int)$record->id;
            }
        }

        foreach ($levels as $i => $level) {
            if (isset($level['id'])) {
                $record = $old[$level['id']];
                $record->label = $level['label'];
                $record->points = $level['points'];
                $record->sortorder = $i;
                $DB->update_record('selfcompare_levels', $record);
            } else {
                $DB->insert_record('selfcompare_levels', (object)[
                    'criterionid' => $criterionid,
                    'sortorder' => $i,
                    'label' => $level['label'],
                    'points' => $level['points'],
                ]);
            }
        }
        foreach ($free as $record) {
            $DB->delete_records('selfcompare_ratings', ['levelid' => $record->id]);
            $DB->delete_records('selfcompare_levels', ['id' => $record->id]);
        }
    }

    /**
     * Delete one criterion with its levels and ratings.
     *
     * @param int $criterionid
     */
    public static function delete_criterion(int $criterionid): void {
        global $DB;
        $DB->delete_records('selfcompare_ratings', ['criterionid' => $criterionid]);
        $DB->delete_records('selfcompare_levels', ['criterionid' => $criterionid]);
        $DB->delete_records('selfcompare_criteria', ['id' => $criterionid]);
    }

    /**
     * Get all criteria of an instance, each with a ->levels array keyed by level id.
     *
     * @param int $selfcompareid
     * @return array Criteria keyed by id, in display order.
     */
    public static function get_criteria(int $selfcompareid): array {
        global $DB;
        $criteria = $DB->get_records('selfcompare_criteria', ['selfcompareid' => $selfcompareid], 'sortorder ASC, id ASC');
        if (!$criteria) {
            return [];
        }
        foreach ($criteria as $criterion) {
            $criterion->levels = [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($criteria));
        $levels = $DB->get_records_select('selfcompare_levels', "criterionid $insql", $params, 'sortorder ASC, id ASC');
        foreach ($levels as $level) {
            $criteria[$level->criterionid]->levels[$level->id] = $level;
        }
        return $criteria;
    }

    /**
     * Ratings of one user for one rater role.
     *
     * @param int $selfcompareid
     * @param int $userid
     * @param int $role
     * @return array criterionid => levelid
     */
    public static function get_ratings(int $selfcompareid, int $userid, int $role): array {
        global $DB;
        return $DB->get_records_menu(
            'selfcompare_ratings',
            ['selfcompareid' => $selfcompareid, 'userid' => $userid, 'raterrole' => $role],
            '',
            'criterionid, levelid'
        );
    }

    /**
     * All ratings of an instance for one role.
     *
     * @param int $selfcompareid
     * @param int $role
     * @return array userid => [criterionid => levelid]
     */
    public static function get_all_ratings(int $selfcompareid, int $role): array {
        global $DB;
        $result = [];
        $records = $DB->get_recordset('selfcompare_ratings', ['selfcompareid' => $selfcompareid, 'raterrole' => $role]);
        foreach ($records as $record) {
            $result[$record->userid][$record->criterionid] = $record->levelid;
        }
        $records->close();
        return $result;
    }

    /**
     * Save ratings. A level id of 0 removes the rating for that criterion.
     *
     * @param int $selfcompareid
     * @param int $userid The assessed participant.
     * @param int $role
     * @param array $values criterionid => levelid
     * @param int $raterid
     */
    public static function save_ratings(int $selfcompareid, int $userid, int $role, array $values, int $raterid): void {
        global $DB;
        $criteria = self::get_criteria($selfcompareid);
        $now = time();
        foreach ($criteria as $criterion) {
            if (!array_key_exists($criterion->id, $values)) {
                continue;
            }
            $levelid = (int)$values[$criterion->id];
            $conditions = [
                'selfcompareid' => $selfcompareid,
                'userid' => $userid,
                'raterrole' => $role,
                'criterionid' => $criterion->id,
            ];
            $existing = $DB->get_record('selfcompare_ratings', $conditions);
            if (!$levelid || !isset($criterion->levels[$levelid])) {
                if ($existing) {
                    $DB->delete_records('selfcompare_ratings', ['id' => $existing->id]);
                }
                continue;
            }
            if ($existing) {
                if ((int)$existing->levelid !== $levelid) {
                    $existing->levelid = $levelid;
                    $existing->raterid = $raterid;
                    $existing->timemodified = $now;
                    $DB->update_record('selfcompare_ratings', $existing);
                }
            } else {
                $record = (object)$conditions;
                $record->levelid = $levelid;
                $record->raterid = $raterid;
                $record->timemodified = $now;
                $DB->insert_record('selfcompare_ratings', $record);
            }
        }
    }

    /**
     * Whether a set of ratings covers every criterion.
     *
     * @param array $criteria
     * @param array $ratings criterionid => levelid
     * @return bool
     */
    public static function is_complete(array $criteria, array $ratings): bool {
        if (!$criteria) {
            return false;
        }
        foreach ($criteria as $criterion) {
            if (empty($ratings[$criterion->id]) || !isset($criterion->levels[$ratings[$criterion->id]])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Points of one rating, or null.
     *
     * @param \stdClass $criterion
     * @param array $ratings
     * @return float|null
     */
    public static function points(\stdClass $criterion, array $ratings): ?float {
        $levelid = $ratings[$criterion->id] ?? 0;
        return isset($criterion->levels[$levelid]) ? (float)$criterion->levels[$levelid]->points : null;
    }

    /**
     * Sum of points, or null if incomplete.
     *
     * @param array $criteria
     * @param array $ratings
     * @return float|null
     */
    public static function total(array $criteria, array $ratings): ?float {
        if (!self::is_complete($criteria, $ratings)) {
            return null;
        }
        $sum = 0.0;
        foreach ($criteria as $criterion) {
            $sum += self::points($criterion, $ratings);
        }
        return $sum;
    }

    /**
     * Highest reachable total.
     *
     * @param array $criteria
     * @return float
     */
    public static function max_total(array $criteria): float {
        $sum = 0.0;
        foreach ($criteria as $criterion) {
            if ($criterion->levels) {
                $sum += max(array_map(fn($l) => (float)$l->points, $criterion->levels));
            }
        }
        return $sum;
    }

    /**
     * Grade value for a participant according to the grade source setting.
     *
     * @param \stdClass $instance
     * @param array $criteria
     * @param array $selfratings
     * @param array $teacherratings
     * @return float|null
     */
    public static function grade_value(\stdClass $instance, array $criteria, array $selfratings, array $teacherratings): ?float {
        $self = self::total($criteria, $selfratings);
        $teacher = self::total($criteria, $teacherratings);
        switch ((int)$instance->gradesource) {
            case self::GRADE_TEACHER:
                return $teacher;
            case self::GRADE_SELF:
                return $self;
            case self::GRADE_AVERAGE:
                return ($self === null || $teacher === null) ? null : ($self + $teacher) / 2;
            default:
                return null;
        }
    }
}
