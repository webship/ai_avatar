<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\avatar\Entity\AvatarInterface;

/**
 * A mind that keeps the conversation on the server, in a thread.
 *
 * The Avatar chat processor hands it the chatbot's thread: the chatbot's
 * "Clear History" and the panel's "New chat" then start a new conversation
 * on the server too, and a chat that opens again shows the earlier messages.
 */
interface ThreadedMindInterface {

  /**
   * Uses a thread for the next answers; NULL for the avatar's own thread.
   */
  public function useThread(?string $thread_id): void;

  /**
   * Returns the thread the mind answers in.
   */
  public function threadId(AvatarInterface $avatar): ?string;

  /**
   * Returns the thread's messages, as the AI Assistant API gives them.
   *
   * @return array<int, array{role: string, message: string}>
   *   The messages, oldest first.
   */
  public function history(AvatarInterface $avatar): array;

  /**
   * Clears a thread and returns the thread to use from now on.
   */
  public function resetThread(AvatarInterface $avatar, string $thread_id): string;

}
