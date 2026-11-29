<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\avatar\AvatarReply;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Turns a model's text into what an avatar says and does.
 *
 * A reply may start with one gesture in brackets, such as "[nod]", end with
 * "[look]" when the avatar would like to see something, and carry
 * "[fly:Tasks]" when it flies over the page to point at a place. Markdown is
 * dropped: the words are spoken.
 */
class ReplyParser {

  public function __construct(
    protected ?EntityTypeManagerInterface $entityTypeManager = NULL,
  ) {}

  /**
   * Parses a reply.
   */
  public function parse(string $text): AvatarReply {
    $gesture = '';
    $actions = [];
    $text = trim($text);
    if (preg_match('/^\[([a-z]{2,16})\]\s*/i', $text, $match)) {
      $candidate = strtolower($match[1]);
      if (in_array($candidate, AvatarReply::GESTURES, TRUE) || $this->isMove($candidate)) {
        $gesture = $candidate;
      }
      $text = substr($text, strlen($match[0]));
    }
    if (preg_match('/\[fly:([^\]]{1,80})\]/i', $text, $fly)) {
      $actions['fly'] = trim($fly[1]);
      $text = (string) preg_replace('/\s*\[fly:[^\]]{1,80}\]\s*/i', ' ', $text);
    }
    if (preg_match('/\s*\[look\]\s*$/i', $text)) {
      $actions['camera'] = 'ask';
      $text = (string) preg_replace('/\s*\[look\]\s*$/i', '', $text);
    }
    // Any other bracketed cue the model added is not for people to hear.
    $text = (string) preg_replace('/\[(?:' . implode('|', array_merge(AvatarReply::GESTURES, ['look'])) . ')\]/i', '', $text);
    // Spoken words: no markdown emphasis, headings, code or link syntax.
    $text = (string) preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text);
    $text = str_replace(['**', '__', '`'], '', $text);
    $text = (string) preg_replace('/^\s{0,3}(#{1,6}|[-*+]|\d+\.)\s+/m', '', $text);
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    return new AvatarReply($text, $gesture, $actions);
  }

  /**
   * Whether a name is one of the site's own moves.
   */
  protected function isMove(string $name): bool {
    return $this->entityTypeManager !== NULL
      && $this->entityTypeManager->hasDefinition('avatar_move')
      && $this->entityTypeManager->getStorage('avatar_move')->load($name) !== NULL;
  }

}
