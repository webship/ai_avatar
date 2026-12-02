Feature: The avatar is the face of the Drupal AI chatbot
  As a person on the site
  I want the Drupal AI chatbot to have the avatar's face, voice and moves
  So that talking to it feels like talking to someone

  The test fixtures place a Drupal AI chatbot (DeepChat) with the Avatar chat
  processor and the Druplicon on the account pages, always open. The Echo
  test provider answers with the first message it gets.

  Background:
    Given I am a logged in user with the "Avatar talker" user
     When I go to "/user"
     Then the avatar chatbot should be ready within 60 seconds

  Scenario: The chatbot answers through the avatar's Drupal AI mind
    When I send "What is a fraction?" to the avatar chatbot
    Then the avatar chatbot should answer "Hello world! Input: What is a fraction?" within 30 seconds

  Scenario: The avatar is free on the page, and lands back in the chat
    # The avatar comes out of the chat by itself once it is drawn.
    When I press "3D"
    Then the avatar should be flying over the page within 20 seconds
    When I press "Land"
    Then the avatar should be back in the chat within 10 seconds
    When I press "Fly"
    Then the avatar should be flying over the page

  Scenario: The avatar flies to a place of the page and points at it
    When I ask the avatar chatbot to show me the page title
    Then the avatar should point at the page title within 30 seconds
