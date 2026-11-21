@mod @mod_nextpool @javascript
Feature: Teachers choose which SCORM attempt counts for the grade
  In order to grade SCORM packages the way my course needs
  As a teacher
  I need to choose per activity between the last finished and the best attempt (q41)

  Background:
    Given the following config values are set as admin:
      | scormenabled | 1                                         | mod_nextpool |
      | scormorigin  | https://{launch}.nextpool-content.invalid | mod_nextpool |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | course | name      | playertype |
      | nextpool | C1     | SCORM lab | scorm2004  |

  Scenario: The last finished attempt counts by default and teachers can switch to the best attempt
    Given I am on the "SCORM lab" "nextpool activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    Then the field "Grade from" matches value "Last finished attempt"
    And the field "Maximum grade" matches value "100"
    When I set the following fields to these values:
      | Grade from    | Best attempt |
      | Maximum grade | 20           |
    And I press "Save and display"
    And I am on the "SCORM lab" "nextpool activity editing" page
    And I expand all fieldsets
    Then the field "Grade from" matches value "Best attempt"
    And the field "Maximum grade" matches value "20"

  Scenario: Without a maximum grade there is no grading rule to choose
    Given I am on the "SCORM lab" "nextpool activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    When I set the field "Maximum grade" to "0"
    Then "Grade from" "field" should not be visible
    And I set the field "Maximum grade" to "10"
    And "Grade from" "field" should be visible
