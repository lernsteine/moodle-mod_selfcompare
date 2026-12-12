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
 * Data generator for mod_selfcompare.
 *
 * @package    mod_selfcompare
 * @category   test
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_selfcompare_generator extends testing_module_generator {
    /**
     * Create an instance with three default categories unless others are given.
     *
     * @param array|stdClass|null $record
     * @param array|null $options
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array)($record ?? []);
        $record += [
            'gradesource' => 1,
            'showpoints' => 1,
            'allowresubmit' => 0,
        ];
        if (!isset($record['criterionname'])) {
            $record['criterionname'] = ['Participation', 'Reliability', 'Teamwork'];
            $record['criterionlevels'] = [
                "0 | Rarely\n1 | When asked\n2 | Regularly\n3 | Actively",
                "0 | Never\n2 | Sometimes\n3 | Always",
                "1 | Weak\n2 | Good",
            ];
        } else if (is_string($record['criterionname'])) {
            // Behat passes "Name A; Name B" and levels separated by ";" with "/" between levels.
            $record['criterionname'] = array_map('trim', explode(';', $record['criterionname']));
            $record['criterionlevels'] = array_map(
                fn($l) => str_replace('/', "\n", trim($l)),
                explode(';', $record['criterionlevels'] ?? '')
            );
        }
        return parent::create_instance($record, (array)$options);
    }
}
