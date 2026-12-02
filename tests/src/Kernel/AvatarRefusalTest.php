<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\ai\Exception\AiUnsafePromptException;
use Drupal\avatar\AvatarTurn;
use Drupal\avatar\Entity\Avatar;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A message the site's moderation stops gets a refusal, not an outage.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarRefusalTest extends KernelTestBase {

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
    $this->config('ai.settings')->set('default_providers.chat', [
      'provider_id' => 'echoai',
      'model_id' => 'gpt-test',
    ])->save();
    $avatar = Avatar::load('druplicon');
    $avatar->set('mind', 'ai_chat');
    $avatar->set('mind_settings', ['tools' => FALSE]);
    $avatar->save();
  }

  /**
   * The Echo provider answers; a stopped message gets a kind refusal.
   */
  public function testRefusal(): void {
    $ask = fn (string $message) => $this->container->get('plugin.manager.avatar_mind')
      ->getMind(Avatar::load('druplicon'))
      ->respond(new AvatarTurn(Avatar::load('druplicon'), $message));

    $this->assertStringContainsString('Hello world!', $ask('Hello')->text);

    $this->container->get('event_dispatcher')->addListener(PreGenerateResponseEvent::EVENT_NAME, function (): void {
      throw new AiUnsafePromptException('Flagged.');
    });
    $reply = $ask('Something the site does not allow');
    $this->assertSame('I cannot help with that. Shall we talk about something else?', $reply->text);
    $this->assertSame('shrug', $reply->gesture);
  }

}
