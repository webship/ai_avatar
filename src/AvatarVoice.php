<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\OperationType\TextToSpeech\TextToSpeechInput;
use Drupal\avatar\Entity\AvatarInterface;
use Drupal\Core\Cache\CacheBackendInterface;

/**
 * An avatar's Drupal AI voice: text to speech with a provider of Drupal AI.
 *
 * The voice is the avatar's "ai_avatar" third-party setting "speech": the
 * provider and model ("provider__model") and the provider's voice (for
 * ElevenLabs, "Name :: voice ID"). What the avatar says goes to the provider.
 */
final class AvatarVoice {

  /**
   * The longest text spoken at once, in characters.
   */
  public const MAX_TEXT = 1200;

  /**
   * How long a spoken sentence is kept, in seconds (a week).
   */
  public const CACHE_TIME = 604800;

  public function __construct(
    private readonly AiProviderPluginManager $providers,
    private readonly CacheBackendInterface $cache,
  ) {}

  /**
   * Returns the avatar's voice settings, or NULL when it has none.
   *
   * @return array{provider_model: string, voice: string}|null
   *   The provider and model, and the voice.
   */
  public function settings(AvatarInterface $avatar): ?array {
    $speech = (array) $avatar->getThirdPartySetting('ai_avatar', 'speech', []);
    $provider_model = trim((string) ($speech['provider_model'] ?? ''));
    if (!str_contains($provider_model, '__')) {
      return NULL;
    }
    return ['provider_model' => $provider_model, 'voice' => trim((string) ($speech['voice'] ?? ''))];
  }

  /**
   * The text to speech models of Drupal AI, for a select list.
   */
  public function modelOptions(): array {
    return $this->providers->getSimpleProviderModelOptions('text_to_speech', FALSE, TRUE);
  }

  /**
   * Speaks a text in the avatar's voice.
   *
   * @return array{binary: string, mime: string}|null
   *   The audio, or NULL when the avatar has no Drupal AI voice.
   */
  public function speak(AvatarInterface $avatar, string $text): ?array {
    $settings = $this->settings($avatar);
    $text = trim(mb_substr($text, 0, self::MAX_TEXT));
    if (!$settings || $text === '') {
      return NULL;
    }
    $cid = 'ai_avatar:speech:' . hash('sha256', $settings['provider_model'] . '|' . $settings['voice'] . '|' . $text);
    if ($cached = $this->cache->get($cid)) {
      return $cached->data;
    }
    [$provider_id, $model_id] = explode('__', $settings['provider_model'], 2);
    $provider = $this->providers->createInstance($provider_id);
    $configuration = ['model' => $model_id];
    if ($settings['voice'] !== '') {
      $configuration['voice'] = $settings['voice'];
    }
    $provider->setConfiguration($configuration + $provider->getConfiguration());
    $output = $provider->textToSpeech(new TextToSpeechInput($text), $model_id, ['ai_avatar', 'ai_avatar_speech']);
    $audio = $output->getNormalized()[0] ?? NULL;
    if (!$audio) {
      return NULL;
    }
    $data = ['binary' => $audio->getBinary(), 'mime' => $audio->getMimeType() ?: 'audio/mpeg'];
    $this->cache->set($cid, $data, time() + self::CACHE_TIME, ['config:avatar.avatar.' . $avatar->id()]);
    return $data;
  }

}
