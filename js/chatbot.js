/**
 * @file
 * The avatar of a Drupal AI chatbot: above the DeepChat window, it speaks the
 * answers, moves, and sees what the person shows it with a camera.
 *
 * The DeepChat block of the AI Chatbot module talks to the "Avatar" chat
 * processor of this module. Its answers start with the avatar's gesture in
 * brackets ("[nod]") and may end with "[look]"; this script takes them out of
 * what people read, makes the gesture and speaks the words. A camera turns on
 * only when the person presses its button, after the browser asks them; a
 * badge shows while it is on, a picture goes with a message only when they
 * press "Look", and nothing is recorded.
 */
((Drupal, drupalSettings) => {
  const VOWELS = { a: 'aa', e: 'ee', i: 'ih', o: 'oh', u: 'ou', y: 'ih' };
  const CUE = /^(\s*(?:<p>)?\s*)\[([a-z]{2,16})\]\s*/i;
  const LOOK = /\s*\[look\]\s*/gi;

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

  /**
   * Adds a button to the avatar's tools.
   *
   * @param {HTMLElement} parent
   *   The tools.
   * @param {string} label
   *   What it says.
   * @param {Function} action
   *   What it does.
   *
   * @return {HTMLButtonElement}
   *   The button.
   */
  function makeButton(parent, label, action) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className =
      'ai-avatar__button button button--small uk-button uk-button-default uk-button-small';
    button.textContent = label;
    button.setAttribute('aria-pressed', 'false');
    button.addEventListener('click', action);
    parent.append(button);
    return button;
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
    const box = document.createElement('div');
    box.innerHTML = html;
    return (box.textContent || '').replace(/\s+/g, ' ').trim();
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
        <div class="ai-avatar__stage"><canvas class="ai-avatar__canvas" aria-hidden="true"></canvas></div>
        <p class="ai-avatar__state" role="status" aria-live="polite"></p>
        <div class="ai-avatar__feeds" hidden></div>
        <div class="ai-avatar__tools"></div>`;
      this.panel = panel;
      this.canvas = panel.querySelector('.ai-avatar__canvas');
      this.state = panel.querySelector('.ai-avatar__state');
      this.feeds = panel.querySelector('.ai-avatar__feeds');
      const tools = panel.querySelector('.ai-avatar__tools');
      if (this.abilities.speaking && 'speechSynthesis' in window) {
        this.muteButton = makeButton(tools, Drupal.t('Mute'), () => {
          this.muted = !this.muted;
          this.muteButton.setAttribute('aria-pressed', String(this.muted));
          this.muteButton.textContent = this.muted
            ? Drupal.t('Unmute')
            : Drupal.t('Mute');
          if (this.muted) {
            this.stopSpeaking();
          }
        });
      }
      if (
        this.abilities.cameras > 0 &&
        this.abilities.canUseCameras &&
        navigator.mediaDevices &&
        navigator.mediaDevices.getUserMedia
      ) {
        this.cameraButton = makeButton(tools, Drupal.t('Camera'), () =>
          this.cameras.size ? this.stopCameras() : this.startCamera(),
        );
        this.lookButton = makeButton(tools, Drupal.t('Look'), () => {
          this.lookNext = true;
          this.lookButton.setAttribute('aria-pressed', 'true');
          this.setState(
            Drupal.t('The next message takes a picture from each camera.'),
          );
        });
        this.lookButton.hidden = true;
      }
      this.chat.parentNode.insertBefore(panel, this.chat);
    }

    setState(text) {
      this.state.textContent = text || '';
    }

    async loadStage() {
      const still = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
      ).matches;
      if (!canDraw()) {
        this.panel.classList.add('ai-avatar--flat');
        return;
      }
      try {
        const module = await import(this.settings.stage);
        this.stage = await module.createStage(this.canvas, {
          model: this.settings.model,
          moves: Boolean(this.abilities.moves) && !still,
        });
        this.panel.classList.add('ai-avatar--ready');
        this.stage.gesture('appear');
      } catch (error) {
        // eslint-disable-next-line no-console
        console.warn('AI Avatar: the 3D stage could not load.', error);
        this.panel.classList.add('ai-avatar--flat');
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
        const pictures = this.pictures();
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
          if (LOOK.test(value)) {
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
    pickVoice() {
      const voices = window.speechSynthesis.getVoices();
      const wanted = this.settings.voice || {};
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
      if (
        !this.abilities.speaking ||
        this.muted ||
        !text ||
        !('speechSynthesis' in window)
      ) {
        return;
      }
      const voice = this.settings.voice || {};
      const utterance = new SpeechSynthesisUtterance(text);
      utterance.lang = voice.langcode || 'en';
      utterance.rate = voice.rate || 1;
      utterance.pitch = voice.pitch === undefined ? 1 : voice.pitch;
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
      const done = () => this.stage && this.stage.talking(false);
      utterance.onend = done;
      utterance.onerror = done;
      window.speechSynthesis.cancel();
      window.speechSynthesis.speak(utterance);
    }

    stopSpeaking() {
      if ('speechSynthesis' in window) {
        window.speechSynthesis.cancel();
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
      this.cameraButton.textContent = Drupal.t('Camera off');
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
        this.cameraButton.textContent = Drupal.t('Camera');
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
   * Picks up chatbots that were ready before this script ran.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.aiAvatarChatbot = {
    attach() {
      const toggle = Drupal.behaviors.deepChatToggle;
      if (toggle && toggle.chats && toggle.chats.length) {
        attach(toggle.chats.filter((chat) => chat.requestInterceptor));
      }
    },
  };
})(Drupal, drupalSettings);
