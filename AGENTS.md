# AI Avatar

Gives avatars a Drupal AI mind, eyes that can see a camera picture, and tools to know and remember people.

Part of Webship, maintained on drupal.org: https://www.drupal.org/project/ai_avatar
(mirror: https://github.com/webship/ai_avatar).

## Build and test with DDEV

Everything runs through DDEV. Never a host `composer`, `drush`, `php` or `mysql`:

```bash
ddev composer require drupal/ai_avatar:1.0.x-dev@dev
ddev drush cr
```

`ddev start` takes `-y`; `ddev stop` does not. Never write a `$databases` block
into `settings.php`: DDEV owns the database connection.

## Code style

- Hooks are OOP `#[Hook]` classes. Only `install`, `uninstall`, `schema`,
  `update` and `post_update` hooks stay procedural.
- Prefer the Form API, CSS and core APIs over custom JavaScript.
- Config entities a recipe needs are imported by name: a recipe creates a
  module's simple configuration only.

## Tests

- The webship-js suite is in `tests/features`, with the project's own steps in
  `tests/step-definitions`. Run it against a site with `yarn install` and
  `LAUNCH_URL=https://example.ddev.site yarn test`; the accounts it logs in
  as come from the environment (see `cucumber.js`), never from the code.
- The `functional-testing (Drupal CMS)` CI job builds a fresh Drupal CMS with
  this project and runs the suite. A merge request is ready when it is green.
- Kernel tests are in `tests/src/Kernel`: `phpunit -c web/core/phpunit.xml.dist`.

## Issues and merge requests

- The issue comes first, in the drupal.org issue queue; then a branch named
  after it and a merge request against `1.0.x`.
- Keep issues and merge requests short and readable. Write for people.
- Every merge request ends with the Checkpoints checklist and the
  `AI-Generated: Yes` disclosure when it applies. Never tick "Reviewed by a
  human" or "Code review by maintainers".
- Commit messages follow the drupal.org commit types:
  `type: #issue Short summary`.

## Releases

- A drupal.org release node is what publishes a package. Without a release, a
  project is invisible to Composer.
- After a merge, push the branch and tags to the GitHub mirror.
