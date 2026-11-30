@mod @mod_nextpool @javascript
Feature: Participants play cmi5 packages with several learning units
  In order to work through cmi5 content made with authoring tools
  As a participant
  I need to start each learning unit of a cmi5 package and see my progress per unit

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  @accessibility
  Scenario: A participant works through the units of a package; the activity is complete after the last one
    Given the following "mod_nextpool > cmi5 items" exist:
      | title       | units |
      | Fire safety | 3     |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    When I am on the "Fire safety" "nextpool activity" page logged in as "student1"
    Then I should see "Learning units"
    And I should see "Block basics"
    And I should see "Not started" in the "Unit 1" "list_item"
    And the page should meet accessibility standards
    When I press "Start Unit 1"
    And I switch to "nextpool-player" iframe
    And I wait until "Ready in Normal mode" "text" exists
    And I press "Report completed"
    And I wait until "Sent completed" "text" exists
    And I press "Exit the unit"
    And I wait until "Sent terminated" "text" exists
    And I switch to the main frame
    # The unit returns to its returnURL; the player then shows the activity page again (q208).
    And I wait until "Learning units" "text" exists
    Then I should see "Learning units"
    And I should see "Done" in the "Unit 1" "list_item"
    And I should see "Not started" in the "Unit 2" "list_item"
    And the "Meet the rule of every learning unit" completion condition of "Fire safety" is displayed as "todo"
    When I press "Start Unit 2"
    And I switch to "nextpool-player" iframe
    And I wait until "Ready in Normal mode" "text" exists
    And I press "Report completed"
    And I wait until "Sent completed" "text" exists
    And I switch to the main frame
    And I am on the "Fire safety" "nextpool activity" page
    And I press "Start Unit 3"
    And I switch to "nextpool-player" iframe
    And I wait until "Ready in Normal mode" "text" exists
    And I press "Report completed"
    And I wait until "Sent completed" "text" exists
    And I switch to the main frame
    And I am on the "Fire safety" "nextpool activity" page
    Then I should see "Done" in the "Unit 2" "list_item"
    And I should see "Done" in the "Unit 3" "list_item"
    And the "Meet the rule of every learning unit" completion condition of "Fire safety" is displayed as "done"

  Scenario: Teachers see the rules of the package instead of a required status
    Given the following "mod_nextpool > cmi5 items" exist:
      | title       | units | moveon             |
      | Fire safety | 2     | CompletedAndPassed |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    When I am on the "Fire safety" "nextpool activity editing" page
    And I expand all fieldsets
    Then I should see "By the rules of the package: every learning unit meets its rule. 2 learning unit(s): 2 × completed and passed."
    And "Required status" "select" should not exist

  Scenario: A unit that asks for its own window opens in a new window; teachers start without judgement
    Given the following "mod_nextpool > cmi5 items" exist:
      | title       | launchmethod |
      | Fire safety | OwnWindow    |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    When I am on the "Fire safety" "nextpool activity" page
    And I press "Start in a new window"
    And I switch to a second window
    Then I wait until "Ready in Browse mode" "text" exists
    And I close all opened windows

  Scenario: External learning units name the server they are loaded from
    Given the following config values are set as admin:
      | config            | value                       | plugin       |
      | cmi5externalhosts | https://content.example.org | mod_nextpool |
    And the following "mod_nextpool > cmi5 items" exist:
      | title       | units | externalurl                            |
      | Fire safety | 1     | https://content.example.org/start.html |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    When I am on the "Fire safety" "nextpool activity" page logged in as "student1"
    Then I should see "Loaded from content.example.org" in the "External unit" "list_item"
    And I should not see "Loaded from" in the "Unit 1" "list_item"
