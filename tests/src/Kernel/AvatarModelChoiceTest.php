<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\avatar\AvatarTurn;
use Drupal\avatar\Entity\Avatar;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * With Drupal AI's default models, each message gets the model it needs.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarModelChoiceTest extends KernelTestBase {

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
    $avatar = Avatar::load('druplicon');
    $avatar->set('mind', 'ai_chat');
    $avatar->set('mind_settings', ['tools' => FALSE, 'fallback' => 'No model.']);
    $avatar->save();
  }

  /**
   * A picture goes to the default vision model, words to the chat model.
   */
  public function testVisionModelForPictures(): void {
    // Only a vision model is set: words alone find no model.
    $this->config('ai.settings')->set('default_providers', [
      'chat_with_image_vision' => ['provider_id' => 'echoai', 'model_id' => 'gpt-test'],
    ])->save();
    $ask = fn (array $images) => $this->container->get('plugin.manager.avatar_mind')
      ->getMind(Avatar::load('druplicon'))
      ->respond(new AvatarTurn(Avatar::load('druplicon'), 'What do you see?', $images))->text;

    $this->assertSame('No model.', $ask([]));
    // A 1x1 PNG.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $this->assertStringContainsString('Hello world!', $ask([['mime' => 'image/png', 'data' => $png]]));

    // With a chat model too, words go there.
    $this->config('ai.settings')->set('default_providers.chat', ['provider_id' => 'echoai', 'model_id' => 'gpt-test'])->save();
    $this->assertStringContainsString('Hello world!', $ask([]));
  }

}
