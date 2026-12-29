<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\user\UserDataInterface;

/**
 * How a person likes the chat and its avatar, kept on their account.
 *
 * The view of a chat panel (a sidebar, wide, floating or hidden), on a wide
 * and on a narrow screen, and whether the avatar flies free on the page or
 * stays docked in the chat. Kept in the user data of the account, so the
 * choice follows the person to every device and goes when the account goes;
 * the browser keeps a copy too.
 */
final class AvatarChoices {

  /**
   * The most choices one account keeps.
   */
  public const MAX = 50;

  /**
   * The values each kind of choice may take.
   */
  public const VALUES = [
    'view' => ['sidebar', 'wide', 'float', 'closed'],
    'narrow' => ['sidebar', 'wide', 'float', 'closed'],
    'free' => ['yes', 'no'],
  ];

  public function __construct(
    private readonly UserDataInterface $userData,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * The cache tag of a person's choices: pages showing them carry it.
   */
  public static function cacheTag(int $uid): string {
    return 'ai_avatar_choices:' . $uid;
  }

  /**
   * Returns a person's choices, by key ("view.<block>", "free.<avatar>").
   *
   * @return array<string, string>
   *   The choices.
   */
  public function get(int $uid): array {
    if ($uid < 1) {
      return [];
    }
    $choices = $this->userData->get('ai_avatar', $uid, 'choices');
    return is_array($choices) ? $this->clean($choices) : [];
  }

  /**
   * Keeps some of a person's choices, with the ones they made before.
   *
   * @param int $uid
   *   The account.
   * @param array $choices
   *   The choices, by key.
   *
   * @return array<string, string>
   *   All their choices, as kept.
   */
  public function set(int $uid, array $choices): array {
    $all = $this->clean($this->clean($choices) + $this->get($uid));
    $this->userData->set('ai_avatar', $uid, 'choices', $all);
    $this->cacheTagsInvalidator->invalidateTags([self::cacheTag($uid)]);
    return $all;
  }

  /**
   * Forgets a person's choices: the defaults come back.
   */
  public function forget(int $uid): void {
    $this->userData->delete('ai_avatar', $uid, 'choices');
    $this->cacheTagsInvalidator->invalidateTags([self::cacheTag($uid)]);
  }

  /**
   * Keeps only known choices, with known values, and not too many.
   *
   * @return array<string, string>
   *   The choices.
   */
  public function clean(array $choices): array {
    $clean = [];
    foreach ($choices as $key => $value) {
      if (!is_string($value) || !preg_match('/^(view|narrow|free)\.[a-z0-9_]{1,64}$/', (string) $key)) {
        continue;
      }
      [$kind] = explode('.', (string) $key, 2);
      if (in_array($value, self::VALUES[$kind], TRUE)) {
        $clean[(string) $key] = $value;
      }
    }
    return array_slice($clean, 0, self::MAX, TRUE);
  }

  /**
   * The settings the chat scripts read.
   *
   * The person's choices and where to send new ones, for a signed-in person
   * who may talk to avatars.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects what the settings depend on.
   *
   * @return array
   *   "url", "tokenUrl" and "values", or nothing.
   */
  public function settings(CacheableMetadata $cache): array {
    $cache->addCacheContexts(['user.permissions']);
    if (!$this->currentUser->isAuthenticated() || !$this->currentUser->hasPermission('talk to avatars')) {
      return [];
    }
    $uid = (int) $this->currentUser->id();
    $cache->addCacheContexts(['user']);
    $cache->addCacheTags([self::cacheTag($uid)]);
    $url = Url::fromRoute('ai_avatar.choices')->toString(TRUE);
    $token = Url::fromRoute('system.csrftoken')->toString(TRUE);
    $cache->addCacheableDependency($url)->addCacheableDependency($token);
    return [
      'url' => $url->getGeneratedUrl(),
      'tokenUrl' => $token->getGeneratedUrl(),
      'values' => (object) $this->get($uid),
    ];
  }

}
