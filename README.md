# WPAnkit Advanced Conflict Finder

[![Coding Standards](https://github.com/wpankit/wpankit-advanced-conflict-finder/actions/workflows/coding-standards.yml/badge.svg)](https://github.com/wpankit/wpankit-advanced-conflict-finder/actions/workflows/coding-standards.yml)
[![Tests](https://github.com/wpankit/wpankit-advanced-conflict-finder/actions/workflows/tests.yml/badge.svg)](https://github.com/wpankit/wpankit-advanced-conflict-finder/actions/workflows/tests.yml)
[![Plugin Check](https://github.com/wpankit/wpankit-advanced-conflict-finder/actions/workflows/plugin-check.yml/badge.svg)](https://github.com/wpankit/wpankit-advanced-conflict-finder/actions/workflows/plugin-check.yml)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)

Find which plugin broke your WordPress site in about a minute. Conflict Finder switches plugins off in halves for the admin running the search only, runs a check after each round, and names the plugin, or the plugins that clash together. Visitors see the normal site the whole time.

## Features

- **Five checks:** error or blank page, JavaScript error, missing text, unwanted text, or a yes/no question for problems only a person can see.
- **Finds pairs:** plugins that only break when they are on together.
- **Theme step:** tells you when the theme is the cause.
- **Safe on live sites:** a signed session tied to the admin's login; `active_plugins` is never written; WP-Cron and page caching are off for test rounds.
- **Rescue link:** gets you into a dashboard that a plugin has broken.
- **Evidence:** the PHP error with file and line, or the JavaScript error, plus a report to paste into a support forum.

Every feature is free.

## How it works

1. A must-use loader (`mu-loader/`) filters `option_active_plugins` and the theme options for requests that carry a valid session cookie.
2. The halving engine (`includes/class-bisector.php`) is replayed from the stored results on every step and asks for the next test.
3. The browser runs each check (fetch or a hidden frame) and posts the result to the `wpcf/v1` REST routes. Those requests always run with only Conflict Finder on, so a crashing plugin can't break the runner.

## Requirements

- WordPress 6.5 or later
- PHP 7.4 or later

## Development

```bash
cd wp-content/plugins
git clone https://github.com/wpankit/wpankit-advanced-conflict-finder.git
cd wpankit-advanced-conflict-finder
composer install
```

| Command | What it does |
| --- | --- |
| `composer lint` | Checks the code against the WordPress coding standards and PHP 7.4+ compatibility. |
| `composer format` | Fixes what can be fixed automatically. |
| `composer test` | Runs the halving engine tests (plain PHP, no WordPress needed). |

See [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.

## License

[GPL-2.0-or-later](LICENSE). Made by [Ankit Panchal](https://wpankit.com/).
