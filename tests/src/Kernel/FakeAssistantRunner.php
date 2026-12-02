<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

/**
 * Stands in for the AI Assistant API runner: a memory per thread.
 */
final class FakeAssistantRunner {

  /**
   * What the runner was given, in order.
   */
  public array $log = [];

  /**
   * The messages of each thread.
   */
  public array $threads = [];

  /**
   * The current thread.
   */
  protected string $thread = '';

  /**
   * Records the assistant.
   */
  public function setAssistant($assistant): void {
    $this->log[] = 'assistant:' . $assistant->id();
  }

  /**
   * Streaming is not used.
   */
  public function streamedOutput($on): void {}

  /**
   * Records the thread.
   */
  public function setThreadsKey($key): void {
    $this->thread = (string) $key;
    $this->log[] = 'thread:' . $key;
  }

  /**
   * Keeps the person's message.
   */
  public function setUserMessage($message): void {
    $this->threads[$this->thread][] = ['role' => 'user', 'message' => $message->getMessage()];
    $this->log[] = 'user:' . $message->getMessage();
  }

  /**
   * Returns the assistant's answer, with a gesture first.
   */
  public function process(): object {
    return new class() {

      /**
       * Returns the normalized answer.
       */
      public function getNormalized(): object {
        return new class() {

          /**
           * Returns the answer's text.
           */
          public function getText(): string {
            return '[wave] Drupal is made by a worldwide community.';
          }

        };
      }

    };
  }

  /**
   * Keeps the answer.
   */
  public function setAssistantMessage($message): void {
    $this->threads[$this->thread][] = ['role' => 'assistant', 'message' => $message];
    $this->log[] = 'assistant-message:' . $message;
  }

  /**
   * Returns the current thread's messages.
   */
  public function getMessageHistory(): array {
    return $this->threads[$this->thread] ?? [];
  }

  /**
   * Clears a thread and returns a new one.
   */
  public function resetThread($thread_id): string {
    if (!isset($this->threads[$thread_id])) {
      throw new \RuntimeException('No such thread.');
    }
    unset($this->threads[$thread_id]);
    $this->log[] = 'reset:' . $thread_id;
    return 'fresh-thread';
  }

}
