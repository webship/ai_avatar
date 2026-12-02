<?php

declare(strict_types=1);

namespace Drupal\ai_avatar\Plugin\AvatarMind;

use Drupal\ai_assistant_api\Data\UserMessage;
use Drupal\ai_avatar\AvatarContext;
use Drupal\ai_avatar\ReplyParser;
use Drupal\avatar\Attribute\AvatarMind;
use Drupal\avatar\AvatarMindBase;
use Drupal\avatar\AvatarReply;
use Drupal\avatar\AvatarTurn;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Answers through an AI Assistant, with its agent, tools and modes.
 *
 * The assistant keeps the conversation itself. While an avatar turn runs, the
 * avatar's brief (persona, how to talk, the people it knows) is added to the
 * assistant's system prompt and to its agent's, so AI Agent Modes and the
 * agent's tools work as they do in the chatbot. Camera pictures are not
 * passed to an assistant: use the Drupal AI chat mind for an avatar that sees.
 */
#[AvatarMind(
  id: 'ai_assistant',
  label: new TranslatableMarkup('AI Assistant'),
  description: new TranslatableMarkup('Answers through an AI Assistant of the AI Assistant API, with its agent and tools; AI Agent Modes can steer it. It cannot see camera pictures.'),
)]
final class AiAssistant extends AvatarMindBase {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The turn context.
   */
  protected AvatarContext $context;

  /**
   * The reply parser.
   */
  protected ReplyParser $parser;

  /**
   * The AI Assistant API runner, when that module is on.
   */
  protected ?object $runner = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->context = $container->get('ai_avatar.context');
    $instance->parser = $container->get('ai_avatar.reply_parser');
    $instance->runner = $container->has('ai_assistant_api.runner') ? $container->get('ai_assistant_api.runner') : NULL;
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'assistant' => '',
      'audience' => 'everyone',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    if (!$this->entityTypeManager->hasDefinition('ai_assistant')) {
      $form['missing'] = [
        '#type' => 'item',
        '#markup' => $this->t('Turn on the AI Assistant API module (part of Drupal AI) to use an assistant.'),
      ];
      return $form;
    }
    $options = [];
    foreach ($this->entityTypeManager->getStorage('ai_assistant')->loadMultiple() as $assistant) {
      $options[$assistant->id()] = $assistant->label();
    }
    $form['assistant'] = [
      '#type' => 'select',
      '#title' => $this->t('AI Assistant'),
      '#options' => $options,
      '#empty_option' => $this->t('- Choose an assistant -'),
      '#default_value' => $this->configuration['assistant'],
      '#required' => TRUE,
    ];
    $form['audience'] = [
      '#type' => 'radios',
      '#title' => $this->t('Who talks to it'),
      '#options' => [
        'everyone' => $this->t('Everyone (the child rules apply to people under 13 it knows)'),
        'children' => $this->t('Children may talk to it: the child rules always apply'),
      ],
      '#default_value' => $this->configuration['audience'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->configuration['assistant'] = (string) $form_state->getValue('assistant');
    $this->configuration['audience'] = $form_state->getValue('audience') === 'children' ? 'children' : 'everyone';
  }

  /**
   * {@inheritdoc}
   */
  public function isReady(): bool {
    return $this->runner !== NULL && $this->loadAssistant() !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function respond(AvatarTurn $turn): AvatarReply {
    $assistant = $this->loadAssistant();
    if ($this->runner === NULL || $assistant === NULL) {
      return new AvatarReply((string) $this->t('I have no mind yet. Please ask the site builder to choose an AI Assistant for me.'), 'shrug');
    }
    $message = $turn->message !== '' ? $turn->message : (string) $this->t('Hello.');
    $this->context->set($turn);
    try {
      $runner = $this->runner;
      $runner->setAssistant($assistant);
      $runner->streamedOutput(FALSE);
      // One conversation per avatar for this visitor; the runner keeps it.
      $runner->setThreadsKey('ai_avatar_' . $turn->avatar->id());
      $runner->setUserMessage(new UserMessage($message));
      $output = $runner->process();
      $answer = $output->getNormalized();
      $text = is_object($answer) && method_exists($answer, 'getText') ? $answer->getText() : '';
      // The runner keeps the person's message; the caller keeps the answer,
      // so the assistant (and its agents) see the whole conversation.
      if ($text !== '') {
        $runner->setAssistantMessage($text);
      }
    }
    finally {
      $this->context->clear();
    }
    return $this->parser->parse((string) $text);
  }

  /**
   * Loads the chosen assistant.
   */
  protected function loadAssistant(): ?object {
    if ($this->configuration['assistant'] === '' || !$this->entityTypeManager->hasDefinition('ai_assistant')) {
      return NULL;
    }
    return $this->entityTypeManager->getStorage('ai_assistant')->load($this->configuration['assistant']);
  }

}
