<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\EventSubscriber;

use Drupal\ai_avatar\AvatarContext;
use Drupal\ai_avatar\AvatarPrompt;
use Drupal\avatar\AvatarMindManager;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the avatar's brief to an assistant's or agent's system prompt.
 *
 * Only while an avatar turn runs (the AI Assistant mind sets it), so the
 * chatbot and other uses of the same assistant are left as they are. The
 * events come from optional modules; their methods are checked before use.
 */
final class SystemPromptSubscriber implements EventSubscriberInterface {

  /**
   * Constructs the subscriber.
   */
  public function __construct(
    private readonly AvatarContext $context,
    private readonly AvatarPrompt $prompt,
    private readonly AvatarMindManager $minds,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      // The AI Assistant API: an assistant answering without an agent.
      'ai_assistant.change_assistant_message' => ['onSystemPrompt', -10],
      // AI Agents: the agent behind an assistant.
      'ai_agents.pre_system_prompt' => ['onSystemPrompt', -10],
    ];
  }

  /**
   * Appends the avatar's brief while an avatar turn runs.
   */
  public function onSystemPrompt(object $event): void {
    $turn = $this->context->get();
    if ($turn === NULL || !method_exists($event, 'getSystemPrompt') || !method_exists($event, 'setSystemPrompt')) {
      return;
    }
    $settings = $this->minds->getMind($turn->avatar)->getConfiguration();
    $brief = $this->prompt->build($turn, $settings);
    $current = (string) $event->getSystemPrompt();
    if (!str_contains($current, $brief)) {
      $event->setSystemPrompt(trim($current . "\n\n" . $brief));
    }
  }

}
