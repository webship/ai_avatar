<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Controller;

use Drupal\ai_avatar\AvatarChoices;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Keeps how a person likes the chat and its avatar, on their account.
 */
final class AvatarChoicesController extends ControllerBase {

  public function __construct(
    private readonly AvatarChoices $choices,
  ) {}

  /**
   * Keeps the choices sent as JSON: {"choices": {"view.<block>": "float"}}.
   *
   * DELETE forgets them all.
   */
  public function save(Request $request): JsonResponse {
    if ($request->getMethod() === 'DELETE') {
      $this->choices->forget((int) $this->currentUser()->id());
      $response = new JsonResponse(['choices' => (object) []]);
      $response->setPrivate();
      $response->headers->addCacheControlDirective('no-store');
      return $response;
    }
    $content = (string) $request->getContent();
    $data = json_decode($content, TRUE);
    if (strlen($content) > 4000 || !is_array($data) || !is_array($data['choices'] ?? NULL)) {
      return new JsonResponse(['error' => 'The request could not be read.'], 400);
    }
    $all = $this->choices->set((int) $this->currentUser()->id(), $data['choices']);
    $response = new JsonResponse(['choices' => (object) $all]);
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');
    return $response;
  }

}
