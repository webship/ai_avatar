Feature: The avatar speaks only when spoken to, and writes what it says
  As a person on the site
  I want the avatar to stay quiet until I use the page, and to read what it says
  So that it never startles me and I can follow it without sound

  The test fixtures dock the Druplicon's chat on the account pages; the
  browser's voice is replaced by one that notes what it would say.

  Background:
    Given I am a logged in user with the "Avatar talker" user
      And my choices for the chat are forgotten
      And the browser records what the avatar speaks
     When I go to "/user"
     Then the avatar chatbot should be ready within 60 seconds

  Scenario: Nothing is spoken before the person uses the page
    When I send "Are you there?" to the avatar chatbot without using the page
    Then the avatar chatbot should answer "Input: Are you there?" within 30 seconds
     And the avatar should have spoken nothing
    When I send "Hello" to the avatar chatbot
    Then the avatar chatbot should answer "Input: Hello" within 30 seconds
     And the avatar should say aloud "Input: Hello" within 10 seconds

  Scenario: With the chat hidden, what the avatar says is written in a caption
    When I hide the chat panel
     And I send "Where am I?" to the avatar chatbot without using the page
    Then the avatar's caption should say "Input: Where am I?" within 30 seconds

  Scenario: The volume is beside Mute, named, and works with the keyboard
    Then every button should have an accessible name
     And every form field should have an accessible label
    When I press the key "ArrowLeft" on the element ".ai-avatar__volume-range"
    Then the element ".ai-avatar__volume-range" with the attribute "aria-valuetext" and the value "90 percent" should exist
