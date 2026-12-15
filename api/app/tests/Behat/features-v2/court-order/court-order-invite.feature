@v2 @court-order-invite
Feature: Court order - sending invitations to other deputies

    @lay-pfa-low-not-started @court-order-invite-cancel
    Scenario: Court order invite page cancel button redirects to page for the court order
        Given a Lay Deputy has not started a Pfa Low Assets report
        And I am associated with '1' 'pfa' court order(s)
        When I visit the court order invite page
        And I click on "cancel-invitation"
        Then I should be on the page for the court order
