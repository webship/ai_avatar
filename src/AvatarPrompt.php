<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\avatar\AvatarCities;
use Drupal\avatar\AvatarPeople;
use Drupal\avatar\AvatarReply;
use Drupal\avatar\AvatarTurn;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;

/**
 * Writes the brief an AI reads to answer as an avatar.
 *
 * It carries the persona, how to talk (short spoken sentences, a gesture),
 * what the avatar can see, the people it knows and what it remembers about
 * the person talking, and the rules for when a child may be listening. All
 * of it goes to the AI provider: choose one you trust, or one that runs on
 * your own server.
 */
class AvatarPrompt {

  /**
   * Constructs the prompt builder.
   */
  public function __construct(
    protected AvatarPeople $people,
    protected LanguageManagerInterface $languageManager,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Builds the brief for one turn.
   *
   * @param \Drupal\avatar\AvatarTurn $turn
   *   The turn being answered.
   * @param array $settings
   *   The mind settings: "audience" ("everyone" or "children") and
   *   "instructions" (extra text from the site builder).
   */
  public function build(AvatarTurn $turn, array $settings = []): string {
    $avatar = $turn->avatar;
    $abilities = $avatar->getAbilities();
    $parts = [];

    $parts[] = trim($avatar->getPersona()) ?: sprintf('You are %s, a friendly guide on this website.', $avatar->label());
    $language = $this->languageManager->getLanguage($turn->langcode)?->getName() ?: 'English';
    $parts[] = sprintf('How you talk: you are an avatar on a web page, and your words are spoken aloud. Answer in one to three short sentences of plain text, in %s: no markdown, lists, links or emoji.', $language);

    if ($abilities['moves']) {
      $gestures = array_diff(AvatarReply::GESTURES, ['appear', 'listen']);
      $parts[] = 'Begin each answer with one gesture in square brackets, chosen from: [' . implode('] [', $gestures) . ']. For example: "[nod] Yes, that is right."';
      // The site's own moves (the avatar studio and modules), with what each
      // is for, so the avatar picks one when it fits.
      $own = [];
      foreach ($this->entityTypeManager->getStorage('avatar_move')->loadByProperties(['status' => TRUE]) as $move) {
        $own[] = sprintf('[%s] %s', $move->id(), trim((string) $move->get('description')) ?: $move->label());
      }
      if ($own) {
        $parts[] = "You also have these moves of your own, which you may begin an answer with instead:\n" . implode("\n", $own);
      }
    }

    if ($turn->images) {
      $parts[] = count($turn->images) === 1
        ? 'The person is showing you a picture from their camera with this message. Use what you see when it helps, and say so if you cannot make it out.'
        : sprintf('The person is showing you %d pictures, one from each of their cameras, with this message. Use what you see when it helps, and say so if you cannot make it out.', count($turn->images));
    }
    elseif ($abilities['cameras'] > 0) {
      $parts[] = 'You can see only when the person shows you a camera picture. If seeing something would help, ask them to press Camera and then Look, and end your answer with [look].';
    }
    else {
      $parts[] = 'You cannot see the person.';
    }

    $people = $this->people->list($avatar, 60);
    if ($people) {
      $lines = [];
      foreach ($people as $person) {
        $lines[] = '- ' . $this->line($this->people->describe($avatar, $person, 0));
      }
      $parts[] = "The people you know:\n" . implode("\n", $lines);
    }

    $listener = $turn->person ? $this->people->describe($avatar, $turn->person, 15) : NULL;
    if ($listener) {
      $about = 'You are talking with ' . $this->line($listener) . '.';
      if ($listener['about'] !== '') {
        $about .= ' About them: ' . $listener['about'];
      }
      if ($listener['memories']) {
        $about .= "\nWhat you remember about them:\n- " . implode("\n- ", $listener['memories']);
      }
      $parts[] = $about;
    }

    $places = array_slice(array_values(array_filter(array_map('strval', $turn->page['places'] ?? []))), 0, 20);
    if ($abilities['moves'] && $places) {
      $title = trim((string) ($turn->page['title'] ?? ''));
      $parts[] = ($title !== '' ? sprintf('The person is on the page "%s". ', $title) : '')
        . 'You can fly over the page and point at one of its places: ' . implode(', ', $places)
        . '. To show one, end your answer with [fly:<the place, exactly as written>].';
    }

    // The screen beside the avatar (the Avatar module's board, videos,
    // browser and cities), for the abilities it has.
    $screen = [];
    if (!empty($abilities['board'])) {
      $screen[] = 'To write on the board beside you (steps, words, a sum), add a line "BOARD: <text>" for each line, after what you say.';
    }
    if (!empty($abilities['videos'])) {
      $screen[] = 'To play a video beside you, add "VIDEO: <link>" with a YouTube or Vimeo link you are sure of, or a video file of this site.';
    }
    if (!empty($abilities['browser'])) {
      $sites = trim((string) ($abilities['browser_sites'] ?? ''));
      $screen[] = 'To show a page beside you, add "OPEN: <path>" with a page of this site, such as /events'
        . ($sites !== '' ? ', or "OPEN: https://..." with a page of ' . implode(', ', preg_split('/[\s,]+/', $sites, -1, PREG_SPLIT_NO_EMPTY)) : '') . '.';
    }
    if (!empty($abilities['cities']) && class_exists(AvatarCities::class)) {
      $names = array_map(fn ($city) => $city[0], AvatarCities::CITIES);
      $screen[] = 'To fly to a city in 3D beside you, add "CITY: <name>" with one of: ' . implode(', ', $names) . '.';
    }
    if ($screen) {
      $parts[] = 'You have a screen beside you. ' . implode(' ', $screen) . ' Use it only when it helps, and still say your sentence: the screen lines are shown, not spoken.';
    }

    $kinds = [];
    foreach ($avatar->getKnowledgeSettings()['bundles'] as $bundle) {
      $type = $this->entityTypeManager->getStorage('node_type')->load($bundle);
      $kinds[] = $type ? (string) $type->label() : $bundle;
    }
    if ($kinds) {
      $parts[] = 'You can look things up on this site: ' . implode(', ', $kinds) . '. Before you answer about them, use avatar_lookup to find them and avatar_read to read one, then answer from what you read and say where you found it (its title). If nothing is there, say so.';
    }

    if ($abilities['memories']) {
      $parts[] = 'When someone tells you something worth remembering about a person you know, such as a birthday, a test or a favorite thing, use the avatar_remember tool and say that you will remember it. Never keep passwords, addresses, phone numbers, health or money details. To learn about a person, use avatar_person; to meet someone new, use avatar_who.';
    }

    $children = ($settings['audience'] ?? 'everyone') === 'children'
      || ($listener && $listener['age'] !== NULL && $listener['age'] < 13);
    if ($children) {
      $parts[] = 'A child may be listening. Keep everything suitable for children, and be kind and encouraging. Never ask for personal details such as a full name, an address, a school or a phone number. For homework, explain, give hints and examples, and check their thinking, but do not give the finished answer. For anything about safety, health, feelings or strangers, gently suggest talking to a parent or a teacher.';
    }

    $parts[] = 'Never pretend to be a human. If you do not know something, say so.';
    if (!empty($settings['instructions'])) {
      $parts[] = trim((string) $settings['instructions']);
    }
    return implode("\n\n", array_filter($parts));
  }

  /**
   * One line about a person: "Sami (son, 10 years old)".
   */
  protected function line(array $person): string {
    $bits = array_filter([
      $person['relation'] !== '' ? $person['relation'] : NULL,
      $person['age'] !== NULL ? $person['age'] . ' years old' : NULL,
    ]);
    return $person['name'] . ($bits ? ' (' . implode(', ', $bits) . ')' : '');
  }

}
