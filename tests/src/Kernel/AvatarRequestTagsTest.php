<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\avatar\AvatarTurn;
use Drupal\avatar\Entity\Avatar;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * AI calls made during an avatar turn carry the avatar tags.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarRequestTagsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'file',
    'text',
    'options',
    'datetime',
    'filter',
    'key',
    'ai',
    'ai_test',
    'avatar',
    'ai_avatar',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('avatar_memory');
    $this->installEntitySchema('ai_mock_provider_result');
    $this->installConfig(['system', 'filter', 'ai', 'ai_test', 'avatar']);
  }

  /**
   * A call from another module gets the tags only inside an avatar turn.
   */
  public function testTags(): void {
    $seen = [];
    $this->container->get('event_dispatcher')->addListener(PreGenerateResponseEvent::EVENT_NAME, function (PreGenerateResponseEvent $event) use (&$seen): void {
      $seen = $event->getTags();
    }, -100);
    $chat = function (): void {
      $this->container->get('ai.provider')->createInstance('echoai')
        ->chat(new ChatInput([new ChatMessage('user', 'Hello')]), 'gpt-test', ['ai_assistant_api']);
    };

    $chat();
    $this->assertContains('ai_assistant_api', $seen);
    $this->assertNotContains('ai_avatar', $seen);

    $context = $this->container->get('ai_avatar.context');
    $context->set(new AvatarTurn(Avatar::load('druplicon'), 'Hello'));
    $chat();
    $this->assertContains('ai_assistant_api', $seen);
    $this->assertContains('ai_avatar', $seen);
    $this->assertContains('ai_avatar:druplicon', $seen);

    $context->clear();
    $chat();
    $this->assertNotContains('ai_avatar', $seen);
  }

}
