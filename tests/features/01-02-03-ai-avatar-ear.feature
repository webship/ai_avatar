Feature: The avatar chat hears its name
  As a person in a room with the avatar's chat open
  I want it to answer only when I say its name
  So that it does not answer everything said around it

  The test fixtures give the Druplicon the microphone, listen for its name
  (and "Drupal drop") and a pause of 0.8 seconds. A test microphone stands in
  for the browser's speech recognition; the Echo test model answers.

  Background:
    Given I am a logged in user with the "Avatar talker" user
      And the browser hears with a test microphone
     When I go to "/user"
     Then the avatar chatbot should be ready within 60 seconds

  Scenario: Listening for its name, the chat answers only when called
    When I press the avatar's "Listen for “Druplicon”" button
     And the test microphone hears "what time is it"
     And I wait 2 seconds
    Then the avatar chatbot should not show "Input: what time is it"
    When the test microphone hears "Hey Druplicon, tell me a joke"
    Then the avatar chatbot should answer "Input: tell me a joke" within 30 seconds
