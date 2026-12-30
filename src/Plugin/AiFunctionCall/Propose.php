<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Proposes an action and shows the person a Yes/No card.
 */
#[FunctionCall(
  id: 'ai_avatar:propose',
  function_name: 'avatar_propose',
  name: 'Avatar: propose an action',
  description: 'Gets an action from avatar_actions ready for the person, and shows them a Yes/No card. Nothing is done yet: tell them in one sentence what you will do and ask "Shall I?". Only when they say yes, call avatar_confirm.',
  group: 'avatar',
  context_definitions: [
    'action' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Action'),
      description: new TranslatableMarkup('The id of the action, from avatar_actions.'),
      required: TRUE,
    ),
    'values' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Values'),
      description: new TranslatableMarkup('A JSON object of the fields to set, such as {"title": "Training", "field_date": "2026-12-05T17:00:00"}.'),
      required: FALSE,
    ),
    'item' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Item'),
      description: new TranslatableMarkup('The id of the item to change, for an action that changes an item.'),
      required: FALSE,
    ),
  ],
)]
final class Propose extends ActionToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $values = json_decode((string) ($this->getContextValue('values') ?? '{}'), TRUE);
    if (!is_array($values)) {
      $this->setOutput('The values must be a JSON object.');
      return;
    }
    $item = $this->getContextValue('item');
    try {
      $proposal = $this->actions->propose($turn->avatar, (string) $this->getContextValue('action'), $values, $item ? (int) $item : NULL);
    }
    catch (\InvalidArgumentException $e) {
      $this->setOutput($e->getMessage());
      return;
    }
    $this->avatarContext->cue('confirm', $proposal['token'] . '|' . $proposal['summary']);
    $this->setOutput('Ready, waiting for a yes: ' . $proposal['summary'] . '. Ask the person "Shall I?" and do nothing until they say yes.');
  }

}
