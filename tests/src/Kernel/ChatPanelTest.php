<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_avatar\Kernel;

use Drupal\ai_avatar\ChatPanel;
use Drupal\ai_avatar\Hook\AiAvatarHooks;
use Drupal\block\Entity\Block;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the chat panel: its style, its settings and its template.
 */
#[Group('ai_avatar')]
#[RunTestsInSeparateProcesses]
final class ChatPanelTest extends KernelTestBase {

  use UserCreationTrait;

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
    'block',
    'taxonomy',
    'key',
    'ai',
    'ai_assistant_api',
    'ai_chatbot',
    'avatar',
    'ai_avatar',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['system', 'avatar']);
    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * Every DeepChat block is offered the "Avatar" style.
   */
  public function testStyle(): void {
    /** @var \Drupal\ai_chatbot\Plugin\Block\DeepChatFormBlock $plugin */
    $plugin = $this->container->get('plugin.manager.block')->createInstance('ai_deepchat_block', []);
    $styles = $plugin->getStyles();
    $this->assertSame('Avatar', $styles['module:ai_avatar:avatar.yml'] ?? NULL);
    $parameters = $plugin->getStyleParameters('module:ai_avatar:avatar.yml');
    $this->assertStringContainsString('--ai-avatar-gradient', json_encode($parameters['messageStyles']));
    $this->assertStringContainsString('.ai-chat-starter', $parameters['auxiliaryStyle']);
    $this->assertStringContainsString('border: none', $parameters['style']);
  }

  /**
   * Starters, quick replies and topics come from the block and a vocabulary.
   */
  public function testSettings(): void {
    $this->assertSame(['Yes', 'No', 'Tell me more'], ChatPanel::lines("  Yes \n\nNo\r\nYes\n  Tell   me more ", 8, 60));
    $this->assertSame(['ab'], ChatPanel::lines("abc\nabd", 8, 2));

    Vocabulary::create(['vid' => 'subject', 'name' => 'Subjects'])->save();
    $science = Term::create(['vid' => 'subject', 'name' => 'Science', 'weight' => 1]);
    $science->save();
    Term::create(['vid' => 'subject', 'name' => 'Art', 'weight' => 0])->save();
    Term::create(['vid' => 'subject', 'name' => 'Biology', 'parent' => $science->id()])->save();
    Term::create(['vid' => 'subject', 'name' => 'Draft', 'status' => 0])->save();

    $block = $this->chatBlock('left', [
      'starters' => ['What is due this week?', 'Quiz me on fractions'],
      'quick_replies' => ['Yes', 'No'],
      'topics' => 'subject',
    ]);
    $cache = new CacheableMetadata();
    $settings = $this->container->get('ai_avatar.chat_panel')->settings($block, $cache);
    $this->assertSame(['What is due this week?', 'Quiz me on fractions'], $settings['starters']);
    $this->assertSame(['Yes', 'No'], $settings['quickReplies']);
    // The top terms the person may see, in the vocabulary's order.
    $this->assertSame(['Art', 'Science'], $settings['topics']);
    $this->assertContains('taxonomy_term_list:subject', $cache->getCacheTags());
    $this->assertSame(['subject' => 'Subjects'], $this->container->get('ai_avatar.chat_panel')->vocabularyOptions());

    // The block form keeps them as third-party settings, and drops them when
    // they are all empty.
    $form = [];
    $form_state = new FormState();
    $form_state->setValue(['settings', 'ai_avatar_conversation'], [
      'starters' => "Plan a picnic\n\nPlan a picnic\nWho is coming?",
      'quick_replies' => "Sure\nLater",
      'topics' => '',
    ]);
    AiAvatarHooks::conversationEntityBuilder('block', $block, $form, $form_state);
    $this->assertSame(['Plan a picnic', 'Who is coming?'], $block->getThirdPartySetting('ai_avatar', 'starters'));
    $this->assertSame(['Sure', 'Later'], $block->getThirdPartySetting('ai_avatar', 'quick_replies'));
    $block->save();
    $form_state->setValue(['settings', 'ai_avatar_conversation'], [
      'starters' => '',
      'quick_replies' => '',
      'topics' => '',
    ]);
    AiAvatarHooks::conversationEntityBuilder('block', $block, $form, $form_state);
    $this->assertSame([], $block->getThirdPartySettings('ai_avatar'));
  }

  /**
   * The two panel placements are drawn as a panel, with the avatar's face.
   */
  public function testTemplate(): void {
    $registry = $this->container->get('theme.registry')->get();
    $this->assertSame('ai-deepchat--panel', $registry['ai_deepchat__left']['template']);
    $this->assertSame('ai-deepchat--panel', $registry['ai_deepchat__sidebar']['template']);

    $html = $this->renderChat('left', 'ai_avatar', ['avatar' => 'druplicon']);
    $this->assertStringContainsString('ai-chat-panel', $html);
    $this->assertStringContainsString('data-chat-id="bot1"', $html);
    $this->assertStringContainsString('<deep-chat', $html);
    $this->assertStringContainsString('Druplicon</h2>', $html);
    $this->assertStringContainsString('/images/druplicon-face.png', $html);
    $this->assertStringContainsString('Hide the chat', $html);
    $this->assertStringContainsString('Open the chat with Druplicon', $html);

    // In its region, an AI Assistant's chat: the AI mark, and no views.
    $html = $this->renderChat('sidebar', 'ai_assistant', []);
    $this->assertStringContainsString('ai-chat-panel__mark', $html);
    $this->assertStringNotContainsString('druplicon-face.png', $html);
    $this->assertStringNotContainsString('Hide the chat', $html);
    $this->assertStringContainsString('New chat', $html);
  }

  /**
   * Uninstalling AI Avatar turns off the chatbot blocks that talk through it.
   */
  public function testUninstall(): void {
    $this->installSchema('user', ['users_data']);
    $avatar = $this->chatBlock('bottom-right', []);
    $other = $avatar->createDuplicate();
    $other->set('id', 'other');
    $settings = $other->get('settings');
    $settings['chat_processor_plugin'] = 'ai_assistant';
    $settings['plugin_configuration'] = [];
    $other->set('settings', $settings)->save();

    $this->container->get('module_installer')->uninstall(['ai_avatar']);
    $this->assertFalse(Block::load('chat')->status());
    $this->assertTrue(Block::load('other')->status());
  }

  /**
   * Creates a DeepChat block.
   */
  private function chatBlock(string $placement, array $panel): Block {
    $block = Block::create([
      'id' => 'chat',
      'theme' => 'stark',
      'region' => 'content',
      'plugin' => 'ai_deepchat_block',
      'settings' => [
        'id' => 'ai_deepchat_block',
        'label' => 'Druplicon',
        'label_display' => '0',
        'provider' => 'ai_chatbot',
        'bot_name' => 'Druplicon',
        'placement' => $placement,
        'style_file' => 'module:ai_avatar:avatar.yml',
        'chat_processor_plugin' => 'ai_avatar',
        'plugin_configuration' => ['avatar' => 'druplicon'],
      ],
    ]);
    foreach ($panel as $key => $value) {
      $block->setThirdPartySetting('ai_avatar', $key, $value);
    }
    $block->save();
    return $block;
  }

  /**
   * Renders the DeepChat template as the block does.
   */
  private function renderChat(string $placement, string $processor, array $configuration): string {
    $build = [
      '#theme' => 'ai_deepchat',
      '#settings' => [
        'label' => 'Druplicon',
        'bot_name' => 'Druplicon',
        'bot_image' => '/modules/contrib/ai/modules/ai_chatbot/assets/ai-icon-gradient.svg',
        'placement' => $placement,
        'width' => '100%',
        'chat_processor_plugin' => $processor,
        'plugin_configuration' => $configuration,
      ],
      '#deepchat_settings' => ['style' => 'height: 100%;'],
      '#current_theme' => 'chatbot-stark',
    ];
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}
