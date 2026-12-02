Feature: The avatar in Drupal AI's Assistant
  As a person who uses Drupal AI's Assistant
  I want the avatar inside it, and to show or hide the avatar
  So that the Assistant keeps its bot icon and I choose whether the avatar is there

  The test fixtures put the Druplicon's chat in the toolbar placement on the
  content overview: the toolbar's bot icon opens it, as any Assistant.

  Background:
    Given I am a logged in user with the "Webmaster" user
     When I go to "/admin/content"
     Then the avatar chatbot should be ready within 60 seconds

  Scenario: The bot icon opens the Assistant with the avatar's name and face
    When I open the Assistant from its bot icon
    Then the Assistant should be open
     And the Assistant should be titled "Druplicon" with the avatar's face
     And the avatar should be shown in the Assistant

  Scenario: The avatar is hidden and shown again, and the choice is kept
    When I open the Assistant from its bot icon
     And I press the Assistant's "Hide the avatar" button
    Then the avatar should be hidden in the Assistant
    When I reload the page
     And the avatar chatbot should be ready within 60 seconds
    Then the avatar should be hidden in the Assistant
    When I press the Assistant's "Show the avatar" button
    Then the avatar should be shown in the Assistant

  Scenario: The avatar answers in the Assistant, and rests when it closes
    When I open the Assistant from its bot icon
     And I send "Hello" to the avatar chatbot
    Then the avatar chatbot should answer "Hello world! Input: Hello" within 30 seconds
    When I close the Assistant
    Then the avatar should be resting
