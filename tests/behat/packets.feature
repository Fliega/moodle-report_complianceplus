@report @report_complianceplus @accessibility
Feature: Audit packets, alerts and support
  In order to answer an audit
  As somebody responsible for training
  I need documents that prove what was learned, and a message before something expires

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
  Scenario: A packet is ordered, made in the background and downloaded
    When I am on the "C1" "report_complianceplus > packets" page logged in as "lead"
    And I set the field "Title" to "State board 2026"
    And I press "Create audit packet"
    Then I should see "Waiting" in the "State board 2026" "list_item"
    And I run all adhoc tasks
    And I am on the "C1" "report_complianceplus > packets" page
    And I should see "Ready" in the "State board 2026" "list_item"
    And I should see "SHA-256" in the "State board 2026" "list_item"
    And following "Download" in the "State board 2026" "list_item" should download a file that:
      | Contains file in zip | learners.csv  |
    And I should see "state-board specific XML/CSV export schemas"
    And the "#region-main" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I am on the "site" "report_complianceplus > log" page logged in as "admin"
    And I should see "Lara Lead"
    And the "#region-main" "css_element" should meet accessibility standards with "best-practice" extra tests

  @javascript @_file_upload
  Scenario: Everybody with an account can check a packet
    When I am on the "site" "report_complianceplus > verify" page logged in as "ann"
    And I upload "report/complianceplus/tests/fixtures/other.csv" file to "File" filemanager
    And I press "Check"
    Then I should see "Not recognised"
    And the "#region-main" "css_element" should meet accessibility standards with "best-practice" extra tests

  @javascript
  Scenario: An alert is set up, sent, paused and deleted
    When I am on the "site" "report_complianceplus > schedules" page logged in as "admin"
    And I should see "Salesforce, HubSpot, Workday"
    And I click on "New alert" "link"
    And I set the following fields to these values:
      | Name       | Not finished  |
      | Tell when  | Course is not completed after enrolment |
      | Limit      | 5             |
      | How often  | Every hour    |
      | Recipients | Admin User    |
    And I press "Save changes"
    Then I should see "On" in the "Not finished" "list_item"
    And the "#region-main" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I click on "Pause" "button" in the "Not finished" "list_item"
    And I should see "Paused" in the "Not finished" "list_item"
    And I click on "Delete" "button" in the "Not finished" "list_item"
    And I click on "Delete" "button" in the "Confirm" "dialogue"
    And I should not see "Not finished"

  Scenario: The support page leads to the project
    When I am on the "C1" "report_complianceplus > support" page logged in as "tutor"
    Then I should see "Need a custom SIS/CRM integration, custom export format, or new feature?"
    And "Submit a feature request on GitHub" "link" should exist
    And "GitHub Sponsors" "link" should exist

  Scenario: Teachers without editing rights cannot order packets
    When I am on the "C1" "report_complianceplus > index" page logged in as "tutor"
    Then I should not see "Audit packets"
