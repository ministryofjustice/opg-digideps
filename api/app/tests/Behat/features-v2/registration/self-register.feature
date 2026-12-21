@v2 @v2_sequential_1 @registration @self-register
Feature: Lay Deputy Self Registration

    @super-admin
    Scenario: A Lay user entering an invalid case number cannot self register
        Given a csv has been uploaded to the sirius bucket with the file 'lay-4-valid-rows.csv'
        When I run the lay CSV command the file contains 4 new pre-registration entities
        And a Lay Deputy registers to deputise for a client with an invalid case number
        Then I should see an 'invalid case number' error

    @super-admin
    Scenario: A Lay user entering an valid case number and invalid case details cannot self register
        Given a csv has been uploaded to the sirius bucket with the file 'lay-4-valid-rows.csv'
        When I run the lay CSV command the file contains 4 new pre-registration entities
        And a Lay Deputy registers to deputise for a client with a valid case number and invalid case details
        And I should see an 'invalid deputy firstname' error
        And I should see an 'invalid deputy lastname' error
        And I should see an 'invalid deputy postcode' error
        Then I should see an 'invalid client lastname' error

    @super-admin
    Scenario: A Lay user with an existing pre-registration record can self register
        Given a csv has been uploaded to the sirius bucket with the file 'lay-4-valid-rows-different-first-names.csv'
        When I run the lay CSV command the file contains 4 new pre-registration entities
        And a Lay Deputy registers to deputise for a client with valid details
        Then my deputy details should be saved to my account
        And I should be on the Lay homepage

    @super-admin
    Scenario: A Lay user inputting unicode characters can self register
        Given a csv has been uploaded to the sirius bucket with the file 'lay-1-row-special-chars.csv'
        When I run the lay CSV command the file contains a new pre-registration entity with special characters
        And a Lay Deputy registers with valid details using unicode characters
        Then my deputy details should be saved to my account
        And I should be on the Lay homepage

    @super-admin
    Scenario: A Lay user with the same verification details cannot be uniquely identified
        Given a csv has been uploaded to the sirius bucket with the file 'lay-2-valid-rows-not-unique.csv'
        When I run the lay CSV command the file contains 2 new pre-registration entities
        And a Lay Deputy registers to deputise for a client with details that are not unique
        Then I should see a 'deputy not uniquely identified' error

    @super-admin
    Scenario: A Lay user can enter a 10 digit case number when self registering
        Given a csv has been uploaded to the sirius bucket with the file 'lay-4-valid-rows.csv'
        When I run the lay CSV command the file contains 4 new pre-registration entities
        And a Lay Deputy registers to deputise for a client with a 10 digit case number
        Then an incorrect case number length error is 'not thrown'

    @super-admin
    Scenario: A Lay user cannot enter a 9 digit case number when self registering
        Given a csv has been uploaded to the sirius bucket with the file 'lay-4-valid-rows.csv'
        When I run the lay CSV command the file contains 4 new pre-registration entities
        And a Lay Deputy registers to deputise for a client with a 9 digit case number
        Then an incorrect case number length error is 'thrown'
