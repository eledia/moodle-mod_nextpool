@mod @mod_nextpool
Feature: Teachers see the progress of the learners in a Nextpool activity
  In order to support my learners without detail reporting
  As a teacher
  I need an overview of who started, completed and passed the content, with which version, and their attempts (M07)

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion | groupmode | groupmodeforce |
      | Course 1 | C1        | 1                | 1         | 1              |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | teacher2 | Gina      | Grouped  |
      | student1 | Nora      | North    |
      | student2 | Stefan    | South    |
      | student3 | Paula     | West     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | teacher        |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | teacher2 | GA    |
      | student1 | GA    |
      | student2 | GB    |
      | student3 | GB    |
    And the following "mod_nextpool > xapi items" exist:
      | title              |
      | Fire safety basics |
    And the following "local_nextpool > placements" exist:
      | item               | course | policy |
      | Fire safety basics | C1     | auto   |
    And the nextpool activity "Fire safety basics" has the ID number "NP1"
    And the following "local_eledia_lrs > statements" exist:
      | user     | activity | verb     | origin | versionnr | timestamp       | scorescaled | success | completion |
      | student2 | NP1      | launched | launch | 1         | ##3 days ago##  |             |         |            |
      | student3 | NP1      | launched | launch | 1         | ##3 days ago##  |             |         |            |
      | student3 | NP1      | passed   | launch | 1         | ##2 days ago##  | 0.9         | 1       | 1          |
      | teacher1 | NP1      | passed   | launch | 1         | ##yesterday##   | 1           | 1       | 1          |
    And the following "local_eledia_lrs > progress records" exist:
      | user     | activity | progress | attempts | duration | versionnr | lastaccess     |
      | student2 | NP1      | 40       | 1        | 3900     | 1         | ##3 days ago## |
      | student3 | NP1      | 100      | 1        | 600      | 1         | ##2 days ago## |
      | teacher1 | NP1      | 100      | 1        | 60       | 1         | ##yesterday##  |
    And the following config values are set as admin:
      | detailreporting | 0 | local_eledia_lrs |

  @javascript @accessibility
  Scenario: A teacher sees the summary and every column without detail reporting (M07.AC01, AC03, AC05, AC09)
    Given I am on the "Fire safety basics" "nextpool activity" page logged in as "teacher1"
    And I should see "2 of 3 started · 1 completed · 1 passed"
    When I click on "Progress" "link" in the ".mod_nextpool-progresssummary" "css_element"
    Then I should see "2 of 3 started · 1 completed · 1 passed"
    And I should see "Not started" in the "Nora North" "table_row"
    And I should see "Started" in the "Stefan South" "table_row"
    And I should see "40%" in the "Stefan South" "table_row"
    And I should see "No result" in the "Stefan South" "table_row"
    And I should see "1:05" in the "Stefan South" "table_row"
    And I should see "Version 1" in the "Stefan South" "table_row"
    And I should see "Completed" in the "Paula West" "table_row"
    And I should see "Passed" in the "Paula West" "table_row"
    And I should see "90%" in the "Paula West" "table_row"
    And I should not see "Terry Teacher" in the "Progress of the learners in this activity" "table"
    And the page should meet accessibility standards

  Scenario: The status filter shows only the matching learners (M07.AC08)
    Given I am on the "Fire safety basics" "mod_nextpool > Progress" page logged in as "teacher1"
    When I set the field "Show learners" to "Not started"
    And I press "Apply filter"
    Then I should see "Nora North" in the "Progress of the learners in this activity" "table"
    And I should not see "Stefan South"
    And I should not see "Paula West"
    And I should see "2 of 3 started · 1 completed · 1 passed"
    When I set the field "Show learners" to "Failed"
    And I press "Apply filter"
    Then I should see "No learners have this status."

  Scenario: Learners see neither the summary nor the overview (M07.AC02)
    # Without the capability progress.php ends on the error page (require_capability, progress_overview_test::test_access);
    # learners get no way there: no summary and no "Progress" in the activity navigation.
    Given I am on the "Fire safety basics" "nextpool activity" page logged in as "student1"
    Then I should not see "of 3 started"
    And ".mod_nextpool-progresssummary" "css_element" should not exist
    And "//a[contains(@href, '/mod/nextpool/progress.php')]" "xpath_element" should not exist
    And I should not see "Stefan South"

  Scenario: A teacher in separate groups sees only the learners of their group (M07.AC04)
    Given I am on the "Fire safety basics" "mod_nextpool > Progress" page logged in as "teacher2"
    Then I should see "0 of 1 started · 0 completed · 0 passed"
    And I should see "Nora North" in the "Progress of the learners in this activity" "table"
    And I should not see "Stefan South"
    And I should not see "Paula West"

  Scenario: A learner with an older version than the applied one is marked (M07.AC06)
    Given the following "mod_nextpool > xapi versions" exist:
      | item               |
      | Fire safety basics |
    And I run all adhoc tasks
    When I am on the "Fire safety basics" "mod_nextpool > Progress" page logged in as "teacher1"
    Then I should see "Version 1" in the "Stefan South" "table_row"
    And I should see "older" in the "Stefan South" "table_row"

  @javascript @accessibility
  Scenario: A teacher opens the attempts of a learner (US-M07-4)
    Given I am on the "Fire safety basics" "mod_nextpool > Progress" page logged in as "teacher1"
    When I click on "Show the attempts of Paula West" "link"
    Then I should see "Attempts of Paula West"
    And I should see "Passed" in the "Attempts of Paula West" "table"
    And I should see "90%" in the "Attempts of Paula West" "table"
    And I should see "Version 1" in the "Attempts of Paula West" "table"
    And the page should meet accessibility standards
    And I follow "Back to the progress overview"
    And I should see "2 of 3 started · 1 completed · 1 passed"

  @javascript
  Scenario: A teacher writes to the selected learners through the Moodle message dialogue (US-M07-2)
    Given I am on the "Fire safety basics" "mod_nextpool > Progress" page logged in as "teacher1"
    When I set the field "Select Nora North" to "1"
    And I press "Send a message to the selected people"
    Then I should see "Send message to 1 person" in the ".modal-dialog" "css_element"

  @javascript @accessibility
  Scenario: Overview and attempts remain usable by keyboard at 320 px (M07, task129)
    Given I am on the "Fire safety basics" "mod_nextpool > Progress" page logged in as "teacher1"
    When I change the viewport size to "320x800"
    Then the page should not need horizontal scrolling
    And the page should meet accessibility standards with "wcag143" extra tests
    When I tab to "Show the attempts of Paula West" "link" in the catalogue
    Then the focused element should have a visible focus indicator
    When I press the enter key
    Then "//h2[normalize-space(.)='Attempts of Paula West']" "xpath_element" should be visible
    And the page should not need horizontal scrolling
    And the page should meet accessibility standards with "wcag143" extra tests
    When I tab to "Back to the progress overview" "link" in the catalogue
    Then the focused element should have a visible focus indicator
    When I press the enter key
    Then I should see "2 of 3 started · 1 completed · 1 passed"
