<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Reads one item of the site the talking avatar may read.
 */
#[FunctionCall(
  id: 'ai_avatar:read',
  function_name: 'avatar_read',
  name: 'Avatar: read an item',
  description: 'Reads one item you found with avatar_lookup, by its id, as people see it on its page.',
  group: 'avatar',
  context_definitions: [
    'id' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Id'),
      description: new TranslatableMarkup('The id avatar_lookup gave.'),
      required: TRUE,
    ),
  ],
)]
final class Read extends AvatarToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $item = $this->knowledge->read($turn->avatar, (int) $this->getContextValue('id'));
    if (!$item) {
      $this->setOutput('You may not read that, or it is not there.');
      return;
    }
    $this->setOutput(sprintf("%s (%s)\n%s", $item['title'], $item['type'], $item['text']));
  }

}
