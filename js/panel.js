/**
 * @param Drupal
 * @param drupalSettings
 * @param once
 * @file
 * A Drupal AI chatbot drawn as an assistant panel.
 *
 * For the "left" and "sidebar" placements of the DeepChat block: a header
 * with the chatbot's name and picture and a menu (a new chat; for the "left"
 * placement, how the panel is shown: a sidebar, wide, floating or hidden
 * behind a button), the starters and topics set on the block on an empty
 * conversation (a click puts the words in the message box), its quick
 * replies under the chat (a click sends them), and three dots on the send
 * button while the answer is on its way. How the panel is shown is kept on
 * the person's account and in the browser, for wide and for narrow screens:
 * on a narrow screen (a phone) the panel starts hidden behind its button with
 * the avatar's face, so the page stays usable.
 */
((Drupal, drupalSettings, once) => {
  const VIEWS = ['sidebar', 'wide', 'float', 'closed'];
  // Under this width the page has no room beside the panel.
  const NARROW = '(max-width: 767.98px)';
  // Links in an answer go to web, mail and phone addresses and to this site.
  const SAFE_LINK = /^(https?:|mailto:|tel:|#|\/(?!\/))/i;

  /**
   * Reads a value kept in this browser.
   *
   * @param {string} key
   *   The key.
   *
   * @return {string|null}
   *   The value, or NULL.
   */
  function recall(key) {
    try {
      return window.localStorage.getItem(key);
    } catch (error) {
      return null;
    }
  }

  /**
   * Keeps a value in this browser, when it may.
   *
   * @param {string} key
   *   The key.
   * @param {string} value
   *   The value.
   */
  function remember(key, value) {
    try {
      window.localStorage.setItem(key, value);
    } catch (error) {
      // A private window: the panel still works, it just does not remember.
    }
  }

  /**
   * Escapes text for HTML.
   *
   * @param {string} text
   *   The text.
   *
   * @return {string}
   *   The escaped text.
   */
  function escapeHtml(text) {
    const box = document.createElement('div');
    box.textContent = text;
    return box.innerHTML;
  }

  /**
   * Resolves once the DeepChat element has drawn its message box.
   *
   * @param {HTMLElement} chat
   *   The <deep-chat> element.
   *
   * @return {Promise}
   *   Resolves with the element.
   */
  function whenDrawn(chat) {
    return customElements.whenDefined('deep-chat').then(
      () =>
        new Promise((resolve) => {
          const check = () => {
            if (chat.shadowRoot && chat.shadowRoot.querySelector('#input')) {
              resolve(chat);
            } else {
              setTimeout(check, 150);
            }
          };
          check();
        }),
    );
  }

  /**
   * Removes the address of links an answer should not have.
   *
   * @param {ShadowRoot} root
   *   The chat's shadow root.
   */
  function guardLinks(root) {
    root.querySelectorAll('a[href]').forEach((link) => {
      if (!SAFE_LINK.test((link.getAttribute('href') || '').trim())) {
        link.removeAttribute('href');
        link.setAttribute('aria-disabled', 'true');
      }
    });
  }

  /**
   * Puts words in the message box, as if typed, and leaves the caret after.
   *
   * @param {HTMLElement} chat
   *   The <deep-chat> element.
   * @param {string} text
   *   The words.
   */
  function fillMessageBox(chat, text) {
    const input =
      chat.shadowRoot && chat.shadowRoot.querySelector('#text-input');
    if (!input) {
      return;
    }
    input.textContent = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.focus();
    const range = document.createRange();
    range.selectNodeContents(input);
    range.collapse(false);
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
  }

  /**
   * One chatbot drawn as a panel.
   */
  class ChatPanel {
    constructor(container, wrapper, settings) {
      this.container = container;
      this.settings = settings;
      this.block = wrapper.dataset.aiAvatarPanel;
      this.key = `ai_avatar.panel.${this.block}`;
      this.narrow = window.matchMedia(NARROW).matches;
      this.chat = container.querySelector('deep-chat');
      this.title = (
        container.querySelector('.ai-chat-panel__title') || { textContent: '' }
      ).textContent.trim();
      this.menu = container.querySelector('.ai-chat-panel__dropdown');
      this.toggle = container.querySelector('.ai-chat-panel__menu-toggle');
      this.launcher =
        wrapper.querySelector('.ai-chat-panel__launcher') ||
        container.parentNode.querySelector('.ai-chat-panel__launcher');
      this.docked = container.classList.contains('left');
      this.suggested = false;
      this.wireMenu();
      if (this.docked) {
        this.setView(this.chosenView(), false);
        this.wireDrag();
      }
      this.buildQuickReplies();
      whenDrawn(this.chat).then(() => this.wireChat());
    }

    // The menu, and the header's buttons.
    wireMenu() {
      this.container.addEventListener('click', (event) => {
        const toggle = event.target.closest('.ai-chat-panel__menu-toggle');
        if (toggle) {
          this.openMenu(this.menu.hidden);
          return;
        }
        // The panel itself carries data-view: only its buttons are views.
        const item = event.target.closest('button[data-view]');
        if (item) {
          this.openMenu(false);
          this.setView(item.dataset.view);
          return;
        }
        if (event.target.closest('.ai-chat-panel__wider')) {
          this.setView(this.view === 'wide' ? 'sidebar' : 'wide');
          return;
        }
        if (event.target.closest('.ai-chat-panel__new')) {
          this.openMenu(false);
          this.newChat(event);
        }
      });
      document.addEventListener('click', (event) => {
        if (
          !this.menu.hidden &&
          !event.target.closest('.ai-chat-panel__menu')
        ) {
          this.openMenu(false);
        }
      });
      this.container.addEventListener('keydown', (event) => {
        if (this.menu.hidden) {
          return;
        }
        if (event.key === 'Escape') {
          this.openMenu(false);
          this.toggle.focus();
          return;
        }
        // The arrow keys, Home and End move through the menu's items.
        const items = [...this.menu.querySelectorAll('button')];
        const at = items.indexOf(document.activeElement);
        const moves = {
          ArrowDown: (at + 1) % items.length,
          ArrowUp: (at - 1 + items.length) % items.length,
          Home: 0,
          End: items.length - 1,
        };
        if (event.key in moves && items.length) {
          event.preventDefault();
          items[moves[event.key]].focus();
        }
      });
      if (this.launcher) {
        this.launcher.addEventListener('click', () => {
          this.setView(recall(`${this.key}.open`) || 'sidebar');
          const button = this.container.querySelector(
            '.ai-chat-panel__menu-toggle',
          );
          if (button) {
            button.focus();
          }
        });
      }
    }

    openMenu(open) {
      this.menu.hidden = !open;
      this.toggle.setAttribute('aria-expanded', String(open));
      if (open) {
        const first = this.menu.querySelector('button');
        if (first) {
          first.focus();
        }
      }
    }

    /**
     * The view the person chose for this kind of screen, or the default.
     *
     * Their account comes first, then this browser; with no choice, the panel
     * is a sidebar on a wide screen and hidden behind its button on a narrow
     * one.
     *
     * @return {string}
     *   A view.
     */
    chosenView() {
      const kind = this.narrow ? 'narrow' : 'view';
      const account = Drupal.aiAvatarChoices
        ? Drupal.aiAvatarChoices.get(`${kind}.${this.block}`)
        : '';
      const chosen = account || recall(`${this.key}.${kind}`);
      if (VIEWS.includes(chosen)) {
        return chosen;
      }
      return this.narrow ? 'closed' : 'sidebar';
    }

    // How the panel is shown: a sidebar, wide, floating, or hidden.
    setView(view, keep = true) {
      if (!this.docked || !VIEWS.includes(view)) {
        return;
      }
      this.view = view;
      this.container.dataset.view = view;
      this.container.hidden = view === 'closed';
      if (this.launcher) {
        this.launcher.hidden = view !== 'closed';
      }
      this.container
        .querySelectorAll('[role="menuitemradio"][data-view]')
        .forEach((item) =>
          item.setAttribute('aria-checked', String(item.dataset.view === view)),
        );
      const wider = this.container.querySelector('.ai-chat-panel__wider');
      if (wider) {
        wider.setAttribute('aria-pressed', String(view === 'wide'));
        const label =
          view === 'wide' ? Drupal.t('Narrower') : Drupal.t('Wider');
        wider.setAttribute('aria-label', label);
        wider.title = label;
      }
      if (view !== 'float') {
        ['left', 'top', 'right', 'bottom'].forEach((side) => {
          this.container.style[side] = '';
        });
      } else {
        this.placeFloating();
      }
      if (keep) {
        const kind = this.narrow ? 'narrow' : 'view';
        remember(`${this.key}.${kind}`, view);
        if (Drupal.aiAvatarChoices) {
          Drupal.aiAvatarChoices.set(`${kind}.${this.block}`, view);
        }
        if (view !== 'closed') {
          remember(`${this.key}.open`, view);
        }
      }
      if (view === 'closed' && keep && this.launcher) {
        this.launcher.focus();
      }
      window.dispatchEvent(new Event('resize'));
    }

    // Floating: moved by its header, kept inside the window.
    placeFloating(x, y) {
      let left = x;
      let top = y;
      if (left === undefined) {
        let saved = null;
        try {
          saved = JSON.parse(recall(`${this.key}.position`) || 'null');
        } catch (error) {
          saved = null;
        }
        if (!saved || !Number.isFinite(saved.x) || !Number.isFinite(saved.y)) {
          return;
        }
        left = saved.x;
        top = saved.y;
      }
      const box = this.container.getBoundingClientRect();
      // Never under the toolbar or a sidebar Drupal displaces the page for,
      // and never out of the window.
      const offset = (edge) =>
        parseFloat(
          getComputedStyle(document.documentElement).getPropertyValue(
            `--drupal-displace-offset-${edge}`,
          ),
        ) || 0;
      const below = offset('top');
      const from = offset('left');
      const to = window.innerWidth - offset('right') - box.width;
      left = Math.min(Math.max(from, left), Math.max(from, to));
      top = Math.min(
        Math.max(below, top),
        Math.max(below, window.innerHeight - 64),
      );
      Object.assign(this.container.style, {
        left: `${left}px`,
        top: `${top}px`,
        right: 'auto',
        bottom: 'auto',
      });
    }

    wireDrag() {
      const head = this.container.querySelector('.ai-chat-panel__head');
      head.addEventListener('pointerdown', (event) => {
        if (
          this.view !== 'float' ||
          event.button !== 0 ||
          event.target.closest('button, a, input, .ai-chat-panel__dropdown')
        ) {
          return;
        }
        const box = this.container.getBoundingClientRect();
        const dx = event.clientX - box.left;
        const dy = event.clientY - box.top;
        let moved = false;
        head.setPointerCapture(event.pointerId);
        this.container.classList.add('is-dragging');
        const move = (moving) => {
          moved = true;
          this.placeFloating(moving.clientX - dx, moving.clientY - dy);
        };
        const up = () => {
          head.removeEventListener('pointermove', move);
          head.removeEventListener('pointerup', up);
          this.container.classList.remove('is-dragging');
          if (moved) {
            const placed = this.container.getBoundingClientRect();
            remember(
              `${this.key}.position`,
              JSON.stringify({
                x: Math.round(placed.left),
                y: Math.round(placed.top),
              }),
            );
          }
        };
        head.addEventListener('pointermove', move);
        head.addEventListener('pointerup', up);
      });
      window.addEventListener('resize', () => {
        if (this.view === 'float') {
          this.placeFloating();
        }
      });
    }

    // Quick replies: one click sends the words.
    buildQuickReplies() {
      const box = this.container.querySelector('.ai-chat-panel__quick');
      const replies = this.settings.quickReplies || [];
      if (!box || !replies.length) {
        return;
      }
      replies.forEach((reply) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ai-chat-panel__reply';
        button.textContent = reply;
        button.addEventListener('click', () => {
          if (typeof this.chat.submitUserMessage === 'function') {
            this.chat.submitUserMessage({ text: reply });
          }
        });
        box.append(button);
      });
      box.hidden = false;
    }

    // The conversation itself.
    wireChat() {
      const { chat } = this;
      const root = chat.shadowRoot;
      this.placeholder();
      // DeepChat draws its message box again after a new chat.
      chat.addEventListener('render', () => this.placeholder());
      guardLinks(root);
      new MutationObserver(() => guardLinks(root)).observe(root, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['href'],
      });
      this.nameButtons();
      new MutationObserver(() => this.nameButtons()).observe(root, {
        childList: true,
        subtree: true,
      });
      root.addEventListener('click', (event) => {
        const starter = event.target.closest('.ai-chat-starter');
        if (starter) {
          fillMessageBox(chat, starter.textContent.trim());
          return;
        }
        const topic = event.target.closest('.ai-chat-topic');
        if (topic) {
          fillMessageBox(
            chat,
            Drupal.t('Tell me about @topic', {
              '@topic': topic.textContent.trim(),
            }),
          );
        }
      });
      chat.addEventListener('new-message', (event) => {
        const detail = event.detail || {};
        const message = detail.message || {};
        if (detail.isHistory) {
          return;
        }
        if (message.role === 'user') {
          this.working(true);
        } else {
          this.working(false);
        }
      });
      chat.addEventListener('error', () => this.working(false));
      chat.addEventListener('clear-messages', () => {
        this.suggested = false;
        setTimeout(() => this.suggest(), 300);
      });
      this.suggest();
    }

    placeholder() {
      if (this.title && typeof this.chat.setPlaceholderText === 'function') {
        this.chat.setPlaceholderText(
          Drupal.t('Message @name', { '@name': this.title }),
        );
      }
    }

    // DeepChat's send and microphone buttons have no name of their own.
    nameButtons() {
      const root = this.chat.shadowRoot;
      [
        [
          ':is(.input-button.inside-right, .input-button.inside-end, #submit-button):not(#microphone-button)',
          Drupal.t('Send the message'),
        ],
        ['#microphone-button', Drupal.t('Speak the message')],
      ].forEach(([selector, label]) => {
        root.querySelectorAll(selector).forEach((button) => {
          if (!button.getAttribute('aria-label')) {
            button.setAttribute('aria-label', label);
          }
        });
      });
    }

    working(on) {
      this.chat.toggleAttribute('data-ai-avatar-working', on);
      this.container.toggleAttribute('data-working', on);
      clearTimeout(this.workingTimer);
      if (on) {
        // An answer that never comes does not keep the dots for ever.
        this.workingTimer = setTimeout(() => this.working(false), 120000);
      }
    }

    // What to ask first, on an empty conversation.
    suggest() {
      const starters = this.settings.starters || [];
      const topics = this.settings.topics || [];
      if (this.suggested || (!starters.length && !topics.length)) {
        return;
      }
      const messages =
        typeof this.chat.getMessages === 'function'
          ? this.chat.getMessages()
          : [];
      const history =
        (drupalSettings.ai_deepchat && drupalSettings.ai_deepchat.messages) ||
        [];
      if (messages.length || history.length) {
        return;
      }
      const buttons = starters
        .map(
          (starter) =>
            `<button type="button" class="ai-chat-starter">${escapeHtml(starter)}</button>`,
        )
        .join('');
      const chips = topics.length
        ? `<div class="ai-chat-topics" role="group" aria-label="${escapeHtml(Drupal.t('Topics'))}">${topics
            .map(
              (topic) =>
                `<button type="button" class="ai-chat-topic">${escapeHtml(topic)}</button>`,
            )
            .join('')}</div>`
        : '';
      const html = `<div class="deep-chat-temporary-message ai-chat-starters"><p class="ai-chat-starters__intro">${escapeHtml(
        Drupal.t('Try asking'),
      )}</p>${buttons}${chips}</div>`;
      try {
        this.chat.addMessage({ role: 'ai', html });
        this.suggested = true;
      } catch (error) {
        setTimeout(() => this.suggest(), 400);
      }
    }

    // A new chat: the conversation so far is forgotten.
    newChat(event) {
      const question = Drupal.t(
        'Start a new chat? The conversation so far is forgotten.',
      );
      // eslint-disable-next-line no-alert
      if (!window.confirm(question)) {
        return;
      }
      // A chat with a thread on the server (an AI Assistant's) starts a new
      // one there; a chat without (an avatar's) is only cleared here.
      const thread =
        drupalSettings.ai_deepchat && drupalSettings.ai_deepchat.thread_id;
      if (thread && typeof Drupal.clearDeepchatMessages === 'function') {
        Drupal.clearDeepchatMessages(event);
      } else if (typeof this.chat.clearMessages === 'function') {
        // TRUE brings the first message back.
        this.chat.clearMessages(true);
      }
      this.working(false);
      this.suggested = false;
      setTimeout(() => this.suggest(), 600);
    }
  }

  /**
   * Keeps one guide's chat panel on a page: the last, the one Drupal AI's
   * chatbot script starts.
   *
   * A person whose roles match two spaces' guides would get two panels docked
   * on top of each other, and only one of them works; the others are taken
   * out.
   */
  function keepOneGuide() {
    const panels = [...document.querySelectorAll('[data-ai-avatar-panel]')];
    panels
      .filter((wrapper) => wrapper.querySelector('deep-chat'))
      .slice(0, -1)
      .forEach((wrapper) => wrapper.remove());
  }

  /**
   * Draws each chatbot of a panel placement as a panel.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.aiAvatarPanel = {
    attach(context) {
      keepOneGuide();
      once('ai-avatar-panel', '.ai-chat-panel', context).forEach(
        (container) => {
          const wrapper = container.closest('[data-ai-avatar-panel]');
          if (!wrapper) {
            return;
          }
          const settings =
            (drupalSettings.aiAvatarPanel || {})[
              wrapper.dataset.aiAvatarPanel
            ] || {};
          container.aiChatPanel = new ChatPanel(container, wrapper, settings);
        },
      );
    },
  };
})(Drupal, drupalSettings, once);
