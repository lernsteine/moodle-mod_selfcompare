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
 * English strings for mod_selfcompare.
 *
 * @package    mod_selfcompare
 * @copyright  2026 Ralf Hagemeister, LERNSTEINE
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addcriterion'] = 'Add another category';
$string['allowresubmit'] = 'Allow changes after submitting';
$string['allowresubmit_help'] = 'If enabled, participants can change their self-assessment after submitting it. Otherwise it is locked once submitted.';
$string['assessmentsaved'] = 'Your self-assessment has been saved.';
$string['atleastonecriterion'] = 'Please define at least one category.';
$string['atleasttwolevels'] = 'Please define at least two levels.';
$string['cannotsubmit'] = 'You cannot submit a self-assessment in this activity.';
$string['changeassessment'] = 'Change my self-assessment';
$string['comparison'] = 'Your self-assessment compared with the teacher\'s assessment';
$string['criteria'] = 'Assessment categories';
$string['criterion'] = 'Category';
$string['criterionlevels'] = 'Levels';
$string['criterionlevels_help'] = 'One level per line in the format "points | description", for example:

0 | Rarely takes part
1 | Takes part when asked
2 | Takes part regularly
3 | Takes part actively and drives the work forward

The order of the lines is the order shown in the selection list.';
$string['criterionname'] = 'Category {no}';
$string['difference'] = 'Difference';
$string['differencehelp'] = 'Your points minus the teacher\'s points';
$string['eventassessmentsubmitted'] = 'Self-assessment submitted';
$string['examplelevels'] = '0 | Rarely takes part
1 | Takes part when asked
2 | Takes part regularly
3 | Takes part actively and drives the work forward';
$string['gradesource'] = 'Grade in gradebook';
$string['gradesource_average'] = 'Average of self-assessment and teacher assessment';
$string['gradesource_help'] = 'Which points are passed to the gradebook. The maximum grade is the sum of the highest level of each category. Letter grades or scales can then be set up in the gradebook as usual.';
$string['gradesource_none'] = 'No grade';
$string['gradesource_self'] = 'Self-assessment';
$string['gradesource_teacher'] = 'Teacher assessment';
$string['invalidlevels'] = 'Each line must look like "points | description", with a number for the points.';
$string['modulename'] = 'Self and teacher assessment';
$string['modulename_help'] = 'Participants assess themselves in several categories. The teacher enters their own assessment beforehand. As soon as participants submit, they see both assessments side by side with the points per category.';
$string['modulenameplural'] = 'Self and teacher assessments';
$string['nocriteria'] = 'No assessment categories have been defined yet. Please add them in the activity settings.';
$string['noparticipants'] = 'There are no participants who can submit a self-assessment.';
$string['notingroup'] = 'You are not a member of any group in this activity, so there are no participants you can assess.';
$string['notsubmitted'] = 'Not submitted';
$string['notyetrated'] = 'Not yet assessed';
$string['options'] = 'Options';
$string['participant'] = 'Participant';
$string['pluginadministration'] = 'Self and teacher assessment administration';
$string['pluginname'] = 'Self and teacher assessment';
$string['pointsofmax'] = '{$a->points} of {$a->max} points';
$string['pointsvalue'] = '{$a} points';
$string['privacy:metadata:core_grades'] = 'The activity stores grades in the gradebook.';
$string['privacy:metadata:selfcompare_ratings'] = 'Self-assessments and teacher assessments of participants.';
$string['privacy:metadata:selfcompare_ratings:criterionid'] = 'The assessed category.';
$string['privacy:metadata:selfcompare_ratings:levelid'] = 'The selected level.';
$string['privacy:metadata:selfcompare_ratings:raterid'] = 'The user who entered the assessment.';
$string['privacy:metadata:selfcompare_ratings:raterrole'] = 'Whether it is a self-assessment or a teacher assessment.';
$string['privacy:metadata:selfcompare_ratings:timemodified'] = 'When the assessment was last changed.';
$string['privacy:metadata:selfcompare_ratings:userid'] = 'The participant who is assessed.';
$string['privacy:ratings'] = 'Assessments';
$string['privacy:ratingsgiven'] = 'Assessments you entered for participants';
$string['rateinstructions'] = 'Enter your assessment for each participant. Participants see it only after submitting their own self-assessment. Self-assessments already submitted are shown in grey below each field.';
$string['rateparticipants'] = 'Enter teacher assessments';
$string['ratingsexistwarning'] = 'Assessments have already been entered. If you remove categories or levels, the related assessments are deleted. Changing a level\'s points changes existing totals.';
$string['ratingssaved'] = 'Assessments saved.';
$string['resetratings'] = 'Delete all assessments';
$string['saveratings'] = 'Save assessments';
$string['selfcompare:addinstance'] = 'Add a self and teacher assessment activity';
$string['selfcompare:rate'] = 'Enter teacher assessments';
$string['selfcompare:submit'] = 'Submit a self-assessment';
$string['selfcompare:view'] = 'View self and teacher assessment';
$string['selfinstructions'] = 'Choose the level that best describes you in each category. After submitting you will see your assessment next to the teacher\'s.';
$string['selfshort'] = 'Self: {$a}';
$string['showpoints'] = 'Show points';
$string['showpoints_help'] = 'If enabled, participants see the points of each level, the difference per category and the total.';
$string['status'] = 'Status';
$string['submitassessment'] = 'Submit self-assessment';
$string['submitted'] = 'Submitted';
$string['teacherassessment'] = 'Teacher assessment';
$string['teachernotyet'] = 'The teacher has not entered a complete assessment for you yet. The comparison will be filled in as soon as it is available.';
$string['total'] = 'Total';
$string['totalsummary'] = 'Teacher: {$a->teacher} / Self: {$a->self} (max. {$a->max})';
$string['yourassessment'] = 'Your self-assessment';
