<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Controller;

use Drupal\ai_avatar\AvatarVoice;
use Drupal\avatar\Entity\AvatarInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Speaks what an avatar says, in its Drupal AI voice.
 */
final class AvatarSpeechController extends ControllerBase {

  /**
   * How many sentences one person may have spoken in an hour.
   */
  public const FLOOD_LIMIT = 200;

  public function __construct(
    private readonly AvatarVoice $voice,
    private readonly FloodInterface $flood,
  ) {}

  /**
   * Returns the audio of a text, from the avatar's Drupal AI voice.
   */
  public function speech(AvatarInterface $avatar, Request $request): Response {
    $data = json_decode((string) $request->getContent(), TRUE);
    $text = is_array($data) ? (string) ($data['text'] ?? '') : '';
    if (trim($text) === '' || !$this->voice->settings($avatar)) {
      return new JsonResponse(['error' => 'No voice or no text.'], 400);
    }
    $identifier = 'uid:' . $this->currentUser()->id();
    if (!$this->flood->isAllowed('ai_avatar.speech', self::FLOOD_LIMIT, 3600, $identifier)) {
      return new JsonResponse(['error' => 'Too many sentences in an hour.'], 429);
    }
    $this->flood->register('ai_avatar.speech', 3600, $identifier);
    try {
      $audio = $this->voice->speak($avatar, $text);
    }
    catch (\Throwable $e) {
      $this->getLogger('ai_avatar')->error('The voice of avatar %avatar failed: @message', [
        '%avatar' => $avatar->id(),
        '@message' => $e->getMessage(),
      ]);
      $audio = NULL;
    }
    if (!$audio) {
      return new JsonResponse(['error' => 'The voice is not available.'], 503);
    }
    $response = new Response($audio['binary'], 200, ['Content-Type' => $audio['mime']]);
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');
    return $response;
  }

}
