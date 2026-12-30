<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Finds a person by name, or adds them when the person talking may.
 */
#[FunctionCall(
  id: 'ai_avatar:who',
  function_name: 'avatar_who',
  name: 'Avatar: meet someone',
  description: 'When someone new introduces themselves or is introduced: finds them among the people you know, or adds them if the person talking is allowed to add people.',
  group: 'avatar',
  context_definitions: [
    'name' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Name'),
      required: TRUE,
    ),
    'relation' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Relation or role'),
      description: new TranslatableMarkup('Such as mother, son, teacher.'),
      required: FALSE,
    ),
    'age' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Age'),
      required: FALSE,
    ),
  ],
)]
final class Who extends AvatarToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $name = trim((string) $this->getContextValue('name'));
    $known = $this->people->find($turn->avatar, $name);
    if ($known) {
      $this->setOutput(sprintf('You already know %s.', $this->line($this->people->describe($turn->avatar, $known, 0))));
      return;
    }
    $added = $this->people->add($turn->avatar, $name, [
      'relation' => (string) ($this->getContextValue('relation') ?? ''),
      'age' => $this->getContextValue('age'),
    ]);
    $this->setOutput($added
      ? sprintf('Added %s to the people you know.', $added->label())
      : sprintf('You may not add people here: ask a parent or teacher to add %s.', $name));
  }

}
