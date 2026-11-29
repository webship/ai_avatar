<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\ai_avatar\Controller\AvatarActionController;
use Drupal\avatar\Entity\Avatar;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The avatar acts for the signed-in person, only after they say yes.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AvatarActionsTest extends KernelTestBase {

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
    'avatar',
    'ai_avatar',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('avatar_memory');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'filter', 'node', 'ai', 'avatar']);
    NodeType::create(['type' => 'booking', 'name' => 'Booking'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_note',
      'entity_type' => 'node',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_note',
      'entity_type' => 'node',
      'bundle' => 'booking',
      'label' => 'Note',
    ])->save();
    Role::create(['id' => 'member', 'label' => 'Member'])
      ->grantPermission('talk to avatars')
      ->grantPermission('access content')
      ->grantPermission('create booking content')
      ->grantPermission('edit own booking content')
      ->save();
    $avatar = Avatar::load('druplicon');
    $avatar->setThirdPartySetting('ai_avatar', 'actions', [
      [
        'id' => 'book',
        'label' => 'Book a slot',
        'operation' => 'create',
        'bundle' => 'booking',
        'roles' => ['member'],
        'fields' => ['field_note'],
        'user_field' => '',
      ],
      [
        'id' => 'change',
        'label' => 'Change a booking',
        'operation' => 'update',
        'bundle' => 'booking',
        'roles' => ['member'],
        'fields' => ['field_note'],
        'user_field' => '',
      ],
    ]);
    $avatar->save();
  }

  /**
   * Only people with the role see the actions; a proposal waits for a yes.
   */
  public function testProposeAndConfirm(): void {
    $actions = \Drupal::service('ai_avatar.actions');
    $avatar = Avatar::load('druplicon');

    $this->setUpCurrentUser([], ['talk to avatars', 'access content']);
    $this->assertSame([], $actions->available($avatar));

    $member = $this->createUser();
    $member->addRole('member');
    $member->save();
    $this->setCurrentUser($member);
    $this->assertSame(['book', 'change'], array_keys($actions->available($avatar)));
    $this->assertStringContainsString('field_note (Note): string', $actions->describe($actions->available($avatar)['book']));

    // A field the action does not list is refused.
    try {
      $actions->propose($avatar, 'book', ['uid' => 1]);
      $this->fail('A field outside the action was accepted.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertStringContainsString('cannot be set', $e->getMessage());
    }

    $proposal = $actions->propose($avatar, 'book', ['title' => 'Saturday training', 'field_note' => 'Bring a ball']);
    $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $proposal['token']);
    $this->assertSame('Book a slot: Saturday training (Note: Bring a ball)', $proposal['summary']);
    $this->assertSame([], \Drupal::entityQuery('node')->accessCheck(FALSE)->execute(), 'Nothing is saved before a yes.');

    $node = $actions->confirm($avatar, $proposal['token']);
    $this->assertSame('Saturday training', $node->label());
    $this->assertSame((int) $member->id(), (int) $node->getOwnerId());
    $this->assertSame([(int) $node->id()], array_map('intval', array_keys($actions->mine($avatar, 'book'))));

    // It cannot be done twice.
    $this->expectException(\InvalidArgumentException::class);
    $actions->confirm($avatar, $proposal['token']);
  }

  /**
   * A person changes only their own items, and "no" forgets a proposal.
   */
  public function testUpdateAndCancel(): void {
    $actions = \Drupal::service('ai_avatar.actions');
    $avatar = Avatar::load('druplicon');
    $owner = $this->createUser();
    $member = $this->createUser();
    $member->addRole('member');
    $member->save();
    $other = Node::create(['type' => 'booking', 'title' => 'Not mine', 'uid' => $owner->id()]);
    $other->save();
    $own = Node::create(['type' => 'booking', 'title' => 'Mine', 'uid' => $member->id()]);
    $own->save();
    $this->setCurrentUser($member);

    try {
      $actions->propose($avatar, 'change', ['field_note' => 'Later'], (int) $other->id());
      $this->fail('Another person\'s item could be changed.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertStringContainsString('cannot be changed', $e->getMessage());
    }

    $proposal = $actions->propose($avatar, 'change', ['field_note' => 'Later'], (int) $own->id());
    $this->assertSame('Change a booking: Mine (Note: Later)', $proposal['summary']);
    $this->assertSame('Change a booking: Mine (Note: Later)', $actions->cancel($avatar));
    $this->assertSame('', $actions->cancel($avatar));

    // The card's Yes, through the route's controller.
    $proposal = $actions->propose($avatar, 'change', ['field_note' => 'Later'], (int) $own->id());
    $controller = \Drupal::classResolver(AvatarActionController::class);
    $reply = json_decode((string) $controller->answer($avatar, $proposal['token'], 'yes')->getContent(), TRUE);
    $this->assertSame('Done: Mine.', $reply['text']);
    $this->assertSame('Later', Node::load($own->id())->get('field_note')->value);

    $proposal = $actions->propose($avatar, 'book', ['title' => 'No thanks']);
    $reply = json_decode((string) $controller->answer($avatar, $proposal['token'], 'no')->getContent(), TRUE);
    $this->assertSame('All right, I will not do it.', $reply['text']);
    $this->assertCount(2, \Drupal::entityQuery('node')->accessCheck(FALSE)->execute());
  }

}
