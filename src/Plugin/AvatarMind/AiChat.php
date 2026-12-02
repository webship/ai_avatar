<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AvatarMind;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\Exception\AiUnsafePromptException;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\Tools\ToolsInput;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager;
use Drupal\ai_avatar\AvatarContext;
use Drupal\ai_avatar\AvatarPrompt;
use Drupal\ai_avatar\ReplyParser;
use Drupal\avatar\Attribute\AvatarMind;
use Drupal\avatar\AvatarMindBase;
use Drupal\avatar\AvatarMindManager;
use Drupal\avatar\AvatarReply;
use Drupal\avatar\AvatarTurn;
use Drupal\avatar\Entity\AvatarInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Answers with a Drupal AI chat model, with eyes and the avatar tools.
 */
#[AvatarMind(
  id: 'ai_chat',
  label: new TranslatableMarkup('Drupal AI chat'),
  description: new TranslatableMarkup('Answers with a chat model of Drupal AI. It sees camera pictures with a model that can read images, and knows and remembers people with the avatar tools.'),
)]
final class AiChat extends AvatarMindBase {

  /**
   * The avatar tools, by function call plugin ID.
   */
  public const TOOLS = [
    'ai_avatar:people',
    'ai_avatar:person',
    'ai_avatar:remember',
    'ai_avatar:who',
    'ai_avatar:lookup',
    'ai_avatar:read',
    'ai_avatar:actions',
    'ai_avatar:propose',
    'ai_avatar:confirm',
    'ai_avatar:mine',
    'ai_avatar:open',
  ];

  /**
   * How many times one turn may call tools before it must answer.
   */
  private const TOOL_ROUNDS = 4;

  /**
   * The AI provider manager.
   */
  protected AiProviderPluginManager $providers;

  /**
   * The function call plugin manager.
   */
  protected FunctionCallPluginManager $functionCalls;

  /**
   * The turn context for the tools.
   */
  protected AvatarContext $context;

  /**
   * The prompt builder.
   */
  protected AvatarPrompt $prompt;

  /**
   * The reply parser.
   */
  protected ReplyParser $parser;

  /**
   * The logger.
   */
  protected LoggerInterface $logger;

  /**
   * The mind plugin manager, for the scripted answers when the AI is down.
   */
  protected AvatarMindManager $minds;

  /**
   * What it answers by itself when no AI answers, after the site's own.
   */
  protected const DEFAULT_ANSWERS = [
    [
      'keywords' => 'hello, hi, hey, good morning, good afternoon, good evening, salam',
      'answer' => 'Hello! My AI mind is resting for a moment, but I am here. Try again in a little while.',
    ],
    [
      'keywords' => 'thank, thanks',
      'answer' => 'You are welcome!',
    ],
    [
      'keywords' => 'help, what can you do',
      'answer' => 'When my AI mind is back I can answer your questions and do small jobs for you. Your dashboard has the newest items now.',
    ],
    [
      'keywords' => 'bye, goodbye, see you',
      'answer' => 'Goodbye! See you soon.',
    ],
  ];

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->providers = $container->get('ai.provider');
    $instance->functionCalls = $container->get('plugin.manager.ai.function_calls');
    $instance->context = $container->get('ai_avatar.context');
    $instance->prompt = $container->get('ai_avatar.prompt');
    $instance->parser = $container->get('ai_avatar.reply_parser');
    $instance->logger = $container->get('logger.factory')->get('ai_avatar');
    $instance->minds = $container->get('plugin.manager.avatar_mind');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'provider_model' => '',
      'audience' => 'everyone',
      'instructions' => '',
      'tools' => TRUE,
      'history' => 10,
      'fallback_answers' => [],
      'fallback' => '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['provider_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Chat model'),
      '#options' => $this->providers->getSimpleProviderModelOptions('chat', FALSE),
      '#empty_option' => $this->t('The default models of Drupal AI'),
      '#empty_value' => '',
      '#default_value' => $this->configuration['provider_model'],
      '#description' => $this->t('With the default models, Drupal AI picks for each message: its default model for "Chat with image vision" when camera pictures or a drawing come with it, for "Chat with tools" when the avatar has tools, and for "Chat" otherwise. A model you choose here answers every message: camera pictures need one that can read images. What people say, the people the avatar knows and what it remembers go to this provider: choose one you trust, or one that runs on your own server.'),
    ];
    $form['audience'] = [
      '#type' => 'radios',
      '#title' => $this->t('Who talks to it'),
      '#options' => [
        'everyone' => $this->t('Everyone (the child rules apply to people under 13 it knows)'),
        'children' => $this->t('Children may talk to it: the child rules always apply'),
      ],
      '#default_value' => $this->configuration['audience'],
      '#description' => $this->t('The child rules: suitable for children, never asks for personal details, gives hints for homework instead of the answers, and sends questions about safety, health and feelings to a parent or teacher.'),
    ];
    $form['instructions'] = [
      '#type' => 'textarea',
      '#title' => $this->t('More instructions'),
      '#default_value' => $this->configuration['instructions'],
      '#rows' => 3,
      '#description' => $this->t('Added to the persona, for example the subjects it should keep to.'),
    ];
    $form['tools'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use the avatar tools'),
      '#default_value' => $this->configuration['tools'],
      '#description' => $this->t('Lets the model look up the people the avatar knows and keep notes about them, when the avatar remembers people and the model can call tools.'),
    ];
    $lines = [];
    foreach ($this->configuration['fallback_answers'] as $answer) {
      $lines[] = $answer['keywords'] . ' | ' . $answer['answer'];
    }
    $form['fallback_answers'] = [
      '#type' => 'textarea',
      '#title' => $this->t('When the AI is down'),
      '#default_value' => implode("\n", $lines),
      '#rows' => 4,
      '#description' => $this->t('Answers the avatar gives by itself when the AI provider is missing or does not answer. One per line: keywords separated by commas, a vertical bar, then the answer, as in the scripted mind. Greetings, thanks and help have answers of their own.'),
    ];
    $form['fallback'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Otherwise'),
      '#default_value' => $this->configuration['fallback'],
      '#maxlength' => 255,
      '#description' => $this->t('What it says to anything else while the AI is down.'),
    ];
    $form['history'] = [
      '#type' => 'number',
      '#title' => $this->t('Earlier turns it reads'),
      '#min' => 0,
      '#max' => 20,
      '#default_value' => $this->configuration['history'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->configuration['provider_model'] = (string) $form_state->getValue('provider_model');
    $this->configuration['audience'] = $form_state->getValue('audience') === 'children' ? 'children' : 'everyone';
    $this->configuration['instructions'] = trim((string) $form_state->getValue('instructions'));
    $this->configuration['tools'] = (bool) $form_state->getValue('tools');
    $this->configuration['history'] = max(0, min(20, (int) $form_state->getValue('history')));
    $answers = [];
    foreach (preg_split('/\r?\n/', (string) $form_state->getValue('fallback_answers')) as $line) {
      [$keywords, $answer] = array_map('trim', explode('|', $line, 2)) + ['', ''];
      if ($keywords !== '' && $answer !== '') {
        $answers[] = ['keywords' => $keywords, 'answer' => $answer];
      }
    }
    $this->configuration['fallback_answers'] = $answers;
    $this->configuration['fallback'] = trim((string) $form_state->getValue('fallback'));
  }

  /**
   * {@inheritdoc}
   */
  public function isReady(): bool {
    return $this->configuration['provider_model'] !== '' || $this->providers->hasProvidersForOperationType('chat');
  }

  /**
   * {@inheritdoc}
   */
  public function respond(AvatarTurn $turn): AvatarReply {
    $provider = NULL;
    $model = '';
    if ($this->configuration['provider_model'] !== '') {
      $provider = $this->providers->loadProviderFromSimpleOption($this->configuration['provider_model']);
      $model = $this->providers->getModelNameFromSimpleOption($this->configuration['provider_model']);
    }
    else {
      // Drupal AI's default model for what this message needs: one that sees
      // pictures, one that calls tools, or the chat model.
      $needs = [];
      if ($turn->images) {
        $needs[] = 'chat_with_image_vision';
      }
      if ($this->configuration['tools'] && $this->tools($turn->avatar)) {
        $needs[] = 'chat_with_tools';
      }
      foreach ([...$needs, 'chat'] as $operation_type) {
        $default = $this->providers->getDefaultProviderForOperationType($operation_type);
        if (!empty($default['provider_id']) && !empty($default['model_id'])) {
          $provider = $this->providers->createInstance($default['provider_id']);
          $model = (string) $default['model_id'];
          break;
        }
      }
    }
    if (!$provider || $model === '') {
      return $this->fallbackReply($turn);
    }

    $messages = [];
    foreach ($this->earlierTurns($turn) as [$role, $text]) {
      $messages[] = new ChatMessage($role, $text);
    }
    $said = $turn->message !== '' ? $turn->message : (string) $this->t('(I am showing you my camera.)');
    $message = new ChatMessage('user', $said);
    foreach ($turn->images as $image) {
      $message->setImageFromBinary($image['data'], $image['mime']);
    }
    $messages[] = $message;

    $input = new ChatInput($messages);
    $input->setSystemPrompt($this->prompt->build($turn, $this->configuration));
    $tools = $this->tools($turn->avatar);
    if ($tools) {
      $input->setChatTools(new ToolsInput($tools));
    }

    $this->context->set($turn);
    try {
      $answer = NULL;
      try {
        for ($round = 0; $round < self::TOOL_ROUNDS; $round++) {
          $answer = $provider->chat($input, $model, ['ai_avatar', 'ai_avatar:' . $turn->avatar->id()])->getNormalized();
          $calls = $tools ? ($answer->getTools() ?? []) : [];
          if (!$calls) {
            break;
          }
          $messages[] = $answer;
          foreach ($calls as $call) {
            $messages[] = $this->runTool($call);
          }
          $input->setMessages($messages);
        }
      }
      catch (AiUnsafePromptException $e) {
        // The site's moderation stopped the message: the avatar says no,
        // kindly, instead of saying its mind is resting.
        $this->logger->notice('Moderation stopped a message to the avatar @avatar.', [
          '@avatar' => $turn->avatar->id(),
        ]);
        return new AvatarReply((string) $this->t('I cannot help with that. Shall we talk about something else?'), 'shrug');
      }
      catch (\Throwable $e) {
        // The provider is down or out of credit: the avatar still answers,
        // from its own words.
        $this->logger->warning('The AI provider did not answer the avatar @avatar: @message', [
          '@avatar' => $turn->avatar->id(),
          '@message' => $e->getMessage(),
        ]);
        return $this->fallbackReply($turn);
      }
    }
    finally {
      $cues = $this->context->takeCues();
      $this->context->clear();
    }
    $reply = $this->parser->parse($answer ? $answer->getText() : '');
    // What the tools asked the page to do: a Yes/No card, a page to open.
    return $cues ? new AvatarReply($reply->text, $reply->gesture, $reply->actions + $cues) : $reply;
  }

  /**
   * Returns the earlier turns as chat messages: [role, text] pairs.
   *
   * The conversation starts with a person's message (the greeting the page
   * showed is left out), and two messages of the same role in a row become
   * one, as some providers ask.
   */
  protected function earlierTurns(AvatarTurn $turn): array {
    $keep = (int) $this->configuration['history'];
    $turns = [];
    foreach ($keep > 0 ? array_slice($turn->history, -$keep) : [] as $entry) {
      $role = $entry['role'] === 'person' ? 'user' : 'assistant';
      if (!$turns && $role === 'assistant') {
        continue;
      }
      $last = array_key_last($turns);
      if ($last !== NULL && $turns[$last][0] === $role) {
        $turns[$last][1] .= "\n" . $entry['text'];
      }
      else {
        $turns[] = [$role, $entry['text']];
      }
    }
    // The person's new message follows: the history must end with the avatar.
    if ($turns && $turns[array_key_last($turns)][0] === 'user') {
      array_pop($turns);
    }
    return $turns;
  }

  /**
   * Returns the avatar tools for this avatar, as the model sees them.
   *
   * @return \Drupal\ai\OperationType\Chat\Tools\ToolsFunctionInput[]
   *   The tool definitions: the people tools when the avatar remembers
   *   people, the lookup tools when it may look content up; none when the
   *   tools are off.
   */
  protected function tools(AvatarInterface $avatar): array {
    if (!$this->configuration['tools']) {
      return [];
    }
    $ids = [];
    if ($avatar->getAbility('memories') && $avatar->getPeopleSettings()['bundles']) {
      $ids = ['ai_avatar:people', 'ai_avatar:person', 'ai_avatar:remember', 'ai_avatar:who'];
    }
    if ($avatar->getKnowledgeSettings()['bundles']) {
      $ids = [...$ids, 'ai_avatar:lookup', 'ai_avatar:read'];
    }
    // The avatar acts for the person when it has actions, which the tools
    // check against the person's roles and access.
    if ($avatar->getThirdPartySetting('ai_avatar', 'actions', [])) {
      $ids = [
        ...$ids,
        'ai_avatar:actions',
        'ai_avatar:propose',
        'ai_avatar:confirm',
        'ai_avatar:mine',
        'ai_avatar:open',
      ];
    }
    $tools = [];
    foreach ($ids as $id) {
      if ($this->functionCalls->hasDefinition($id)) {
        $tools[] = $this->functionCalls->createInstance($id)->normalize();
      }
    }
    return $tools;
  }

  /**
   * Runs one tool the model asked for and returns its answer as a message.
   */
  protected function runTool(object $call): ChatMessage {
    try {
      $function = $this->functionCalls->convertToolResponseToObject($call);
      if (!in_array($function->getPluginId(), self::TOOLS, TRUE)) {
        $result = 'That tool is not available here.';
      }
      else {
        $function->execute();
        $result = $function instanceof ExecutableFunctionCallInterface ? $function->getReadableOutput() : '';
      }
    }
    catch (\Throwable $e) {
      $this->logger->warning('An avatar tool failed: @message', ['@message' => $e->getMessage()]);
      $result = 'The tool could not do that.';
    }
    $answer = new ChatMessage('tool', $result);
    $answer->setToolsId($call->getToolId());
    return $answer;
  }

  /**
   * Answers by itself, as the scripted mind does, when no AI answers.
   */
  protected function fallbackReply(AvatarTurn $turn): AvatarReply {
    $scripted = $this->minds->createInstance('scripted', [
      'answers' => [...$this->configuration['fallback_answers'], ...self::DEFAULT_ANSWERS],
      'fallback' => $this->configuration['fallback'] ?: (string) $this->t('My AI mind is resting for a moment. Please try again soon; your dashboard has the newest items meanwhile.'),
    ]);
    return $scripted->respond($turn);
  }

}
