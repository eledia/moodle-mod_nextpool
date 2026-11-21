@mod @mod_nextpool @javascript
Feature: SCORM start only with a valid content origin
  In order not to send learners to an error page
  As a teacher or administrator
  I need the start hidden and a notice while the isolated content origin is missing (bug83)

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
    And the nextpool activity "SCORM lab" has a SCORM package

  @accessibility
  Scenario: Without a content origin learners see that the content is not available yet
    Given I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    Then I should see "This learning content is not available yet."
    And "Open learning content" "button" should not exist
    And I should not see "Isolated content origin template"
    And the page should meet accessibility standards

  @accessibility
  Scenario: Without a content origin teachers see a notice with a link to the setting
    Given I am on the "SCORM lab" "nextpool activity" page logged in as "teacher1"
    Then I should see "Learners cannot start this SCORM package yet"
    And "Isolated content origin template" "link" should exist
    And "Open learning content" "button" should not exist
    And "Import package version" "button" should exist
    And the page should meet accessibility standards

  @accessibility
  Scenario: With a valid content origin learners get the start button
    Given the following config values are set as admin:
      | scormorigin | https://{launch}.nextpool-content.invalid | mod_nextpool |
    When I am on the "SCORM lab" "nextpool activity" page logged in as "student1"
    Then "Open learning content" "button" should exist
    And I should not see "This learning content is not available yet."
    And the page should meet accessibility standards

  Scenario: The administrator cannot save an invalid content origin
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > Nextpool" in site administration
    When I set the field "Isolated content origin template" to "https://learning-content.example"
    And I press "Save changes"
    Then I should see "Enter an HTTPS origin with the wildcard host {launch}"
    And I set the field "Isolated content origin template" to "https://{launch}.learning-content.example"
    And I press "Save changes"
    And I should see "Changes saved"
    And the field "Isolated content origin template" matches value "https://{launch}.learning-content.example"
