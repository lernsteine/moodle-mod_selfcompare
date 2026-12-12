@mod @mod_selfcompare
Feature: Compare self-assessment with teacher assessment
  In order to reflect on their own work
  As a participant
  I need to see my self-assessment next to the teacher's right after submitting

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tina      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity    | name        | course | criterionname         | criterionlevels                                    |
      | selfcompare | Cooperation | C1     | Participation; Rigour | 0 \| Rarely / 2 \| Often; 1 \| Sloppy / 3 \| Careful |

  Scenario: Teacher rates first, participant submits and sees the comparison
    Given I am on the "Cooperation" "selfcompare activity" page logged in as "teacher1"
    And I press "Enter teacher assessments"
    And I set the field "Sam Student: Participation" to "Often (2)"
    And I set the field "Sam Student: Rigour" to "Sloppy (1)"
    And I press "Save assessments"
    And I should see "Assessments saved."
    And I log out
    When I am on the "Cooperation" "selfcompare activity" page logged in as "student1"
    And I set the field "Participation" to "Rarely (0 points)"
    And I set the field "Rigour" to "Careful (3 points)"
    And I press "Submit self-assessment"
    Then I should see "Your self-assessment has been saved."
    And I should see "3 of 5 points" in the "Total" "table_row"
    And "Often" "text" should exist in the "Participation" "table_row"
    And "Submit self-assessment" "button" should not exist

  Scenario: Participant submits before the teacher has rated
    Given I am on the "Cooperation" "selfcompare activity" page logged in as "student1"
    And I set the field "Participation" to "Often (2 points)"
    And I set the field "Rigour" to "Careful (3 points)"
    When I press "Submit self-assessment"
    Then I should see "The teacher has not entered a complete assessment for you yet."
    And I should see "Not yet assessed" in the "Participation" "table_row"
