<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Finds the content of the site the talking avatar may read.
 */
#[FunctionCall(
  id: 'ai_avatar:lookup',
  function_name: 'avatar_lookup',
  name: 'Avatar: look something up',
  description: 'Finds the content of this site you may read, such as homework, materials, policies or answers, with some words in its title or text. Returns each item with its title, type, id and the start of its text.',
  group: 'avatar',
  context_definitions: [
    'words' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Words'),
      description: new TranslatableMarkup('One or a few words to look for; leave it empty for the newest items.'),
      required: FALSE,
    ),
  ],
)]
final class Lookup extends AvatarToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $found = $this->knowledge->search($turn->avatar, (string) ($this->getContextValue('words') ?? ''), 5);
    if (!$found) {
      $this->setOutput('Nothing found.');
      return;
    }
    $lines = [];
    foreach ($found as $item) {
      $lines[] = sprintf('- %s (%s, id %d): %s', $item['title'], $item['type'], $item['id'], str_replace("\n", ' ', $item['summary']));
    }
    $this->setOutput("Found:\n" . implode("\n", $lines));
  }

}
