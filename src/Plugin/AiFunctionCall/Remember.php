<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Keeps a short note about a person the talking avatar knows.
 */
#[FunctionCall(
  id: 'ai_avatar:remember',
  function_name: 'avatar_remember',
  name: 'Avatar: remember something about a person',
  description: 'Keeps a short note about a person you know, such as a birthday, a test or a favorite thing. Never for passwords, addresses, phone numbers, health or money details.',
  group: 'avatar',
  context_definitions: [
    'name' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Name'),
      description: new TranslatableMarkup('Who the note is about.'),
      required: TRUE,
    ),
    'note' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Note'),
      description: new TranslatableMarkup('What to remember, in one short sentence.'),
      required: TRUE,
    ),
  ],
)]
final class Remember extends AvatarToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    if (!$turn->avatar->getAbility('memories')) {
      $this->setOutput('You do not keep notes about people.');
      return;
    }
    $name = (string) $this->getContextValue('name');
    $person = $this->people->find($turn->avatar, $name);
    if (!$person) {
      $this->setOutput(sprintf('You do not know anyone called %s. Ask who they are first.', $name));
      return;
    }
    $memory = $this->people->remember($turn->avatar, $person, (string) $this->getContextValue('note'), 'avatar');
    if (!$memory) {
      $this->setOutput('There was nothing to remember.');
      return;
    }
    $this->setOutput($memory->isPublished()
      ? sprintf('Remembered about %s.', $person->label())
      : sprintf('Kept about %s; you will use it once a parent or teacher approves it.', $person->label()));
  }

}
