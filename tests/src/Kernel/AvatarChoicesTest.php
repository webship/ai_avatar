<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\ai_avatar\AvatarChoices;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests how a person's choices for the chat and its avatar are kept.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarChoicesTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    // The memories of Avatar have a list field.
    'options',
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
    $this->installSchema('user', ['users_data']);
    // The first account (uid 1) may do anything: not the people tested here.
    $this->createUser();
  }

  /**
   * Only known choices with known values are kept, on the person's account.
   */
  public function testChoices(): void {
    $choices = $this->container->get('ai_avatar.choices');
    $this->assertInstanceOf(AvatarChoices::class, $choices);
    $account = $this->createUser(['talk to avatars']);
    $uid = (int) $account->id();
    $this->assertSame([], $choices->get($uid));

    $kept = $choices->set($uid, [
      'view.guide_chat' => 'float',
      'narrow.guide_chat' => 'closed',
      'free.druplicon' => 'yes',
      'view.Bad Block' => 'float',
      'free.druplicon_2' => 'sometimes',
      'other.guide_chat' => 'float',
    ]);
    $this->assertSame([
      'view.guide_chat' => 'float',
      'narrow.guide_chat' => 'closed',
      'free.druplicon' => 'yes',
    ], $kept);

    // A later choice changes one and keeps the others.
    $choices->set($uid, ['free.druplicon' => 'no']);
    $this->assertSame('no', $choices->get($uid)['free.druplicon']);
    $this->assertSame('float', $choices->get($uid)['view.guide_chat']);
    // Another person's choices are their own.
    $this->assertSame([], $choices->get((int) $this->createUser()->id()));
    // Forgotten, the defaults come back.
    $choices->forget($uid);
    $this->assertSame([], $choices->get($uid));
  }

  /**
   * The page gets the choices only for a person who may talk to avatars.
   */
  public function testSettings(): void {
    $this->container->get('router.builder')->rebuild();
    $choices = $this->container->get('ai_avatar.choices');
    $this->setUpCurrentUser([], ['access content']);
    $cache = new CacheableMetadata();
    $this->assertSame([], $choices->settings($cache));

    $account = $this->setUpCurrentUser([], ['talk to avatars']);
    $choices->set((int) $account->id(), ['view.guide_chat' => 'wide']);
    $cache = new CacheableMetadata();
    $settings = $choices->settings($cache);
    $this->assertSame('wide', $settings['values']->{'view.guide_chat'});
    $this->assertStringEndsWith('/ai-avatar/choices', $settings['url']);
    $this->assertContains('user', $cache->getCacheContexts());
    $this->assertContains(AvatarChoices::cacheTag((int) $account->id()), $cache->getCacheTags());
  }

}
