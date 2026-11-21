@mod @mod_nextpool @javascript @accessibility
Feature: Explicit experimental SCORM launcher
  In order to keep legacy content and learning attempts separate
  As a course participant
  I need an accessible launcher with appropriate permissions

  Background:
    Given the following config values are set as admin:
      | scormenabled | 1 | mod_nextpool |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | student1 | Student   | One      |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name        | playertype |
      | nextpool | C1     | SCORM lab   | scorm2004  |

  Scenario: Teacher sees the package import and experimental policy
    Given I am on the "SCORM lab" "nextpool activity" page logged in as "teacher1"
    Then I should see "Experimental SCORM 2004 player"
    And "Import package version" "button" should exist
    And the page should meet accessibility standards

  Scenario: Student cannot import a package or start an empty activity
    Given I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    Then I should see "Please try again later or contact your teacher."
    And I should not see "Experimental SCORM 2004 player"
    And "Import package version" "button" should not exist
    And "Open learning content" "button" should not exist
    And the page should meet accessibility standards

  Scenario: A started package has the activity title, toolbar and a reloadable GET address
    Given the following config values are set as admin:
      | scormorigin | https://{launch}.nextpool-content.invalid | mod_nextpool |
    And the nextpool activity "SCORM lab" has a SCORM package
    And I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    Then I should see "Save your progress in the learning content before leaving this page."
    And I should not see "Experimental SCORM 2004 player"
    When I press "Open learning content"
    Then "iframe#nextpool-player[title='SCORM lab']" "css_element" should exist
    And "Overview" "link" should exist
    And "Open in a new window" "link" should exist
    When I reload the page
    Then "iframe#nextpool-player[title='SCORM lab']" "css_element" should exist
    When I follow "Overview"
    Then "Open learning content" "button" should exist
