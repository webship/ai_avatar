<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Avatar module's moves are there, offered to the AI, played from replies.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarMovesTest extends KernelTestBase {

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
    $this->installConfig(['system', 'filter', 'ai', 'avatar', 'ai_avatar']);
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * A reply that begins with one of the moves plays it.
   */
  public function testMoves(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('avatar_move');
    foreach (['welcome', 'countfacts', 'eureka', 'glitch'] as $id) {
      $move = $storage->load($id);
      $this->assertNotNull($move, $id);
      $this->assertSame($move->get('keyframes'), $move->getKeyframes(), "$id keeps its keyframes");
    }
    $parser = $this->container->get('ai_avatar.reply_parser');
    $reply = $parser->parse('[eureka] I know the answer!');
    $this->assertSame('eureka', $reply->gesture);
    $this->assertSame('I know the answer!', $reply->text);
    $this->assertSame('', $parser->parse('[nothing] Hello')->gesture);
  }

}
