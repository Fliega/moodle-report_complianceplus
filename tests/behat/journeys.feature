@report @report_complianceplus @javascript
Feature: Work with reports over a longer time
  In order to rely on my reports and alerts
  As somebody responsible for training
  I want nothing to be lost, sent twice or shown to the wrong person

  Background:
    Given the following "users" exist:
      | username | firstname | lastname      | email              |
      | mara     | Mara      | Lindqvist     | mara@example.com   |
      | theo     | Theo      | Okafor        | theo@example.com   |
      | ruth     | Ruth      | Castellanos   | ruth@example.com   |
      | ann      | Ann       | O'Neil & Sons | ann@example.com    |
      | ben      | Ben       | 小龍          | ben@example.com    |
      | out      | Olga      | Outside       | olga@example.com   |
    And the following "courses" exist:
      | fullname                     | shortname | enablecompletion | groupmode | visible |
      | Safe medication <2 mg & more | C1        | 1                | 1         | 1       |
      | Pain management              | C2        | 1                | 0         | 0       |
    And the following "course enrolments" exist:
      | user | course | role           |
      | mara | C1     | editingteacher |
      | theo | C1     | teacher        |
      | ann  | C1     | student        |
      | ben  | C1     | student        |
      | ben  | C2     | student        |
    And the following "system role assigns" exist:
      | user | role    |
      | ruth | manager |

  Scenario: The login ends while a report is built, and nothing is lost
    Given I am on the "C1" "report_complianceplus > index" page logged in as "mara"
    And I click on "New report" "link"
    And I set the field "Name" to "Nurses with p<0.05 & more"
    And I click on "City" "button" in the "[data-region='palette']" "css_element"
    And I should see "City" in the "[data-region='columns']" "css_element"
    And I open a tab named "second" on the "Homepage" page
    And I log out
    And I switch to the main tab
    When I click on "Save report" "button"
    Then I should see "Your login has ended." in the "[data-region='error']" "css_element"
    And the field "Name" matches value "Nurses with p<0.05 & more"
    And I switch to "second" tab
    And I log in as "mara"
    And I switch to the main tab
    And I click on "Save report" "button"
    And I wait until "Customise" "link" exists
    And I should see "Nurses with p<0.05 & more"
    And I should see "City" in the ".cplus-table thead" "css_element"
    And I am on the "C1" "report_complianceplus > index" page
    And I should see "Nurses with p<0.05 & more"

  Scenario: The names of a report are shown as they were typed, also in the question before deleting
    Given the following "report_complianceplus > reports" exist:
      | name                                      | course | owner | shared |
      | p<0.05 & <img src=x onerror=alert(1)> all | C1     | mara  | 1      |
    When I am on the "C1" "report_complianceplus > index" page logged in as "mara"
    And I click on "Delete" "button" in the "p<0.05 & <img src=x onerror=alert(1)> all" "list_item"
    Then I should see "p<0.05 & <img src=x onerror=alert(1)> all" in the "Confirm" "dialogue"
    And I click on "Cancel" "button" in the "Confirm" "dialogue"
    And I follow "p<0.05 & <img src=x onerror=alert(1)> all"
    And I should see "Ann O'Neil & Sons"
    And I should see "Ben 小龍"
    And I should see "Safe medication <2 mg & more"

  Scenario: Learners, outsiders and teachers cannot open the pages of others by address
    Given I log in as "ann"
    Then CompliancePlus should refuse these pages:
      | page    | instance |
      | index   | C1       |
      | edit    | C1       |
      | packets | C1       |
      | index   | site     |
      | log     | site     |
    And I log out
    And I log in as "out"
    And CompliancePlus should refuse these pages:
      | page    | instance |
      | index   | C1       |
      | packets | C1       |
      | scopes  | site     |
    And I log out
    And I log in as "theo"
    And CompliancePlus should refuse these pages:
      | page      | instance |
      | edit      | C1       |
      | packets   | C1       |
      | validity  | C1       |
      | index     | C2       |
      | schedules | site     |
    And I log out
    And I log in as "mara"
    And CompliancePlus should refuse these pages:
      | page      | instance |
      | index     | C2       |
      | index     | site     |
      | schedules | site     |
      | validity  | site     |
      | scopes    | site     |
      | log       | site     |
    And CompliancePlus should open these pages:
      | page    | instance |
      | index   | C1       |
      | edit    | C1       |
      | packets | C1       |
    And I log out
    And I log in as "ruth"
    And CompliancePlus should open these pages:
      | page      | instance |
      | index     | site     |
      | index     | C2       |
      | schedules | site     |
      | validity  | site     |
      | scopes    | site     |
      | log       | site     |

  Scenario: A tutor without a group sees nobody until somebody puts them into one
    Given I am on the "C1" "report_complianceplus > index" page logged in as "theo"
    When I follow "Course completion"
    Then I should see "Rows: 0"
    And I should not see "Ann O'Neil"
    And the following "groups" exist:
      | name          | course | idnumber |
      | Morning shift | C1     | morning  |
    And the following "group members" exist:
      | user | group   |
      | theo | morning |
      | ann  | morning |
    And I reload the page
    And I should see "Rows: 1"
    And I should see "Ann O'Neil & Sons"
    And I should not see "Ben 小龍"

  Scenario: Two windows with the validity periods do not undo each other
    Given I am on the "site" "report_complianceplus > validity" page logged in as "ruth"
    And I open a tab named "second" on the "site" "report_complianceplus > validity" page
    And I set the field "Pain management" to "730"
    And I press "Save changes"
    And I should see "Changed courses: 1"
    And I switch to the main tab
    When I set the field "Safe medication <2 mg & more" to "365"
    And I press "Save changes"
    Then I should see "Changed courses: 1"
    And I reload the page
    And the field "Pain management" matches value "730"
    And the field "Safe medication <2 mg & more" matches value "365"

  Scenario: An alert that two people pause at the same time stays paused
    Given I am on the "site" "report_complianceplus > schedules" page logged in as "ruth"
    And I click on "New alert" "link"
    And I set the following fields to these values:
      | Name       | Behind & <late>                        |
      | Tell when  | Course is not completed after enrolment |
      | Limit      | 5                                      |
      | How often  | Every hour                             |
      | Recipients | Ruth Castellanos                       |
    And I press "Save changes"
    And I open a tab named "second" on the "site" "report_complianceplus > schedules" page
    And I click on "Pause" "button" in the "Behind & <late>" "list_item"
    And I should see "Paused" in the "Behind & <late>" "list_item"
    And I switch to the main tab
    When I click on "Pause" "button" in the "Behind & <late>" "list_item"
    Then I should see "Paused" in the "Behind & <late>" "list_item"
    And I reload the page
    And I should see "Paused" in the "Behind & <late>" "list_item"
    And I click on "Delete" "button" in the "Behind & <late>" "list_item"
    And I should see "Behind & <late>" in the "Confirm" "dialogue"
    And I click on "Delete" "button" in the "Confirm" "dialogue"
    And I should not see "Behind & <late>"
    And I switch to "second" tab
    And I click on "Delete" "button" in the "Behind & <late>" "list_item"
    And I click on "Delete" "button" in the "Confirm" "dialogue"
    And I should not see "Behind & <late>"

  Scenario: The title of a second packet is not lost when the first one is ready
    Given I am on the "C1" "report_complianceplus > packets" page logged in as "mara"
    And I set the field "Title" to "State board <2027> & more"
    And I press "Create audit packet"
    And I should see "Waiting" in the "State board <2027> & more" "list_item"
    And I set the field "Title" to "Hospital audit"
    When I run all adhoc tasks
    Then I wait until "Finished. Load the page again to see it." "text" exists
    And the field "Title" matches value "Hospital audit"
    And I reload the page
    And I should see "Ready" in the "State board <2027> & more" "list_item"

  Scenario: After a long break people log in and are back at the alert they had open
    Given I am on the "site" "report_complianceplus > schedules" page logged in as "ruth"
    And I click on "New alert" "link"
    And I set the following fields to these values:
      | Name       | Quiet learners   |
      | Limit      | 14               |
      | How often  | Every hour       |
      | Recipients | Ruth Castellanos |
    And I press "Save changes"
    And I click on "Quiet learners" "link"
    And I set the field "Name" to "Too late"
    When the login of "ruth" ends for CompliancePlus
    And I press "Save changes"
    And I set the field "Username" to "ruth"
    And I set the field "Password" to "ruth"
    And I press "Log in"
    Then the field "Name" matches value "Quiet learners"
    And the field "Limit" matches value "14"
    And I am on the "site" "report_complianceplus > schedules" page
    And I should not see "Too late"

  Scenario: After a long break people log in and are back at the packets of their course
    Given I am on the "C1" "report_complianceplus > packets" page logged in as "mara"
    And I set the field "Title" to "Too late"
    When the login of "mara" ends for CompliancePlus
    And I press "Create audit packet"
    And I set the field "Username" to "mara"
    And I set the field "Password" to "mara"
    And I press "Log in"
    Then I should see "Audit packets"
    And I should see "Safe medication <2 mg & more"
    And I should not see "Too late"

  Scenario: After a long break a new delivery is still a delivery
    Given the following "report_complianceplus > reports" exist:
      | name       | owner | shared |
      | Everything | ruth  | 1      |
    And I am on the "site" "report_complianceplus > schedules" page logged in as "ruth"
    And I click on "New delivery" "link"
    And I set the field "Name" to "Too late"
    When the login of "ruth" ends for CompliancePlus
    And I press "Save changes"
    And I set the field "Username" to "ruth"
    And I set the field "Password" to "ruth"
    And I press "Log in"
    Then "Format" "field" should exist
    And "Tell when" "field" should not exist
