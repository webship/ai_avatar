/**
 * @file
 * Steps for the avatar in Drupal AI's Assistant (the toolbar placement).
 */
const { When, Then } = require('@cucumber/cucumber');

const resting = () => document.body.hasAttribute('data-ai-avatar-resting');

When(/^I open the Assistant from its bot icon$/, async function () {
  await this.page.locator('.button--ai-chatbot').first().click();
  await this.page.waitForFunction(() => document.body.classList.contains('ai-chatbot-opened'));
});

Then(/^the Assistant should be open$/, async function () {
  await this.page.waitForFunction(() => {
    const assistant = document.querySelector('.ai-avatar-assistant');
    return document.body.classList.contains('ai-chatbot-opened')
      && assistant && assistant.getBoundingClientRect().width > 0;
  });
});

Then(/^the Assistant should be titled "([^"]*)" with the avatar's face$/, async function (title) {
  const header = this.page.locator('.ai-avatar-assistant__title');
  await header.filter({ hasText: title }).waitFor();
  await header.locator('img.ai-avatar-assistant__face[src*="druplicon"]').waitFor();
});

When(/^I press the Assistant's "([^"]*)" button$/, async function (label) {
  await this.page.locator(`.ai-avatar-assistant__toggle[aria-label="${label}"]`).click();
});

Then(/^the avatar should be (hidden|shown) in the Assistant$/, async function (state) {
  const hidden = state === 'hidden';
  await this.page.waitForFunction((wanted) => {
    const block = document.querySelector('[data-ai-avatar]');
    const toggle = document.querySelector('.ai-avatar-assistant__toggle');
    return Boolean(block && toggle)
      && block.hasAttribute('data-avatar-hidden') === wanted
      && toggle.getAttribute('aria-pressed') === String(!wanted)
      && document.body.hasAttribute('data-ai-avatar-resting') === wanted;
  }, hidden);
});

When(/^I close the Assistant$/, async function () {
  await this.page.locator('.ai-avatar-assistant .toolbar-button.close').click();
});

Then(/^the avatar should be resting$/, async function () {
  await this.page.waitForFunction(resting);
  const flyers = await this.page.locator('.ai-avatar-flyer:visible').count();
  if (flyers) {
    throw new Error('The free avatar is still on the page while the Assistant is closed.');
  }
});
