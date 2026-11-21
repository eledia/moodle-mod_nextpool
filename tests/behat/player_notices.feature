@mod @mod_nextpool @javascript
Feature: The info page and the player explain missing, newer and removed content
  In order to know what to do when content is missing or has changed
  As a participant or teacher
  I need clear notices with a way to go on

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "mod_nextpool > xapi items" exist:
      | title              | author     |
      | Fire safety basics | Ada Author |

  @accessibility
  Scenario: Teachers see why the content is missing and where to fix it, participants do not
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    And the applied version of the nextpool activity "Fire safety basics" is missing
    When I am on the "Fire safety basics" "nextpool activity" page
    Then I should see "This content is not available."
    And I should see "Reason: the version used by this activity no longer exists."
    And "Open catalogue content in this course" "link" should exist
    And the page should meet accessibility standards
    And I follow "Open catalogue content in this course"
    And I should see "Fire safety basics"
    When I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    Then I should see "This content is not available."
    And I should not see "Reason:"
    And "Open catalogue content in this course" "link" should not exist
    And the page should meet accessibility standards

  @accessibility
  Scenario: An info page left open in window mode offers a reload after an update
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the following fields to these values:
      | Update policy | Update automatically |
      | Display       | In a new window      |
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    And I press "Start in a new window"
    And I switch to a second window
    And I should see "Nextpool fixture package"
    And I close all opened windows
    And the Nextpool info page checks for a newer version
    And I should not see "A new version"
    When the following "mod_nextpool > xapi versions" exist:
      | item               |
      | Fire safety basics |
    And I run all adhoc tasks
    And the Nextpool info page checks for a newer version
    # Participants do not see the applied version, so the notice names no number (M04.AC02, bug97).
    Then I should see "A new version of this content is available. Please reload this page before you start again."
    And I should not see "A new version (2)"
    And "Reload page" "link" should exist
    And the page should meet accessibility standards
    And I follow "Reload page"
    And I should not see "A new version"
    And "Start in a new window" "button" should exist
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "teacher1"
    And the following "mod_nextpool > xapi versions" exist:
      | item               |
      | Fire safety basics |
    And I run all adhoc tasks
    And the Nextpool info page checks for a newer version
    And I should see "A new version (3) of this content is available. Please reload this page before you start again."

  Scenario: Content of a launched version that is gone is not replaced by another version
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the field "Update policy" to "Update automatically"
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    And I press "Start"
    And "iframe#nextpool-player" "css_element" should exist
    And the following "mod_nextpool > xapi versions" exist:
      | item               |
      | Fire safety basics |
    And I run all adhoc tasks
    # Distribution queues the apply task; a Core task pass can stop before that newly queued task is due.
    And I run all adhoc tasks
    And the nextpool activity "Fire safety basics" should use catalogue version 2
    And version 1 of the catalogue item "Fire safety basics" is gone
    When I reload the page
    # The reload may show the frame from the browser cache (bug46): the next file the server delivers shows the message.
    And the Nextpool player frame loads the package file "tincan.xml"
    And I switch to "nextpool-player" iframe
    Then I should see "This version of the content is no longer available. Please start the activity again."
    And "Back to the activity" "link" should exist
    And I should not see "Nextpool fixture package"

    When I follow "Back to the activity"
    And I switch to the main frame
    Then "Start" "button" should exist
    And "iframe#nextpool-player" "css_element" should not exist
