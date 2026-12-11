# Contributing to Conflict Finder

Thanks for helping improve the plugin. This guide explains how to report problems, suggest features and send code.

## Questions and support

Please ask on the [WordPress.org support forum](https://wordpress.org/support/plugin/wpankit-advanced-conflict-finder/). GitHub issues are for bugs and feature ideas.

## Reporting a bug

Search the [open issues](https://github.com/wpankit/wpankit-advanced-conflict-finder/issues) first. If the bug is new, open a [bug report](https://github.com/wpankit/wpankit-advanced-conflict-finder/issues/new?template=bug_report.yml) with the steps to reproduce it and your plugin, WordPress and PHP versions.

A wrong result is a bug too: the wrong plugin named, or a conflict that was missed. Please include the copied report and, if you can, the plugins involved.

Found a security issue? Please don't open an issue; follow [SECURITY.md](SECURITY.md) instead.

## Suggesting a feature

Open a [feature request](https://github.com/wpankit/wpankit-advanced-conflict-finder/issues/new?template=feature_request.yml) and describe the problem it would solve.

## Translating

Translations are managed on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/wpankit-advanced-conflict-finder/).

## Contributing code

### Set up

1. Run WordPress locally, for example with [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) or [DDEV](https://ddev.com/).
2. Fork this repository and clone your fork into `wp-content/plugins/wpankit-advanced-conflict-finder`.
3. Run `composer install` to get the coding standards tools.
4. Activate the plugin; it is under **Tools → Conflict Finder**. Activation copies a small loader into `wp-content/mu-plugins`.

### Make your change

- Create a branch from `main`. `main` is protected, so every change arrives through a pull request.
- Keep each pull request to one topic.
- Follow the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/). `composer lint` must pass; `composer format` fixes most issues.
- The code must keep working on PHP 7.4 and WordPress 6.5.
- Prefix new options and hooks with `wpcf_`, put classes in the `WPAnkit\ConflictFinder` namespace, and use the `wpankit-advanced-conflict-finder` text domain.
- Escape output, sanitize input, and check capabilities and nonces.
- The safety rules are not negotiable: never write `active_plugins` or the theme options during a search, and never change what visitors or other users see.

### Test it

- `composer test` runs the halving engine tests. Add a test for any change to `includes/class-bisector.php`.
- For changes to the session, loader or runner, plant a broken plugin on a test site and run a full search, then check in a private window that visitors saw the normal site the whole time.

### Open the pull request

Fill in the template: what changed, why, and how you tested it. The checks (Coding Standards, PHP Lint, Tests and Plugin Check) must pass before the pull request is merged.

## Code of Conduct

This project follows the [Contributor Covenant](CODE_OF_CONDUCT.md). By taking part, you agree to follow it.

## License

By contributing, you agree that your contributions are licensed under the [GPL-2.0-or-later](LICENSE) license.
