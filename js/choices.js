/**
 * @param Drupal
 * @param drupalSettings
 * @file
 * How a person likes the chat and its avatar, kept on their account.
 *
 * The view of a chat panel and whether the avatar flies free come with the
 * page (drupalSettings.aiAvatarChoices) for a signed-in person; a change is
 * sent to the site, a moment later, so it follows them to every device. The
 * scripts keep a copy in the browser too.
 */
((Drupal, drupalSettings) => {
  const pending = {};
  let timer = 0;
  let token = null;
  let tokenValue = '';
  let inFlight = 0;

  /**
   * The settings of the page, or nothing for a person without an account.
   *
   * @return {object}
   *   url, tokenUrl and values.
   */
  function settings() {
    return drupalSettings.aiAvatarChoices || {};
  }

  /**
   * Fetches the CSRF token of the requests, once.
   *
   * @return {Promise<string>}
   *   The token.
   */
  function csrfToken() {
    if (!token) {
      token = fetch(settings().tokenUrl, { credentials: 'same-origin' })
        .then((response) => (response.ok ? response.text() : ''))
        .then((value) => {
          tokenValue = value;
          return value;
        })
        .catch(() => '');
    }
    return token;
  }

  /**
   * Sends the choices made since the last time.
   *
   * @param {boolean} leaving
   *   TRUE when the page is going: the request outlives it, and goes only
   *   when the token is already there.
   */
  async function send(leaving) {
    clearTimeout(timer);
    const { url } = settings();
    if (!url || !Object.keys(pending).length || (leaving && !tokenValue)) {
      return;
    }
    const choices = { ...pending };
    Object.keys(pending).forEach((key) => delete pending[key]);
    inFlight += 1;
    try {
      await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: Boolean(leaving),
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': leaving ? tokenValue : await csrfToken(),
        },
        body: JSON.stringify({ choices }),
      });
    } catch (error) {
      // The browser keeps the choice; the account gets the next one.
    } finally {
      inFlight -= 1;
    }
  }

  Drupal.aiAvatarChoices = {
    /**
     * Returns a choice kept on the account, or an empty string.
     *
     * @param {string} key
     *   Such as "view.<block>", "narrow.<block>" or "free.<avatar>".
     *
     * @return {string}
     *   The choice.
     */
    get(key) {
      const values = settings().values || {};
      return typeof values[key] === 'string' ? values[key] : '';
    },

    /**
     * Keeps a choice on the account.
     *
     * @param {string} key
     *   Such as "view.<block>", "narrow.<block>" or "free.<avatar>".
     * @param {string} value
     *   The choice.
     */
    set(key, value) {
      const current = settings();
      if (!current.url) {
        return;
      }
      current.values = { ...(current.values || {}), [key]: value };
      pending[key] = value;
      csrfToken();
      clearTimeout(timer);
      timer = setTimeout(() => send(false), 500);
    },

    /**
     * Whether choices are still on their way to the account.
     *
     * @return {boolean}
     *   TRUE until they are sent and answered.
     */
    saving() {
      return inFlight > 0 || Object.keys(pending).length > 0;
    },
  };

  window.addEventListener('pagehide', () => send(true));
})(Drupal, drupalSettings);
