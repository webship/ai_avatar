<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\EventSubscriber;

use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\ai_avatar\AvatarContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Tags every AI call made during an avatar turn.
 *
 * Calls the avatar makes itself already carry the tags. Calls made for it by
 * the AI Assistant API, an agent or a tool do not, so Drupal AI's logs,
 * moderation and other filters could not tell them apart. With "ai_avatar"
 * and "ai_avatar:<avatar id>" on every call of the turn, they can.
 */
final class RequestTagSubscriber implements EventSubscriberInterface {

  /**
   * Constructs the subscriber.
   */
  public function __construct(
    private readonly AvatarContext $context,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Early, so that moderation and other listeners see the tags.
    return [PreGenerateResponseEvent::EVENT_NAME => ['onRequest', 100]];
  }

  /**
   * Adds the avatar tags while an avatar turn runs.
   */
  public function onRequest(PreGenerateResponseEvent $event): void {
    $turn = $this->context->get();
    if ($turn === NULL) {
      return;
    }
    $tags = $event->getTags();
    foreach (['ai_avatar', 'ai_avatar:' . $turn->avatar->id()] as $tag) {
      if (!in_array($tag, $tags, TRUE)) {
        $tags[] = $tag;
      }
    }
    $event->setTags($tags);
  }

}
