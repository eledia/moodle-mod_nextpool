@mod @mod_nextpool
Feature: Teachers place xAPI packages from the catalogue and participants play them
  In order to use maintained xAPI content with completion and grades
  As a teacher
  I need to place an xAPI package from the catalogue as a Nextpool activity that participants can start

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname    |
      | teacher1 | Terry     | Teacher     |
      | student1 | Sam       | Student     |
      | outsider | Olga      | Outsider    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "mod_nextpool > xapi items" exist:
      | title              | author     |
      | Fire safety basics | Ada Author |

  Scenario: A teacher places an xAPI item and sees its version, participants see licence and authors
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    When I follow "Place in course"
    And I set the following fields to these values:
      | Update policy   | Ask me first        |
      | Display         | Embedded in the page |
      | Required status | Passed              |
      | Grade from      | Latest score        |
    And I press "Place in course"
    Then I should see "was added to the course."
    And I should see "Fire safety basics" in the "region-main" "region"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Catalogue content in this course (1)"
    And I should see "Version 1" in the "Fire safety basics" "table_row"
    When I am on the "Fire safety basics" "nextpool activity" page
    Then I should see "Version 1" in the "region-main" "region"
    And I should see "Ada Author"
    And I should see "Creative Commons"
    When I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    Then I should see "Ada Author"
    And I should see "Creative Commons"
    And I should see "No results yet."
    And "Start" "button" should exist
    And I should not see "Version 1" in the "region-main" "region"

  Scenario: Teachers see a waiting version with a link to the decision
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the field "Update policy" to "Ask me first"
    And I press "Place in course"
    And the following "mod_nextpool > xapi versions" exist:
      | item               | changelog         |
      | Fire safety basics | Shorter questions |
    And I run all adhoc tasks
    When I am on the "Fire safety basics" "nextpool activity" page
    Then I should see "Version 2 is waiting for your decision."
    And I follow "Review updates"
    And I press "Apply version 2"
    When I am on the "Fire safety basics" "nextpool activity" page
    Then I should see "Version 2" in the "region-main" "region"
    And I should see "Shorter questions"
    And I should not see "is waiting for your decision"

  Scenario: People without access to the course cannot start the content
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    When I am on the "Fire safety basics" "nextpool activity" page logged in as "outsider"
    Then I should not see "Start"
    And I should see "You cannot enrol yourself in this course"

  @javascript
  Scenario: A participant starts the embedded package and it reports to the LRS
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the field "Required status" to "Passed"
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    When I press "Start"
    Then "iframe[title='Fire safety basics']" "css_element" should exist
    And "Open in a new window" "link" should exist
    # Post/Redirect/Get: the player has its own URL, and a reload shows it without sending the form again (bug50).
    And the url should match "/mod/nextpool/launch\.php\?id=\d+$"
    And I reload the page
    And "iframe[title='Fire safety basics']" "css_element" should exist
    And I switch to "nextpool-player" iframe
    And I should see "Nextpool fixture package"
    And I press "Report passed with 80 %"
    And I wait until "Sent passed" "text" exists
    And I switch to the main frame
    When I am on the "Fire safety basics" "nextpool activity" page
    Then I should see "Passed" in the "region-main" "region"
    And I should see "Grade: 80.00"
    And the "Pass the content" completion condition of "Fire safety basics" is displayed as "done"

  @javascript
  Scenario: Content set to open in a new window runs outside the Moodle page
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the field "Display" to "In a new window"
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    When I press "Start in a new window"
    And I switch to a second window
    Then I should see "Nextpool fixture package"
    And I press "Report completed"
    And I wait until "Sent completed" "text" exists
    And I close all opened windows
    When I am on the "Fire safety basics" "nextpool activity" page
    Then I should see "Completed" in the "region-main" "region"

  Scenario: After an update an unfinished participant starts again with a notice
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the field "Update policy" to "Update automatically"
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    And I press "Start"
    And I should not see "You start again from the beginning."
    And the following "mod_nextpool > xapi versions" exist:
      | item               |
      | Fire safety basics |
    And I run all adhoc tasks
    When I am on the "Fire safety basics" "nextpool activity" page
    And I press "Start"
    Then I should see "The content was updated. You start again from the beginning."
    When I am on the "Fire safety basics" "nextpool activity" page
    And I press "Start"
    Then I should not see "You start again from the beginning."

  Scenario: After an update the notice shows before content that opens in a new window
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I set the following fields to these values:
      | Update policy | Update automatically |
      | Display       | In a new window      |
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    And I press "Start in a new window"
    And I should not see "You start again from the beginning."
    And the following "mod_nextpool > xapi versions" exist:
      | item               |
      | Fire safety basics |
    And I run all adhoc tasks
    When I am on the "Fire safety basics" "nextpool activity" page
    And I press "Start in a new window"
    Then I should see "The content was updated. You start again from the beginning."
    And I follow "Open content"
    And I should see "Nextpool fixture package"
    When I am on the "Fire safety basics" "nextpool activity" page
    Then I should not see "You start again from the beginning."

  @javascript @accessibility
  Scenario: The info page and the player page meet accessibility standards
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page
    Then the page should meet accessibility standards
    When I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    Then the page should meet accessibility standards
    When I press "Start"
    Then "iframe#nextpool-player[title='Fire safety basics']" "css_element" should exist
    And I remove the package frame from the Nextpool player
    And the page should meet accessibility standards

  @javascript
  Scenario: After the start the focus is on the player, ahead of its links and the package
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Place in course"
    And I press "Place in course"
    And I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    When I press "Start"
    Then "iframe#nextpool-player" "css_element" should exist
    # U-24 (bug63): keyboard and screen reader users land on the content they started, not at the top of the page.
    And the focused element is "[role=region][aria-label='Fire safety basics']" "css_element"
    And I press the tab key
    And the focused element is "Overview" "link"
    And the "Overview" "link" target should be at least 44 by 44 pixels
    And the "Open in a new window" "link" target should be at least 44 by 44 pixels
