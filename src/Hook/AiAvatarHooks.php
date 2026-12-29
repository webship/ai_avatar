<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Hook;

use Drupal\ai_avatar\AvatarChoices;
use Drupal\ai_avatar\AvatarVoice;
use Drupal\ai_avatar\ChatPanel;
use Drupal\avatar\AvatarBuilder;
use Drupal\avatar\Entity\AvatarInterface;
use Drupal\block\BlockInterface;
use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;

/**
 * Puts the avatar above a Drupal AI chatbot that talks through it.
 *
 * Also draws a chatbot in the "left" and "sidebar" placements as an
 * assistant panel, with the starters, topics and quick replies set on its
 * block, and offers every chatbot the "Avatar" style.
 */
final class AiAvatarHooks {

  use StringTranslationTrait;

  /**
   * The placements drawn as an assistant panel.
   */
  public const PANEL_PLACEMENTS = ['sidebar', 'left'];

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AvatarBuilder $builder,
    private readonly ThemeManagerInterface $themeManager,
    private readonly ChatPanel $chatPanel,
    private readonly AvatarVoice $voice,
    private readonly LibraryDiscoveryInterface $libraryDiscovery,
    private readonly AvatarChoices $choices,
  ) {}

  /**
   * Implements hook_module_preuninstall().
   *
   * Turns off the chatbot blocks that talk through an avatar before AI Avatar
   * goes: without its chat processor, the chatbot block would fail on every
   * page. They come back on by hand, with another processor or after AI
   * Avatar is installed again.
   */
  #[Hook('module_preuninstall')]
  public function modulePreuninstall(string $module): void {
    if ($module !== 'ai_avatar' || !$this->entityTypeManager->hasDefinition('block')) {
      return;
    }
    $blocks = $this->entityTypeManager->getStorage('block')->loadByProperties(['plugin' => 'ai_deepchat_block']);
    foreach ($blocks as $block) {
      if ($block instanceof BlockInterface && $block->status() && ($block->get('settings')['chat_processor_plugin'] ?? '') === 'ai_avatar') {
        $block->disable()->save();
      }
    }
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for the avatar form.
   *
   * A Drupal AI voice: a text to speech provider and model, and its voice.
   */
  #[Hook('form_avatar_form_alter')]
  public function avatarFormAlter(array &$form, FormStateInterface $form_state): void {
    $avatar = $form_state->getFormObject()->getEntity();
    if (!$avatar instanceof AvatarInterface) {
      return;
    }
    $speech = (array) $avatar->getThirdPartySetting('ai_avatar', 'speech', []);
    $form['ai_avatar_speech'] = [
      '#type' => 'details',
      '#title' => $this->t('Drupal AI voice'),
      '#description' => $this->t("Speak with a text to speech provider of Drupal AI, such as ElevenLabs, instead of the browser's voice. What the avatar says goes to the provider, under its own privacy terms. When the provider fails, the browser's voice speaks."),
      '#open' => !empty($speech['provider_model']),
      '#tree' => TRUE,
      '#weight' => 5,
      'provider_model' => [
        '#type' => 'select',
        '#title' => $this->t('Provider and model'),
        '#options' => $this->voice->modelOptions(),
        '#empty_option' => $this->t("- The browser's voice -"),
        '#default_value' => $speech['provider_model'] ?? '',
      ],
      'voice' => [
        '#type' => 'textfield',
        '#title' => $this->t('Voice'),
        '#description' => $this->t('The voice of the provider. For ElevenLabs: <code>Name :: voice ID</code>, such as <code>Rachel :: 21m00Tcm4TlvDq8ikWAM</code>.'),
        '#default_value' => $speech['voice'] ?? '',
        '#maxlength' => 255,
      ],
    ];
    $form['ai_avatar_view'] = [
      '#type' => 'radios',
      '#title' => $this->t('The chat opens with'),
      '#options' => [
        '2d' => $this->t('The picture (2D): light and quick'),
        '3d' => $this->t('The 3D avatar'),
      ],
      '#description' => $this->t('People switch between them with the 2D/3D button; their browser remembers the choice.'),
      '#default_value' => $avatar->getThirdPartySetting('ai_avatar', 'view', '2d') === '3d' ? '3d' : '2d',
      '#weight' => 4,
    ];
    $form['ai_avatar_free'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Start the avatar free on the page'),
      '#description' => $this->t('By default the avatar stays docked in the chat panel, out of the way of the page. Each person may let it fly over the page with its Fly button, and land it again; the choice is remembered. Ticked, it starts free until the person lands it. People who ask for reduced motion keep it docked.'),
      '#default_value' => (bool) $avatar->getThirdPartySetting('ai_avatar', 'free', FALSE),
      '#weight' => 4,
    ];
    $actions = (array) $avatar->getThirdPartySetting('ai_avatar', 'actions', []);
    $form['ai_avatar_actions'] = [
      '#type' => 'details',
      '#title' => $this->t('What the avatar does for people'),
      '#description' => $this->t('Actions the avatar may do for the signed-in person, such as booking or changing an item: always as that person, with their access, and only after they say yes. YAML: a list of items with <code>id</code>, <code>label</code>, <code>operation</code> (create or update), <code>bundle</code> (a content type), <code>roles</code>, <code>fields</code> and <code>user_field</code>.'),
      '#open' => (bool) $actions,
      '#tree' => TRUE,
      '#weight' => 6,
      'yaml' => [
        '#type' => 'textarea',
        '#title' => $this->t('Actions'),
        '#title_display' => 'invisible',
        '#rows' => 10,
        '#default_value' => $actions ? Yaml::encode(array_values($actions)) : '',
        '#element_validate' => [[self::class, 'validateActions']],
      ],
    ];
    $form['#entity_builders'][] = [self::class, 'speechEntityBuilder'];
  }

  /**
   * Checks the actions YAML: a list of actions on existing content types.
   */
  public static function validateActions(array $element, FormStateInterface $form_state): void {
    $yaml = trim((string) $element['#value']);
    if ($yaml === '') {
      return;
    }
    try {
      $actions = Yaml::decode($yaml);
    }
    catch (InvalidDataTypeException $e) {
      $form_state->setError($element, t('The actions are not valid YAML: @message', ['@message' => $e->getMessage()]));
      return;
    }
    if (!is_array($actions) || !array_is_list($actions)) {
      $form_state->setError($element, t('The actions must be a list.'));
      return;
    }
    foreach ($actions as $action) {
      if (!is_array($action) || empty($action['id']) || empty($action['bundle']) || !preg_match('/^[a-z0-9_]+$/', (string) $action['id'])) {
        $form_state->setError($element, t('Each action needs a machine name as id and a content type as bundle.'));
        return;
      }
      if (!\Drupal::entityTypeManager()->getStorage('node_type')->load($action['bundle'])) {
        $form_state->setError($element, t('There is no content type @bundle.', ['@bundle' => $action['bundle']]));
        return;
      }
      if (!in_array($action['operation'] ?? 'create', ['create', 'update'], TRUE)) {
        $form_state->setError($element, t('An action is either create or update.'));
        return;
      }
    }
  }

  /**
   * Entity builder: saves the Drupal AI voice as third-party settings.
   */
  public static function speechEntityBuilder(string $entity_type, AvatarInterface $avatar, array &$form, FormStateInterface $form_state): void {
    // The avatar is docked by default now: the old "keep it in the chat
    // panel" setting goes with the next save.
    $avatar->unsetThirdPartySetting('ai_avatar', 'boxed');
    if ($form_state->getValue('ai_avatar_free')) {
      $avatar->setThirdPartySetting('ai_avatar', 'free', TRUE);
    }
    else {
      $avatar->unsetThirdPartySetting('ai_avatar', 'free');
    }
    if ($form_state->getValue('ai_avatar_view') === '3d') {
      $avatar->setThirdPartySetting('ai_avatar', 'view', '3d');
    }
    else {
      $avatar->unsetThirdPartySetting('ai_avatar', 'view');
    }
    $yaml = trim((string) $form_state->getValue(['ai_avatar_actions', 'yaml'], ''));
    $actions = $yaml !== '' ? Yaml::decode($yaml) : [];
    if (is_array($actions) && $actions) {
      $avatar->setThirdPartySetting('ai_avatar', 'actions', array_map(static fn (array $action): array => [
        'id' => (string) $action['id'],
        'label' => (string) ($action['label'] ?? $action['id']),
        'operation' => (string) ($action['operation'] ?? 'create'),
        'bundle' => (string) $action['bundle'],
        'roles' => array_values(array_map('strval', (array) ($action['roles'] ?? []))),
        'fields' => array_values(array_map('strval', (array) ($action['fields'] ?? []))),
        'user_field' => (string) ($action['user_field'] ?? ''),
      ], $actions));
    }
    else {
      $avatar->unsetThirdPartySetting('ai_avatar', 'actions');
    }
    $values = (array) $form_state->getValue('ai_avatar_speech', []);
    $provider_model = trim((string) ($values['provider_model'] ?? ''));
    if ($provider_model === '') {
      $avatar->unsetThirdPartySetting('ai_avatar', 'speech');
      return;
    }
    $avatar->setThirdPartySetting('ai_avatar', 'speech', [
      'provider_model' => $provider_model,
      'voice' => trim((string) ($values['voice'] ?? '')),
    ]);
  }

  /**
   * Implements hook_ai_chatbot_style_modules_alter().
   *
   * Offers the "Avatar" style (deepchat_styles/avatar.yml) on every DeepChat
   * block.
   */
  #[Hook('ai_chatbot_style_modules_alter')]
  public function chatbotStyleModulesAlter(array &$modules): void {
    $modules[] = 'ai_avatar';
  }

  /**
   * Implements hook_theme().
   *
   * The AI Chatbot module suggests a template per placement: the two
   * placements of this module are drawn as a panel.
   */
  #[Hook('theme')]
  public function theme(): array {
    $panel = ['base hook' => 'ai_deepchat', 'template' => 'ai-deepchat--panel'];
    return [
      'ai_deepchat__left' => $panel,
      'ai_deepchat__sidebar' => $panel,
      'ai_deepchat__toolbar__avatar' => ['base hook' => 'ai_deepchat', 'template' => 'ai-deepchat--toolbar--avatar'],
    ];
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for ai_deepchat.
   *
   * An avatar's chat in the toolbar placement (the Assistant the toolbar's
   * bot icon opens) gets the toolbar template with the avatar's header and
   * dock. It runs after the AI Chatbot module's own suggestion, so it wins.
   */
  #[Hook('theme_suggestions_ai_deepchat_alter', order: Order::Last)]
  public function themeSuggestionsDeepChatAlter(array &$suggestions, array $variables): void {
    $settings = $variables['settings'] ?? [];
    if (self::isAvatarAssistant($settings)) {
      $suggestions[] = 'ai_deepchat__toolbar__avatar';
    }
  }

  /**
   * Whether a DeepChat block is an avatar's chat in the toolbar placement.
   */
  public static function isAvatarAssistant(array $settings): bool {
    return ($settings['placement'] ?? '') === 'toolbar'
      && ($settings['chat_processor_plugin'] ?? '') === 'ai_avatar'
      && !empty($settings['plugin_configuration']['avatar']);
  }

  /**
   * Implements hook_preprocess_HOOK() for ai_deepchat.
   *
   * The panel's header: the chatbot's name, and the avatar's picture (or the
   * block's bot image).
   */
  #[Hook('preprocess_ai_deepchat')]
  #[Hook('preprocess_ai_deepchat__toolbar__avatar')]
  public function preprocessDeepChat(array &$variables): void {
    $settings = $variables['settings'] ?? [];
    $placement = (string) ($settings['placement'] ?? '');
    if (!in_array($placement, self::PANEL_PLACEMENTS, TRUE) && !self::isAvatarAssistant($settings)) {
      return;
    }
    $variables['ai_avatar_title'] = (string) (($settings['bot_name'] ?? '') ?: ($settings['label'] ?? ''));
    $variables['ai_avatar_views'] = $placement === 'left';
    $variables['ai_avatar_picture'] = (string) ($settings['bot_image'] ?? '');
    // The chatbot's own icon would stand where the avatar's face goes.
    if (str_ends_with($variables['ai_avatar_picture'], '/assets/ai-icon-gradient.svg')) {
      $variables['ai_avatar_picture'] = '';
    }
    $id = (string) ($settings['plugin_configuration']['avatar'] ?? '');
    if (($settings['chat_processor_plugin'] ?? '') === 'ai_avatar' && $id !== '') {
      $avatar = $this->entityTypeManager->getStorage('avatar')->load($id);
      if ($avatar instanceof AvatarInterface) {
        $variables['ai_avatar_picture'] = $this->builder->pictureUrl($avatar, NULL, TRUE);
        CacheableMetadata::createFromRenderArray($variables)
          ->addCacheableDependency($avatar)
          ->applyTo($variables);
      }
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for the block form.
   *
   * Offers a DeepChat block the placements that keep it open as a panel, and
   * the conversation settings of the panel.
   */
  #[Hook('form_block_form_alter')]
  public function blockFormAlter(array &$form, FormStateInterface $form_state): void {
    $block = $form_state->getFormObject()->getEntity();
    if (!$block instanceof BlockInterface || $block->getPluginId() !== 'ai_deepchat_block') {
      return;
    }
    if (isset($form['settings']['styling']['placement'])) {
      $form['settings']['styling']['placement']['#options']['sidebar'] = $this->t('In its region, always open (for a sidebar)');
      $form['settings']['styling']['placement']['#options']['left'] = $this->t('Docked on the left of the page, always open');
    }
    $settings = $block->getThirdPartySettings('ai_avatar');
    $form['settings']['ai_avatar_conversation'] = [
      '#type' => 'details',
      '#title' => $this->t('Conversation'),
      '#description' => $this->t('What the chat offers people when it is drawn as a panel (the two "always open" placements).'),
      '#open' => !empty($settings),
      '#weight' => 50,
      'starters' => [
        '#type' => 'textarea',
        '#title' => $this->t('Conversation starters'),
        '#description' => $this->t('One a line, at most @count. They show on an empty conversation; a click puts the words in the message box.', ['@count' => ChatPanel::MAX_STARTERS]),
        '#default_value' => implode("\n", $settings['starters'] ?? []),
        '#rows' => 4,
      ],
      'topics' => [
        '#type' => 'select',
        '#title' => $this->t('Topics'),
        '#description' => $this->t('The top terms of a vocabulary, at most @count, shown with the starters: a click asks about the term.', ['@count' => ChatPanel::MAX_TOPICS]),
        '#options' => $this->chatPanel->vocabularyOptions(),
        '#empty_option' => $this->t('- None -'),
        '#default_value' => $settings['topics'] ?? '',
        '#access' => (bool) $this->chatPanel->vocabularyOptions(),
      ],
      'quick_replies' => [
        '#type' => 'textarea',
        '#title' => $this->t('Quick replies'),
        '#description' => $this->t('One a line, at most @count, such as "Yes", "No" or "Tell me more". They stay under the chat; a click sends the words.', ['@count' => ChatPanel::MAX_QUICK_REPLIES]),
        '#default_value' => implode("\n", $settings['quick_replies'] ?? []),
        '#rows' => 3,
      ],
    ];
    $form['#entity_builders'][] = [self::class, 'conversationEntityBuilder'];
  }

  /**
   * Keeps the conversation settings on the block, as third-party settings.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\block\BlockInterface $block
   *   The block.
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function conversationEntityBuilder(string $entity_type_id, BlockInterface $block, array &$form, FormStateInterface $form_state): void {
    $values = (array) $form_state->getValue(['settings', 'ai_avatar_conversation'], []);
    $settings = [
      'starters' => ChatPanel::lines((string) ($values['starters'] ?? ''), ChatPanel::MAX_STARTERS, 200),
      'quick_replies' => ChatPanel::lines((string) ($values['quick_replies'] ?? ''), ChatPanel::MAX_QUICK_REPLIES, 60),
      'topics' => (string) ($values['topics'] ?? ''),
    ];
    if ($settings['starters'] || $settings['quick_replies'] || $settings['topics'] !== '') {
      foreach ($settings as $key => $value) {
        $block->setThirdPartySetting('ai_avatar', $key, $value);
      }
    }
    else {
      foreach (array_keys($settings) as $key) {
        $block->unsetThirdPartySetting('ai_avatar', $key);
      }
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
   * A panel placement gets the panel's script and settings. A DeepChat block
   * whose chat processor is the avatar gets the avatar's settings and import
   * map, the chatbot script that draws the avatar above the chat, and a data
   * attribute the script finds it by.
   */
  #[Hook('block_view_ai_deepchat_block_alter')]
  public function deepChatBlockViewAlter(array &$build, BlockPluginInterface $block): void {
    $configuration = $block->getConfiguration();
    $cache = CacheableMetadata::createFromRenderArray($build);
    // How the person likes the panel and the avatar, kept on their account.
    if (in_array($configuration['placement'] ?? '', self::PANEL_PLACEMENTS, TRUE) || ($configuration['chat_processor_plugin'] ?? '') === 'ai_avatar') {
      $choices = $this->choices->settings($cache);
      if ($choices) {
        $build['#attached']['drupalSettings']['aiAvatarChoices'] = $choices;
      }
    }
    if (in_array($configuration['placement'] ?? '', self::PANEL_PLACEMENTS, TRUE)) {
      $build['#attached']['library'][] = 'ai_avatar/chatbot_inline';
      $build['#attached']['library'][] = 'ai_avatar/panel';
      $entity = $build['#block'] ?? NULL;
      if ($entity instanceof BlockInterface) {
        $build['#attributes']['data-ai-avatar-panel'] = $entity->id();
        $build['#attached']['drupalSettings']['aiAvatarPanel'][$entity->id()] = $this->chatPanel->settings($entity, $cache);
      }
    }
    if (($configuration['chat_processor_plugin'] ?? '') !== 'ai_avatar') {
      $cache->applyTo($build);
      return;
    }
    $id = (string) ($configuration['plugin_configuration']['avatar'] ?? '');
    $avatar = $id !== '' ? $this->entityTypeManager->getStorage('avatar')->load($id) : NULL;
    if (!$avatar instanceof AvatarInterface) {
      $cache->applyTo($build);
      return;
    }
    $access = $avatar->access('view', NULL, TRUE);
    $cache->addCacheableDependency($access);
    if ($access->isAllowed()) {
      // The avatar's settings and import map, as its own block has them,
      // without its chat box: the chatbot is the conversation.
      $avatar_build = $this->builder->build($avatar, ['height' => 240]);
      $attached = $avatar_build['#attached'];
      $attached['library'] = ['ai_avatar/chatbot'];
      // The avatar's screen (board, videos, browser, cities) beside the chat,
      // from the Avatar module, for an avatar with one of them.
      $abilities = $avatar->getAbilities();
      $screen = !empty($abilities['board']) || !empty($abilities['videos']) || !empty($abilities['browser']) || !empty($abilities['cities']);
      if ($screen && $this->libraryDiscovery->getLibraryByName('avatar', 'board')) {
        $attached['library'][] = 'avatar/board';
      }
      // The import map goes to the page's head: see pageAttachments().
      unset($attached['import_maps'], $attached['html_head']);
      $build['#attached'] = array_merge_recursive($build['#attached'] ?? [], $attached);
      $build['#attributes']['data-ai-avatar'] = $avatar->id();
      // The view the chat opens with: the picture (2D), or the 3D avatar.
      $build['#attached']['drupalSettings']['avatar']['avatars'][$avatar->id()]['view'] = $avatar->getThirdPartySetting('ai_avatar', 'view', '2d') === '3d' ? '3d' : '2d';
      // Docked in the chat unless the site starts it free on the page.
      $build['#attached']['drupalSettings']['avatar']['avatars'][$avatar->id()]['free'] = (bool) $avatar->getThirdPartySetting('ai_avatar', 'free', FALSE);
      // A Drupal AI voice: where the chat gets the audio of what it says.
      if ($this->voice->settings($avatar)) {
        $build['#attached']['drupalSettings']['avatar']['avatars'][$avatar->id()]['aiVoice'] = Url::fromRoute('ai_avatar.speech', ['avatar' => $avatar->id()])->toString();
      }
      // Actions: where the Yes and No of the card the avatar shows go. The
      // zeros stand for the token the card carries.
      if ($avatar->getThirdPartySetting('ai_avatar', 'actions', [])) {
        $build['#attached']['drupalSettings']['avatar']['avatars'][$avatar->id()]['actionUrl'] = Url::fromRoute('ai_avatar.action', [
          'avatar' => $avatar->id(),
          'token' => str_repeat('0', 32),
          'answer' => 'yes',
        ])->toString();
      }
      $build['#attributes']['class'][] = 'ai-avatar-chatbot';
      // In the toolbar placement: show or hide the avatar, and rest it while
      // the Assistant is closed.
      if (self::isAvatarAssistant($configuration)) {
        $build['#attached']['library'][] = 'ai_avatar/assistant';
      }
      $cache = $cache->merge(CacheableMetadata::createFromRenderArray($avatar_build));
    }
    $cache->applyTo($build);
  }

}
