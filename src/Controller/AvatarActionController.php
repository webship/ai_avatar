<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Controller;

use Drupal\ai_avatar\AvatarActions;
use Drupal\avatar\Entity\AvatarInterface;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The Yes and No of the card an avatar shows before it acts.
 */
final class AvatarActionController extends ControllerBase {

  public function __construct(
    protected AvatarActions $actions,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ai_avatar.actions'));
  }

  /**
   * Does the proposed action, or forgets it.
   */
  public function answer(AvatarInterface $avatar, string $token, string $answer): JsonResponse {
    if ($answer !== 'yes') {
      $this->actions->cancel($avatar, $token);
      return new JsonResponse(['text' => (string) $this->t('All right, I will not do it.'), 'gesture' => 'nod']);
    }
    try {
      $node = $this->actions->confirm($avatar, $token);
    }
    catch (\InvalidArgumentException $e) {
      return new JsonResponse(['text' => $e->getMessage(), 'gesture' => 'shrug'], 409);
    }
    return new JsonResponse([
      'text' => (string) $this->t('Done: @label.', ['@label' => $node->label()]),
      'gesture' => 'thumbsup',
      'url' => $node->access('view') ? $node->toUrl()->toString() : '',
    ]);
  }

}
