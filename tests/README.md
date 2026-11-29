# AI Avatar tests

The tests of AI Avatar: kernel tests in `src/Kernel`, and Gherkin features run
by [webship-js](https://www.npmjs.com/package/webship-js) (Playwright and
Cucumber) with the steps of
[@webship-js/drupal-core-steps](https://www.npmjs.com/package/@webship-js/drupal-core-steps)
and [@webship-js/drupal-cms-steps](https://www.npmjs.com/package/@webship-js/drupal-cms-steps).
`cucumber.js` in the project root holds the configuration.

| Folder | What it holds |
| --- | --- |
| `features/` | the features: the avatar's Drupal AI mind, the chatbot, the chat panel |
| `step-definitions/` | this project's own steps: the chatbot and the panel |
| `recipes/ai_avatar_test/` | the test fixtures: the Echo test model of Drupal AI, the Druplicon in a docked chat |
| `reports/`, `screenshots/`, `videos/` | what a run writes (not committed) |

## From nothing to a green run

1. A Drupal CMS site in DDEV with AI Avatar and Avatar from their 1.0.x
   branches (`ddev composer config minimum-stability dev`, then
   `ddev composer require drupal/ai_avatar:1.0.x-dev drupal/avatar:1.0.x-dev`).
2. `$settings['extension_discovery_scan_tests'] = TRUE;` in `settings.php`, for
   the Echo provider, then `ddev drush recipe ../modules/contrib/ai_avatar/tests/recipes/ai_avatar_test -y`.
3. The accounts the suite logs in as (see `cucumber.js`): the webmaster, an
   account with the "Avatar talker" role, and an account without a role. Keep
   their passwords in your environment only.
4. `corepack enable && yarn install && npx playwright install chromium`, then
   `LAUNCH_URL=https://example.ddev.site yarn test`.

CI does the same on a fresh Drupal CMS: see `functional-testing (Drupal CMS)`
in `.gitlab-ci.yml`.
