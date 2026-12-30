<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Does the action the person said yes to.
 */
#[FunctionCall(
  id: 'ai_avatar:confirm',
  function_name: 'avatar_confirm',
  name: 'Avatar: do it',
  description: 'Does the action you proposed, after the person clearly said yes to it. If they said no, call it with answer "no" to forget it.',
  group: 'avatar',
  context_definitions: [
    'answer' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Answer'),
      description: new TranslatableMarkup('"yes" or "no".'),
      required: TRUE,
    ),
  ],
)]
final class Confirm extends ActionToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    if (strtolower(trim((string) $this->getContextValue('answer'))) !== 'yes') {
      $summary = $this->actions->cancel($turn->avatar);
      $this->setOutput($summary !== '' ? 'Forgotten: ' . $summary . '.' : 'Nothing was waiting.');
      return;
    }
    try {
      $node = $this->actions->confirm($turn->avatar);
    }
    catch (\InvalidArgumentException $e) {
      $this->setOutput($e->getMessage());
      return;
    }
    $this->setOutput(sprintf('Done: "%s" (id %d) is saved. Tell the person it is done; offer to show it.', $node->label(), $node->id()));
  }

}
