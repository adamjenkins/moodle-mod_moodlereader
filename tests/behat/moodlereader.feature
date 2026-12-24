@mod @mod_moodlereader
Feature: Moodle Reader activity
  In order to run an extensive-reading programme
  As a teacher and student
  I need to add a Moodle Reader activity, see available books, and control access

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | student1 | Student   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity     | name     | course | idnumber | goal | levelcheck |
      | moodlereader | Reader 1 | C1     | reader1  | 5000 | 0          |
    And the following moodlereader books exist:
      | name         | publisher | series  | difficulty | words |
      | The Red Kite | Acme      | Level 1 | 1          | 3000  |
      | Blue Hills   | Acme      | Level 1 | 1          | 4000  |

  Scenario: A student sees their progress and can search for available books
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    Then I should see "Reading progress: 0 of 5,000 words"
    And I should see "Search for a book to read"
    And I should not see "The Red Kite"
    When I press "Search"
    Then I should see "The Red Kite"
    And I should see "Blue Hills"
    And I should see "Book quizzes are not available at the moment."
    And I should see "Quiz unavailable"
    And "Take the quiz" "button" should not exist

  Scenario: A student does not see the teacher tools
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    Then I should not see "Reading report"
    And I should not see "Manage books"
    And I should not see "Cheating detection"

  @javascript
  Scenario: A teacher sees the report and can message a student
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    Then I should see "Reading report"
    And I should see "Messages"
    And I should not see "Manage books"
    When I follow "Messages"
    And I set the field "Send to" to "Everyone"
    And I set the field "Message" to "Welcome to the reading programme"
    And I press "Send message"
    Then I should see "Message sent"
    And I log out
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    Then I should see "Welcome to the reading programme"

  Scenario: On a connected site a student can start a quiz
    Given the site is connected to mreader.org
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    And I press "Search"
    Then "Take the quiz" "button" should exist
    And I should not see "Book quizzes are not available at the moment."

  Scenario: On a connected site a teacher can search and try a quiz too
    Given the site is connected to mreader.org
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    Then I should see "Reading progress: 0 of 5,000 words"
    And I press "Search"
    Then "Take the quiz" "button" should exist

  Scenario: A teacher is told why quizzes are unavailable
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    Then I should see "Students cannot take book quizzes: this site is not connected to mreader.org."

  Scenario: An administrator sees the request form and what it sends
    When I log in as "admin"
    And I visit "/mod/moodlereader/admin/connection.php"
    Then I should see "This site is not connected to mreader.org"
    And I should see "What mreader.org receives about your students."
    And I should see "Request access"
    And the field "Institution" matches value ""
    And I should see "/mod/moodlereader/quiz/return.php"

  Scenario: A teacher changes a result in the student details report
    Given the following moodlereader attempts exist:
      | user     | activity | book         | percent | passed |
      | student1 | reader1  | The Red Kite | 90      | 1      |
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Reading report"
    Then I should see "Student summary"
    And I should see "3,000"
    When I follow "Student details"
    And I set the field "The Red Kite" to "1"
    And I press "Mark as cheated"
    Then I should see "1 change(s) made."
    And I should see "Cheated" in the "The Red Kite" "table_row"
    When I follow "Student summary"
    Then I should not see "3,000"

  Scenario: A teacher sees what cheating detection looks for and allow-lists the school address
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Cheating detection"
    Then I should see "Same book from the same address"
    And I should see "Quiz finished too quickly"
    And I should see "Many quizzes in a short time: off"
    When I press "Detection settings"
    And I set the field "This activity's allow-listed addresses" to "bogus"
    And I press "Save changes"
    Then I should see "These entries are not addresses, ranges, CIDR blocks or prefixes: bogus"
    When I set the field "This activity's allow-listed addresses" to "203.0.113.0/24"
    And I press "Save changes"
    Then I should see "Detection settings saved."
    And I should see "1 allow-listed address entries"

  Scenario: The book search shows English books until another language is chosen
    Given the following moodlereader books exist:
      | name          | publisher | series  | difficulty | words | language |
      | El Gato Negro | Acme      | Level 1 | 1          | 2000  | es       |
      | Green Fields  | Acme      | Level 1 | 1          | 2500  | en       |
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    And I press "Search"
    Then I should see "Green Fields"
    And I should not see "El Gato Negro"
    When I set the field "Language" to "Spanish"
    And I press "Search"
    Then I should see "El Gato Negro"
    And I should not see "Green Fields"

  Scenario: With books in only one language, no language filter is offered anywhere
    Given the following moodlereader books exist:
      | name         | publisher | series  | difficulty | words | language |
      | Green Fields | Acme      | Level 1 | 1          | 2500  | en       |
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    Then "Language" "field" should not exist
    And I press "Search"
    And I should see "Green Fields"
    And I should see "The Red Kite"
    And I log out
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Moodle Reader > Manage books" in site administration
    Then "Language" "field" should not exist
    And I should see "Green Fields"

  Scenario: An administrator disables every book matching a multi-select filter, and students no longer see them
    Given the following moodlereader books exist:
      | name         | publisher | series  | difficulty | words |
      | Night Train  | Orbit     | Level 2 | 2          | 3500  |
    When I am on the "Reader 1" "moodlereader activity" page logged in as admin
    # The catalogue is managed in Site administration only, never from an activity.
    Then I should not see "Manage books"
    When I navigate to "Plugins > Activity modules > Moodle Reader > Manage books" in site administration
    And I set the field "Publisher" to "Acme,Orbit"
    And I press "Filter"
    Then I should see "Night Train"
    And I should see "The Red Kite"
    When I press "Disable all 3 matching books"
    Then I should see "3 book(s) updated."
    And I log out
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    And I press "Search"
    Then I should not see "The Red Kite"
    And I should not see "Night Train"
    And I should not see "Blue Hills"

  @javascript
  Scenario: An administrator searches the publisher filter and picks a publisher from the suggestions
    Given the following moodlereader books exist:
      | name         | publisher                     | series  | difficulty | words |
      | Night Train  | Orbit Graded Readers Worldwide | Level 2 | 2          | 3500  |
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Moodle Reader > Manage books" in site administration
    And I set the field "Publisher" to "Orbit"
    Then I should see "Orbit Graded Readers Worldwide" in the ".mr-filter-multi .form-autocomplete-selection" "css_element"
    When I press "Filter"
    Then I should see "Night Train"
    And I should not see "The Red Kite"
    And I should see "Orbit Graded Readers Worldwide" in the ".mr-filter-multi .form-autocomplete-selection" "css_element"

  Scenario: A teacher awards credit for a book without a quiz, and the student's totals change
    Given the following moodlereader books exist:
      | name          | publisher | series  | difficulty | words | hasquiz | hidden |
      | Quiet Harbour | Acme      | Level 1 | 1          | 2200  | 0       | 0      |
      | Hidden Valley | Acme      | Level 1 | 1          | 1800  | 1       | 1      |
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Reading report"
    And I set the field "Student One" to "1"
    And I press "Award credit for a book…"
    Then I should see "For: Student One."
    When I press "Search"
    Then I should see "Quiet Harbour"
    And I should see "No quiz" in the "Quiet Harbour" "table_row"
    And I should not see "Hidden Valley"
    When I press "Award credit for Quiet Harbour"
    Then I should see "Credit for \"Quiet Harbour\" awarded to 1 student(s)."
    And I should see "2,200" in the "Student One" "table_row"
    And I log out
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    Then I should see "Reading progress: 2,200 of 5,000 words"

  Scenario: With levels restricted, a student sees what they may still read at each level and the teacher sees the class's progress
    Given the following "activities" exist:
      | activity     | name     | course | idnumber | goal | levelcheck | thislevel | prevlevel | nextlevel |
      | moodlereader | Reader 2 | C1     | reader2  | 5000 | 1          | 2         | 0         | 1         |
    And the following moodlereader attempts exist:
      | user     | activity | book         | percent | passed |
      | student1 | reader2  | The Red Kite | 90      | 1      |
    When I am on the "Reader 2" "moodlereader activity" page logged in as student1
    Then I should see "Your current reading level: 0."
    And I should see "Pass 2 more book(s) at level 0 to move up to level 1."
    And I should see "Level 0 (yours)"
    And I should see "0 of 1 left"
    And I should see "Reading progress: 3,000 of 5,000 words"
    And I log out
    When I am on the "Reader 2" "moodlereader activity" page logged in as teacher1
    And I follow "Reading report"
    Then I should see "60%" in the "Student One" "table_row"

  Scenario: A teacher sees a student's reading page without logging in as them
    Given the site is connected to mreader.org
    And the following moodlereader attempts exist:
      | user     | activity | book         | percent | passed |
      | student1 | reader1  | The Red Kite | 90      | 1      |
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Reading report"
    And I follow "Student details"
    And I follow "Reading page of Student One"
    Then I should see "Reading page of Student One"
    And I should see "Reading progress: 3,000 of 5,000 words"
    When I press "Search"
    Then I should see "Can take" in the "Blue Hills" "table_row"
    And I should see "Already taken: Passed on"
    And "Take the quiz" "button" should not exist

  Scenario: A teacher sets the term start date, and the reports say which term they count
    When I am on the "Reader 1" "moodlereader activity editing" page logged in as teacher1
    Then I should see "Term start date"
    When I am on the "Reader 1" "moodlereader activity" page
    And I follow "Reading report"
    Then I should see "This term (no term start date set, so all quizzes)"
    And the following "activities" exist:
      | activity     | name     | course | idnumber | goal | ignoredate        |
      | moodlereader | Reader 3 | C1     | reader3  | 5000 | ##1 January 2026## |
    When I am on the "Reader 3" "moodlereader activity" page
    And I follow "Reading report"
    Then I should see "This term (since 1 January 2026)"

  Scenario: A plain link cannot launch or start a student's quiz
    Given mreader.org draws quizzes for Moodle
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    And I follow a plain link to the "first question" of "student1" on "Blue Hills" in "reader1"
    Then I should see "Start this quiz now?"
    And I should not see "Question 1 of 3"
    When I press "Cancel"
    And I follow a plain link to the "launch" of "student1" on "The Red Kite" in "reader1"
    Then I should see "Start this quiz now?"
    And I should not see "Question 1 of 3"
    When I press "Start the quiz"
    Then I should see "Question 1 of 3"

  Scenario: A student takes a quiz drawn by Moodle, answers the survey, and the result is recorded
    Given mreader.org draws quizzes for Moodle
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    And I press "Search"
    And I click on "Take the quiz" "button" in the "The Red Kite" "table_row"
    Then I should see "Question 1 of 3"
    And I should see "Who found the red kite?"
    And I should see "Time left"
    When I set the field "Anna" to "1"
    And I press "Next"
    Then I should see "Question 2 of 3"
    And I should see "Put the events in order."
    When I press "Next"
    Then I should see "Question 3 of 3"
    When I set the field "True" to "1"
    And I press "Finish"
    Then I should see "You have finished the quiz on \"The Red Kite\""
    And I should see "How did you like this book?"
    When I set the field "Very much" to "1"
    And I press "Send"
    Then I should see "Your result for \"The Red Kite\" has been recorded: 67%, passed."
    And I should see "Reading progress: 3,000 of 5,000 words"

  @javascript
  Scenario: A student puts the ordering question right with the move buttons
    Given mreader.org draws quizzes for Moodle
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    And I press "Search"
    And I click on "Take the quiz" "button" in the "Blue Hills" "table_row"
    And I set the field "Anna" to "1"
    And I press "Next"
    Then I should see "Question 2 of 3"
    When I click on "Move up" "button" in the "Anna found a kite." "list_item"
    And I press "Next"
    And I set the field "True" to "1"
    And I press "Finish"
    And I press "No thanks"
    Then I should see "Your result for \"Blue Hills\" has been recorded: 100%, passed."

  Scenario: A teacher requires Safe Exam Browser in the activity, and a student's quiz asks for it
    Given mreader.org draws quizzes for Moodle
    And I am on the "Reader 1" "moodlereader activity editing" page logged in as teacher1
    And I expand all fieldsets
    And I set the following fields to these values:
      | Require Safe Exam Browser for the quizzes | Yes                                                        |
      | Safe Exam Browser configuration           | Moodle Reader's recommended settings (no template needed)  |
    And I press "Save and display"
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    Then I should see "The book quizzes here need Safe Exam Browser."
    And I press "Search"
    And I click on "Take the quiz" "button" in the "The Red Kite" "table_row"
    Then I should see "This quiz needs Safe Exam Browser"
    And "Launch Safe Exam Browser" "link" should exist
    And I should not see "Question 1 of 3"

  Scenario: A teacher sets a wait time between quizzes, and a student who just took one must wait
    Given the site is connected to mreader.org
    And the following moodlereader attempts exist:
      | user     | activity | book         | percent | passed |
      | student1 | reader1  | The Red Kite | 90      | 1      |
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Wait times between quizzes"
    And I set the field "defaultduration[number]" to "3"
    And I press "Save changes"
    Then I should see "Wait times saved."
    And I log out
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    Then I should see "You can take your next quiz at"
    And I press "Search"
    And I should see "Blue Hills"
    And "Take the quiz" "button" should not exist

  Scenario: An administrator sorts the catalogue by title and changes a book's reading level for the site
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Moodle Reader > Manage books" in site administration
    And I click on "Sort by Book" "link"
    Then "The Red Kite" "text" should appear after "Blue Hills" "text"
    And I click on "Sort by Book" "link"
    And "Blue Hills" "text" should appear after "The Red Kite" "text"
    When I click on "Edit" "link" in the "Blue Hills" "table_row"
    And I set the field "Reading level" to "3"
    And I press "Save changes"
    Then I should see "\"Blue Hills\" saved."
    And I should see "Edited" in the "Blue Hills" "table_row"
    And I should see "3" in the "Blue Hills" "table_row"
    When I click on "Edit" "link" in the "Blue Hills" "table_row"
    Then I should see "mreader.org: 1"
    And I press "Use mreader.org's details"
    And I should see "\"Blue Hills\" uses mreader.org's details again."
    And I should not see "Edited" in the "Blue Hills" "table_row"

  Scenario: A student sorts their reading records by words
    Given the following moodlereader attempts exist:
      | user     | activity | book         | percent | passed |
      | student1 | reader1  | The Red Kite | 90      | 1      |
      | student1 | reader1  | Blue Hills   | 80      | 1      |
    When I am on the "Reader 1" "moodlereader activity" page logged in as student1
    And I follow "My reading records"
    # The list starts with the newest first, so the first click sorts down too.
    And I click on "Words" "link" in the "table.generaltable" "css_element"
    Then "Blue Hills" "table_row" should appear before "The Red Kite" "table_row"
    When I click on "Words" "link" in the "table.generaltable" "css_element"
    Then "The Red Kite" "table_row" should appear before "Blue Hills" "table_row"

  @javascript
  Scenario: A teacher sorts the reading goals, the books report, the messages and the flagged attempts
    Given the following "users" exist:
      | username | firstname | lastname |
      | student2 | Student   | Able     |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student2 | C1     | student |
    And the following moodlereader attempts exist:
      | user     | activity | book         | percent | passed |
      | student1 | reader1  | The Red Kite | 90      | 1      |
      | student2 | reader1  | The Red Kite | 90      | 1      |
      | student1 | reader1  | Blue Hills   | 90      | 1      |
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Reading report"
    And I set the field "Student Able" to "1"
    And I set the field "Reading goal (words)" to "9000"
    And I press "Set reading goal"
    And I am on the "Reader 1" "moodlereader activity" page
    And I follow "Set reading goals"
    Then "Student Able" "table_row" should appear before "Student One" "table_row"
    When I click on "Reading goal (words)" "link" in the "table.generaltable" "css_element"
    Then "Student One" "table_row" should appear before "Student Able" "table_row"
    When I am on the "Reader 1" "moodlereader activity" page
    And I follow "Reading report"
    And I follow "By book"
    Then "The Red Kite" "table_row" should appear before "Blue Hills" "table_row"
    When I click on "Attempts" "link" in the "table.generaltable" "css_element"
    Then "Blue Hills" "table_row" should appear before "The Red Kite" "table_row"
    When I am on the "Reader 1" "moodlereader activity" page
    And I follow "Messages"
    And I set the field "Send to" to "Everyone"
    And I set the field "Message" to "Alpha note"
    And I press "Send message"
    And I set the field "Send to" to "Everyone"
    And I set the field "Message" to "Zulu note"
    And I press "Send message"
    And I click on "Message" "link" in the "table.generaltable" "css_element"
    Then "Zulu note" "table_row" should appear before "Alpha note" "table_row"
    When I click on "Message" "link" in the "table.generaltable" "css_element"
    Then "Alpha note" "table_row" should appear before "Zulu note" "table_row"
    When I am on the "Reader 1" "moodlereader activity" page
    And I follow "Cheating detection"
    And I press "Scan for cheating now"
    And I click on "Last name" "link" in the "table.generaltable" "css_element"
    Then I should see "Student One" in the "table.generaltable tbody tr:first-child td.c0" "css_element"
    When I click on "Last name" "link" in the "table.generaltable" "css_element"
    Then I should see "Student Able" in the "table.generaltable tbody tr:first-child td.c0" "css_element"

  Scenario: The course's list of reading activities sorts by name
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | goal |
      | moodlereader | Autumn books | C1     | reader4  | 9000 |
    And I log in as "student1"
    When I visit the list of reading activities in "C1"
    Then "Reader 1" "table_row" should appear before "Autumn books" "table_row"
    When I click on "Name" "link" in the "table.generaltable" "css_element"
    Then "Autumn books" "table_row" should appear before "Reader 1" "table_row"

  Scenario: In separate groups the books report counts only the teacher's own students
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher2 | Teacher   | Two      |
      | student2 | Student   | Two      |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | teacher2 | C1     | teacher |
      | student2 | C1     | student |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group 1 | C1     | G1       |
      | Group 2 | C1     | G2       |
    And the following "group members" exist:
      | user     | group |
      | teacher2 | G1    |
      | student1 | G1    |
      | student2 | G2    |
    And the following "activities" exist:
      | activity     | name     | course | idnumber | goal | groupmode |
      | moodlereader | Reader 5 | C1     | reader5  | 5000 | 1         |
    And the following moodlereader attempts exist:
      | user     | activity | book         | percent | passed |
      | student1 | reader5  | The Red Kite | 90      | 1      |
      | student2 | reader5  | The Red Kite | 20      | 0      |
    When I am on the "Reader 5" "moodlereader activity" page logged in as teacher2
    And I follow "Reading report"
    And I follow "By book"
    Then I should see "100%" in the "The Red Kite" "table_row"
    And I should not see "50%" in the "The Red Kite" "table_row"

  Scenario: A message is not sent until the teacher chooses who gets it
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Messages"
    And I set the field "Message" to "Only for one of you"
    And I press "Send message"
    Then I should see "You must supply a value here"
    And I should not see "Message sent"

  Scenario: A teacher of more than 250 students can write to every one of them
    Given "251" "users" exist with the following data:
      | username  | bulk[count] |
      | firstname | Bulk        |
      | lastname  | Zz[count]   |
    And "251" "course enrolments" exist with the following data:
      | user   | bulk[count] |
      | course | C1          |
      | role   | student     |
    When I am on the "Reader 1" "moodlereader activity" page logged in as teacher1
    And I follow "Messages"
    # The last by name.
    Then the "Send to" select box should contain "Bulk Zz99"
