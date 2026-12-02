/**
 * @param Drupal
 * @param once
 * @file
 * The avatar in Drupal AI's Assistant (the toolbar placement).
 *
 * The AI Chatbot module's bot icon opens and closes the Assistant. Here, the
 * header's button shows or hides the avatar, and each browser remembers how
 * its person left it. While the Assistant is closed or the avatar is hidden,
 * the avatar rests: it is not on the page, it does not speak, and its
 * cameras and voice stop.
 */
((Drupal, once) => {
  const KEY = 'aiAvatarVisible';

  /**
   * Reads whether the person wants to see this avatar.
   *
   * @param {string} id
   *   The avatar.
   *
   * @return {boolean}
   *   TRUE unless they hid it.
   */
  function wanted(id) {
    try {
      return window.localStorage.getItem(`${KEY}:${id}`) !== 'no';
    } catch (error) {
      return true;
    }
  }

  /**
   * Remembers whether the person wants to see this avatar.
   *
   * @param {string} id
   *   The avatar.
   * @param {boolean} visible
   *   Whether they do.
   */
  function remember(id, visible) {
    try {
      window.localStorage.setItem(`${KEY}:${id}`, visible ? 'yes' : 'no');
    } catch (error) {
      // The choice lasts this visit.
    }
  }

  /**
   * Whether the Assistant is open (the AI Chatbot module's own state).
   *
   * @return {boolean}
   *   TRUE when it is open.
   */
  function isOpen() {
    return document.body.classList.contains('ai-chatbot-opened');
  }

  /**
   * Shows or hides the avatar of one Assistant.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.aiAvatarAssistant = {
    attach(context) {
      once('ai-avatar-assistant', '.ai-avatar-assistant', context).forEach(
        (container) => {
          const block = container.closest('[data-ai-avatar]');
          const toggle = container.querySelector(
            '.ai-avatar-assistant__toggle',
          );
          if (!block || !toggle) {
            return;
          }
          const id = block.dataset.aiAvatar;
          let visible = wanted(id);

          const apply = (announce) => {
            const resting = !visible || !isOpen();
            block.toggleAttribute('data-avatar-hidden', !visible);
            document.body.toggleAttribute('data-ai-avatar-resting', resting);
            const label = visible
              ? toggle.dataset.hideLabel
              : toggle.dataset.showLabel;
            toggle.setAttribute('aria-pressed', String(visible));
            toggle.setAttribute('aria-label', label);
            toggle.title = label;
            const avatar = block.aiAvatar;
            if (avatar) {
              const wasResting = avatar.hidden;
              avatar.hidden = resting;
              if (resting) {
                avatar.pause();
              } else if (wasResting && avatar.flyer) {
                // Off the page, the free avatar could not measure itself:
                // it finds its corner again once it is back.
                requestAnimationFrame(() => avatar.rest());
              }
            }
            if (announce) {
              Drupal.announce(
                visible
                  ? Drupal.t('The avatar is shown.')
                  : Drupal.t('The avatar is hidden.'),
              );
            }
          };

          toggle.addEventListener('click', () => {
            visible = !visible;
            remember(id, visible);
            apply(true);
          });
          // The bot icon and the Assistant's close button change the body's
          // class: the avatar rests while the Assistant is closed.
          new MutationObserver(() => apply(false)).observe(document.body, {
            attributes: true,
            attributeFilter: ['class'],
          });
          // The avatar is made once its chat is ready: apply then too.
          new MutationObserver((changes, observer) => {
            if (block.aiAvatar) {
              observer.disconnect();
              apply(false);
            }
          }).observe(block, { childList: true, subtree: true });
          apply(false);
        },
      );
    },
  };
})(Drupal, once);
