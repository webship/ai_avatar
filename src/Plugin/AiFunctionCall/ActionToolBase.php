<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\ai_avatar\AvatarActions;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * A base for the tools that act for the signed-in person.
 */
abstract class ActionToolBase extends AvatarToolBase {

  /**
   * The actions service.
   */
  protected AvatarActions $actions;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FunctionCallInterface|static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->actions = $container->get('ai_avatar.actions');
    return $instance;
  }

}
