@mod @mod_nextpool @javascript @_file_upload
Feature: Teachers add a Nextpool activity by uploading an xAPI package
  In order to bring my own xAPI package into my course as easily as a SCORM package
  As a teacher
  I need to upload a package when I add a Nextpool activity (M06, test92)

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

  @accessibility
  Scenario: A teacher uploads a package, the check fills the name and participants start the activity (M06.AC01, AC12)
    Given I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    # The entry page comes first (task170); its own scenarios are in add_choice.feature.
    When I follow "Upload content"
    Then "Check file" "button" should be visible
    And "Change source" "link" should exist
    When I upload "mod/nextpool/tests/fixtures/upload/fire-safety.zip" file to "File" filemanager
    And I press "Check file"
    Then I should see "This file will create an activity of type Nextpool."
    And the field "Name" matches value "Fire safety basics"
    And the page should meet accessibility standards
    When I press "Save and return to course"
    Then I should see "Fire safety basics" in the "region-main" "region"
    And I navigate to "Content catalogue" in current page administration
    And I follow "Catalogue content in this course (1)"
    And I should see "Version 1" in the "Fire safety basics" "table_row"
    When I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    And I press "Start"
    Then "iframe#nextpool-player" "css_element" should exist

  @accessibility
  Scenario: An invalid package is refused at the file field and creates no activity (M06.AC03)
    Given I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    And I follow "Upload content"
    And I upload "mod/nextpool/tests/fixtures/upload/no-tincan.zip" file to "File" filemanager
    When I press "Check file"
    Then I should see "The file is not an xAPI, SCORM or H5P package." in the "File" "form_row"
    And the page should meet accessibility standards
    And I am on "Course 1" course homepage
    And I should not see "Broken package"
