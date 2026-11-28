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
   * Sets the turn being answered.
   */
  public function set(AvatarTurn $turn): void {
    $this->turn = $turn;
  }

  /**
   * Clears it when the answer is done.
   */
  public function clear(): void {
    $this->turn = NULL;
  }

  /**
   * Returns the turn being answered, or NULL outside an avatar turn.
   */
  public function get(): ?AvatarTurn {
    return $this->turn;
  }

}
