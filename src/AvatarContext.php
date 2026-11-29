<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\avatar\AvatarTurn;

/**
 * The avatar turn being answered in this request, for tools and prompts.
 *
 * A mind sets it before it asks the AI and clears it after, so the avatar
 * tools know which avatar they work for and who is talking, and the system
 * prompt subscriber knows when to speak as the avatar.
 */
class AvatarContext {

  /**
   * The turn being answered, if any.
   */
  protected ?AvatarTurn $turn = NULL;

  /**
   * What the tools of this turn ask the page to do, such as show a card.
   */
  protected array $cues = [];

  /**
   * Sets the turn being answered.
   */
  public function set(AvatarTurn $turn): void {
    $this->turn = $turn;
    $this->cues = [];
  }

  /**
   * Clears it when the answer is done.
   */
  public function clear(): void {
    $this->turn = NULL;
  }

  /**
   * Adds a cue for the page: "confirm" (a Yes/No card) or "go" (a page).
   */
  public function cue(string $name, string $value): void {
    $this->cues[$name] = $value;
  }

  /**
   * Returns the cues of this turn and forgets them.
   */
  public function takeCues(): array {
    $cues = $this->cues;
    $this->cues = [];
    return $cues;
  }

  /**
   * Returns the turn being answered, or NULL outside an avatar turn.
   */
  public function get(): ?AvatarTurn {
    return $this->turn;
  }

}
