@mod @mod_nextpool @javascript @_file_upload
Feature: Teachers upload files and packages into the appropriate Moodle activity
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
  Scenario: Check a PDF before creating a file activity and upload a new version (M08.AC03, AC10)
    Given I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    And I follow "Upload content"
    Then "Save and return to course" "button" should not exist
    When I upload "mod/nextpool/tests/fixtures/upload/document.pdf" file to "File" filemanager
    And I press "Check file"
    Then I should see "This file will create an activity of type File."
    And I should see "Its reports show learning progress"
    And the field "Name" matches value "document"
    And the field "Author" matches value "Terry Teacher"
    And the page should meet accessibility standards
    When I set the field "Name" to "Course document"
    And I press "Save and return to course"
    Then I should see "Course document" in the "region-main" "region"
    When I am on the "Course document" "resource activity editing" page
    And I navigate to "Upload a new version" in current page administration
    Then I should see "Upload a new version"
    And the page should meet accessibility standards

  @accessibility
  Scenario: A SCORM package creates the SCORM activity (M08.AC01)
    Given I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    And I follow "Upload content"
    When I upload "mod/scorm/tests/packages/singlescobasic.zip" file to "File" filemanager
    And I press "Check file"
    Then I should see "SCORM package"
    And the page should meet accessibility standards
    When I set the field "Name" to "SCORM lesson"
    And I press "Save and return to course"
    And I am on the "SCORM lesson" "scorm activity" page
    Then I should see "SCORM lesson"

  @accessibility
  Scenario: The teacher can choose between recognised package formats (M08.AC07)
    Given I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    And I follow "Upload content"
    When I upload "mod/nextpool/tests/fixtures/upload/dual-package.zip" file to "File" filemanager
    And I press "Check file"
    Then "xAPI package — Nextpool" "radio" should exist
    And "SCORM package — SCORM package" "radio" should exist
    And the page should meet accessibility standards

  @accessibility
  Scenario: A teacher without library permission cannot upload H5P with missing libraries (M08.AC05)
    Given I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    And I follow "Upload content"
    When I upload "h5p/tests/fixtures/greeting-card.h5p" file to "File" filemanager
    And I press "Check file"
    Then I should see "libraries" in the "File" "form_row"
    And "Save and return to course" "button" should not exist
    And the page should meet accessibility standards
