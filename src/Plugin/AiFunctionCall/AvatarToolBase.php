<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\ai_avatar\AvatarContext;
use Drupal\avatar\AvatarKnowledge;
use Drupal\avatar\AvatarPeople;
use Drupal\avatar\AvatarTurn;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * A base for the avatar tools: they work for the avatar that is talking.
 */
abstract class AvatarToolBase extends FunctionCallBase implements ExecutableFunctionCallInterface {

  /**
   * The turn context.
   */
  protected AvatarContext $avatarContext;

  /**
   * The people service.
   */
  protected AvatarPeople $people;

  /**
   * The content the avatar may look up and read.
   */
  protected AvatarKnowledge $knowledge;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FunctionCallInterface|static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->avatarContext = $container->get('ai_avatar.context');
    $instance->people = $container->get('avatar.people');
    $instance->knowledge = $container->get('avatar.knowledge');
    return $instance;
  }

  /**
   * Returns the turn being answered, or NULL outside an avatar conversation.
   */
  protected function turn(): ?AvatarTurn {
    return $this->avatarContext->get();
  }

  /**
   * One line about a person.
   */
  protected function line(array $person): string {
    $bits = array_filter([
      $person['relation'] !== '' ? $person['relation'] : NULL,
      $person['age'] !== NULL ? $person['age'] . ' years old' : NULL,
    ]);
    return $person['name'] . ($bits ? ' (' . implode(', ', $bits) . ')' : '');
  }

}
