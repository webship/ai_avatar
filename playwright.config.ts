// The browser the webship-js suite drives.
//
// No --disable-web-security: a browser started with it turns off the same-origin
// policy a visitor's browser has, so a suite would not run as a visitor does.
// The fake media switches give Chromium a test camera and microphone that never
// ask, so the camera scenarios run without hardware.
import type { LaunchOptions, BrowserContextOptions } from 'playwright';

type BrowserName = 'chromium' | 'firefox' | 'webkit';

const browser = (process.env.BROWSER || 'chromium') as BrowserName;

const chromiumArgs: string[] = [
  '--no-sandbox',
  '--disable-dev-shm-usage',
  '--disable-setuid-sandbox',
  '--ignore-certificate-errors',
  '--disable-extensions',
  '--disable-infobars',
  '--use-fake-ui-for-media-stream',
  '--use-fake-device-for-media-stream',
  '--enable-unsafe-swiftshader',
];

interface PlaywrightConfig {
  browser: BrowserName;
  launchOptions: LaunchOptions;
  contextOptions: BrowserContextOptions;
}

const config: PlaywrightConfig = {
  browser,
  launchOptions: {
    headless: process.env.HEADLESS !== 'false',
    slowMo: parseInt(process.env.SLOW_MO || (process.env.HEADLESS === 'false' ? '600' : '0'), 10),
    args: browser === 'chromium' ? chromiumArgs : [],
  },
  contextOptions: {
    viewport: { width: 1400, height: 1000 },
    ignoreHTTPSErrors: true,
    permissions: browser === 'chromium' ? ['camera', 'microphone'] : [],
  },
};

export = config;
