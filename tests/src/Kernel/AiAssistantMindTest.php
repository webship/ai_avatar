<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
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
    $runner = $this->assistantWithRunner();
    $mind = $this->container->get('plugin.manager.avatar_mind')->getMind(Avatar::load('druplicon'));
    $reply = $mind->respond(new AvatarTurn(Avatar::load('druplicon'), 'What is Drupal?'));

    $this->assertStringContainsString('worldwide community', $reply->text);
    $this->assertSame([
      'assistant:helper',
      'thread:ai_avatar_druplicon',
      'user:What is Drupal?',
      'assistant-message:Drupal is made by a worldwide community.',
    ], $runner->log);
    $this->assertSame('wave', $reply->gesture);
  }

  /**
   * Gives the Druplicon an AI Assistant mind with a stand-in runner.
   */
  protected function assistantWithRunner(): FakeAssistantRunner {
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
    $runner = new FakeAssistantRunner();
    $this->container->set('ai_assistant_api.runner', $runner);

    $avatar = Avatar::load('druplicon');
    $avatar->set('mind', 'ai_assistant');
    $avatar->set('mind_settings', ['assistant' => 'helper']);
    $avatar->save();
    return $runner;
  }

  /**
   * The chatbot's thread keeps the answers, shows them, and clears.
   */
  public function testThread(): void {
    $runner = $this->assistantWithRunner();
    $chat = fn () => $this->container->get('plugin.manager.ai.chat_processor')->createInstance('ai_avatar', ['avatar' => 'druplicon']);

    // Without a thread from the chatbot, the avatar's own thread.
    $this->assertSame('ai_avatar_druplicon', $chat()->getThreadId());

    $processor = $chat();
    $processor->setThreadId('thread-1');
    $processor->setInput(new ChatInput([new ChatMessage('user', 'What is Drupal?')]));
    $processor->doExecute();
    $this->assertSame([
      ['role' => 'user', 'message' => 'What is Drupal?'],
      ['role' => 'assistant', 'message' => 'Drupal is made by a worldwide community.'],
    ], $runner->threads['thread-1']);

    $again = $chat();
    $again->setThreadId('thread-1');
    $this->assertCount(2, $again->getMessageHistory());

    $this->assertSame('fresh-thread', $chat()->resetThread('thread-1'));
    $this->assertArrayNotHasKey('thread-1', $runner->threads);
    // A thread with nothing in it yet still gives a new one.
    $this->assertStringStartsWith('ai_avatar_druplicon_', $chat()->resetThread('never-used'));
  }

}
