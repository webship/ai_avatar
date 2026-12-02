<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\avatar\AvatarTurn;
use Drupal\avatar\Entity\Avatar;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The AI Assistant mind keeps the whole conversation in the assistant.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class AiAssistantMindTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'options',
    'datetime',
    'filter',
    'key',
    'ai',
    'ai_assistant_api',
    'avatar',
    'ai_avatar',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('avatar_memory');
    $this->installConfig(['system', 'filter', 'ai', 'avatar']);
  }

  /**
   * The assistant's answer is stored after the person's message.
   */
  public function testAnswerIsKept(): void {
    $this->container->get('entity_type.manager')->getStorage('ai_assistant')->create([
      'id' => 'helper',
      'label' => 'Helper',
      'description' => '',
      'allow_history' => 'session',
      'system_role' => '',
      'pre_action_prompt' => '',
      'system_prompt' => '',
      'instructions' => '',
      'preprompt_instructions' => '',
      'assistant_message' => '',
      'error_message' => '',
      'specific_error_messages' => [],
      'llm_provider' => '',
      'llm_model' => '',
      'llm_configuration' => [],
    ])->save();
    $runner = new class() {

      /**
       * What the runner was given, in order.
       */
      public array $log = [];

      /**
       * Records the assistant.
       */
      public function setAssistant($assistant): void {
        $this->log[] = 'assistant:' . $assistant->id();
      }

      /**
       * Streaming is not used.
       */
      public function streamedOutput($on): void {}

      /**
       * Records the thread.
       */
      public function setThreadsKey($key): void {
        $this->log[] = 'thread:' . $key;
      }

      /**
       * Records the person's message.
       */
      public function setUserMessage($message): void {
        $this->log[] = 'user:' . $message->getMessage();
      }

      /**
       * Returns the assistant's answer.
       */
      public function process(): object {
        return new class() {

          /**
           * Returns the normalized answer.
           */
          public function getNormalized(): object {
            return new class() {

              /**
               * Returns the answer's text.
               */
              public function getText(): string {
                return 'Drupal is made by a worldwide community.';
              }

            };
          }

        };
      }

      /**
       * Records the kept answer.
       */
      public function setAssistantMessage($message): void {
        $this->log[] = 'assistant-message:' . $message;
      }

    };
    $this->container->set('ai_assistant_api.runner', $runner);

    $avatar = Avatar::load('druplicon');
    $avatar->set('mind', 'ai_assistant');
    $avatar->set('mind_settings', ['assistant' => 'helper']);
    $avatar->save();
    $mind = $this->container->get('plugin.manager.avatar_mind')->getMind(Avatar::load('druplicon'));
    $reply = $mind->respond(new AvatarTurn(Avatar::load('druplicon'), 'What is Drupal?'));

    $this->assertStringContainsString('worldwide community', $reply->text);
    $this->assertSame([
      'assistant:helper',
      'thread:ai_avatar_druplicon',
      'user:What is Drupal?',
      'assistant-message:Drupal is made by a worldwide community.',
    ], $runner->log);
  }

}
