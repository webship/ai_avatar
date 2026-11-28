<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AiFunctionGroup;

use Drupal\ai\Attribute\FunctionGroup;
use Drupal\ai\Service\FunctionCalling\FunctionGroupInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The avatar tools: the people an avatar knows and what it remembers.
 */
#[FunctionGroup(
  id: 'avatar',
  group_name: new TranslatableMarkup('Avatar'),
  description: new TranslatableMarkup('The people the talking avatar knows, and the notes it keeps about them. They work during an avatar conversation.'),
)]
final class AvatarTools implements FunctionGroupInterface {
}
