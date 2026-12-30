<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Tells the talking avatar about one person, with what it remembers.
 */
#[FunctionCall(
  id: 'ai_avatar:person',
  function_name: 'avatar_person',
  name: 'Avatar: about a person',
  description: 'Tells you about one person you know: how they are related or their role, their age, about them, and what you remember about them.',
  group: 'avatar',
  context_definitions: [
    'name' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Name'),
      description: new TranslatableMarkup('Their name, or their first name.'),
      required: TRUE,
    ),
  ],
)]
final class Person extends AvatarToolBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $turn = $this->turn();
    if (!$turn) {
      $this->setOutput('No avatar is talking right now.');
      return;
    }
    $name = (string) $this->getContextValue('name');
    $person = $this->people->find($turn->avatar, $name);
    if (!$person) {
      $this->setOutput(sprintf('You do not know anyone called %s.', $name));
      return;
    }
    $about = $this->people->describe($turn->avatar, $person, 20);
    $text = $this->line($about) . '.';
    if ($about['about'] !== '') {
      $text .= ' About them: ' . $about['about'];
    }
    $text .= $about['memories'] ? "\nYou remember:\n- " . implode("\n- ", $about['memories']) : "\nYou remember nothing about them yet.";
    $this->setOutput($text);
  }

}
