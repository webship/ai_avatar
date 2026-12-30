/**
 * @file
 * Steps for the avatar of the Drupal AI chatbot (DeepChat), whose chat lives
 * in the deep-chat element's shadow DOM.
 */
const { Given, When, Then } = require('@cucumber/cucumber');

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

// Free over the page: the 3D avatar, or its picture in the 2D view.
Then(/^the avatar should be flying over the page(?: within (\d+) seconds?)?$/, async function (wait) {
  await this.page.waitForFunction(() => {
    const flyer = document.querySelector('.ai-avatar-flyer');
    return Boolean(flyer && flyer.querySelector('canvas, .ai-avatar__picture'));
  }, null, { timeout: seconds(wait, 10) });
});

Then(/^the avatar should be back in the chat(?: within (\d+) seconds?)?$/, async function (wait) {
  await this.page.waitForFunction(() => !document.querySelector('.ai-avatar-flyer')
    && Boolean(document.querySelector('[data-ai-avatar] .ai-avatar__stage canvas')), null, { timeout: seconds(wait, 10) });
});

// The avatar decided where it starts (data-free) and stays in the chat.
Then(/^the avatar should start docked in the chat$/, async function () {
  await this.page.waitForFunction(() => {
    const panel = document.querySelector('[data-ai-avatar] .ai-avatar');
    return Boolean(panel && panel.dataset.free === 'false' && !document.querySelector('.ai-avatar-flyer'));
  }, null, { timeout: 20000 });
});

// The wave of the first page of a visit: marked in the session storage.
Then(/^the avatar should have greeted in this visit$/, async function () {
  await this.page.waitForFunction(() => {
    const block = document.querySelector('[data-ai-avatar]');
    return Boolean(block && window.sessionStorage.getItem(`avatar.greeted.${block.dataset.aiAvatar}`));
  }, null, { timeout: 20000 });
});

Then(/^the avatar should (wave|not wave) when the page opens$/, async function (what) {
  await this.page.waitForFunction((expected) => {
    const panel = document.querySelector('[data-ai-avatar] .ai-avatar');
    return Boolean(panel && panel.dataset.waved === expected);
  }, String(what === 'wave'), { timeout: 20000 });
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

// The chat panel: the "left" and "sidebar" placements of the DeepChat block.
Then(/^the chat panel should be titled "([^"]*)"$/, async function (title) {
  const text = await this.page.locator('.ai-chat-panel__title').innerText();
  if (text.trim() !== title) {
    throw new Error(`The chat panel is titled "${text.trim()}", not "${title}".`);
  }
});

Then(/^the chat panel should show the Druplicon's picture$/, async function () {
  await this.page.waitForFunction(() => {
    const picture = document.querySelector('.ai-chat-panel__picture img');
    return Boolean(picture && picture.complete && picture.naturalWidth > 0
      && picture.getAttribute('src').includes('druplicon-face.png'));
  }, null, { timeout: 10000 });
});

When(/^I pick the conversation starter "([^"]*)"$/, async function (starter) {
  await this.page.locator('deep-chat .ai-chat-starter', { hasText: starter }).click();
});

Then(/^the message box should say "([^"]*)"$/, async function (text) {
  await this.page.waitForFunction((expected) => {
    const chat = document.querySelector('.ai-chat-panel deep-chat');
    const input = chat && chat.shadowRoot && chat.shadowRoot.querySelector('#text-input');
    return Boolean(input && input.textContent.trim() === expected);
  }, text, { timeout: 5000 });
});

When(/^I press the quick reply "([^"]*)"$/, async function (reply) {
  await this.page.locator('.ai-chat-panel__reply', { hasText: reply }).click();
});

Then(/^the conversation starters should be (gone|offered)$/, async function (state) {
  await this.page.waitForFunction((offered) => {
    const chat = document.querySelector('.ai-chat-panel deep-chat');
    const count = chat && chat.shadowRoot ? chat.shadowRoot.querySelectorAll('.ai-chat-starter').length : 0;
    return offered ? count > 0 : count === 0;
  }, state === 'offered', { timeout: 10000 });
});

Then(/^the avatar chatbot should not show "([^"]*)"$/, async function (text) {
  const shown = await this.page.evaluate((expected) => {
    const chat = document.querySelector('.ai-chat-panel deep-chat');
    const bubbles = chat && chat.shadowRoot ? chat.shadowRoot.querySelectorAll('.message-bubble') : [];
    return [...bubbles].some((bubble) => bubble.textContent.includes(expected));
  }, text);
  if (shown) {
    throw new Error(`The chat still shows "${text}".`);
  }
});

When(/^I show the chat panel as "([^"]*)"$/, async function (view) {
  await this.page.getByRole('button', { name: 'Chat options', exact: true }).click();
  await this.page.getByRole('menuitemradio', { name: view, exact: true }).click();
});

Then(/^the chat panel should be shown as "([^"]*)"$/, async function (view) {
  await this.page.waitForFunction((expected) => {
    const panel = document.querySelector('.ai-chat-panel');
    return Boolean(panel && panel.dataset.view === expected && !panel.hidden);
  }, view, { timeout: 5000 });
});

When(/^I hide the chat panel$/, async function () {
  await this.page.locator('.ai-chat-panel__hide').click();
});

Then(/^the chat panel should be hidden behind its button$/, async function () {
  await this.page.waitForFunction(() => {
    const panel = document.querySelector('.ai-chat-panel');
    const launcher = document.querySelector('.ai-chat-panel__launcher');
    return Boolean(panel && panel.hidden && launcher && !launcher.hidden);
  }, null, { timeout: 5000 });
});

Then(/^the chat panel's button should show the avatar's face$/, async function () {
  await this.page.waitForFunction(() => {
    const face = document.querySelector('.ai-chat-panel__launcher img.ai-avatar__face');
    return Boolean(face && face.complete && face.naturalWidth > 0);
  }, null, { timeout: 10000 });
});

// What the browser speaks is recorded, before the page loads: the browser's
// voice is replaced by one that only notes the words.
const RECORD_SPEECH = () => {
  window.__avatarSpoken = [];
  if (!('speechSynthesis' in window)) return;
  window.speechSynthesis.speak = (utterance) => {
    window.__avatarSpoken.push(utterance.text);
    setTimeout(() => {
      if (utterance.onstart) utterance.onstart();
      if (utterance.onend) utterance.onend();
    }, 10);
  };
};

Given(/^the browser records what the avatar speaks$/, async function () {
  await this.page.addInitScript(RECORD_SPEECH);
});

// A message sent by the page itself, not by the person: no click, no key.
When(/^I send "([^"]*)" to the avatar chatbot without using the page$/, async function (message) {
  await this.page.evaluate((text) => {
    document.querySelector('[data-ai-avatar] deep-chat').submitUserMessage({ text });
  }, message);
});

Then(/^the avatar should have spoken nothing$/, async function () {
  const spoken = await this.page.evaluate(() => window.__avatarSpoken || []);
  if (spoken.length) {
    throw new Error(`The avatar spoke: ${JSON.stringify(spoken)}.`);
  }
});

Then(/^the avatar should say aloud "([^"]*)"(?: within (\d+) seconds?)?$/, { timeout: 120 * 1000 }, async function (text, wait) {
  await this.page.waitForFunction((expected) => (window.__avatarSpoken || [])
    .some((said) => said.includes(expected)), text, { timeout: seconds(wait, 30) });
});

Then(/^the avatar's caption should say "([^"]*)"(?: within (\d+) seconds?)?$/, { timeout: 120 * 1000 }, async function (text, wait) {
  await this.page.waitForFunction((expected) => {
    const caption = document.querySelector('.ai-avatar-caption[aria-live]');
    return Boolean(caption && !caption.hidden && caption.textContent.includes(expected));
  }, text, { timeout: seconds(wait, 30) });
});

// The page puts something to use right where the free avatar is.
When(/^a (button|field|dialog) comes where the free avatar is$/, async function (kind) {
  await this.page.evaluate((what) => {
    const own = document.querySelector('.ai-avatar-flyer').getBoundingClientRect();
    const element = document.createElement(what === 'field' ? 'input' : what);
    if (what === 'field') {
      element.setAttribute('aria-label', 'A test field');
    } else {
      element.textContent = what === 'dialog' ? 'A test dialog' : 'A test button';
    }
    if (what === 'dialog') {
      element.setAttribute('open', '');
    }
    Object.assign(element.style, {
      position: 'fixed',
      margin: '0',
      left: `${own.left + own.width / 4}px`,
      top: `${own.top + own.height / 4}px`,
      width: `${own.width / 2}px`,
      height: `${own.height / 2}px`,
      zIndex: '1',
    });
    element.className = 'ai-avatar-test-control';
    document.body.append(element);
  }, kind);
});

Then(/^the free avatar should not cover it(?: within (\d+) seconds?)?$/, async function (wait) {
  await this.page.waitForFunction(() => {
    const flyer = document.querySelector('.ai-avatar-flyer');
    const control = document.querySelector('.ai-avatar-test-control');
    // Where it settles, not where it passes.
    if (!flyer || !control || flyer.dataset.flying) return false;
    const a = flyer.getBoundingClientRect();
    const b = control.getBoundingClientRect();
    return a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom;
  }, null, { timeout: seconds(wait, 10) });
  await this.page.evaluate(() => document.querySelectorAll('.ai-avatar-test-control').forEach((e) => e.remove()));
});

// The person's choices for the chat, kept on their account, are forgotten,
// so a scenario starts with the defaults.
Given(/^my choices for the chat are forgotten$/, async function () {
  const status = await this.page.evaluate(async () => {
    const token = await (await fetch('/session/token', { credentials: 'same-origin' })).text();
    const response = await fetch('/ai-avatar/choices', {
      method: 'DELETE',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': token },
    });
    return response.status;
  });
  if (status !== 200) {
    throw new Error(`The site answered ${status} when asked to forget the choices.`);
  }
});

// The choices the person made reached their account (js/choices.js).
Then(/^my choices should be kept on my account$/, async function () {
  await this.page.waitForFunction(() => Boolean(window.Drupal && Drupal.aiAvatarChoices
    && !Drupal.aiAvatarChoices.saving()), null, { timeout: 10000 });
});

When(/^I open the chat panel from its button$/, async function () {
  await this.page.locator('.ai-chat-panel__launcher').click();
});

// A new chat asks first; the person says yes.
When(/^I start a new chat$/, async function () {
  this.page.once('dialog', (dialog) => dialog.accept());
  await this.page.getByRole('button', { name: 'Chat options', exact: true }).click();
  await this.page.getByRole('menuitem', { name: 'New chat', exact: true }).click();
});

// A test microphone: the browser's speech recognition is replaced, before the
// page loads, by one that hears what a step says, so the ear can be tested
// without a voice.
const TEST_MICROPHONE = () => {
  const ears = [];
  class TestRecognition {
    constructor() {
      this.continuous = false;
      this.interimResults = false;
      this.lang = 'en';
      this.running = false;
      ears.push(this);
    }

    start() {
      this.running = true;
      setTimeout(() => this.onstart && this.onstart(), 0);
    }

    stop() {
      if (!this.running) return;
      this.running = false;
      setTimeout(() => this.onend && this.onend(), 10);
    }

    abort() {
      this.running = false;
    }
  }
  window.SpeechRecognition = TestRecognition;
  window.webkitSpeechRecognition = TestRecognition;
  window.__avatarHear = (text) => {
    const ear = [...ears].reverse().find((one) => one.running);
    if (!ear) return false;
    const result = [{ transcript: text }];
    result.isFinal = true;
    ear.onresult({ resultIndex: 0, results: [result] });
    return true;
  };
};

Given(/^the browser hears with a test microphone$/, async function () {
  await this.page.addInitScript(TEST_MICROPHONE);
});

When(/^the test microphone hears "([^"]*)"$/, async function (text) {
  await this.page.waitForFunction(() => window.__avatarHear && document.querySelector('[data-ear]:not([data-ear=""])'), null, { timeout: 10000 });
  const heard = await this.page.evaluate((said) => window.__avatarHear(said), text);
  if (!heard) {
    throw new Error('The microphone is not listening.');
  }
});

When(/^I press the avatar's "([^"]*)" button$/, async function (label) {
  await this.page.locator('.ai-avatar__button', { hasText: label }).first().click();
});
