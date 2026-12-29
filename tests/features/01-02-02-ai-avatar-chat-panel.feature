Feature: The Drupal AI chatbot as an assistant panel
  As a person on the site
  I want the chat docked beside the page, with things to ask and quick replies
  So that I can start talking without knowing what to type first

  The test fixtures dock the chatbot on the left of the account pages, with
  the "Avatar" style, two conversation starters and three quick replies.

  Background:
    Given I am a logged in user with the "Avatar talker" user
      And my choices for the chat are forgotten
     When I go to "/user"
     Then the avatar chatbot should be ready within 60 seconds

  Scenario: The panel says who it is, with the Druplicon's picture
    Then the chat panel should be titled "Druplicon"
     And the chat panel should show the Druplicon's picture

  Scenario: A starter fills the message box, and a quick reply sends its words
    When I pick the conversation starter "What is Drupal?"
    Then the message box should say "What is Drupal?"
    When I press the quick reply "Tell me more"
    Then the avatar chatbot should answer "Hello world! Input: Tell me more" within 30 seconds
     And the conversation starters should be gone

  Scenario: The panel is shown wide, floating, hidden and back
    When I show the chat panel as "Wide"
    Then the chat panel should be shown as "wide"
    When I show the chat panel as "Floating"
    Then the chat panel should be shown as "float"
    When I hide the chat panel
    Then the chat panel should be hidden behind its button
    When I open the chat panel from its button
    Then the chat panel should be shown as "float"

  Scenario: A new chat forgets the conversation and offers the starters again
    When I press the quick reply "Yes"
    Then the avatar chatbot should answer "Hello world! Input: Yes" within 30 seconds
    When I start a new chat
    Then the conversation starters should be offered
     And the avatar chatbot should not show "Hello world! Input: Yes"

  Scenario: On a phone the panel starts hidden behind its button, so the page stays usable
    When I set the viewport to 390 by 844
     And I go to "/user"
    Then the avatar chatbot should be ready within 60 seconds
     And the chat panel should be hidden behind its button
     And the chat panel's button should show the avatar's face
    When I open the chat panel from its button
    Then the chat panel should be shown as "sidebar"

  Scenario: The view chosen is kept on the account, and comes back in another browser
    When I show the chat panel as "Floating"
    Then the chat panel should be shown as "float"
     And my choices should be kept on my account
    # What this browser keeps goes: what comes back comes from the account.
    When local storage is cleared
     And I go to "/user"
    Then the avatar chatbot should be ready within 60 seconds
     And the chat panel should be shown as "float"
    When I show the chat panel as "Sidebar"
    Then my choices should be kept on my account
