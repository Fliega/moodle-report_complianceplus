@report @report_complianceplus @accessibility
Feature: Build and read reports
  In order to know who has completed what
  As somebody responsible for training
  I need reports that show me my learners and nobody else

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email             |
      | lead     | Lara      | Lead     | lead@example.com  |
      | tutor    | Tom       | Tutor    | tutor@example.com |
      | client   | Cara      | Client   | cara@example.com  |
      | ann      | Ann       | Alder    | ann@example.com   |
      | ben      | Ben       | Birch    | ben@example.com   |
      | cleo     | Cleo      | Cedar    | cleo@example.com  |
    And the following "courses" exist:
      | fullname         | shortname | enablecompletion | groupmode |
      | Hygiene & Safety | C1        | 1                | 1         |
      | Fire drill       | C2        | 1                | 0         |
    And the following "course enrolments" exist:
      | user  | course | role           |
      | lead  | C1     | editingteacher |
      | tutor | C1     | teacher        |
      | ann   | C1     | student        |
      | ben   | C1     | student        |
      | cleo  | C2     | student        |
    And the following "groups" exist:
      | name | course | idnumber |
      | Red  | C1     | red      |
    And the following "group members" exist:
      | user  | group |
      | tutor | red   |
      | ann   | red   |
    And the following "cohorts" exist:
      | name   | idnumber |
      | Clinic | clinic   |
    And the following "cohort members" exist:
      | user | cohort |
      | ben  | clinic |
      | cleo | clinic |

  @javascript
  Scenario: A manager sees the figures of the site and what needs attention
    Given the following "report_complianceplus > validities" exist:
      | course | days |
      | C1     | 100  |
    And the following "report_complianceplus > completions" exist:
      | user | course | daysago |
      | ann  | C1     | 200     |
      | ben  | C1     | 80      |
    When I am on the "site" "report_complianceplus > index" page logged in as "admin"
    Then I should see "1" in the ".cplus-tile[data-tile='overdue'], .cplus-tile:nth-child(2)" "css_element"
    And I should see "must be renewed"
    And the "#region-main" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I click on "Overdue recertification" "link"
    And I should see "Ann Alder"
    And I should not see "Ben Birch"
    And the "#region-main" "css_element" should meet accessibility standards with "best-practice" extra tests

  Scenario: Separate groups count in reports
    When I am on the "C1" "report_complianceplus > index" page logged in as "tutor"
    And I follow "Course completion"
    Then I should see "Ann Alder"
    And I should not see "Ben Birch"
    And I should not see "Customise"

  Scenario: A client manager sees only the assigned cohort
    Given the following "roles" exist:
      | name           | shortname | archetype |
      | Client manager | clientman |           |
    And the following "role capabilities" exist:
      | role      | report/complianceplus:view |
      | clientman | allow                      |
    And the following "role assigns" exist:
      | user   | role      | contextlevel | reference |
      | client | clientman | System       |           |
    When I am on the "site" "report_complianceplus > index" page logged in as "client"
    Then I should see "no learners are assigned to you yet"
    And I follow "Course completion"
    And I should see "Rows: 0"
    And the following "report_complianceplus > scopes" exist:
      | user   | cohort |
      | client | clinic |
    And I am on the "site" "report_complianceplus > index" page
    And I should not see "no learners are assigned to you yet"
    And I follow "Course completion"
    And I should see "Ben Birch"
    And I should see "Cleo Cedar"
    And I should not see "Ann Alder"

  Scenario: Learners have no reports
    When I log in as "ann"
    And I am on "Hygiene & Safety" course homepage
    Then I should not see "CompliancePlus"

  @javascript
  Scenario: A teacher builds a report, shares it and changes it later
    When I am on the "C1" "report_complianceplus > index" page logged in as "lead"
    And I click on "New report" "link"
    And I set the field "Name" to "People of the course"
    And I click on "First name" "button" in the "[data-region='palette']" "css_element"
    And I click on "City" "button" in the "[data-region='palette']" "css_element"
    And I should see "City" in the "[data-region='columns']" "css_element"
    And I click on "Move up: City" "button"
    And I click on "Remove: City" "button"
    And I should not see "City" in the "[data-region='columns']" "css_element"
    And I set the field with xpath "//input[@data-heading='u_firstname']" to "Learner"
    And I set the field "Add a condition ..." to "First name"
    And I click on "Save report" "button"
    And I should see "Enter a value for the condition"
    And I set the field with xpath "//input[@data-part='value']" to "Ben"
    And I set the field "Share with everybody who can open reports here" to "1"
    And I should see "Rows: 1" in the "[data-region='preview']" "css_element"
    And the "#region-main" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I click on "Save report" "button"
    And I wait until "Customise" "link" exists
    Then I should see "People of the course"
    And I should see "Learner" in the ".cplus-table thead" "css_element"
    And I should see "Ben" in the ".cplus-table tbody" "css_element"
    And I should not see "Ann" in the ".cplus-table tbody" "css_element"
    And I am on the "C1" "report_complianceplus > index" page
    And I click on "Delete" "button" in the "People of the course" "list_item"
    And I click on "Delete" "button" in the "Confirm" "dialogue"
    And I should see "The report was deleted."

  @javascript
  Scenario: A cohort can be given to a person and taken away
    When I am on the "site" "report_complianceplus > scopes" page logged in as "admin"
    And I set the field "Person" to "Cara Client"
    And I set the field "Cohorts" to "Clinic"
    And I press "Assign"
    Then I should see "Cara Client" in the ".cplus-list" "css_element"
    And the ".cplus-list" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I click on "Take Clinic away from Cara Client" "button"
    And I should see "No cohorts are assigned yet."

  Scenario: Validity periods are set by course
    When I am on the "site" "report_complianceplus > validity" page logged in as "admin"
    And I set the field "Hygiene & Safety" to "365"
    And I press "Save changes"
    Then the field "Hygiene & Safety" matches value "365"
