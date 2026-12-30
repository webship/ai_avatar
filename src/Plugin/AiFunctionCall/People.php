<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;

/**
 * Lists the people the talking avatar knows.
 */
#[FunctionCall(
  id: 'ai_avatar:people',
  function_name: 'avatar_people',
  name: 'Avatar: the people it knows',
  description: 'Lists the people the talking avatar knows, with how they are related or their role, and their age.',
  group: 'avatar',
)]
final class People extends AvatarToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $lines = [];
    foreach ($this->people->list($turn->avatar, 100) as $person) {
      $lines[] = '- ' . $this->line($this->people->describe($turn->avatar, $person, 0));
    }
    $this->setOutput($lines ? implode("\n", $lines) : 'You do not know anyone yet.');
  }

}
