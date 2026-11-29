<?php

declare(strict_types=1);

namespace Drupal\ai_avatar;

use Drupal\block\BlockInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * What a chat panel offers people: starters, topics and quick replies.
 *
 * Kept on the DeepChat block as third-party settings of this module, so
 * every Drupal AI chatbot can have them, an avatar's or an AI Assistant's.
 */
final class ChatPanel {

  /**
   * At most this many starters.
   */
  public const MAX_STARTERS = 8;

  /**
   * At most this many quick replies.
   */
  public const MAX_QUICK_REPLIES = 8;

  /**
   * At most this many topics.
   */
  public const MAX_TOPICS = 12;

  /**
   * Constructs the chat panel helper.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Turns the lines of a text area into a clean list.
   *
   * @param string $text
   *   One item a line.
   * @param int $max
   *   At most this many items.
   * @param int $length
   *   At most this many characters each.
   *
   * @return string[]
   *   The items, trimmed, without empty lines or repeats.
   */
  public static function lines(string $text, int $max, int $length): array {
    $items = [];
    foreach (preg_split('/\R/', $text) ?: [] as $line) {
      $line = mb_substr(trim(preg_replace('/\s+/', ' ', $line) ?? ''), 0, $length);
      if ($line !== '' && !in_array($line, $items, TRUE)) {
        $items[] = $line;
      }
    }
    return array_slice($items, 0, $max);
  }

  /**
   * Returns the panel's settings for the page.
   *
   * @param \Drupal\block\BlockInterface $block
   *   The DeepChat block.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects what the settings depend on.
   *
   * @return array
   *   "starters", "quickReplies" and "topics", each a list of strings.
   */
  public function settings(BlockInterface $block, CacheableMetadata $cache): array {
    $settings = $block->getThirdPartySettings('ai_avatar');
    $vocabulary = (string) ($settings['topics'] ?? '');
    return [
      'starters' => array_values(array_slice($settings['starters'] ?? [], 0, self::MAX_STARTERS)),
      'quickReplies' => array_values(array_slice($settings['quick_replies'] ?? [], 0, self::MAX_QUICK_REPLIES)),
      'topics' => $vocabulary !== '' ? $this->topics($vocabulary, $cache) : [],
    ];
  }

  /**
   * Returns the topics of a vocabulary: its top terms the person may see.
   *
   * @param string $vocabulary
   *   The vocabulary ID.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects what the topics depend on.
   *
   * @return string[]
   *   Term names, in the vocabulary's order and the page's language.
   */
  public function topics(string $vocabulary, CacheableMetadata $cache): array {
    if (!$this->moduleHandler->moduleExists('taxonomy')) {
      return [];
    }
    $cache->addCacheTags(['taxonomy_term_list:' . $vocabulary]);
    $cache->addCacheContexts(['languages:language_content', 'user.permissions']);
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('vid', $vocabulary)
      ->condition('status', 1)
      ->condition('parent', 0)
      ->sort('weight')
      ->sort('name')
      ->range(0, self::MAX_TOPICS)
      ->execute();
    $names = [];
    foreach ($storage->loadMultiple($ids) as $term) {
      $term = $this->entityRepository->getTranslationFromContext($term);
      $access = $term->access('view', NULL, TRUE);
      $cache->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $names[] = $term->label();
      }
    }
    return $names;
  }

  /**
   * Returns the vocabularies a block can take its topics from.
   *
   * @return array<string, string>
   *   Labels keyed by vocabulary ID.
   */
  public function vocabularyOptions(): array {
    if (!$this->moduleHandler->moduleExists('taxonomy')) {
      return [];
    }
    $options = [];
    foreach ($this->entityTypeManager->getStorage('taxonomy_vocabulary')->loadMultiple() as $id => $vocabulary) {
      $options[$id] = $vocabulary->label();
    }
    asort($options);
    return $options;
  }

}
