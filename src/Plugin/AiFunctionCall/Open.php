<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows an item on the person's screen.
 */
#[FunctionCall(
  id: 'ai_avatar:open',
  function_name: 'avatar_open',
  name: 'Avatar: show an item',
  description: 'Opens an item the person may see on their screen, by its id, when they ask to see it.',
  group: 'avatar',
  context_definitions: [
    'item' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Item'),
      description: new TranslatableMarkup('The id of the item.'),
      required: TRUE,
    ),
  ],
)]
final class Open extends ActionToolBase {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FunctionCallInterface|static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $node = $this->entityTypeManager->getStorage('node')->load((int) $this->getContextValue('item'));
    if (!$node instanceof NodeInterface || !$node->access('view')) {
      $this->setOutput('That item cannot be shown.');
      return;
    }
    $this->avatarContext->cue('go', $node->toUrl()->toString());
    $this->setOutput(sprintf('"%s" is opening on their screen.', $node->label()));
  }

}
