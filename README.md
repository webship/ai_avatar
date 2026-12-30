# AI Avatar

Gives [Avatar](https://www.drupal.org/project/avatar) characters a Drupal AI
mind: a chat model, or an AI Assistant with its agent and tools; eyes that can
see the camera pictures people choose to show; and tools to know and remember
the people they talk with.

## Minds

- **Drupal AI chat**: answers with a chat model of Drupal AI (the default chat
  model, or one you choose). It reads the avatar's persona, the people it
  knows and what it remembers about the person talking, and the camera
  pictures that go with a message, when the model can read images. It can
  call the avatar tools.
- **AI Assistant**: answers through an assistant of the AI Assistant API, with
  its agent and tools. The avatar's brief is added to the assistant's and the
  agent's system prompt only while an avatar is talking, so
  [AI Agent Modes](https://www.drupal.org/project/ai_agent_modes) can steer it
  (Homework help, Plan the week...). It does not pass camera pictures.

## In the Drupal AI chatbot

The avatar is the face, voice and eyes of the Drupal AI chatbot (the DeepChat
block of the AI Chatbot module, part of Drupal AI):

1. Place an *AI DeepChat Chatbot* block and choose the **Avatar** chat
   processor, then the avatar.
2. The block shows the avatar above the chat. The avatar's mind answers (a
   chat model or an AI Assistant, chosen on the avatar's page), the avatar
   speaks the answer and makes its gesture, and the person can press *Camera*
   and *Look* to show it something.
3. For a sidebar, choose the placement **In its region, always open**: the
   chat stays in the block's region instead of floating, and in view while
   the page scrolls. Or choose **Docked on the left of the page, always
   open**: the chat takes the left of the page, under the toolbar, from top
   to bottom, and the page moves over to make room (on a narrow screen it
   goes back into the page). On a site with the Navigation sidebar it docks
   beside it. Set its width with `--ai-avatar-dock-width`.

4. Or keep Drupal AI's **Assistant**: choose the placement **Toolbar** (as
   Drupal CMS's Assistant has it) with the **Avatar** chat processor. The
   toolbar's bot icon opens and closes it, as any Assistant. The avatar's face
   and name are in its header, its buttons under the conversation, and a
   button in the header shows or hides the avatar; each browser remembers
   how its person left it. While the Assistant is closed or the avatar is
   hidden, the avatar rests: it leaves the page, does not speak, and its
   cameras stop.

Drupal AI wires one DeepChat chat on a page. Where an avatar's chat is
placed, take other DeepChat blocks off those pages, such as Drupal CMS's
Assistant (the `ai_chatbot` block): with both, the avatar's chat does not
start. The Avatar Space site templates do this for you.

## The chat panel

In those two placements the chatbot is drawn as an assistant panel, an
avatar's chat or an AI Assistant's alike:

- A header on the theme's accent (Gin's accent colors when Gin is the theme)
  with the avatar's picture (the Druplicon's face for the Druplicon, the
  block's bot image or an AI mark otherwise) and the chatbot's name.
- A menu: **New chat** (it asks first; a chat with a thread on the server
  starts a new one there, an avatar's chat is cleared in the browser) and, for
  the docked placement, **Show it as** a sidebar, wide or floating, or **Hide
  the chat** behind a round button with the avatar's face at the bottom of the
  page. A floating panel is moved by its header. On a narrow screen (under
  768 pixels, a phone) the panel starts hidden behind that button, so the page
  stays usable. How the person left it, for wide and for narrow screens, and
  whether their avatar flies free, are kept on their account (Drupal's user
  data, through `/ai-avatar/choices`) and in their browser, so the choice
  follows them to every device.
- What to ask first, on an empty conversation, and quick replies under the
  chat, from the block's **Conversation** settings: conversation starters (a
  click puts the words in the message box), a vocabulary whose top terms are
  offered as topics (a click asks about the term), and quick replies (a click
  sends the words). Recipes set them as the block's third-party settings:

  ```yaml
  third_party_settings:
    ai_avatar:
      starters: ['What is due this week?', 'Quiz me on fractions']
      quick_replies: ['Yes', 'No', 'Tell me more']
      topics: subject
  ```

- The avatar's buttons (Mute, Fly, Camera, Look) as round buttons under the
  conversation, a volume control beside Mute, and three dots on the send
  button while the answer is coming.

The avatar speaks only once the person has used the page (a click, a key or
their voice), as browsers ask of sound on a page: before that, and for its
greeting, it writes and does not speak. What it says is always written: in the
chat, or, while the panel is hidden behind its button, in a caption line by
the button (a polite live region, so screen readers read it too). The volume
control is a slider named for the avatar's voice, kept in the browser, and
works with the arrow keys.

The **Avatar** style (`deepchat_styles/avatar.yml`) draws the conversation
itself: the person's messages on the accent, the answers on a quiet surface,
and the message box as a card with its buttons on a row of their own. Every
DeepChat block offers it in its styling settings. Its colors are CSS custom
properties (`--ai-avatar-accent`, `--ai-avatar-surface`, `--ai-avatar-text` and
the others in `css/panel.css`) that a theme can set.

The avatar stays docked in the chat by default, out of the way of the page.
When it may move, **Fly** lets it out over the page, where people can drag it,
and **Land** brings it back into the chat. Each person's choice is kept for
that avatar. To start it free, tick *Start the avatar free on the page* on the
avatar's page. It waves once in a browser session, not on every page. Each
message tells the mind the places of the page (menu links, headings, and
elements marked with a `data-avatar-place` attribute); an answer that names
one ends with `[fly:<place>]`, and the avatar flies there, points at it, and
goes back to its place once it has said what it explains (after a few seconds
when it does not speak). People who ask for reduced motion see it move
without the flight, and without the wave.

Free on the page, it rests in a bottom corner, beside the chat and never on
it, and it moves only when an answer sends it to a place or people drag it.
It goes to the other corner when the keyboard focus reaches what it covers,
and it moves off a button, link, form field or open dialog that comes under it
while the page changes (a scroll, a dialog that opens, new content). On a
narrow window it rests as a small bubble. It is a button: Enter,
Space or a tap lands it, and so does Escape.

The chatbot does not pass uploaded files to chat processors yet, so camera
pictures go with the request's contexts; the avatar's import map is attached
to the page, because the chatbot block is streamed after the page's head.

A drawing on the avatar's board goes with the next message the same way, when
the avatar has the board: at most 20 drawings an hour for each person.

## The avatar's screen

When the avatar has the *Board*, *Videos*, *Browser* or *Cities* ability of
the Avatar module, the mind is told it may show things with lines in its
answer (`BOARD:`, `VIDEO:`, `OPEN:`, `CITY:`), and a screen opens beside the
chat: a board it writes on and people draw on, a video, a page, or a 3D city.
Escape closes it, and on a phone it is a sheet at the bottom.

Only the site writes the cues that open it: the site checks each line, and
any cue in the AI's own words is dropped. A page of the site opens in a frame
that keeps the person signed in, so the browser never opens pages that sign
out, edit, delete or administer; pages of other sites are only those on the
avatar's *Allowed sites*, in a sandbox of their own.

## The avatar tools

Function call plugins in the *Avatar* group, for the chat mind and for AI
Agents: `avatar_people` (the people it knows), `avatar_person` (about one of
them, with what it remembers), `avatar_remember` (keep a short note) and
`avatar_who` (meet someone: find them, or add them when the person talking may
create people), and `avatar_lookup` and `avatar_read` (find and read the
content the avatar may look up, such as homework, policies or answers, as the
person talking sees it on its page). They work for the avatar that is
talking, and with the access of the person talking. The chat mind offers the
people tools to an avatar that remembers people, and the lookup tools to one
that may look content up (*What it may look up* on the avatar's page).

## 2D and 3D

The chat opens with the avatar's picture (2D): light and quick on any device.
It breathes, moves while it talks and gestures, and stays still for people who
ask for reduced motion. The 2D/3D button in the panel's dock shows the 3D
avatar, which loads only then; the person's browser remembers the choice. An
avatar can open in 3D instead: *The chat opens with* on its form.

## Avatar and voice

The *Avatar and voice* button opens a menu for the person: the size of the
avatar (Small to Huge), a color for each part of the character (in the 3D
view), and a voice of their browser, which they hear in place of the site's
voice. Their choices are kept in their browser, the same choices the Avatar
module's own avatar reads, and *Back to the site's look* clears them. The
site's own size and colors are the avatar's *Look* settings in the Avatar
module.

## When the AI is down

When the chat model is missing, or its provider does not answer (down, out of
credit, refusing), the Drupal AI chat mind answers by itself, as the scripted
mind does: from the lines under *When the AI is down* on the avatar's mind
settings (keywords, a vertical bar, the answer), then its own answers to
greetings, thanks and help, then the *Otherwise* sentence. The failure is
logged.

## Doing things for people

An avatar can act for the person who talks with it, such as booking a
training slot, handing in homework or filing a ticket. List its actions under
*What the avatar does for people* on the avatar's form, or in a recipe as the
avatar's `ai_avatar.actions` third-party settings:

```yaml
- id: book_slot
  label: 'Book a training slot'
  operation: create   # or update
  bundle: booking     # a content type
  roles: [clubparent] # empty: everyone signed in
  fields: [field_session, field_note]
  user_field: ''      # a user reference that holds the person; empty: the author
```

With the Drupal AI chat mind and its tools on, the avatar gets five tools:
`avatar_actions` (what it may do for this person), `avatar_propose`,
`avatar_confirm`, `avatar_mine` (the person's own items) and `avatar_open`
(an item on the person's screen).

- **As the person.** It needs the person's role, and the access Drupal gives
  them by hand: create the content, update that item, edit those fields.
- **Only after a yes.** A proposed action shows a Yes/No card and waits ten
  minutes for a spoken "yes" or a tap; nothing is saved before.
- **Only the listed fields**, checked by Drupal's validation.

## A Drupal AI voice

An avatar can speak with a text to speech provider of Drupal AI, such as
[ElevenLabs](https://www.drupal.org/project/elevenlabs), instead of the
browser's voice: on the avatar's form, *Drupal AI voice* takes the provider
and model and the provider's voice (for ElevenLabs, `Name :: voice ID`, your
own cloned voice included when the site's ElevenLabs key is of the account
that owns it). Recipes set it as the avatar's third-party settings:

```yaml
third_party_settings:
  ai_avatar:
    speech:
      provider_model: elevenlabs__eleven_multilingual_v2
      voice: 'Name :: voice ID'
```

What the avatar says goes to the provider, under its own privacy terms, one
sentence at a time (at most 1200 characters), only for people who are logged
in, at most 200 sentences an hour each. A sentence spoken once is kept for a
week, so it is not paid for twice. The chat moves the avatar's mouth with the
loudness of the audio; when the provider fails, the browser's voice speaks.

## Children and privacy

Each mind has a *Who talks to it* setting. When children may talk to it, or
the person talking is under 13, the brief adds the child rules: suitable for
children, never asks for personal details, gives hints for homework instead
of the answers, and sends questions about safety, health and feelings to a
parent or teacher. Notes the avatar keeps can wait for a parent's or
teacher's review (the Avatar module's *memory_review*).

What people say, the camera pictures they show, the people the avatar knows
and what it remembers about them go to the AI provider you choose. Choose one
you trust, or one that runs on your own server. Use Drupal AI's guardrails for
moderation where your provider offers it.

## Requirements

- Avatar 1.0, Drupal AI 1.5 or later, and a chat provider for Drupal AI.
- For the AI Assistant mind: the AI Assistant API (part of Drupal AI), and AI
  Agents for an assistant with an agent.

## Installation

```bash
composer require drupal/ai_avatar
drush en ai_avatar
```

Then choose the mind on the avatar's page at
*Administration » Structure » Avatars*.

## Development

- PHPUnit: `tests/src/Kernel`, with the Echo test provider of Drupal AI.
- Acceptance tests: webship-js with `@webship-js/drupal-core-steps` and
  `@webship-js/drupal-cms-steps` (`tests/features`), run in CI on a fresh
  Drupal CMS with the Echo provider as the chat model.

## Sponsor

This project is free and open source. If it helps your team, please [sponsor Webship](https://webship.co/sponsor). Sponsorship keeps the Webship projects working with every new Drupal release.
