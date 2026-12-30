<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;

/**
 * Lists what the talking avatar may do for the person.
 */
#[FunctionCall(
  id: 'ai_avatar:actions',
  function_name: 'avatar_actions',
  name: 'Avatar: what I can do for you',
  description: 'Lists what you may do for the person talking here, such as booking, adding or changing an item, with the fields each one needs. Call it before you propose an action.',
  group: 'avatar',
)]
final class Actions extends ActionToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $available = $this->actions->available($turn->avatar);
    if (!$available) {
      $this->setOutput('You cannot do anything for this person here; you can only answer.');
      return;
    }
    $lines = array_map(fn (array $action) => $this->actions->describe($action), $available);
    $this->setOutput("You can do these for the person:\n" . implode("\n", $lines));
  }

}
