@mod @mod_nextpool @javascript
Feature: Teachers choose the source on an entry page when they add a Nextpool activity
  In order to see at once how I can add content
  As a teacher
  I need an entry page with the ways "From the catalogue" and "Upload content" before the activity form (task170)

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  @accessibility
  Scenario: With both ways the entry page offers two tiles and leads to the catalogue browser
    Given the following "local_nextpool > storage locations" exist:
      | name    |
      | Uploads |
    And I log in as "teacher1"
    When I add a "nextpool" activity to course "Course 1" section "1"
    Then the url should match "/mod/nextpool/add\.php\?course=[0-9]+&section=1"
    And I should see "Source"
    And I should see "Choose content in the catalogue and place it in this course; it stays linked to its catalogue item."
    And I should see "Upload an xAPI or SCORM package, an H5P file, or a single file such as a PDF, video or document; it becomes a catalogue item available only in this course."
    And I should not see "Expand all"
    And I should not see "Send content change notification"
    And "Save and return to course" "button" should not exist
    And the page should meet accessibility standards
    When I follow "From the catalogue"
    Then the url should match "/local/nextpool/catalogue\.php\?courseid=[0-9]+&section=1"
    And I should see "Content catalogue"

  Scenario: The upload way shows the form, which leads back to the entry page and on to the course
    Given the following "local_nextpool > storage locations" exist:
      | name    |
      | Uploads |
    And I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    When I follow "Upload content"
    Then "Check file" "button" should be visible
    And I should see "Upload content"
    And I should not see "From the catalogue"
    When I follow "Change source"
    Then I should see "From the catalogue"
    And I should see "Upload content"
    When I click on "Cancel" "link" in the "region-main" "region"
    Then I should see "Course 1" in the "page-header" "region"
    And the url should match "/course/(view|section)\.php"

  Scenario: The ways on the entry page are links in the order of the tab key
    Given the following "local_nextpool > storage locations" exist:
      | name    |
      | Uploads |
    And I log in as "teacher1"
    And I add a "nextpool" activity to course "Course 1" section "1"
    When I click on ".mod_nextpool-addchoice h3" "css_element"
    And I press the tab key
    Then the focused element is "From the catalogue" "link"
    When I press the tab key
    Then the focused element is "Upload content" "link"
    When I press the tab key
    Then the focused element is "Cancel" "link"
    When I press the shift tab key
    And I press the enter key
    Then "Check file" "button" should be visible

  Scenario: Without a storage location for direct uploads the form leads straight to the catalogue
    Given I log in as "teacher1"
    When I add a "nextpool" activity to course "Course 1" section "1"
    Then I should see "Content catalogue"
    And I should see "ask an administrator to configure a storage location for direct uploads"
    And I should see "Choose the content for the new Nextpool activity in the catalogue and place it in the course."
    And I should not see "Upload content"

  Scenario: Without the permission to browse the catalogue the form shows the upload only
    Given the following "local_nextpool > storage locations" exist:
      | name    |
      | Uploads |
    And the following "permission overrides" exist:
      | capability                  | permission | role           | contextlevel | reference |
      | local/nextpool:viewcatalogue | Prohibit   | editingteacher | Course       | C1        |
    And I log in as "teacher1"
    When I add a "nextpool" activity to course "Course 1" section "1"
    Then "Check file" "button" should be visible
    And "Change source" "link" should not exist
    And I should not see "From the catalogue"
