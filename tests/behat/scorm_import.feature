@mod @mod_nextpool @javascript @_file_upload
Feature: Teachers import a SCORM package and learners can open it
  In order to offer a SCORM 2004 package in my course
  As a teacher
  I need to import the package with the form so that learners get the start button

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
      | activity | course | name      | playertype |
      | nextpool | C1     | SCORM lab | scorm2004  |

  @accessibility
  Scenario: A package imported with the form can be opened by learners
    Given the following config values are set as admin:
      | scormorigin | https://{launch}.nextpool-content.invalid | mod_nextpool |
    And I am on the "SCORM lab" "nextpool activity" page logged in as "teacher1"
    And I should see "No learning attempt is available"
    When I upload "mod/nextpool/tests/fixtures/scorm/package.zip" file to "SCORM 2004 ZIP package" filemanager
    And I press "Import package version"
    # Teachers have no attempt capability: no start button, but a confirmation of the import (bug90).
    Then I should see "Experimental SCORM 2004 player"
    And I should see "Package imported (version 1). Learners can start the activity."
    And I should not see "No learning attempt is available"
    And "Open learning content" "button" should not exist
    And "Import package version" "button" should exist
    And the page should meet accessibility standards
    And I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    And I should not see "No learning attempt is available"
    And I should not see "Package imported"
    And "Open learning content" "button" should exist
    And "Import package version" "button" should not exist
    And the page should meet accessibility standards

  Scenario: A second import is confirmed with the next version number
    Given the following config values are set as admin:
      | scormorigin | https://{launch}.nextpool-content.invalid | mod_nextpool |
    And the following "mod_nextpool > scorm packages" exist:
      | activity  |
      | SCORM lab |
    And I am on the "SCORM lab" "nextpool activity" page logged in as "teacher1"
    And I should see "Package imported (version 1). Learners can start the activity."
    When I upload "mod/nextpool/tests/fixtures/scorm/package.zip" file to "SCORM 2004 ZIP package" filemanager
    And I press "Import package version"
    Then I should see "Package imported (version 2). Learners can start the activity."

  Scenario: The import form requires a package
    Given I am on the "SCORM lab" "nextpool activity" page logged in as "teacher1"
    When I press "Import package version"
    Then I should see "Required"
    And I should not see "Package imported"
    And I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    And I should see "Please try again later or contact your teacher."
    And "Open learning content" "button" should not exist

  @accessibility
  Scenario: Learners can open a package created with the data generator
    Given the following config values are set as admin:
      | scormorigin | https://{launch}.nextpool-content.invalid | mod_nextpool |
    And the following "mod_nextpool > scorm packages" exist:
      | activity  |
      | SCORM lab |
    When I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    Then "Open learning content" "button" should exist
    And I should not see "This learning content is not available yet."
    And the page should meet accessibility standards

  @accessibility
  Scenario: Without a content origin an imported package cannot be started and teachers see a notice
    Given I am on the "SCORM lab" "nextpool activity" page logged in as "teacher1"
    When I upload "mod/nextpool/tests/fixtures/scorm/package.zip" file to "SCORM 2004 ZIP package" filemanager
    And I press "Import package version"
    Then I should see "Learners cannot start this SCORM package yet"
    And I should not see "Package imported"
    And "Isolated content origin template" "link" should exist
    And "Open learning content" "button" should not exist
    And the page should meet accessibility standards
    And I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    And I should see "This learning content is not available yet."
    And "Open learning content" "button" should not exist
    And the page should meet accessibility standards
