Feature: The avatar is the face of the Drupal AI chatbot
  As a person on the site
  I want the Drupal AI chatbot to have the avatar's face, voice and moves
  So that talking to it feels like talking to someone

  The test fixtures place a Drupal AI chatbot (DeepChat) with the Avatar chat
  processor and the Druplicon on the account pages, always open. The Echo
  test provider answers with the first message it gets.

  Background:
    Given I am a logged in user with the "Avatar talker" user
      And my choices for the chat are forgotten
     When I go to "/user"
     Then the avatar chatbot should be ready within 60 seconds

  Scenario: The chatbot answers through the avatar's Drupal AI mind
    When I send "What is a fraction?" to the avatar chatbot
    Then the avatar chatbot should answer "Hello world! Input: What is a fraction?" within 30 seconds

  Scenario: The avatar is docked in the chat by default, and Fly is remembered
    Then the avatar should start docked in the chat
    When I press "Fly"
    Then the avatar should be flying over the page within 20 seconds
    When I go to "/user"
    Then the avatar chatbot should be ready within 60 seconds
     And the avatar should be flying over the page within 20 seconds
    When I press "Land"
    Then the avatar should be back in the chat within 10 seconds
    When I go to "/user"
    Then the avatar chatbot should be ready within 60 seconds
     And the avatar should start docked in the chat

  Scenario: The free avatar moves off a button, a field and a dialog under it
    When I press "Fly"
    Then the avatar should be flying over the page within 20 seconds
    When a button comes where the free avatar is
    Then the free avatar should not cover it within 10 seconds
    When a field comes where the free avatar is
    Then the free avatar should not cover it within 10 seconds
    When a dialog comes where the free avatar is
    Then the free avatar should not cover it within 10 seconds
    When I press "Land"
    Then the avatar should be back in the chat within 10 seconds

  Scenario: The avatar waves once in a visit, not on every page
    Then the avatar should have greeted in this visit
    When I go to "/user"
    Then the avatar chatbot should be ready within 60 seconds
     And the avatar should not wave when the page opens

  Scenario: The avatar flies to a place of the page, points at it, and goes back
    When I ask the avatar chatbot to show me the page title
    Then the avatar should point at the page title within 30 seconds
     And the avatar should be back in the chat within 30 seconds
