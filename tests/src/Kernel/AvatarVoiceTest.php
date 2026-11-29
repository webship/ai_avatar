<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\ai_avatar\Controller\AvatarSpeechController;
use Drupal\avatar\Entity\Avatar;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * An avatar speaks with a Drupal AI voice: the Echo test provider here.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarVoiceTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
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
    $this->installEntitySchema('avatar_memory');
    $this->installEntitySchema('ai_mock_provider_result');
    $this->installConfig(['system', 'filter', 'ai', 'avatar']);
    $this->setUpCurrentUser([], ['talk to avatars']);
  }

  /**
   * The voice settings are kept, and the speech route returns the audio.
   */
  public function testSpeech(): void {
    $voice = \Drupal::service('ai_avatar.voice');
    $avatar = Avatar::load('druplicon');
    $this->assertNull($voice->settings($avatar));
    $this->assertNull($voice->speak($avatar, 'Hello'));
    $this->assertArrayHasKey('echoai__gpt-test', $voice->modelOptions());

    $avatar->setThirdPartySetting('ai_avatar', 'speech', [
      'provider_model' => 'echoai__gpt-test',
      'voice' => 'Test :: 123',
    ]);
    $avatar->save();
    $avatar = Avatar::load('druplicon');
    $this->assertSame(['provider_model' => 'echoai__gpt-test', 'voice' => 'Test :: 123'], $voice->settings($avatar));

    $audio = $voice->speak($avatar, 'How are you?');
    $this->assertSame('audio/mpeg', $audio['mime']);
    $this->assertStringContainsString('How are you?', $audio['binary']);
    // A second time, from the cache.
    $this->assertSame($audio, $voice->speak($avatar, 'How are you?'));

    $controller = \Drupal::classResolver(AvatarSpeechController::class);
    $request = Request::create('/avatar/druplicon/speech', 'POST', [], [], [], [], json_encode(['text' => 'Good morning']));
    $response = $controller->speech($avatar, $request);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('audio/mpeg', $response->headers->get('Content-Type'));
    $this->assertStringContainsString('Good morning', $response->getContent());

    $empty = Request::create('/avatar/druplicon/speech', 'POST', [], [], [], [], json_encode(['text' => ' ']));
    $this->assertSame(400, $controller->speech($avatar, $empty)->getStatusCode());

    // Without a voice, nothing is spoken by the route.
    $avatar->unsetThirdPartySetting('ai_avatar', 'speech')->save();
    $this->assertSame(400, $controller->speech(Avatar::load('druplicon'), $request)->getStatusCode());
  }

}
