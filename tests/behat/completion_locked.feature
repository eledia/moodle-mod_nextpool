@mod @mod_nextpool
Feature: The completion rule stays when the activity is saved with locked completion
  In order to let new participants complete the content after a change of the activity
  As a teacher
  I need the completion rule to stay when I save the activity after someone completed it

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | Student  |
      | student2 | Sue       | Second   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "mod_nextpool > xapi items" exist:
      | title              |
      | Fire safety basics |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the field "Required status" to "Passed"
    And I press "Place in course"
    And I log out

  Scenario: Saving with locked completion keeps the completion rule (bug142)
    Given the following "mod_nextpool > launch statements" exist:
      | activity           | user     | verb   |
      | Fire safety basics | student1 | passed |
    When I am on the "Fire safety basics" "nextpool activity editing" page logged in as "teacher1"
    Then I should see "Completion options locked"
    And I set the field "Name" to "Fire safety refresher"
    And I press "Save and display"
    And I am on the "Fire safety refresher" "nextpool activity" page logged in as "student1"
    And the "Pass the content" completion condition of "Fire safety refresher" is displayed as "done"
    And I am on the "Fire safety refresher" "nextpool activity" page logged in as "student2"
    And the "Pass the content" completion condition of "Fire safety refresher" is displayed as "todo"
