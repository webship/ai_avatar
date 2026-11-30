<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\avatar\AvatarTurn;
use Drupal\avatar\Entity\Avatar;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * When no AI answers, the avatar answers by itself.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarFallbackTest extends KernelTestBase {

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
    $this->installConfig(['system', 'filter', 'ai', 'avatar']);
  }

  /**
   * With no chat provider, the site's answers, then the built-in ones.
   */
  public function testFallback(): void {
    $avatar = Avatar::load('druplicon');
    $avatar->set('mind', 'ai_chat');
    $avatar->set('mind_settings', [
      'fallback_answers' => [
        ['keywords' => 'homework, due', 'answer' => 'Your homework is on your dashboard.'],
      ],
      'fallback' => 'Please try again soon.',
    ]);
    $avatar->save();
    $mind = $this->container->get('plugin.manager.avatar_mind')->getMind(Avatar::load('druplicon'));
    $ask = fn (string $message) => $mind->respond(new AvatarTurn(Avatar::load('druplicon'), $message))->text;
    $this->assertSame('Your homework is on your dashboard.', $ask('When is my homework due?'));
    $this->assertStringContainsString('Hello!', $ask('Hello there'));
    $this->assertSame('You are welcome!', $ask('Thanks a lot'));
    $this->assertSame('Please try again soon.', $ask('What is the capital of Peru?'));
  }

}
