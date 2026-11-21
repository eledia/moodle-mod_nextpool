@mod @mod_nextpool @javascript @_file_upload
Feature: Teachers upload a new version of their own package until the editorial team widens it
  In order to correct my own xAPI package without losing what learners did
  As a teacher
  I need to upload a new version in the activity settings while the package is available only in my course (M06, test93)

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
    And the following "local_nextpool > storage locations" exist:
      | name    |
      | Uploads |
    And I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    And I follow "Upload content"
    And I upload "mod/nextpool/tests/fixtures/upload/fire-safety.zip" file to "File" filemanager
    And I press "Check file"
    And I set the field "Name" to "Fire safety basics"
    And I press "Save and return to course"
    And I log out

  @accessibility
  Scenario: A new version with the same activity id is used from the next launch (M06.AC06, AC12)
    Given I am on the "Fire safety basics" "nextpool activity editing" page logged in as "teacher1"
    Then I should see "Version 1: fire-safety.zip" in the "Current package" "form_row"
    And the page should meet accessibility standards
    When I upload "mod/nextpool/tests/fixtures/upload/fire-safety-v2.zip" file to "Upload a new version" filemanager
    And I set the field "Changes in this version" to "Heading changed"
    And I press "Save and display"
    Then I should see "Version 2" in the "region-main" "region"
    And I am on "Course 1" course homepage
    And I navigate to "Content catalogue" in current page administration
    And I follow "Catalogue content in this course (1)"
    And I should see "Version 2" in the "Fire safety basics" "table_row"
    And I am on the "Fire safety basics" "nextpool activity editing" page
    And I should see "Version 2: fire-safety-v2.zip" in the "Current package" "form_row"
    When I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    And I press "Start"
    Then "iframe#nextpool-player" "css_element" should exist

  @accessibility
  Scenario: A package of another xAPI activity needs a confirmation (M06.AC07, AC12)
    Given I am on the "Fire safety basics" "nextpool activity editing" page logged in as "teacher1"
    And I should not see "Use the package with the different activity ID"
    When I upload "mod/nextpool/tests/fixtures/upload/fire-safety-other.zip" file to "Upload a new version" filemanager
    And I press "Save and display"
    Then I should see "The new package describes a different xAPI activity (https://example.com/xapi/fire-safety-other instead of https://example.com/xapi/fire-safety-upload)." in the "Upload a new version" "form_row"
    And the page should meet accessibility standards
    When I set the field "Use the package with the different activity ID" to "1"
    And I press "Save and display"
    Then I should see "Version 2" in the "region-main" "region"

  @accessibility
  Scenario: Once the item is available on the whole site, the teacher proposes a new version instead (M06.AC08, F07.AC09)
    Given I log in as "admin"
    And I navigate to "Plugins > Local plugins > eLeDia | Nextpool" in site administration
    And I follow "Fire safety basics"
    And I click on "Edit" "link" in the ".local-nextpool-item__iconactions" "css_element"
    And I set the field "Available in" to "Whole site"
    And I press "Save changes"
    And I log out
    When I am on the "Fire safety basics" "nextpool activity editing" page logged in as "teacher1"
    Then I should see "You can no longer upload a new package here. New versions go through the review of the catalogue."
    And "Upload a new version" "filemanager" should not exist
    And the page should meet accessibility standards
    When I follow "Propose a new version"
    Then I should see "Propose a new version: Fire safety basics"
    When I upload "mod/nextpool/tests/fixtures/upload/fire-safety-v2.zip" file to "File" filemanager
    And I set the field "Description of the change" to "Heading changed"
    And I press "Submit proposal"
    Then I should see "Your proposal was submitted for review."
    And I should see "In review" in the "Fire safety basics" "table_row"
