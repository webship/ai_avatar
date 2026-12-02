<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\ChatProcessor;

use Drupal\ai\Attribute\ChatProcessor;
use Drupal\ai\Base\ChatProcessorBase;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\ai_avatar\ThreadedMindInterface;
use Drupal\avatar\AvatarMindManager;
use Drupal\avatar\AvatarTurn;
use Drupal\avatar\Entity\AvatarInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Talks through an avatar in the Drupal AI chatbot (DeepChat).
 *
 * The DeepChat block sends the conversation here; the avatar's mind answers it
 * with the people the avatar knows, what it remembers and the camera pictures
 * shown to it. The answer starts with the avatar's gesture in brackets, which
 * the chatbot script of this module takes out, so the avatar above the chat
 * makes it while it speaks the words.
 */
#[ChatProcessor(
  id: 'ai_avatar',
  label: new TranslatableMarkup('Avatar'),
  description: new TranslatableMarkup('Talks through an avatar: its mind answers, with the people it knows, what it remembers and the camera pictures shown to it; the avatar above the chat speaks and moves.'),
)]
final class AvatarChatProcessor extends ChatProcessorBase implements ContainerFactoryPluginInterface {

  use StringTranslationTrait;

  /**
   * The site's own cues, which a mind's words may not carry.
   */
  private const CUES = '/\\[(?:screen|go|confirm|fly)\\s*:[^\\]]*\\]|\\[look\\]/i';

  /**
   * The largest camera picture, in bytes, after decoding.
   */
  private const MAX_IMAGE_BYTES = 2_000_000;

  /**
   * How many drawings one person may send in an hour.
   */
  public const DRAWING_FLOOD_LIMIT = 20;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The mind plugin manager.
   */
  protected AvatarMindManager $minds;

  /**
   * The current user.
   */
  protected AccountProxyInterface $currentUser;

  /**
   * The language manager.
   */
  protected LanguageManagerInterface $languageManager;

  /**
   * The flood control, which paces the drawings.
   */
  protected FloodInterface $flood;

  /**
   * The Avatar module's screen, or NULL before it has one.
   *
   * @var \Drupal\avatar\AvatarScreen|null
   */
  protected ?object $screen = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->minds = $container->get('plugin.manager.avatar_mind');
    $instance->currentUser = $container->get('current_user');
    $instance->languageManager = $container->get('language_manager');
    $instance->flood = $container->get('flood');
    // The Avatar module's screen (board, videos, browser, cities), when it
    // has one.
    $instance->screen = $container->has('avatar.screen') ? $container->get('avatar.screen') : NULL;
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['avatar' => ''];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $options = [];
    foreach ($this->entityTypeManager->getStorage('avatar')->loadMultiple() as $avatar) {
      $options[$avatar->id()] = $avatar->label();
    }
    $form['avatar'] = [
      '#type' => 'select',
      '#title' => $this->t('Avatar'),
      '#options' => $options,
      '#default_value' => $this->configuration['avatar'] ?? '',
      '#required' => TRUE,
      '#description' => $this->t("The avatar shows above the chat, speaks its answers and moves. Its mind answers: choose an AI Assistant or a chat model on the avatar's page."),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->configuration['avatar'] = (string) $form_state->getValue('avatar');
  }

  /**
   * {@inheritdoc}
   */
  public function access(AccountInterface $account): AccessResultInterface {
    $avatar = $this->loadAvatar();
    return $avatar ? $avatar->access('view', $account, TRUE) : AccessResult::forbidden();
  }

  /**
   * {@inheritdoc}
   */
  public function allowsImages(): bool {
    // Camera pictures come from the avatar's own camera, through the request
    // contexts: the chatbot does not pass uploaded files to processors yet.
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getMessageHistory(): array {
    // A mind with a thread on the server (an AI Assistant) keeps the
    // conversation between pages; the others start again on each page.
    $avatar = $this->loadAvatar();
    $mind = $avatar ? $this->threadedMind($avatar) : NULL;
    return $mind ? $mind->history($avatar) : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getThreadId(): ?string {
    if ($this->threadId) {
      return $this->threadId;
    }
    $avatar = $this->loadAvatar();
    $mind = $avatar ? $this->threadedMind($avatar) : NULL;
    return $mind ? $mind->threadId($avatar) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resetThread($thread_id): string {
    $avatar = $this->loadAvatar();
    $mind = $avatar ? $this->threadedMind($avatar) : NULL;
    return $mind ? $mind->resetThread($avatar, (string) $thread_id) : (string) $thread_id;
  }

  /**
   * Returns the avatar's mind when it keeps a thread on the server.
   */
  protected function threadedMind(AvatarInterface $avatar): ?ThreadedMindInterface {
    $mind = $this->minds->getMind($avatar);
    if (!$mind instanceof ThreadedMindInterface) {
      return NULL;
    }
    $mind->useThread($this->threadId);
    return $mind;
  }

  /**
   * {@inheritdoc}
   */
  public function doExecute(): ChatOutput {
    $input = $this->getInput();
    if (!$input) {
      throw new \InvalidArgumentException('Input must be set before execution.');
    }
    $avatar = $this->loadAvatar();
    if (!$avatar) {
      return new ChatOutput(new ChatMessage('assistant', (string) $this->t('This chat has no avatar yet.')), [], []);
    }

    $messages = $input->getMessages();
    $last = array_pop($messages);
    $message = $last instanceof ChatMessage && $last->getRole() === 'user' ? trim($last->getText()) : '';
    $history = [];
    foreach (array_slice($messages, -20) as $entry) {
      $text = trim(strip_tags($entry->getText()));
      if ($text !== '') {
        $history[] = ['role' => $entry->getRole() === 'user' ? 'person' : 'avatar', 'text' => mb_substr($text, 0, 2000)];
      }
    }

    $contexts = $input->getRequestMetadataValue('contexts');
    $images = $this->pictures($avatar, is_array($contexts) ? ($contexts['avatar_images'] ?? []) : []);
    // What the person drew on the avatar's board goes like a picture.
    $image = $this->drawing($avatar, is_array($contexts) ? ($contexts['avatar_drawing'] ?? '') : '');
    if ($image) {
      $images[] = $image;
    }
    $turn = new AvatarTurn(
      $avatar,
      mb_substr($message, 0, 2000),
      $images,
      $history,
      NULL,
      $this->languageManager->getCurrentLanguage()->getId(),
      $this->page(is_array($contexts) ? ($contexts['avatar_page'] ?? []) : []),
    );
    $mind = $this->minds->getMind($avatar);
    if ($mind instanceof ThreadedMindInterface) {
      $mind->useThread($this->threadId);
    }
    $reply = $mind->respond($turn);
    if ($this->screen) {
      $reply = $this->screen->apply($avatar, $reply);
    }

    // The gesture and the wish to look travel as bracketed cues; the chatbot
    // script of this module takes them out of what people read. Only the site
    // writes them: any cue already in the mind's words is dropped first, so a
    // text the mind read cannot make the page open, play or go anywhere.
    $words = trim((string) preg_replace(self::CUES, ' ', $reply->text));
    $text = ($reply->gesture !== '' ? '[' . $reply->gesture . '] ' : '') . $words;
    if (!empty($reply->actions['fly'])) {
      $text .= ' [fly:' . $reply->actions['fly'] . ']';
    }
    if (!empty($reply->actions['camera'])) {
      $text .= ' [look]';
    }
    if (!empty($reply->actions['confirm'])) {
      $text .= ' [confirm:' . str_replace(']', ')', (string) $reply->actions['confirm']) . ']';
    }
    if (!empty($reply->actions['go']) && str_starts_with((string) $reply->actions['go'], '/')) {
      $text .= ' [go:' . $reply->actions['go'] . ']';
    }
    // What the screen shows, as one cue the chatbot script decodes.
    if (!empty($reply->actions['screen'])) {
      $json = (string) json_encode($reply->actions['screen'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      $text .= ' [screen:' . rtrim(strtr(base64_encode($json), '+/', '-_'), '=') . ']';
    }
    return new ChatOutput(new ChatMessage('assistant', $text), [], []);
  }

  /**
   * Reads the page the person is on: its title and its places.
   *
   * @return array{title: string, places: string[]}
   *   At most 20 places of at most 80 characters, plain text.
   */
  protected function page(mixed $sent): array {
    if (!is_array($sent)) {
      return ['title' => '', 'places' => []];
    }
    $clean = static function (mixed $text, int $length): string {
      $text = is_scalar($text) ? (string) $text : '';
      return mb_substr(trim((string) preg_replace('/[\[\]<>\x00-\x1f]+/u', ' ', $text)), 0, $length);
    };
    $places = [];
    foreach (array_slice(is_array($sent['places'] ?? NULL) ? $sent['places'] : [], 0, 20) as $place) {
      $place = $clean($place, 80);
      if ($place !== '' && !in_array($place, $places, TRUE)) {
        $places[] = $place;
      }
    }
    return ['title' => $clean($sent['title'] ?? '', 200), 'places' => $places];
  }

  /**
   * Loads the avatar of this chat.
   */
  protected function loadAvatar(): ?AvatarInterface {
    $id = (string) ($this->configuration['avatar'] ?? '');
    if ($id === '') {
      return NULL;
    }
    $avatar = $this->entityTypeManager->getStorage('avatar')->load($id);
    return $avatar instanceof AvatarInterface ? $avatar : NULL;
  }

  /**
   * Decodes the camera pictures that came with the message, when allowed.
   *
   * @return array<int, array{mime: string, data: string}>
   *   JPEG, PNG or WebP pictures, at most one per camera the avatar allows.
   */
  protected function pictures(AvatarInterface $avatar, mixed $sent): array {
    $cameras = (int) $avatar->getAbility('cameras');
    if (!is_array($sent) || !$sent || $cameras < 1 || !$this->currentUser->hasPermission('use avatar cameras')) {
      return [];
    }
    $pictures = [];
    foreach (array_slice($sent, 0, $cameras) as $url) {
      $picture = is_string($url) ? $this->decode($url) : NULL;
      if ($picture) {
        $pictures[] = $picture;
      }
    }
    return $pictures;
  }

  /**
   * Decodes the drawing that came with the message, when allowed.
   *
   * The avatar needs its board, and at most DRAWING_FLOOD_LIMIT drawings of
   * one person go to the AI in an hour.
   *
   * @return array{mime: string, data: string}|null
   *   The picture, or NULL.
   */
  protected function drawing(AvatarInterface $avatar, mixed $sent): ?array {
    if (!is_string($sent) || $sent === '' || !$avatar->getAbility('board')) {
      return NULL;
    }
    $identifier = 'uid:' . $this->currentUser->id();
    if (!$this->flood->isAllowed('ai_avatar.drawing', self::DRAWING_FLOOD_LIMIT, 3600, $identifier)) {
      return NULL;
    }
    $image = $this->decode($sent);
    if ($image) {
      $this->flood->register('ai_avatar.drawing', 3600, $identifier);
    }
    return $image;
  }

  /**
   * Decodes a picture sent as a data URL: a JPEG, PNG or WebP of a sane size.
   *
   * @return array{mime: string, data: string}|null
   *   The MIME type and the bytes, or NULL.
   */
  protected function decode(string $url): ?array {
    if (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$#', $url, $match)) {
      return NULL;
    }
    $data = base64_decode($match[2], TRUE);
    if ($data === FALSE || $data === '' || strlen($data) > self::MAX_IMAGE_BYTES) {
      return NULL;
    }
    $info = @getimagesizefromstring($data);
    return $info && ($info['mime'] ?? '') === $match[1] ? ['mime' => $match[1], 'data' => $data] : NULL;
  }

}
