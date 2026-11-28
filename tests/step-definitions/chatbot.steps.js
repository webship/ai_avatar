/**
 * @file
 * Steps for the avatar of the Drupal AI chatbot (DeepChat), whose chat lives
 * in the deep-chat element's shadow DOM.
 */
const { When, Then } = require('@cucumber/cucumber');

const seconds = (value, fallback) => (parseInt(value || String(fallback), 10)) * 1000;

// The headings of the page outside the chat, that the avatar can fly to.
const pageTitle = () => {
  const title = [...document.querySelectorAll('h1')]
    .find((h1) => !h1.closest('.chat-container, .ai-avatar-flyer') && h1.textContent.trim());
  return title ? title.textContent.replace(/\s+/g, ' ').trim() : '';
};

async function sendToChatbot(page, message) {
  await page.evaluate(() => {
    const chat = document.querySelector('[data-ai-avatar] deep-chat');
    chat.shadowRoot.querySelector('#text-input').focus();
  });
  await page.keyboard.type(message);
  await page.keyboard.press('Enter');
}

// Its chat can take messages and its avatar is drawn: in 3D, or as a picture.
// Its own timeout: cucumber stops a step after 45 seconds otherwise.
Then(/^the avatar chatbot should be ready(?: within (\d+) seconds?)?$/, { timeout: 120 * 1000 }, async function (wait) {
  await this.page.waitForFunction(() => {
    const chat = document.querySelector('[data-ai-avatar] deep-chat');
    const panel = document.querySelector('[data-ai-avatar] .ai-avatar');
    return Boolean(chat && chat.shadowRoot && chat.shadowRoot.querySelector('#text-input')
      && panel && (panel.classList.contains('ai-avatar--ready') || panel.classList.contains('ai-avatar--flat')));
  }, null, { timeout: seconds(wait, 60) });
});

When(/^I send "([^"]*)" to the avatar chatbot$/, async function (message) {
  await sendToChatbot(this.page, message);
});

Then(/^the avatar chatbot should answer "([^"]*)"(?: within (\d+) seconds?)?$/, { timeout: 120 * 1000 }, async function (text, wait) {
  await this.page.waitForFunction((expected) => {
    const chat = document.querySelector('[data-ai-avatar] deep-chat');
    const bubbles = chat && chat.shadowRoot ? chat.shadowRoot.querySelectorAll('.ai-message-text, .message-bubble') : [];
    return [...bubbles].some((bubble) => bubble.textContent.includes(expected));
  }, text, { timeout: seconds(wait, 30) });
});

Then(/^the avatar should be flying over the page(?: within (\d+) seconds?)?$/, async function (wait) {
  await this.page.waitForFunction(() => {
    const flyer = document.querySelector('.ai-avatar-flyer');
    return Boolean(flyer && flyer.querySelector('canvas'));
  }, null, { timeout: seconds(wait, 10) });
});

Then(/^the avatar should be back in the chat(?: within (\d+) seconds?)?$/, async function (wait) {
  await this.page.waitForFunction(() => !document.querySelector('.ai-avatar-flyer')
    && Boolean(document.querySelector('[data-ai-avatar] .ai-avatar__stage canvas')), null, { timeout: seconds(wait, 10) });
});

// The answer carries the wish to fly: the Echo test provider repeats it.
When(/^I ask the avatar chatbot to show me the page title$/, async function () {
  const title = await this.page.evaluate(pageTitle);
  if (!title) {
    throw new Error('This page has no title for the avatar to fly to.');
  }
  await sendToChatbot(this.page, `Where is the title? [fly:${title}]`);
});

Then(/^the avatar should point at the page title(?: within (\d+) seconds?)?$/, { timeout: 120 * 1000 }, async function (wait) {
  const title = await this.page.evaluate(pageTitle);
  await this.page.waitForFunction((expected) => {
    const pointed = document.querySelector('.ai-avatar-pointed');
    return Boolean(pointed && pointed.textContent.replace(/\s+/g, ' ').trim() === expected
      && document.querySelector('.ai-avatar-flyer'));
  }, title, { timeout: seconds(wait, 30) });
});
