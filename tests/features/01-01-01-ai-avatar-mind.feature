Feature: An avatar thinks with Drupal AI
  As a site builder
  I want to give an avatar a Drupal AI mind
  So that it answers what people say with a chat model

  The test fixtures make the Echo test provider of Drupal AI the default chat
  model: it answers "Hello world!" with the first message it gets, so the
  whole way through Drupal AI is checked without a live model.

  Scenario: The Drupal AI minds are offered, with their settings
    Given I am a logged in user with the "Webmaster" user
    When I go to "/admin/structure/avatar/druplicon"
    Then I should see "Drupal AI chat"
     And I should see "Chat model"
     And I should see "Who talks to it"
     And I should see "Use the avatar tools"

  Scenario: A person talks and the answer comes through Drupal AI
    Given I am a logged in user with the "Avatar talker" user
    When I go to "/avatar/druplicon"
     And I fill in "Message to Druplicon" with "What is a fraction?"
     And I press "Send"
    Then the avatar "druplicon" should say "Hello world! Input: What is a fraction?"
