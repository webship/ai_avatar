<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Lists the person's own items of an action's type.
 */
#[FunctionCall(
  id: 'ai_avatar:mine',
  function_name: 'avatar_mine',
  name: 'Avatar: my items',
  description: 'Lists the newest items of the person talking for one action from avatar_actions, such as their bookings, tickets or appointments, with their ids.',
  group: 'avatar',
  context_definitions: [
    'action' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Action'),
      description: new TranslatableMarkup('The id of the action, from avatar_actions.'),
      required: TRUE,
    ),
  ],
)]
final class Mine extends ActionToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $items = $this->actions->mine($turn->avatar, (string) $this->getContextValue('action'));
    if (!$items) {
      $this->setOutput('The person has none.');
      return;
    }
    $lines = [];
    foreach ($items as $node) {
      $lines[] = sprintf('- %s (id %d, %s)', $node->label(), $node->id(), date('Y-m-d', (int) $node->getChangedTime()));
    }
    $this->setOutput("Their items:\n" . implode("\n", $lines));
  }

}
