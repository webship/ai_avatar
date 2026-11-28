/**
 * @file
 * The Avatar module's own steps: what the generic steps cannot say.
 */
const { Then } = require('@cucumber/cucumber');

const seconds = (value, fallback) => (parseInt(value || String(fallback), 10)) * 1000;

// The stage settles either drawn in 3D or as the still picture.
Then(/^the avatar "([^"]*)" should be drawn(?: within (\d+) seconds?)?$/, async function (id, wait) {
  await this.page.waitForFunction((avatarId) => {
    const root = document.querySelector(`.avatar[data-avatar-id="${avatarId}"]`);
    return root && (root.classList.contains('avatar--ready') || root.classList.contains('avatar--flat'));
  }, id, { timeout: seconds(wait, 30) });
});

Then(/^the avatar "([^"]*)" should be drawn in 3D(?: within (\d+) seconds?)?$/, async function (id, wait) {
  await this.page.waitForFunction((avatarId) => {
    const root = document.querySelector(`.avatar[data-avatar-id="${avatarId}"]`);
    return root && root.classList.contains('avatar--ready');
  }, id, { timeout: seconds(wait, 30) });
});

Then(/^the avatar "([^"]*)" should say "([^"]*)"(?: within (\d+) seconds?)?$/, async function (id, text, wait) {
  await this.page.waitForFunction(([avatarId, said]) => {
    const lines = document.querySelectorAll(`.avatar[data-avatar-id="${avatarId}"] .avatar__message--avatar .avatar__text`);
    return [...lines].some((line) => line.textContent.includes(said));
  }, [id, text], { timeout: seconds(wait, 15) });
});

Then(/^(\d+) cameras? should be on for the avatar "([^"]*)"(?: within (\d+) seconds?)?$/, async function (count, id, wait) {
  await this.page.waitForFunction(([avatarId, n]) => {
    const feeds = document.querySelectorAll(`.avatar[data-avatar-id="${avatarId}"] .avatar__feed`);
    return feeds.length === n && [...feeds].every((feed) => feed.querySelector('video').videoWidth > 0);
  }, [id, parseInt(count, 10)], { timeout: seconds(wait, 10) });
});
