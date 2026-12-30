/**
 * @param Drupal
 * @param drupalSettings
 * @file
 * The avatar of a Drupal AI chatbot: above the DeepChat window, it speaks the
 * answers, moves, and sees what the person shows it with a camera.
 *
 * The DeepChat block of the AI Chatbot module talks to the "Avatar" chat
 * processor of this module. Its answers start with the avatar's gesture in
 * brackets ("[nod]") and may end with "[look]" or "[fly:<place>]"; this
 * script takes them out of what people read, makes the gesture and speaks the
 * words, once the person has used the page (a click, a key or their voice):
 * before that it speaks nothing, and the greeting is text. What it says is
 * always written too: in the chat, or in a caption line while the chat is
 * hidden. A camera turns on only when the person presses its button, after the
 * browser asks them; a badge shows while it is on, a picture goes with a
 * message only when they press "Look", and nothing is recorded. The avatar
 * stays docked in the chat by default; "Fly" takes it out to fly over the
 * page, where it can be dragged, and the choice is remembered. When an answer
 * names a place of the page, it flies there, points at it, and goes back to
 * its place once it has explained.
 */
((Drupal, drupalSettings) => {
  const VOWELS = { a: 'aa', e: 'ee', i: 'ih', o: 'oh', u: 'ou', y: 'ih' };
  const CUE = /^(\s*(?:<p>)?\s*)\[([a-z]{2,16})\]\s*/i;
  const LOOK = /\s*\[look\]\s*/gi;
  const FLY = /\s*\[fly:([^\]]{1,80})\]\s*/gi;
  // What the avatar's screen shows: JSON, base64url-encoded by the site.
  const SCREEN = /\s*\[screen:([A-Za-z0-9_-]{1,16000})\]\s*/g;

  /**
   * Reads a screen cue.
   *
   * @param {string} code
   *   The base64url text of the cue.
   *
   * @return {object|null}
   *   board, video, open and city, as the site checked them.
   */
  function screenOf(code) {
    try {
      const raw = atob(code.replace(/-/g, '+').replace(/_/g, '/'));
      const bytes = Uint8Array.from(raw, (c) => c.charCodeAt(0));
      return JSON.parse(new TextDecoder().decode(bytes));
    } catch (error) {
      return null;
    }
  }
  const CONFIRM = /\s*\[confirm:([a-f0-9]{32})\|([^\]]{1,300})\]\s*/gi;
  const GO = /\s*\[go:(\/[^\]\s\\]{0,200})\]\s*/gi;

  /**
   * The last cue of a kind: the one the site adds after the avatar's words.
   *
   * @param {string} value
   *   The answer.
   * @param {RegExp} pattern
   *   A global pattern for the cue.
   *
   * @return {Array|null}
   *   The match, or null.
   */
  function lastCue(value, pattern) {
    const all = [...value.matchAll(pattern)];
    return all.length ? all[all.length - 1] : null;
  }

  /**
   * Whether this browser can draw in 3D.
   *
   * @return {boolean}
   *   TRUE when WebGL is there.
   */
  function canDraw() {
    try {
      const probe = document.createElement('canvas');
      return Boolean(probe.getContext('webgl2') || probe.getContext('webgl'));
    } catch (error) {
      return false;
    }
  }

  // The icons of the buttons in a chat panel's dock.
  const ICONS = {
    palette:
      '<path d="M12 3a9 9 0 100 18c1 0 1.6-.8 1.3-1.7-.4-1.1.4-2.3 1.6-2.3H17a4 4 0 004-4c0-5-4-10-9-10z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7" r="1"/><circle cx="15" cy="7.5" r="1"/>',
    cube: '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
    picture:
      '<rect x="4" y="5" width="16" height="14" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="M5 18l5-5 3 3 2-2 4 4"/>',
    speaker:
      '<path d="M4 9.5h3.5L12 5v14l-4.5-4.5H4z"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.5a7.5 7.5 0 0 1 0 11"/>',
    muted:
      '<path d="M4 9.5h3.5L12 5v14l-4.5-4.5H4z"/><path d="M16 9.5l5 5M21 9.5l-5 5"/>',
    fly: '<path d="M21 3 3 10.5l7 2.5 2.5 7L21 3z"/><path d="m10 13 4.5-4.5"/>',
    camera:
      '<path d="M3 8.5A1.5 1.5 0 0 1 4.5 7h2.2l1.5-2h7.6l1.5 2h2.2A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5z"/><circle cx="12" cy="13" r="3.5"/>',
    look: '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
    ear: '<path d="M7 9a5 5 0 0 1 10 0c0 3-3 3.5-3 6.5a2.5 2.5 0 0 1-5 0"/><path d="M10 9.5a2 2 0 0 1 4 0"/>',
  };

  /**
   * Adds a button to the avatar's tools.
   *
   * In a chat panel's dock it is a round button with an icon; elsewhere it
   * is a button of the theme.
   *
   * @param {HTMLElement} parent
   *   The tools.
   * @param {string} label
   *   What it says.
   * @param {Function} action
   *   What it does.
   * @param {string} icon
   *   A key of ICONS.
   *
   * @return {HTMLButtonElement}
   *   The button.
   */
  function makeButton(parent, label, action, icon) {
    const button = document.createElement('button');
    button.type = 'button';
    if (parent.classList.contains('ai-chat-panel__dock')) {
      button.className = 'ai-avatar__button ai-avatar__button--dock';
      button.innerHTML = `<svg class="ai-avatar__icon" viewBox="0 0 24 24" aria-hidden="true">${ICONS[icon] || ''}</svg><span class="ai-avatar__label"></span>`;
      button.querySelector('.ai-avatar__label').textContent = label;
    } else {
      button.className =
        'ai-avatar__button button button--small uk-button uk-button-default uk-button-small';
      button.textContent = label;
    }
    button.setAttribute('aria-pressed', 'false');
    button.addEventListener('click', action);
    parent.append(button);
    return button;
  }

  /**
   * A 2D stage: the avatar's picture, which breathes, talks and gestures.
   *
   * It answers what the 3D stage answers, so the chat drives either the same
   * way; what a picture cannot do does nothing.
   *
   * @param {HTMLImageElement} picture
   *   The avatar's picture.
   *
   * @return {object}
   *   The stage.
   */
  function flatStage(picture) {
    let timer = 0;
    const stage = {
      talking(on) {
        picture.classList.toggle('is-talking', Boolean(on));
      },
      gesture(name) {
        picture.dataset.gesture = name;
        clearTimeout(timer);
        timer = setTimeout(() => {
          delete picture.dataset.gesture;
        }, 1200);
      },
    };
    return new Proxy(stage, {
      get: (target, key) => {
        if (key in target) {
          return target[key];
        }
        // Not a promise: "then" stays undefined.
        return key === 'then' ? undefined : () => {};
      },
    });
  }

  /**
   * Reads a choice a person made for one avatar, kept in their browser.
   *
   * Choices were once kept for all avatars at once: that old choice is read
   * when the avatar has none of its own yet, and kept as its own.
   *
   * @param {string} name
   *   The name of the choice, such as "aiAvatarFree".
   * @param {string} id
   *   The avatar.
   *
   * @return {string}
   *   What they chose, or an empty string.
   */
  function stored(name, id) {
    try {
      const own = window.localStorage.getItem(`${name}:${id}`);
      if (own !== null) {
        return own;
      }
      const old = window.localStorage.getItem(name) || '';
      if (old) {
        window.localStorage.setItem(`${name}:${id}`, old);
      }
      return old;
    } catch (error) {
      return '';
    }
  }

  /**
   * Remembers a choice a person made for one avatar.
   *
   * @param {string} name
   *   The name of the choice, such as "aiAvatarFree".
   * @param {string} id
   *   The avatar.
   * @param {string} value
   *   What they chose.
   */
  function store(name, id, value) {
    try {
      window.localStorage.setItem(`${name}:${id}`, value);
    } catch (error) {
      // The choice lasts this visit.
    }
  }

  /**
   * Whether this person wants the avatar free on the page: "yes", "no" or "".
   *
   * Their account comes first, then this browser.
   *
   * @param {string} id
   *   The avatar.
   *
   * @return {string}
   *   What they last chose, or an empty string.
   */
  function storedFree(id) {
    const account = Drupal.aiAvatarChoices
      ? Drupal.aiAvatarChoices.get(`free.${id}`)
      : '';
    return account || stored('aiAvatarFree', id);
  }

  /**
   * Remembers whether this person wants the avatar free on the page, in this
   * browser and on their account.
   *
   * @param {string} id
   *   The avatar.
   * @param {boolean} free
   *   TRUE when it flies over the page.
   */
  function storeFree(id, free) {
    store('aiAvatarFree', id, free ? 'yes' : 'no');
    if (Drupal.aiAvatarChoices) {
      Drupal.aiAvatarChoices.set(`free.${id}`, free ? 'yes' : 'no');
    }
  }

  /**
   * Reads the view a person chose last, "2d" or "3d", if any.
   *
   * @param {string} id
   *   The avatar.
   *
   * @return {string}
   *   The view, or an empty string.
   */
  function storedView(id) {
    return stored('aiAvatarView', id);
  }

  /**
   * Changes what a button says, and its icon in a dock.
   *
   * @param {HTMLButtonElement} button
   *   The button.
   * @param {string} label
   *   What it says.
   * @param {string} icon
   *   A key of ICONS, for a button in a dock.
   */
  function relabel(button, label, icon) {
    const text = button.querySelector('.ai-avatar__label');
    if (!text) {
      button.textContent = label;
      return;
    }
    text.textContent = label;
    const svg = button.querySelector('.ai-avatar__icon');
    if (svg && icon && ICONS[icon]) {
      svg.innerHTML = ICONS[icon];
    }
  }

  /**
   * Whether the person asked their system for reduced motion.
   *
   * @return {boolean}
   *   TRUE to keep still.
   */
  function reducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  /**
   * Whether an avatar greets now: once in a browser session, not on every page.
   *
   * The Avatar module's stage keeps the same mark, so the avatar greets once
   * whichever view shows it.
   *
   * @param {string} id
   *   The avatar.
   *
   * @return {boolean}
   *   TRUE the first time in this browser session.
   */
  function firstGreeting(id) {
    const name = `avatar.greeted.${id}`;
    try {
      if (window.sessionStorage.getItem(name)) {
        return false;
      }
      window.sessionStorage.setItem(name, '1');
      return true;
    } catch (error) {
      // A browser that keeps nothing for the session: the avatar stays calm.
      return false;
    }
  }

  // How long the avatar stays by a place it explained when it does not speak.
  const EXPLAIN_MS = 8000;

  // Whether the person has used the page: a click, a key or their voice. The
  // avatar speaks nothing before, as browsers ask of sound on a page.
  // Only what happens on this page counts: a click on the page before does
  // not carry over.
  let interacted = false;
  ['pointerdown', 'keydown'].forEach((type) =>
    document.addEventListener(
      type,
      () => {
        interacted = true;
      },
      { capture: true, once: true, passive: true },
    ),
  );

  // How long a caption stays after the words end.
  const CAPTION_MS = 4000;

  // What the free avatar never covers: what people click, type in or read in
  // a dialog.
  const CONTROLS =
    'a[href], button, input:not([type="hidden"]), select, textarea, summary, [role="button"], [role="link"], [role="tab"], [role="menuitem"], [role="checkbox"], [role="switch"], [contenteditable="true"], [contenteditable=""]';
  const DIALOGS =
    'dialog[open], [role="dialog"], [role="alertdialog"], [aria-modal="true"], .ui-dialog';
  // Its own parts and its chat, which it keeps off in other ways.
  const OWN =
    '.ai-avatar-flyer, .ai-chat-panel, .chat-container, .ai-avatar-screen, .ai-avatar-caption';

  /**
   * Returns the places of the page the avatar can fly to.
   *
   * @return {string[]}
   *   Menu links, headings and marked regions, at most 20.
   */
  function pagePlaces() {
    const names = [];
    const outside = (element) =>
      !element.closest(
        '.chat-container, #toolbar-administration, .ai-avatar-flyer',
      );
    document
      .querySelectorAll(
        '[data-avatar-place], nav a, main h1, main h2, main h3, h1, h2',
      )
      .forEach((element) => {
        const name = (element.dataset.avatarPlace || element.textContent || '')
          .replace(/\s+/g, ' ')
          .trim()
          .slice(0, 80);
        if (name && outside(element) && !names.includes(name)) {
          names.push(name);
        }
      });
    return names.slice(0, 20);
  }

  /**
   * Finds the element of a place the avatar was asked to fly to.
   *
   * @param {string} name
   *   The place, as the mind wrote it.
   *
   * @return {HTMLElement|null}
   *   The element, or NULL.
   */
  function findPlace(name) {
    const wanted = name.trim().toLowerCase();
    const candidates = [
      ...document.querySelectorAll('[data-avatar-place], nav a, h1, h2, h3'),
    ].filter(
      (element) =>
        !element.closest(
          '.chat-container, #toolbar-administration, .ai-avatar-flyer',
        ),
    );
    const text = (element) =>
      (element.dataset.avatarPlace || element.textContent || '')
        .replace(/\s+/g, ' ')
        .trim()
        .toLowerCase();
    return (
      candidates.find((element) => text(element) === wanted) ||
      candidates.find((element) => text(element).startsWith(wanted)) ||
      candidates.find((element) => text(element).includes(wanted)) ||
      null
    );
  }

  /**
   * Returns the words of an answer, without markup.
   *
   * @param {string} html
   *   The answer as the chatbot shows it.
   *
   * @return {string}
   *   Plain text.
   */
  function plainText(html) {
    // A parsed document runs no scripts and loads no pictures.
    const doc = new DOMParser().parseFromString(html, 'text/html');
    return (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
  }

  /**
   * The avatar of one chatbot.
   */
  class ChatbotAvatar {
    constructor(block, chat, settings) {
      this.block = block;
      this.chat = chat;
      this.settings = settings;
      this.abilities = settings.abilities || {};
      this.stage = null;
      this.muted = false;
      this.lookNext = false;
      this.cameras = new Map();
      this.build();
      this.loadStage();
      this.hook();
      if (this.abilities.microphone && !chat.speechToText) {
        chat.speechToText = { webSpeech: true };
      }
      document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
          this.pause();
        }
      });
      window.addEventListener('pagehide', () => this.pause());
    }

    build() {
      const panel = document.createElement('div');
      panel.className = 'ai-avatar';
      panel.innerHTML = `
        <div class="ai-avatar__stage"><canvas class="ai-avatar__canvas" aria-hidden="true"></canvas><img class="ai-avatar__picture" alt="" hidden></div>
        <p class="ai-avatar__state" role="status" aria-live="polite"></p>
        <div class="ai-avatar__feeds" hidden></div>
        <div class="ai-avatar__tools"></div>`;
      this.panel = panel;
      this.canvas = panel.querySelector('.ai-avatar__canvas');
      this.picture = panel.querySelector('.ai-avatar__picture');
      this.state = panel.querySelector('.ai-avatar__state');
      this.feeds = panel.querySelector('.ai-avatar__feeds');
      // In a chat panel, the buttons go to its dock, under the conversation.
      const dock = this.block.querySelector('.ai-chat-panel__dock');
      const tools = dock || panel.querySelector('.ai-avatar__tools');
      if (this.abilities.speaking && 'speechSynthesis' in window) {
        this.muteButton = makeButton(
          tools,
          Drupal.t('Mute'),
          () => {
            this.muted = !this.muted;
            this.muteButton.setAttribute('aria-pressed', String(this.muted));
            relabel(
              this.muteButton,
              this.muted ? Drupal.t('Unmute') : Drupal.t('Mute'),
              this.muted ? 'muted' : 'speaker',
            );
            if (this.muted) {
              this.stopSpeaking();
            }
          },
          'speaker',
        );
        this.setUpVolume();
      }
      if (this.abilities.moves) {
        this.flyButton = makeButton(
          tools,
          Drupal.t('Fly'),
          () => {
            storeFree(this.settings.id, !this.flyer);
            return this.flyer ? this.land() : this.takeOff();
          },
          'fly',
        );
        // It flies once the avatar is drawn.
        this.flyButton.hidden = true;
      }
      if (
        this.abilities.cameras > 0 &&
        this.abilities.canUseCameras &&
        navigator.mediaDevices &&
        navigator.mediaDevices.getUserMedia
      ) {
        this.cameraButton = makeButton(
          tools,
          Drupal.t('Camera'),
          () => (this.cameras.size ? this.stopCameras() : this.startCamera()),
          'camera',
        );
        this.lookButton = makeButton(
          tools,
          Drupal.t('Look'),
          () => {
            this.lookNext = true;
            this.lookButton.setAttribute('aria-pressed', 'true');
            this.setState(
              Drupal.t('The next message takes a picture from each camera.'),
            );
          },
          'look',
        );
        this.lookButton.hidden = true;
      }
      this.setUpEar(tools);
      this.setUpLook(tools);
      this.setUpCaption();
      if (dock && dock.children.length) {
        dock.hidden = false;
      }
      this.chat.parentNode.insertBefore(panel, this.chat);
    }

    /**
     * The volume of the voice, beside Mute: kept in the browser.
     */
    setUpVolume() {
      const saved = parseFloat(stored('aiAvatarVolume', this.settings.id));
      this.volume = Number.isFinite(saved)
        ? Math.min(1, Math.max(0, saved))
        : 1;
      const box = document.createElement('span');
      box.className = 'ai-avatar__volume';
      const slider = document.createElement('input');
      slider.type = 'range';
      slider.min = '0';
      slider.max = '100';
      slider.step = '10';
      slider.value = String(Math.round(this.volume * 100));
      slider.className = 'ai-avatar__volume-range';
      slider.setAttribute(
        'aria-label',
        Drupal.t("Volume of @name's voice", { '@name': this.settings.label }),
      );
      const show = () => {
        slider.setAttribute(
          'aria-valuetext',
          Drupal.t('@percent percent', { '@percent': slider.value }),
        );
      };
      show();
      slider.addEventListener('input', () => {
        this.volume = parseInt(slider.value, 10) / 100;
        show();
        store('aiAvatarVolume', this.settings.id, String(this.volume));
        if (this.gain) {
          this.gain.gain.value = this.volume;
        } else if (this.audio) {
          this.audio.volume = this.volume;
        }
      });
      box.append(slider);
      this.muteButton.after(box);
      this.volumeSlider = slider;
    }

    /**
     * The caption line: what the avatar says, while its chat is hidden.
     */
    setUpCaption() {
      const caption = document.createElement('p');
      caption.className = 'ai-avatar-caption';
      caption.setAttribute('role', 'status');
      caption.setAttribute('aria-live', 'polite');
      caption.hidden = true;
      document.body.append(caption);
      this.caption = caption;
      // The panel shows itself again (it tells the page with a resize): the
      // words are in the chat now.
      window.addEventListener('resize', () => {
        if (!caption.hidden && this.chat.checkVisibility()) {
          this.hideCaption();
        }
      });
    }

    /**
     * Writes what the avatar says in the caption line, when its chat is not
     * on the screen (the panel is hidden behind its button).
     *
     * @param {string} text
     *   What it says.
     */
    showCaption(text) {
      if (!this.caption) {
        return;
      }
      clearTimeout(this.captionTimer);
      const chatShown = this.chat.checkVisibility();
      if (chatShown || !text) {
        this.caption.hidden = true;
        return;
      }
      this.caption.textContent = text;
      this.caption.hidden = false;
      this.captionShown = true;
      // A short line stays long enough to be read, a long one longer.
      this.captionTimer = setTimeout(
        () => this.hideCaption(),
        CAPTION_MS + text.length * 60,
      );
    }

    /**
     * Takes the caption line away, once the words have been read.
     */
    hideCaption() {
      if (this.caption) {
        this.caption.hidden = true;
      }
    }

    /**
     * The ear of the Avatar module: listen for its name, and hold Space to talk.
     *
     * @param {HTMLElement} tools
     *   Where its button goes.
     */
    setUpEar(tools) {
      if (
        !this.abilities.microphone ||
        !Drupal.AvatarEar ||
        !Drupal.AvatarEar.supported
      ) {
        return;
      }
      const label = this.settings.label || '';
      const names = [label]
        .concat(String(this.abilities.wake_names || '').split(','))
        .map((name) => name.trim())
        .filter(Boolean);
      this.ear = new Drupal.AvatarEar({
        lang:
          (this.settings.voice && this.settings.voice.langcode) ||
          document.documentElement.lang ||
          'en',
        names,
        pauseMs: this.abilities.pause_ms,
        // While it speaks an answer, what is heard is let go.
        busy: () =>
          Boolean(
            this.speakingAi ||
            (window.speechSynthesis && window.speechSynthesis.speaking),
          ),
        onPhrase: (text) => {
          interacted = true;
          if (typeof this.chat.submitUserMessage === 'function') {
            this.chat.submitUserMessage({ text });
          }
        },
        onCalled: () => {
          this.setState(Drupal.t('Yes? I am listening.'));
          if (this.stage) {
            this.stage.gesture('nod');
          }
        },
        onState: (mode) => {
          this.block.dataset.ear = mode || '';
          if (this.wakeButton) {
            this.wakeButton.setAttribute(
              'aria-pressed',
              String(mode === 'wake'),
            );
          }
          if (mode === 'wake') {
            this.setState(
              Drupal.t('Listening for “@name”…', { '@name': label }),
            );
          } else {
            this.setState(mode ? Drupal.t('Listening…') : '');
          }
        },
        onBlocked: () =>
          this.setState(
            Drupal.t(
              'The microphone is blocked. Allow it for this site in the address bar of the browser, then press the button again.',
            ),
          ),
      });
      if (this.abilities.wake_word) {
        this.wakeButton = makeButton(
          tools,
          Drupal.t('Listen for “@name”', { '@name': label }),
          () => this.ear.wake(this.ear.mode !== 'wake'),
          'ear',
        );
      }
      if (this.abilities.space_to_talk) {
        // Hold Space anywhere on the page, when no field is being typed in. The
        // first avatar chat of the page answers it.
        const typing = (target) =>
          target &&
          (target.isContentEditable ||
            target.closest('deep-chat') ||
            /^(input|textarea|select|button)$/i.test(target.tagName));
        const first = () =>
          document.querySelector('[data-ai-avatar]') === this.block;
        document.addEventListener('keydown', (event) => {
          if (
            event.code === 'Space' &&
            !event.repeat &&
            !typing(event.target) &&
            first()
          ) {
            event.preventDefault();
            this.stopSpeaking();
            this.ear.hold();
          }
        });
        document.addEventListener('keyup', (event) => {
          if (event.code === 'Space' && !typing(event.target) && first()) {
            event.preventDefault();
            this.ear.release();
          }
        });
      }
    }

    setState(text) {
      this.state.textContent = text || '';
    }

    async loadStage() {
      const view = storedView(this.settings.id) || this.settings.view || '2d';
      if (canDraw() && this.settings.model) {
        this.viewButton = makeButton(
          this.block.querySelector('.ai-chat-panel__dock') ||
            this.panel.querySelector('.ai-avatar__tools'),
          view === '3d' ? Drupal.t('2D') : Drupal.t('3D'),
          () => this.switchView(),
          view === '3d' ? 'picture' : 'cube',
        );
      }
      if (view === '3d' && canDraw()) {
        await this.load3d();
      } else {
        this.showFlat();
      }
    }

    /**
     * Shows the avatar's picture: the 2D view.
     */
    showFlat() {
      this.panel.classList.add('ai-avatar--2d', 'ai-avatar--ready');
      const picked = this.pickedCharacter();
      this.picture.src =
        (picked && picked.picture) ||
        this.settings.picture ||
        this.settings.icon ||
        '';
      this.picture.hidden = false;
      this.stage = flatStage(this.picture);
      if (this.flyButton) {
        this.flyButton.hidden = false;
      }
      this.greet();
      this.goFree();
    }

    /**
     * Waves once in a browser session, not on every page.
     */
    greet() {
      if (this.greeted) {
        return;
      }
      this.greeted = true;
      const first = !reducedMotion() && firstGreeting(this.settings.id);
      this.panel.dataset.waved = String(first);
      if (first) {
        this.stage.gesture('appear');
        this.stage.gesture('wave');
      }
    }

    /**
     * Switches between the 2D and the 3D view, and remembers it.
     */
    async switchView() {
      // Change the view at home, then let it out again.
      const wasFree = Boolean(this.flyer);
      if (wasFree) {
        await this.land();
      }
      const to = this.panel.classList.contains('ai-avatar--2d') ? '3d' : '2d';
      store('aiAvatarView', this.settings.id, to);
      relabel(
        this.viewButton,
        to === '3d' ? Drupal.t('2D') : Drupal.t('3D'),
        to === '3d' ? 'picture' : 'cube',
      );
      // The button is at the foot of the panel: bring the avatar back into
      // view, so the person sees the switch.
      this.panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      if (to === '2d') {
        this.showFlat();
        return;
      }
      this.panel.classList.remove('ai-avatar--2d');
      this.picture.hidden = true;
      if (this.stage3d) {
        this.stage = this.stage3d;
        if (this.flyButton) {
          this.flyButton.hidden = false;
        }
        if (wasFree) {
          this.takeOff();
        }
        return;
      }
      await this.load3d();
    }

    /**
     * Loads the 3D stage: the 3D view.
     */
    async load3d() {
      const still = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
      ).matches;
      try {
        const module = await import(this.settings.stage);
        this.stage = await module.createStage(this.canvas, {
          model: (this.pickedCharacter() || {}).model || this.settings.model,
          colors: this.look.colors,
          hidden: this.look.hidden || [],
          moves: Boolean(this.abilities.moves) && !still,
          // The site's own moves (the avatar studio), which its mind may name.
          customMoves:
            (drupalSettings.avatar && drupalSettings.avatar.moves) || {},
        });
        this.stage3d = this.stage;
        this.panel.classList.add('ai-avatar--ready');
        if (this.flyButton) {
          this.flyButton.hidden = false;
        }
        this.greet();
        this.goFree();
      } catch (error) {
        // eslint-disable-next-line no-console
        console.warn('AI Avatar: the 3D stage could not load.', error);
        this.showFlat();
      }
    }

    // DeepChat's interceptors, wrapped around the ones the chatbot set.
    hook() {
      const { chat } = this;
      const request = chat.requestInterceptor;
      chat.requestInterceptor = async (details) => {
        const result = request ? await request(details) : details;
        const outgoing = result || details;
        this.stopSpeaking();
        if (this.stage) {
          this.stage.gesture('think');
        }
        if (outgoing.body && this.flyButton) {
          outgoing.body.contexts = {
            ...(outgoing.body.contexts || {}),
            avatar_page: { title: document.title, places: pagePlaces() },
          };
        }
        const pictures = this.pictures();
        // What the person drew on the screen's board goes with the message.
        const drawing = this.screenBoard ? this.screenBoard.takeDrawing() : '';
        if (drawing && outgoing.body) {
          outgoing.body.contexts = {
            ...(outgoing.body.contexts || {}),
            avatar_drawing: drawing,
          };
        }
        if (pictures.length && outgoing.body) {
          outgoing.body.contexts = {
            ...(outgoing.body.contexts || {}),
            avatar_images: pictures,
          };
        }
        return outgoing;
      };
      const response = chat.responseInterceptor;
      chat.responseInterceptor = (details) => {
        const result = response ? response(details) : details;
        const incoming = result || details;
        let field = null;
        if (typeof incoming.html === 'string') {
          field = 'html';
        } else if (typeof incoming.text === 'string') {
          field = 'text';
        }
        if (field) {
          let value = incoming[field];
          let gesture = '';
          const cue = value.match(CUE);
          if (cue) {
            [, , gesture] = cue;
            value = cue[1] + value.slice(cue[0].length);
          }
          const screen = lastCue(value, SCREEN);
          if (screen) {
            value = value.replace(SCREEN, ' ');
            this.showScreen(screenOf(screen[1]));
          }
          const fly = lastCue(value, FLY);
          if (fly) {
            value = value.replace(FLY, ' ');
            setTimeout(() => this.flyToPlace(fly[1]), 400);
          }
          const confirm = lastCue(value, CONFIRM);
          if (confirm) {
            value = value.replace(CONFIRM, ' ');
            this.showCard(confirm[1], confirm[2]);
          } else {
            this.hideCard();
          }
          const go = lastCue(value, GO);
          if (go) {
            value = value.replace(GO, ' ');
            this.goTo(go[1]);
          }
          if (value.search(LOOK) !== -1) {
            value = value.replace(LOOK, ' ');
            this.askToLook();
          }
          incoming[field] = value;
          if (this.stage && gesture) {
            this.stage.gesture(gesture.toLowerCase());
          }
          this.speak(plainText(value));
        }
        return incoming;
      };
    }

    /**
     * Shows what the avatar puts on its screen, beside the page.
     *
     * @param {object|null} data
     *   board (lines), video, open (a page) and city, as the site checked
     *   them.
     */
    showScreen(data) {
      if (!data || !Drupal.AvatarBoard) {
        return;
      }
      if (!this.screenBox) {
        const box = document.createElement('section');
        box.className = 'ai-avatar-screen';
        box.setAttribute(
          'aria-label',
          Drupal.t("@name's screen", { '@name': this.settings.label }),
        );
        box.innerHTML =
          '<div class="ai-avatar-screen__head"><strong></strong><button type="button" class="ai-avatar-screen__close"></button></div><div class="ai-avatar-screen__body"></div>';
        box.querySelector('strong').textContent = this.settings.label;
        const close = box.querySelector('.ai-avatar-screen__close');
        close.textContent = '×';
        close.setAttribute('aria-label', Drupal.t('Close the screen'));
        close.addEventListener('click', () => this.closeScreen());
        // Escape closes it, from anywhere in it.
        box.addEventListener('keydown', (event) => {
          if (event.key === 'Escape') {
            event.preventDefault();
            this.closeScreen();
          }
        });
        // Closed until openScreen() shows it.
        box.hidden = true;
        document.body.append(box);
        this.screenBox = box;
        this.screenBoard = new Drupal.AvatarBoard(
          box.querySelector('.ai-avatar-screen__body'),
          this.settings.label,
          {
            draw: Boolean(this.abilities.board),
            map: this.settings.map || null,
          },
        );
      }
      if (this.screenBox.hidden) {
        this.openScreen();
      }
      const board = this.screenBoard;
      if (Array.isArray(data.board) && data.board.length) {
        board.write(data.board);
      }
      if (data.video) {
        board.showVideo(data.video);
      }
      if (data.open) {
        board.showPage(data.open);
      }
      if (data.city) {
        board.showCity(data.city);
      }
    }

    /**
     * Opens the avatar's screen, out of the avatar's way, with the focus on
     * its close button.
     */
    openScreen() {
      const box = this.screenBox;
      const before = document.activeElement;
      this.focusBefore =
        before && before !== document.body && !box.contains(before)
          ? before
          : null;
      // Above the free avatar, whatever layer it flies on.
      const layer = this.flyer
        ? parseInt(window.getComputedStyle(this.flyer).zIndex, 10) || 0
        : 0;
      box.style.zIndex = String(Math.max(520, layer + 1));
      box.hidden = false;
      this.moveAwayFrom(box);
      box.querySelector('.ai-avatar-screen__close').focus();
    }

    /**
     * Closes the avatar's screen, and gives the focus back.
     *
     * It goes to what had it before the screen opened, or to the message box.
     */
    closeScreen() {
      const box = this.screenBox;
      if (!box || box.hidden) {
        return;
      }
      const hadFocus = box.contains(document.activeElement);
      this.screenBoard.closeVideo(true);
      this.screenBoard.closePage(true);
      this.screenBoard.closeCity(true);
      box.hidden = true;
      if (!hadFocus) {
        return;
      }
      const before = this.focusBefore;
      this.focusBefore = null;
      if (before && before.isConnected && before !== this.chat) {
        before.focus();
      } else if (typeof this.chat.focusInput === 'function') {
        this.chat.focusInput();
      } else {
        this.chat.focus();
      }
    }

    /**
     * Moves the free avatar off a box that opened over the page.
     *
     * @param {HTMLElement} box
     *   The box.
     */
    moveAwayFrom(box) {
      if (!this.flyer) {
        return;
      }
      const own = this.flyer.getBoundingClientRect();
      const room = box.getBoundingClientRect();
      if (
        own.right <= room.left ||
        own.left >= room.right ||
        own.bottom <= room.top ||
        own.top >= room.bottom
      ) {
        return;
      }
      // Beside the box when there is room, otherwise above or below it.
      if (room.left - own.width - 16 >= 0) {
        this.flyTo(room.left - own.width - 16, own.top);
      } else if (room.top - own.height - 16 >= 0) {
        this.flyTo(own.left, room.top - own.height - 16);
      } else {
        this.flyTo(own.left, room.bottom + 16);
      }
    }

    askToLook() {
      if (this.cameraButton && !this.cameras.size) {
        this.cameraButton.classList.add('ai-avatar__button--asked');
        this.setState(
          Drupal.t('@name would like to see. Press "Camera", if you want to.', {
            '@name': this.settings.label,
          }),
        );
      }
    }

    // The voice.
    /**
     * The person's own choices for this avatar, kept in their browser.
     *
     * The Avatar module's own avatar reads and writes the same, so a choice
     * follows the avatar.
     *
     * @return {object}
     *   The size, colors by part and voice name they picked, or nothing.
     */
    ownLook() {
      // Their own copy, kept on their account, comes first.
      if (this.settings.mine && typeof this.settings.mine === 'object') {
        return { ...this.settings.mine };
      }
      try {
        const own = JSON.parse(
          window.localStorage.getItem(`avatar-look-${this.settings.id}`) ||
            '{}',
        );
        return own && typeof own === 'object' ? own : {};
      } catch (error) {
        return {};
      }
    }

    saveOwnLook(own) {
      try {
        window.localStorage.setItem(
          `avatar-look-${this.settings.id}`,
          JSON.stringify(own),
        );
      } catch (error) {
        // A browser that keeps nothing: the choice lasts this visit.
      }
      if (this.settings.mine) {
        this.settings.mine = { ...own };
        clearTimeout(this.mineTimer);
        this.mineTimer = setTimeout(() => this.sendMine('PUT'), 700);
      }
      this.look = this.mergedLook(own);
    }

    /**
     * Keeps the person's own copy on their account, or forgets it.
     *
     * @param {string} method
     *   PUT to keep it, DELETE to forget it.
     *
     * @return {Promise}
     *   Resolved when the site has answered.
     */
    async sendMine(method) {
      if (!this.settings.mineUrl) {
        return;
      }
      try {
        const token = await fetch(this.settings.tokenUrl).then((r) => r.text());
        const separator = this.settings.mineUrl.includes('?') ? '&' : '?';
        await fetch(`${this.settings.mineUrl}${separator}_format=json`, {
          method,
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': token,
          },
          body: method === 'PUT' ? JSON.stringify(this.settings.mine) : null,
        });
      } catch (error) {
        // Kept in this browser; the account gets it on the next change.
      }
    }

    mergedLook(own = this.ownLook()) {
      const site = this.settings.look || {};
      return {
        size: own.size || site.size || 'medium',
        colors: { ...(site.colors || {}), ...(own.colors || {}) },
        voice: own.voice || '',
        character: own.character || '',
        hidden: Array.isArray(own.hidden) ? own.hidden : [],
      };
    }

    /**
     * The character the person picked, when the site offers it.
     *
     * @return {object|null}
     *   Its keyword, name, model and pictures, or nothing for the site's own.
     */
    pickedCharacter() {
      const list = this.settings.characters || [];
      return (
        list.find((one) => this.look && one.id === this.look.character) || null
      );
    }

    /**
     * Shows the picked character's small picture in the panel's header.
     */
    applyFace() {
      const picked = this.pickedCharacter();
      const icon = (picked && picked.icon) || this.settings.icon;
      const root = this.panel.closest('.ai-chat-panel') || document;
      if (icon) {
        root.querySelectorAll('img.ai-avatar__face').forEach((img) => {
          img.src = icon;
        });
      }
    }

    /**
     * Draws the avatar again, with the character now picked.
     */
    async redraw() {
      this.applyFace();
      if (this.stage3d && this.stage3d.dispose) {
        this.stage3d.dispose();
      }
      this.stage3d = null;
      if (this.panel.classList.contains('ai-avatar--2d')) {
        this.showFlat();
        return;
      }
      this.panel.classList.remove('ai-avatar--ready');
      await this.load3d();
    }

    applySize() {
      // A chat panel is narrow: its sizes are smaller than a page's.
      const heights = {
        small: 170,
        medium: 240,
        large: 320,
        xl: 400,
        huge: 480,
      };
      this.panel.style.setProperty(
        '--ai-avatar-height',
        `${heights[this.look.size] || heights.medium}px`,
      );
      this.panel.dataset.avatarSize = this.look.size;
    }

    /**
     * The "Avatar and voice" menu: size, colors and voice, for this person.
     *
     * @param {HTMLElement} tools
     *   Where its button goes.
     */
    setUpLook(tools) {
      this.look = this.mergedLook();
      this.applySize();
      this.applyFace();
      const menu = document.createElement('div');
      menu.className = 'ai-avatar__settings';
      menu.id = `ai-avatar-settings-${this.settings.id}`;
      menu.setAttribute('role', 'group');
      menu.setAttribute('aria-label', Drupal.t('Avatar and voice'));
      menu.hidden = true;
      this.panel.querySelector('.ai-avatar__state').after(menu);
      this.lookMenuButton = makeButton(
        tools,
        Drupal.t('Avatar and voice'),
        () => {
          const open = menu.hidden;
          if (open) {
            this.fillLook(menu);
          }
          menu.hidden = !open;
          this.lookMenuButton.setAttribute('aria-expanded', String(open));
          if (open) {
            this.panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
          }
        },
        'palette',
      );
      this.lookMenuButton.removeAttribute('aria-pressed');
      this.lookMenuButton.setAttribute('aria-expanded', 'false');
      this.lookMenuButton.setAttribute('aria-controls', menu.id);
      menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
          menu.hidden = true;
          this.lookMenuButton.setAttribute('aria-expanded', 'false');
          this.lookMenuButton.focus();
        }
      });
    }

    fillLook(menu) {
      const own = this.ownLook();
      menu.textContent = '';
      const group = (title) => {
        const box = document.createElement('div');
        box.className = 'ai-avatar__settings-group';
        box.setAttribute('role', 'group');
        box.setAttribute('aria-label', title);
        const head = document.createElement('span');
        head.className = 'ai-avatar__settings-title';
        head.textContent = title;
        box.append(head);
        menu.append(box);
        return box;
      };
      const sizes = {
        small: Drupal.t('Small'),
        medium: Drupal.t('Medium'),
        large: Drupal.t('Large'),
        xl: Drupal.t('Very big'),
        huge: Drupal.t('Huge'),
      };
      const characters = this.settings.characters || [];
      if (characters.length > 1) {
        const characterBox = group(Drupal.t('Character'));
        characters.forEach((one, i) => {
          const chip = document.createElement('button');
          chip.type = 'button';
          chip.className = 'ai-avatar__chip ai-avatar__chip--character';
          const picked = this.look.character || characters[0].id;
          chip.setAttribute('aria-pressed', String(picked === one.id));
          const face = document.createElement('img');
          face.src = one.icon;
          face.alt = '';
          face.width = 24;
          face.height = 24;
          chip.append(face, ` ${one.label}`);
          chip.addEventListener('click', async () => {
            this.saveOwnLook({
              ...this.ownLook(),
              character: i === 0 ? '' : one.id,
            });
            await this.redraw();
            // The parts to color are the new character's.
            this.fillLook(menu);
          });
          characterBox.append(chip);
        });
      }

      const sizeBox = group(Drupal.t('Size'));
      Object.entries(sizes).forEach(([key, name]) => {
        const chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'ai-avatar__chip';
        chip.textContent = name;
        chip.setAttribute('aria-pressed', String(this.look.size === key));
        chip.addEventListener('click', () => {
          this.saveOwnLook({ ...this.ownLook(), size: key });
          this.applySize();
          sizeBox
            .querySelectorAll('.ai-avatar__chip')
            .forEach((other) =>
              other.setAttribute('aria-pressed', String(other === chip)),
            );
        });
        sizeBox.append(chip);
      });

      const colorBox = group(Drupal.t('Colors'));
      const stage3d = this.stage3d && this.stage3d.colorParts;
      if (!stage3d) {
        const note = document.createElement('p');
        note.className = 'ai-avatar__settings-note';
        note.textContent = Drupal.t('Colors change in the 3D view.');
        colorBox.append(note);
      } else {
        this.stage3d.colorParts().forEach(({ part, hex }) => {
          const label = document.createElement('label');
          label.className = 'ai-avatar__color';
          const input = document.createElement('input');
          input.type = 'color';
          input.value = this.look.colors[part] || hex;
          // "SkinDeep" reads "Skin deep".
          const words = part.replace(
            /([a-z])([A-Z])/g,
            (m, a, b) => `${a} ${b.toLowerCase()}`,
          );
          input.setAttribute('aria-label', words);
          input.addEventListener('input', () =>
            this.stage3d.setColor(part, input.value),
          );
          input.addEventListener('change', () => {
            const mine = this.ownLook();
            this.saveOwnLook({
              ...mine,
              colors: { ...(mine.colors || {}), [part]: input.value },
            });
          });
          label.append(input, ` ${words}`);
          colorBox.append(label);
        });
      }

      // What the character wears or carries, to show or hide (3D).
      if (this.stage3d && this.stage3d.hideableParts) {
        const parts = this.stage3d.hideableParts();
        if (parts.length) {
          const showBox = group(Drupal.t('Show'));
          parts.forEach((part) => {
            const label = document.createElement('label');
            label.className = 'ai-avatar__show';
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.checked = !this.look.hidden.includes(part);
            box.addEventListener('change', () => {
              this.stage3d.setShown(part, box.checked);
              const mine = this.ownLook();
              const hidden = (mine.hidden || []).filter((p) => p !== part);
              if (!box.checked) {
                hidden.push(part);
              }
              this.saveOwnLook({ ...mine, hidden });
            });
            label.append(
              box,
              ` ${part.replace(/([a-z])([A-Z])/g, (m, a, b) => `${a} ${b.toLowerCase()}`)}`,
            );
            showBox.append(label);
          });
        }
      }

      if ('speechSynthesis' in window) {
        const voiceBox = group(Drupal.t('Voice'));
        const select = document.createElement('select');
        select.className = 'ai-avatar__voice form-select';
        select.setAttribute('aria-label', Drupal.t('Voice'));
        const site = document.createElement('option');
        site.value = '';
        site.textContent = Drupal.t("The site's voice");
        select.append(site);
        window.speechSynthesis.getVoices().forEach((voice) => {
          const option = document.createElement('option');
          option.value = voice.name;
          option.textContent = `${voice.name} (${voice.lang})`;
          select.append(option);
        });
        select.value = own.voice || '';
        select.addEventListener('change', () => {
          this.saveOwnLook({ ...this.ownLook(), voice: select.value });
          this.speak(Drupal.t('This is my voice now.'));
        });
        voiceBox.append(select);
      }

      const reset = document.createElement('button');
      reset.type = 'button';
      reset.className =
        'ai-avatar__settings-reset button button--small uk-button uk-button-default uk-button-small';
      reset.textContent = Drupal.t("Back to the site's look");
      // Make it theirs: a copy on their account, which they go on changing.
      if (this.settings.mineUrl && !this.settings.mine) {
        const keep = document.createElement('button');
        keep.type = 'button';
        keep.className =
          'ai-avatar__make-mine button button--small uk-button uk-button-default uk-button-small';
        keep.textContent = Drupal.t('Make it mine');
        keep.addEventListener('click', async () => {
          this.settings.mine = { ...this.ownLook() };
          await this.sendMine('PUT');
          this.fillLook(menu);
        });
        menu.append(keep);
      } else if (this.settings.mine) {
        const note = document.createElement('p');
        note.className = 'ai-avatar__mine-note';
        note.textContent = Drupal.t(
          'This avatar is yours: your changes follow you to every device.',
        );
        menu.append(note);
      }

      reset.addEventListener('click', async () => {
        const hadCharacter = Boolean(this.look.character);
        const hadHidden = this.look.hidden.length > 0;
        if (this.settings.mine) {
          this.settings.mine = null;
          clearTimeout(this.mineTimer);
          this.sendMine('DELETE');
        }
        this.saveOwnLook({});
        this.applySize();
        if (hadCharacter) {
          await this.redraw();
        } else if (hadHidden && this.stage3d && this.stage3d.setShown) {
          this.stage3d.hideableParts().forEach((part) => {
            this.stage3d.setShown(part, true);
          });
        }
        if (this.stage3d && this.stage3d.colorParts) {
          this.stage3d
            .colorParts()
            .forEach(({ part }) =>
              this.stage3d.setColor(part, this.look.colors[part] || ''),
            );
        }
        this.fillLook(menu);
      });
      menu.append(reset);
    }

    pickVoice() {
      const voices = window.speechSynthesis.getVoices();
      const wanted =
        this.look && this.look.voice
          ? { ...this.settings.voice, name: this.look.voice }
          : this.settings.voice || {};
      if (wanted.name) {
        const named = voices.find((voice) => voice.name === wanted.name);
        if (named) {
          return named;
        }
      }
      const lang = (wanted.langcode || 'en').toLowerCase();
      return (
        voices.find((voice) => voice.lang.toLowerCase() === lang) ||
        voices.find((voice) =>
          voice.lang.toLowerCase().startsWith(lang.split('-')[0]),
        ) ||
        null
      );
    }

    speak(text) {
      // What it says is written too, when its chat is not on the screen.
      this.showCaption(text);
      // A hidden avatar (the Assistant's "Hide the avatar") stays quiet too,
      // and so does every avatar until the person has used the page.
      if (
        !this.abilities.speaking ||
        this.muted ||
        this.hidden ||
        !text ||
        !interacted ||
        this.volume === 0
      ) {
        return;
      }
      // A Drupal AI voice (such as ElevenLabs), when the avatar has one and
      // the person has not picked a voice of their browser.
      if (
        this.settings.aiVoice &&
        !this.aiVoiceFailed &&
        !(this.look && this.look.voice)
      ) {
        this.speakAi(text);
        return;
      }
      this.speakBrowser(text);
    }

    /**
     * Shows the Yes/No card of an action the avatar proposed.
     *
     * @param {string} token
     *   The token of the proposal.
     * @param {string} summary
     *   What the avatar will do.
     */
    showCard(token, summary) {
      if (!this.settings.actionUrl || !this.panel) {
        return;
      }
      this.hideCard();
      const card = document.createElement('div');
      card.className = 'ai-avatar__card';
      card.setAttribute('role', 'group');
      card.setAttribute('aria-label', Drupal.t('Shall I?'));
      const text = document.createElement('p');
      text.className = 'ai-avatar__card-text';
      text.textContent = summary;
      card.appendChild(text);
      const answer = async (said) => {
        card.querySelectorAll('button').forEach((button) => {
          button.disabled = true;
        });
        try {
          if (!this.speechToken) {
            this.speechToken = fetch(this.settings.tokenUrl).then((r) =>
              r.text(),
            );
          }
          const url = this.settings.actionUrl.replace(
            /\/0{32}\/yes$/,
            `/${token}/${said}`,
          );
          const response = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-Token': await this.speechToken },
          });
          const reply = await response.json();
          if (this.stage && reply.gesture) {
            this.stage.gesture(reply.gesture);
          }
          this.speak(reply.text || '');
          if (reply.url) {
            this.goTo(reply.url);
          }
        } catch (error) {
          this.speak(Drupal.t('Sorry, that did not work.'));
        }
        this.hideCard();
      };
      [
        ['yes', Drupal.t('Yes')],
        ['no', Drupal.t('No')],
      ].forEach(([said, label]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `ai-avatar__card-${said}`;
        button.textContent = label;
        button.addEventListener('click', () => answer(said));
        card.appendChild(button);
      });
      this.state.after(card);
      this.card = card;
    }

    /**
     * Takes the Yes/No card away.
     */
    hideCard() {
      if (this.card) {
        this.card.remove();
        this.card = null;
      }
    }

    /**
     * Opens a page of the site when the avatar has finished speaking.
     *
     * @param {string} path
     *   A path on this site.
     */
    goTo(path) {
      let target;
      try {
        target = new URL(path, window.location.href);
      } catch (error) {
        return;
      }
      if (
        !path.startsWith('/') ||
        path.includes('\\') ||
        target.origin !== window.location.origin
      ) {
        return;
      }
      clearTimeout(this.leaving);
      this.leaving = setTimeout(
        () => window.location.assign(target.href),
        2500,
      );
    }

    /**
     * Speaks with the avatar's Drupal AI voice, the mouth following loudness.
     *
     * @param {string} text
     *   What it says.
     */
    async speakAi(text) {
      this.stopSpeaking();
      try {
        if (!this.speechToken) {
          this.speechToken = fetch(this.settings.tokenUrl).then((r) =>
            r.text(),
          );
        }
        const response = await fetch(this.settings.aiVoice, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': await this.speechToken,
          },
          body: JSON.stringify({ text }),
        });
        if (!response.ok) {
          throw new Error(`The voice answered ${response.status}.`);
        }
        const url = URL.createObjectURL(await response.blob());
        const audio = new Audio(url);
        audio.volume = this.volume === undefined ? 1 : this.volume;
        this.audio = audio;
        this.speakingAi = true;
        const done = () => {
          this.speakingAi = false;
          if (this.stage) {
            this.stage.talking(false);
          }
          URL.revokeObjectURL(url);
          this.quiet();
        };
        audio.addEventListener('ended', done);
        audio.addEventListener('error', done);
        audio.addEventListener('play', () => {
          if (this.stage) {
            this.stage.talking(true);
          }
          this.followLoudness(audio);
        });
        await audio.play();
      } catch (error) {
        // Once the provider fails, the browser speaks for the rest of the visit.
        this.aiVoiceFailed = true;
        this.speakingAi = false;
        this.speakBrowser(text);
      }
    }

    /**
     * Opens and shapes the mouth while the audio is loud.
     *
     * @param {HTMLAudioElement} audio
     *   The audio playing.
     */
    followLoudness(audio) {
      const Context = window.AudioContext || window.webkitAudioContext;
      if (!Context || !this.stage) {
        return;
      }
      try {
        this.audioContext = this.audioContext || new Context();
        const source = this.audioContext.createMediaElementSource(audio);
        const analyser = this.audioContext.createAnalyser();
        analyser.fftSize = 512;
        // The volume the person set, after the mouth has heard the words.
        this.gain = this.gain || this.audioContext.createGain();
        this.gain.gain.value = this.volume === undefined ? 1 : this.volume;
        source.connect(analyser);
        analyser.connect(this.gain);
        this.gain.connect(this.audioContext.destination);
        audio.volume = 1;
        const samples = new Uint8Array(analyser.fftSize);
        const shapes = ['aa', 'oh', 'ee', 'ou', 'ih'];
        let shape = 0;
        let last = 0;
        const tick = (time) => {
          if (this.audio !== audio || audio.paused || audio.ended) {
            return;
          }
          analyser.getByteTimeDomainData(samples);
          let sum = 0;
          for (let i = 0; i < samples.length; i += 1) {
            const v = (samples[i] - 128) / 128;
            sum += v * v;
          }
          if (Math.sqrt(sum / samples.length) > 0.04 && time - last > 110) {
            last = time;
            shape = (shape + 1) % shapes.length;
            this.stage.mouth(shapes[shape]);
          }
          window.requestAnimationFrame(tick);
        };
        window.requestAnimationFrame(tick);
      } catch (error) {
        // Without Web Audio the avatar still talks, its mouth just keeps time.
      }
    }

    speakBrowser(text) {
      if (!('speechSynthesis' in window)) {
        return;
      }
      const voice = this.settings.voice || {};
      const utterance = new SpeechSynthesisUtterance(text);
      utterance.lang = voice.langcode || 'en';
      utterance.rate = voice.rate || 1;
      utterance.pitch = voice.pitch === undefined ? 1 : voice.pitch;
      utterance.volume = this.volume === undefined ? 1 : this.volume;
      const chosen = this.pickVoice();
      if (chosen) {
        utterance.voice = chosen;
      }
      utterance.onstart = () => this.stage && this.stage.talking(true);
      utterance.onboundary = (event) => {
        if (event.name && event.name !== 'word') {
          return;
        }
        const word = text.substr(event.charIndex, event.charLength || 8);
        [...word.toLowerCase()]
          .map((letter) => VOWELS[letter])
          .filter(Boolean)
          .slice(0, 6)
          .forEach((shape, i) =>
            setTimeout(
              () => this.stage && this.stage.mouth(shape),
              (i * 110) / (utterance.rate || 1),
            ),
          );
      };
      const done = () => {
        if (this.stage) {
          this.stage.talking(false);
        }
        this.quiet();
      };
      utterance.onend = done;
      utterance.onerror = done;
      window.speechSynthesis.cancel();
      window.speechSynthesis.speak(utterance);
    }

    stopSpeaking() {
      if ('speechSynthesis' in window) {
        window.speechSynthesis.cancel();
      }
      if (this.audio) {
        this.audio.pause();
        this.audio = null;
        this.speakingAi = false;
        this.quiet();
      }
      if (this.stage) {
        this.stage.talking(false);
      }
    }

    // The camera: one, turned on by the person.
    async startCamera() {
      let stream;
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { width: { ideal: 1280 }, height: { ideal: 720 } },
          audio: false,
        });
      } catch (error) {
        this.setState(
          error.name === 'NotAllowedError'
            ? Drupal.t('The camera was not allowed.')
            : Drupal.t('No camera was found.'),
        );
        return;
      }
      const track = stream.getVideoTracks()[0];
      const label = (track && track.label) || Drupal.t('Camera');
      const tile = document.createElement('figure');
      tile.className = 'ai-avatar__feed';
      const video = document.createElement('video');
      video.muted = true;
      video.playsInline = true;
      video.autoplay = true;
      video.srcObject = stream;
      const badge = document.createElement('figcaption');
      badge.className = 'ai-avatar__badge';
      badge.textContent = Drupal.t('Camera on: @label', { '@label': label });
      tile.append(video, badge);
      this.feeds.append(tile);
      this.feeds.hidden = false;
      this.cameras.set(label, { stream, video, tile });
      track.addEventListener('ended', () => this.stopCameras());
      video.play().catch(() => {});
      this.cameraButton.classList.remove('ai-avatar__button--asked');
      this.cameraButton.setAttribute('aria-pressed', 'true');
      relabel(this.cameraButton, Drupal.t('Camera off'));
      this.lookButton.hidden = false;
      this.setState(Drupal.t('Camera on'));
    }

    stopCameras() {
      this.cameras.forEach(({ stream, tile, video }) => {
        stream.getTracks().forEach((track) => track.stop());
        video.srcObject = null;
        tile.remove();
      });
      this.cameras.clear();
      this.feeds.hidden = true;
      this.lookNext = false;
      if (this.cameraButton) {
        this.cameraButton.setAttribute('aria-pressed', 'false');
        relabel(this.cameraButton, Drupal.t('Camera'));
        this.lookButton.hidden = true;
        this.lookButton.setAttribute('aria-pressed', 'false');
      }
      this.setState('');
    }

    pictures() {
      const send =
        this.cameras.size &&
        (this.lookNext || this.abilities.camera_send === 'each_message');
      if (!send) {
        return [];
      }
      this.lookNext = false;
      if (this.lookButton) {
        this.lookButton.setAttribute('aria-pressed', 'false');
      }
      const stills = [];
      this.cameras.forEach(({ video, tile }) => {
        if (!video.videoWidth) {
          return;
        }
        const width = Math.min(640, video.videoWidth);
        const height = Math.round(
          (video.videoHeight / video.videoWidth) * width,
        );
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(video, 0, 0, width, height);
        stills.push(canvas.toDataURL('image/jpeg', 0.72));
        tile.classList.remove('ai-avatar__feed--flash');
        // eslint-disable-next-line no-void
        void tile.offsetWidth;
        tile.classList.add('ai-avatar__feed--flash');
      });
      return stills;
    }

    // Flying over the page.

    /**
     * Whether the person wants the avatar free on the page.
     *
     * It stays docked in the chat by default: it goes free when the person
     * pressed "Fly" (remembered), or when the site starts it free and the
     * person has not landed it.
     *
     * @return {boolean}
     *   TRUE to fly over the page.
     */
    wantsFree() {
      const wanted = storedFree(this.settings.id);
      if (wanted) {
        return wanted === 'yes';
      }
      return Boolean(this.settings.free) && !reducedMotion();
    }

    /**
     * Lets the avatar out of the panel when the person wants it free.
     */
    goFree() {
      const free = this.wantsFree();
      // Where it starts, for themes and tests: "true" free, "false" docked.
      this.panel.dataset.free = String(free);
      if (this.flyer || !this.flyButton || !free) {
        return;
      }
      setTimeout(() => this.takeOff(), 600);
    }

    takeOff() {
      if (this.flyer || !this.stage || !this.flyButton) {
        return;
      }
      // The 3D avatar, or its picture in the 2D view.
      this.flying = this.panel.classList.contains('ai-avatar--2d')
        ? this.picture
        : this.canvas;
      const from = this.flying.getBoundingClientRect();
      const flyer = document.createElement('div');
      flyer.className = 'ai-avatar-flyer';
      // A control people can reach and use with the keyboard: it lands.
      flyer.setAttribute('role', 'button');
      flyer.tabIndex = 0;
      flyer.setAttribute(
        'aria-label',
        Drupal.t('@name — press to land in the chat', {
          '@name': this.settings.label,
        }),
      );
      flyer.style.left = `${from.left}px`;
      flyer.style.top = `${Math.max(0, from.top)}px`;
      // Above the chat panel, whatever layer the theme gives it.
      flyer.style.zIndex = String(Math.max(510, this.chatLayer() + 1));
      document.body.append(flyer);
      flyer.append(this.flying);
      this.flyer = flyer;
      this.fitSize();
      this.panel.classList.add('ai-avatar--away');
      relabel(this.flyButton, Drupal.t('Land'));
      this.flyButton.setAttribute('aria-pressed', 'true');
      this.drag();
      this.watchPage();
      // It settles at the foot of the window, beside the page, not on it.
      this.rest();
    }

    land() {
      if (!this.flyer) {
        return Promise.resolve();
      }
      const hadFocus = this.flyer.contains(document.activeElement);
      // Make room in the panel first, so there is a place to land.
      this.panel.classList.remove('ai-avatar--away');
      const home = this.panel
        .querySelector('.ai-avatar__stage')
        .getBoundingClientRect();
      return this.flyTo(home.left, home.top).then(() => {
        const stage = this.panel.querySelector('.ai-avatar__stage');
        stage.prepend(this.canvas);
        stage.append(this.picture);
        this.flyer.remove();
        this.flyer = null;
        this.panel.classList.remove('ai-avatar--away');
        relabel(this.flyButton, Drupal.t('Fly'));
        this.flyButton.setAttribute('aria-pressed', 'false');
        // The focus was on the avatar: it goes to the button that lets it out.
        if (hadFocus) {
          this.flyButton.focus();
        }
      });
    }

    /**
     * The highest layer of the chat panel and the boxes around it.
     *
     * @return {number}
     *   Its z-index, or 0.
     */
    chatLayer() {
      let layer = 0;
      for (let node = this.chat; node && node !== document.body;) {
        const z = parseInt(window.getComputedStyle(node).zIndex, 10);
        if (!Number.isNaN(z)) {
          layer = Math.max(layer, z);
        }
        node = node.parentElement || (node.getRootNode() || {}).host;
      }
      return layer;
    }

    /**
     * The room the chat panel takes on the window.
     *
     * @return {DOMRect}
     *   Its box.
     */
    chatBox() {
      return (
        this.chat.closest('.ai-chat-panel, .chat-container') || this.block
      ).getBoundingClientRect();
    }

    /**
     * A small bubble on a narrow window, the full avatar otherwise.
     */
    fitSize() {
      if (this.flyer) {
        this.flyer.classList.toggle(
          'ai-avatar-flyer--small',
          window.matchMedia('(max-width: 767.98px)').matches,
        );
      }
    }

    /**
     * Moves a point of the avatar inside the window, and off the chat panel.
     *
     * It stays right of the panel when there is room, then left of it, then
     * above or below it.
     *
     * @param {number} x
     *   The left of the avatar, in pixels.
     * @param {number} y
     *   The top of the avatar, in pixels.
     *
     * @return {{x: number, y: number}}
     *   Where it may be.
     */
    clear(x, y) {
      const width = this.flyer.offsetWidth;
      const height = this.flyer.offsetHeight;
      const inside = (left, top) => ({
        x: Math.max(0, Math.min(window.innerWidth - width, left)),
        y: Math.max(0, Math.min(window.innerHeight - height, top)),
      });
      const spot = inside(x, y);
      const chat = this.chatBox();
      const covers = (left, top) =>
        chat.width > 0 &&
        left < chat.right &&
        left + width > chat.left &&
        top < chat.bottom &&
        top + height > chat.top;
      if (!covers(spot.x, spot.y)) {
        return spot;
      }
      const choices = [
        [chat.right + 8, spot.y],
        [chat.left - width - 8, spot.y],
        [spot.x, chat.top - height - 8],
        [spot.x, chat.bottom + 8],
      ];
      const free = choices.find(
        ([left, top]) =>
          left >= 0 &&
          top >= 0 &&
          left + width <= window.innerWidth &&
          top + height <= window.innerHeight,
      );
      return free ? { x: free[0], y: free[1] } : spot;
    }

    /**
     * Settles the avatar in a bottom corner of the window, off the chat.
     *
     * @return {Promise}
     *   Resolved when it is there.
     */
    rest() {
      if (!this.flyer) {
        return Promise.resolve();
      }
      this.resting = true;
      const width = this.flyer.offsetWidth;
      const height = this.flyer.offsetHeight;
      const margin = width < 120 ? 16 : 32;
      const x =
        this.corner === 'left' ? margin : window.innerWidth - width - margin;
      let spot = this.clear(x, window.innerHeight - height - 24);
      if (this.blocking(spot.x, spot.y)) {
        spot = this.freeSpot(spot.x, spot.y);
      }
      return this.flyTo(spot.x, spot.y);
    }

    /**
     * How many controls and dialogs of the page the avatar would cover.
     *
     * @param {number} x
     *   The left of the avatar, in pixels.
     * @param {number} y
     *   The top of the avatar, in pixels.
     *
     * @return {number}
     *   The controls and dialogs under it.
     */
    blocking(x, y) {
      const width = this.flyer.offsetWidth;
      const height = this.flyer.offsetHeight;
      const gap = 4;
      let count = 0;
      document
        .querySelectorAll(`${CONTROLS}, ${DIALOGS}`)
        .forEach((element) => {
          if (element.closest(OWN)) {
            return;
          }
          const box = element.getBoundingClientRect();
          if (
            box.width > 0 &&
            box.height > 0 &&
            box.left < x + width + gap &&
            box.right > x - gap &&
            box.top < y + height + gap &&
            box.bottom > y - gap &&
            element.checkVisibility()
          ) {
            count += 1;
          }
        });
      return count;
    }

    /**
     * Finds a place of the window where the avatar covers nothing to use.
     *
     * It tries the bottom corners first, then the top ones, then places
     * across the window, the nearest first; off the chat, always.
     *
     * @param {number} x
     *   The left of the avatar now, in pixels.
     * @param {number} y
     *   The top of the avatar now, in pixels.
     *
     * @return {{x: number, y: number}}
     *   The place that covers the fewest controls.
     */
    freeSpot(x, y) {
      const width = this.flyer.offsetWidth;
      const height = this.flyer.offsetHeight;
      const margin = width < 120 ? 16 : 32;
      const right = window.innerWidth - width - margin;
      const bottom = window.innerHeight - height - 24;
      const top =
        (parseFloat(
          getComputedStyle(document.documentElement).getPropertyValue(
            '--drupal-displace-offset-top',
          ),
        ) || 0) + 16;
      const corners = [
        [right, bottom],
        [margin, bottom],
        [right, top],
        [margin, top],
      ];
      const across = [];
      const stepX = Math.max(40, width / 2);
      const stepY = Math.max(40, height / 2);
      for (let left = margin; left <= right; left += stepX) {
        for (let up = top; up <= bottom; up += stepY) {
          across.push([left, up]);
        }
      }
      across.sort(
        (a, b) =>
          Math.hypot(a[0] - x, a[1] - y) - Math.hypot(b[0] - x, b[1] - y),
      );
      let best = null;
      [...corners, ...across].some(([left, up]) => {
        const spot = this.clear(left, up);
        const covered = this.blocking(spot.x, spot.y);
        if (!best || covered < best.covered) {
          best = { ...spot, covered };
        }
        return covered === 0;
      });
      return best || { x, y };
    }

    /**
     * Checks a moment later that the free avatar covers nothing to use.
     */
    checkSoon() {
      clearTimeout(this.offTimer);
      this.offTimer = setTimeout(() => this.keepOffControls(), 250);
    }

    /**
     * Moves the free avatar off what the person may use under it.
     *
     * Not while it explains a part of the page, is dragged or flies.
     */
    keepOffControls() {
      const { flyer } = this;
      if (!flyer || this.dragging || this.explanation || this.flyingNow) {
        return;
      }
      const x = flyer.offsetLeft;
      const y = flyer.offsetTop;
      if (!this.blocking(x, y)) {
        return;
      }
      const spot = this.freeSpot(x, y);
      if (spot.x !== x || spot.y !== y) {
        this.resting = false;
        this.flyTo(spot.x, spot.y);
      }
    }

    /**
     * Keeps the free avatar out of the way while the page changes.
     *
     * On a new window size it stays inside the window; when the keyboard
     * focus goes to something under it, it moves to the other bottom corner.
     */
    watchPage() {
      if (this.watching) {
        return;
      }
      this.watching = true;
      const fit = () => {
        if (!this.flyer) {
          return;
        }
        this.fitSize();
        if (this.resting) {
          this.rest();
          return;
        }
        const spot = this.clear(this.flyer.offsetLeft, this.flyer.offsetTop);
        this.place(spot.x, spot.y);
      };
      window.addEventListener('resize', fit);
      window.addEventListener('orientationchange', fit);
      // While the page changes (a scroll, a dialog that opens, new content),
      // it moves off what comes under it, a moment after the change.
      const soon = () => this.checkSoon();
      window.addEventListener('scroll', soon, { passive: true });
      new MutationObserver((changes) => {
        if (
          this.flyer &&
          changes.some(
            (change) =>
              !(change.target instanceof Element) ||
              !change.target.closest(OWN),
          )
        ) {
          soon();
        }
      }).observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: [
          'open',
          'hidden',
          'aria-hidden',
          'aria-modal',
          'class',
        ],
      });
      document.addEventListener('focusin', (event) => {
        const { flyer } = this;
        const { target } = event;
        if (
          !flyer ||
          this.dragging ||
          !(target instanceof Element) ||
          target === document.body ||
          target === document.documentElement ||
          flyer.contains(target)
        ) {
          return;
        }
        const box = target.getBoundingClientRect();
        const own = flyer.getBoundingClientRect();
        if (
          box.left < own.right &&
          box.right > own.left &&
          box.top < own.bottom &&
          box.bottom > own.top
        ) {
          const left = own.left + own.width / 2 < window.innerWidth / 2;
          this.corner = left ? 'right' : 'left';
          this.rest();
        }
      });
    }

    /**
     * Puts the avatar at a point of the window, at once.
     *
     * @param {number} x
     *   The left of the avatar, in pixels.
     * @param {number} y
     *   The top of the avatar, in pixels.
     */
    place(x, y) {
      this.flyer.style.left = `${x}px`;
      this.flyer.style.top = `${y}px`;
    }

    /**
     * Flies the avatar to a point of the window.
     *
     * @param {number} x
     *   The left of the avatar, in pixels.
     * @param {number} y
     *   The top of the avatar, in pixels.
     *
     * @return {Promise}
     *   Resolved when it is there.
     */
    flyTo(x, y) {
      const { flyer } = this;
      if (!flyer) {
        return Promise.resolve();
      }
      const left = Math.max(
        0,
        Math.min(window.innerWidth - flyer.offsetWidth, x),
      );
      const top = Math.max(
        0,
        Math.min(window.innerHeight - flyer.offsetHeight, y),
      );
      const startLeft = flyer.offsetLeft;
      const startTop = flyer.offsetTop;
      const distance = Math.hypot(left - startLeft, top - startTop);
      if (reducedMotion() || distance < 4) {
        this.flight = (this.flight || 0) + 1;
        this.flyingNow = false;
        delete flyer.dataset.flying;
        flyer.style.left = `${left}px`;
        flyer.style.top = `${top}px`;
        return Promise.resolve();
      }
      const duration = Math.min(2200, 500 + distance * 1.4);
      const glide = (on) => this.stage.flying && this.stage.flying(on);
      // A new flight, or a drag, takes over from this one.
      const flight = (this.flight || 0) + 1;
      this.flight = flight;
      glide(true);
      this.flyingNow = true;
      flyer.dataset.flying = 'true';
      return new Promise((resolve) => {
        const start = performance.now();
        const step = (now) => {
          if (this.flight !== flight) {
            resolve();
            return;
          }
          const k = Math.min(1, (now - start) / duration);
          const e = k < 0.5 ? 2 * k * k : 1 - (-2 * k + 2) ** 2 / 2;
          // A gentle arc, as a flight would make.
          const lift = Math.sin(k * Math.PI) * Math.min(80, distance / 4);
          flyer.style.left = `${startLeft + (left - startLeft) * e}px`;
          flyer.style.top = `${startTop + (top - startTop) * e - lift}px`;
          if (k < 1) {
            requestAnimationFrame(step);
          } else {
            glide(false);
            this.flyingNow = false;
            delete flyer.dataset.flying;
            // What came under it while it flew.
            this.checkSoon();
            resolve();
          }
        };
        requestAnimationFrame(step);
      });
    }

    async flyToPlace(name) {
      const place = findPlace(name);
      if (!place || !this.stage || !this.flyButton) {
        return;
      }
      // A new explanation, or a drag, takes over from this one.
      const explanation = (this.explanation || 0) + 1;
      this.explanation = explanation;
      const started = performance.now();
      if (!this.flyer) {
        this.takeOff();
      }
      place.scrollIntoView({
        block: 'center',
        behavior: reducedMotion() ? 'auto' : 'smooth',
      });
      await new Promise((resolve) => {
        setTimeout(resolve, reducedMotion() ? 0 : 450);
      });
      const box = place.getBoundingClientRect();
      const width = this.flyer.offsetWidth;
      const height = this.flyer.offsetHeight;
      const top = box.top + box.height / 2 - height / 2;
      this.resting = false;
      // Beside the place, on the side that leaves the chat uncovered.
      const chat = (
        this.chat.closest('.chat-container') || this.block
      ).getBoundingClientRect();
      const clear = (left) =>
        left >= 0 &&
        left + width <= window.innerWidth &&
        (left >= chat.right ||
          left + width <= chat.left ||
          top >= chat.bottom ||
          top + height <= chat.top);
      const side = [box.left - width - 8, box.right + 8].find(clear);
      await this.flyTo(side === undefined ? box.right + 8 : side, top);
      this.stage.gesture('point');
      place.classList.add('ai-avatar-pointed');
      setTimeout(() => place.classList.remove('ai-avatar-pointed'), 2600);
      await this.explained(started);
      if (this.explanation !== explanation || !this.flyer) {
        return;
      }
      this.explanation = 0;
      // Back to its place: its corner when it is free, the chat otherwise.
      if (this.wantsFree()) {
        this.rest();
      } else {
        this.land();
      }
    }

    /**
     * Resolves once the avatar has said what it explains.
     *
     * While it speaks, it waits for the end of the words, then a moment more;
     * when it does not speak (muted, or no voice), it waits a few seconds.
     *
     * @param {number} started
     *   When the explanation started (performance.now()).
     *
     * @return {Promise}
     *   Resolved when it may go back.
     */
    explained(started) {
      return new Promise((resolve) => {
        const speaking = () => {
          const browser = window.speechSynthesis
            ? window.speechSynthesis.speaking
            : false;
          return Boolean(this.speakingAi || browser);
        };
        if (!speaking()) {
          // Its words may have ended while it flew there.
          setTimeout(resolve, this.quietAt > started ? 1500 : EXPLAIN_MS);
          return;
        }
        this.whenQuiet = () => {
          this.whenQuiet = null;
          setTimeout(resolve, 1500);
        };
      });
    }

    /**
     * The avatar has finished speaking.
     */
    quiet() {
      this.quietAt = performance.now();
      if (this.whenQuiet) {
        this.whenQuiet();
      }
    }

    drag() {
      const { flyer } = this;
      // The picture is not dragged away as a file: the avatar is.
      flyer.addEventListener('dragstart', (event) => event.preventDefault());
      flyer.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || this.dragging) {
          return;
        }
        this.dragging = true;
        this.dragged = false;
        // A flight on its way stops where it is, and so does an explanation.
        this.flight = (this.flight || 0) + 1;
        this.explanation = 0;
        if (this.stage.flying) {
          this.stage.flying(false);
        }
        flyer.setPointerCapture(event.pointerId);
        const dx = event.clientX - flyer.offsetLeft;
        const dy = event.clientY - flyer.offsetTop;
        const { clientX, clientY } = event;
        const move = (e) => {
          if (Math.hypot(e.clientX - clientX, e.clientY - clientY) > 5) {
            this.dragged = true;
          }
          // Never out of the window.
          this.place(
            Math.max(
              0,
              Math.min(window.innerWidth - flyer.offsetWidth, e.clientX - dx),
            ),
            Math.max(
              0,
              Math.min(window.innerHeight - flyer.offsetHeight, e.clientY - dy),
            ),
          );
        };
        const up = () => {
          this.dragging = false;
          flyer.removeEventListener('pointermove', move);
          ['pointerup', 'pointercancel', 'lostpointercapture'].forEach((type) =>
            flyer.removeEventListener(type, up),
          );
          if (this.dragged) {
            // Where it was let go, unless that is over the chat.
            this.resting = false;
            const spot = this.clear(flyer.offsetLeft, flyer.offsetTop);
            this.flyTo(spot.x, spot.y);
          }
        };
        flyer.addEventListener('pointermove', move);
        // A lost pointer ends the drag too, so it never sticks to it.
        ['pointerup', 'pointercancel', 'lostpointercapture'].forEach((type) =>
          flyer.addEventListener(type, up),
        );
      });
      // A press that is not a drag lands it, like Enter and Space: as the
      // Land button does, which remembers it.
      flyer.addEventListener('click', () => {
        if (!this.dragged) {
          this.flyButton.click();
        }
        this.dragged = false;
      });
      flyer.addEventListener('keydown', (event) => {
        if (['Enter', ' ', 'Escape'].includes(event.key)) {
          // Not the page's own keys, such as holding Space to talk.
          event.preventDefault();
          event.stopPropagation();
          this.flyButton.click();
        }
      });
    }

    pause() {
      this.stopCameras();
      this.stopSpeaking();
    }
  }

  /**
   * Gives each avatar chatbot on the page its avatar.
   *
   * @param {HTMLElement[]} chats
   *   DeepChat elements.
   */
  function attach(chats) {
    // A page shown inside an avatar's browser does not start its own chat
    // avatar: the avatar would appear inside its own screen.
    if (window.self !== window.top) {
      chats.forEach((chat) => {
        const panel = chat.closest('.ai-chat-panel, [data-ai-avatar]');
        if (panel) {
          panel.hidden = true;
        }
      });
      return;
    }
    const avatars =
      (drupalSettings.avatar && drupalSettings.avatar.avatars) || {};
    chats.forEach((chat) => {
      const block = chat.closest('[data-ai-avatar]');
      if (!block || block.aiAvatar) {
        return;
      }
      const settings = avatars[block.dataset.aiAvatar];
      if (settings) {
        block.aiAvatar = new ChatbotAvatar(block, chat, settings);
      }
    });
  }

  document.addEventListener('DrupalDeepchatInitialized', (event) =>
    attach((event.detail && event.detail.chats) || []),
  );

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
      .filter((wrapper) => wrapper.querySelector('deep-chat') && !wrapper.inert)
      .slice(0, -1)
      .forEach((wrapper) => {
        const inner = wrapper.querySelector('[data-ai-avatar]');
        const avatar = wrapper.aiAvatar || (inner && inner.aiAvatar);
        if (!avatar) {
          wrapper.remove();
          return;
        }
        // Its cameras and voice stop, and a free avatar lands at home first,
        // so nothing of it is left on the page.
        wrapper.inert = true;
        avatar.pause();
        avatar.land().finally(() => wrapper.remove());
      });
  }

  /**
   * Picks up chatbots that were ready before this script ran.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.aiAvatarChatbot = {
    attach() {
      keepOneGuide();
      const toggle = Drupal.behaviors.deepChatToggle;
      if (toggle && toggle.chats && toggle.chats.length) {
        attach(
          toggle.chats.filter(
            (chat) => chat.requestInterceptor && chat.isConnected,
          ),
        );
      }
    },
  };
})(Drupal, drupalSettings);
