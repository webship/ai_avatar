<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Hook;

use Drupal\avatar\AvatarBuilder;
use Drupal\avatar\Entity\AvatarInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Puts the avatar above a Drupal AI chatbot that talks through it.
 */
final class AiAvatarHooks {

  use StringTranslationTrait;

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AvatarBuilder $builder,
    private readonly ThemeManagerInterface $themeManager,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter() for the block form.
   *
   * Offers a DeepChat block a placement that keeps it in its region, always
   * open, as a sidebar of the page.
   */
  #[Hook('form_block_form_alter')]
  public function blockFormAlter(array &$form, FormStateInterface $form_state): void {
    $block = $form_state->getFormObject()->getEntity();
    if ($block->getPluginId() === 'ai_deepchat_block' && isset($form['settings']['styling']['placement'])) {
      $form['settings']['styling']['placement']['#options']['sidebar'] = $this->t('In its region, always open (for a sidebar)');
      $form['settings']['styling']['placement']['#options']['left'] = $this->t('Docked on the left of the page, always open');
    }
  }

  /**
   * Implements hook_page_attachments().
   *
   * The DeepChat block is personal, so BigPipe streams it after the page's
   * head: the avatar's import map is attached to the page instead, when a
   * visible DeepChat block of the active theme talks through an avatar.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $cache = new CacheableMetadata();
    $cache->addCacheTags(['config:block_list']);
    $blocks = $this->entityTypeManager->getStorage('block')->loadByProperties([
      'theme' => $this->themeManager->getActiveTheme()->getName(),
      'plugin' => 'ai_deepchat_block',
      'status' => TRUE,
    ]);
    foreach ($blocks as $block) {
      $settings = $block->get('settings');
      if (($settings['chat_processor_plugin'] ?? '') !== 'ai_avatar') {
        continue;
      }
      $access = $block->access('view', NULL, TRUE);
      $cache->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $this->builder->attachImportMap($attachments);
        break;
      }
    }
    $cache->merge(CacheableMetadata::createFromRenderArray($attachments))->applyTo($attachments);
  }

  /**
   * Implements hook_block_view_BASE_BLOCK_ID_alter() for the DeepChat block.
   *
   * A DeepChat block whose chat processor is the avatar gets the avatar's
   * settings and import map, the chatbot script that draws the avatar above
   * the chat, and a data attribute the script finds it by.
   */
  #[Hook('block_view_ai_deepchat_block_alter')]
  public function deepChatBlockViewAlter(array &$build, BlockPluginInterface $block): void {
    $configuration = $block->getConfiguration();
    if (in_array($configuration['placement'] ?? '', ['sidebar', 'left'], TRUE)) {
      $build['#attached']['library'][] = 'ai_avatar/chatbot_inline';
    }
    if (($configuration['chat_processor_plugin'] ?? '') !== 'ai_avatar') {
      return;
    }
    $id = (string) ($configuration['plugin_configuration']['avatar'] ?? '');
    $avatar = $id !== '' ? $this->entityTypeManager->getStorage('avatar')->load($id) : NULL;
    if (!$avatar instanceof AvatarInterface) {
      return;
    }
    $cache = CacheableMetadata::createFromRenderArray($build);
    $access = $avatar->access('view', NULL, TRUE);
    $cache->addCacheableDependency($access);
    if ($access->isAllowed()) {
      // The avatar's settings and import map, as its own block has them,
      // without its chat box: the chatbot is the conversation.
      $avatar_build = $this->builder->build($avatar, ['height' => 240]);
      $attached = $avatar_build['#attached'];
      $attached['library'] = ['ai_avatar/chatbot'];
      // The import map goes to the page's head: see pageAttachments().
      unset($attached['import_maps'], $attached['html_head']);
      $build['#attached'] = array_merge_recursive($build['#attached'] ?? [], $attached);
      $build['#attributes']['data-ai-avatar'] = $avatar->id();
      $build['#attributes']['class'][] = 'ai-avatar-chatbot';
      $cache = $cache->merge(CacheableMetadata::createFromRenderArray($avatar_build));
    }
    $cache->applyTo($build);
  }

}
