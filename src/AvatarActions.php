<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\avatar\Entity\AvatarInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\node\NodeInterface;

/**
 * What an avatar may do for the signed-in person, and doing it.
 *
 * An avatar lists its actions in its "ai_avatar" third-party settings:
 *
 * @code
 * actions:
 *   - id: book_slot
 *     label: 'Book a training slot'
 *     operation: create
 *     bundle: booking
 *     roles: [clubparent, clubmember]
 *     fields: [field_session, field_child]
 *     user_field: ''
 * @endcode
 *
 * Every action runs as the person: they need the role and the access Drupal
 * gives them by hand (create or update the content). Nothing is written at
 * once: an action is proposed, kept for ten minutes, and done only when the
 * person says yes.
 */
class AvatarActions {

  /**
   * How long a proposed action waits for a yes, in seconds.
   */
  public const EXPIRE = 600;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected AccountProxyInterface $currentUser,
    protected PrivateTempStoreFactory $tempStoreFactory,
    protected TimeInterface $time,
  ) {}

  /**
   * Returns the avatar's actions, as configured, keyed by ID.
   */
  public function definitions(AvatarInterface $avatar): array {
    $actions = [];
    foreach ((array) $avatar->getThirdPartySetting('ai_avatar', 'actions', []) as $action) {
      if (!is_array($action) || empty($action['id']) || empty($action['bundle'])) {
        continue;
      }
      $actions[$action['id']] = $action + [
        'label' => $action['id'],
        'operation' => 'create',
        'roles' => [],
        'fields' => [],
        'user_field' => '',
      ];
    }
    return $actions;
  }

  /**
   * Returns the actions the signed-in person may do, keyed by ID.
   */
  public function available(AvatarInterface $avatar): array {
    if ($this->currentUser->isAnonymous()) {
      return [];
    }
    $roles = $this->currentUser->getRoles();
    $handler = $this->entityTypeManager->getAccessControlHandler('node');
    $available = [];
    foreach ($this->definitions($avatar) as $id => $action) {
      if ($action['roles'] && !array_intersect($action['roles'], $roles)) {
        continue;
      }
      if (!$this->entityTypeManager->getStorage('node_type')->load($action['bundle'])) {
        continue;
      }
      if ($action['operation'] === 'create' && !$handler->createAccess($action['bundle'], $this->currentUser)) {
        continue;
      }
      $available[$id] = $action;
    }
    return $available;
  }

  /**
   * Describes an action for the AI: its fields and what they hold.
   */
  public function describe(array $action): string {
    $definitions = $this->entityFieldManager->getFieldDefinitions('node', $action['bundle']);
    $lines = [];
    foreach ($this->fieldNames($action) as $name) {
      if (!isset($definitions[$name])) {
        continue;
      }
      $definition = $definitions[$name];
      $bits = [$definition->getType()];
      if ($definition->isRequired()) {
        $bits[] = 'required';
      }
      $allowed = $definition->getSetting('allowed_values');
      if (is_array($allowed) && $allowed) {
        $bits[] = 'one of: ' . implode(', ', array_keys($allowed));
      }
      if ($definition->getType() === 'entity_reference') {
        $bits[] = 'the id or the exact name of a ' . $definition->getSetting('target_type');
      }
      if (in_array($definition->getType(), ['datetime', 'daterange'], TRUE)) {
        $bits[] = 'YYYY-MM-DD or YYYY-MM-DDTHH:MM:SS';
      }
      $lines[] = sprintf('  - %s (%s): %s', $name, (string) $definition->getLabel(), implode(', ', $bits));
    }
    $what = $action['operation'] === 'update' ? 'changes an item (give its id)' : 'adds a new item';
    return sprintf("- %s: %s; %s of type %s. Fields:\n%s", $action['id'], $action['label'], $what, $action['bundle'], implode("\n", $lines));
  }

  /**
   * Proposes an action: checks it and keeps it until the person says yes.
   *
   * @return array{token: string, summary: string}
   *   The token that confirms it, and what it will do, in one sentence.
   *
   * @throws \InvalidArgumentException
   *   With a message for the AI when the action cannot be done.
   */
  public function propose(AvatarInterface $avatar, string $id, array $values, ?int $item = NULL): array {
    $available = $this->available($avatar);
    if (!isset($available[$id])) {
      throw new \InvalidArgumentException('This person may not do that here. Tell them which actions they can do.');
    }
    $action = $available[$id];
    $node = $this->build($action, $values, $item);
    $summary = $this->summary($action, $node);
    $token = bin2hex(random_bytes(16));
    $store = $this->tempStoreFactory->get('ai_avatar_actions');
    $store->set($token, [
      'avatar' => $avatar->id(),
      'action' => $id,
      'values' => $values,
      'item' => $item,
      'time' => $this->time->getRequestTime(),
      'summary' => $summary,
    ]);
    $store->set('last:' . $avatar->id(), $token);
    return ['token' => $token, 'summary' => $summary];
  }

  /**
   * Does a proposed action after the person said yes.
   *
   * @param \Drupal\avatar\Entity\AvatarInterface $avatar
   *   The avatar the person talks with.
   * @param string $token
   *   The token of the proposal, or empty for the person's last one with
   *   this avatar.
   *
   * @throws \InvalidArgumentException
   *   With a message for the person when nothing waits or it may not be done.
   */
  public function confirm(AvatarInterface $avatar, string $token = ''): NodeInterface {
    [$token, $pending] = $this->pending($avatar, $token);
    $available = $this->available($avatar);
    if (!isset($available[$pending['action']])) {
      throw new \InvalidArgumentException('That may not be done any more.');
    }
    $node = $this->build($available[$pending['action']], $pending['values'], $pending['item']);
    $node->save();
    $this->forget($avatar, $token);
    return $node;
  }

  /**
   * Forgets a proposed action the person said no to.
   */
  public function cancel(AvatarInterface $avatar, string $token = ''): string {
    try {
      [$token, $pending] = $this->pending($avatar, $token);
    }
    catch (\InvalidArgumentException) {
      return '';
    }
    $this->forget($avatar, $token);
    return $pending['summary'];
  }

  /**
   * Returns the person's own items of an action's type, newest first.
   *
   * @return \Drupal\node\NodeInterface[]
   *   At most $limit items the person may view.
   */
  public function mine(AvatarInterface $avatar, string $id, int $limit = 10): array {
    $available = $this->available($avatar);
    if (!isset($available[$id])) {
      return [];
    }
    $action = $available[$id];
    $query = $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $action['bundle'])
      ->sort('changed', 'DESC')
      ->range(0, $limit);
    $definitions = $this->entityFieldManager->getFieldDefinitions('node', $action['bundle']);
    if ($action['user_field'] !== '' && isset($definitions[$action['user_field']])) {
      $query->condition($action['user_field'], $this->currentUser->id());
    }
    else {
      $query->condition('uid', $this->currentUser->id());
    }
    return $this->entityTypeManager->getStorage('node')->loadMultiple($query->execute());
  }

  /**
   * Builds the node an action writes, without saving it.
   *
   * @throws \InvalidArgumentException
   *   When an item may not be changed, or a value is wrong.
   */
  protected function build(array $action, array $values, ?int $item): NodeInterface {
    $storage = $this->entityTypeManager->getStorage('node');
    if ($action['operation'] === 'update') {
      $node = $item ? $storage->load($item) : NULL;
      if (!$node instanceof NodeInterface || $node->bundle() !== $action['bundle'] || !$node->access('update', $this->currentUser)) {
        throw new \InvalidArgumentException('That item cannot be changed by this person. Find the right item first.');
      }
    }
    else {
      /** @var \Drupal\node\NodeInterface $node */
      $node = $storage->create(['type' => $action['bundle'], 'uid' => $this->currentUser->id()]);
      $definitions = $this->entityFieldManager->getFieldDefinitions('node', $action['bundle']);
      if ($action['user_field'] !== '' && isset($definitions[$action['user_field']])) {
        $node->set($action['user_field'], $this->currentUser->id());
      }
    }
    $allowed = $this->fieldNames($action);
    $definitions = $this->entityFieldManager->getFieldDefinitions('node', $action['bundle']);
    foreach ($values as $name => $value) {
      if (!in_array($name, $allowed, TRUE) || !isset($definitions[$name])) {
        throw new \InvalidArgumentException(sprintf('The field %s cannot be set by this action.', $name));
      }
      if ($definitions[$name]->getType() === 'entity_reference' && is_string($value) && !ctype_digit($value)) {
        $value = $this->reference($definitions[$name], $value);
      }
      if (!$node->get($name)->access('edit', $this->currentUser)) {
        throw new \InvalidArgumentException(sprintf('This person may not set %s.', $name));
      }
      $node->set($name, $value);
    }
    if ($node->isNew() && $node->getTitle() === NULL) {
      $node->setTitle($action['label'] . ' ' . date('Y-m-d H:i', $this->time->getRequestTime()));
    }
    $problems = [];
    foreach ($node->validate() as $violation) {
      $field = strtok((string) $violation->getPropertyPath(), '.');
      if (in_array($field, [...$allowed, 'title'], TRUE)) {
        $problems[] = $field . ': ' . strip_tags((string) $violation->getMessage());
      }
    }
    if ($problems) {
      throw new \InvalidArgumentException('Not yet: ' . implode('; ', $problems));
    }
    return $node;
  }

  /**
   * Finds an entity by its exact name for a reference field.
   */
  protected function reference(object $definition, string $name): int {
    $type = $definition->getSetting('target_type');
    $entity_type = $this->entityTypeManager->getDefinition($type);
    $label = $entity_type->getKey('label');
    if (!$label) {
      throw new \InvalidArgumentException(sprintf('Give the id of the %s.', $type));
    }
    $query = $this->entityTypeManager->getStorage($type)->getQuery()
      ->accessCheck(TRUE)
      ->condition($label, $name)
      ->range(0, 1);
    $bundles = $definition->getSetting('handler_settings')['target_bundles'] ?? [];
    if ($bundles && $entity_type->getKey('bundle')) {
      $query->condition($entity_type->getKey('bundle'), array_values($bundles), 'IN');
    }
    $ids = $query->execute();
    if (!$ids) {
      throw new \InvalidArgumentException(sprintf('No %s is called "%s". Look it up first.', $type, $name));
    }
    return (int) reset($ids);
  }

  /**
   * One sentence on what an action will do.
   */
  protected function summary(array $action, NodeInterface $node): string {
    $bits = [];
    foreach ($this->fieldNames($action) as $name) {
      if ($name === 'title' || !$node->hasField($name) || $node->get($name)->isEmpty()) {
        continue;
      }
      $field = $node->get($name);
      $value = $field->entity ? $field->entity->label() : $field->getString();
      $bits[] = $field->getFieldDefinition()->getLabel() . ': ' . mb_substr((string) $value, 0, 60);
    }
    $title = (string) $node->getTitle();
    return trim($action['label'] . ': ' . $title . ($bits ? ' (' . implode(', ', $bits) . ')' : ''));
  }

  /**
   * The fields an action may set: its own, and the title.
   */
  protected function fieldNames(array $action): array {
    return array_values(array_unique(['title', ...$action['fields']]));
  }

  /**
   * Returns the pending proposal: [token, values].
   */
  protected function pending(AvatarInterface $avatar, string $token): array {
    $store = $this->tempStoreFactory->get('ai_avatar_actions');
    if ($token === '') {
      $token = (string) $store->get('last:' . $avatar->id());
    }
    $pending = $token !== '' ? $store->get($token) : NULL;
    if (!is_array($pending) || $pending['avatar'] !== $avatar->id()) {
      throw new \InvalidArgumentException('Nothing is waiting for a yes.');
    }
    if ($this->time->getRequestTime() - $pending['time'] > self::EXPIRE) {
      $this->forget($avatar, $token);
      throw new \InvalidArgumentException('That waited too long. Ask again.');
    }
    return [$token, $pending];
  }

  /**
   * Forgets a proposal.
   */
  protected function forget(AvatarInterface $avatar, string $token): void {
    $store = $this->tempStoreFactory->get('ai_avatar_actions');
    $store->delete($token);
    if ($store->get('last:' . $avatar->id()) === $token) {
      $store->delete('last:' . $avatar->id());
    }
  }

}
