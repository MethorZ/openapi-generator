# Upgrade Guide

## Upgrading from v1.x to v2.0

Version 2.0 introduces a **breaking change** in the console command: the `--version` option is now `--api-version`, and the `-v` shortcut is gone. `--version` and `-v` clashed with the options of the console application, so `openapi:generate` could not be run from any `Symfony\Component\Console\Application` (`An option with shortcut "v" already exists`).

| v1.x | v2.0 |
|---|---|
| `--version=2.0.0` | `--api-version=2.0.0` |
| `-v 2.0.0` | `--api-version=2.0.0` (no shortcut) |

**What to do:**

- Replace `--version` and `-v` in scripts, Composer scripts, CI jobs and documentation with `--api-version`.
- If you relied on the defaults of `--output` and `--json`: they no longer have a built-in default of their own. When they are not given, `outputPath` and `generateJson` of the configuration file are used, then `docs/openapi.yaml` and JSON on. Before, the configuration file values were ignored.

### Other behaviour changes

- Properties that are promoted constructor parameters without default value and not nullable are listed under `required`, with or without `#[Assert\NotBlank]`.
- Operation ids of a handler that serves several methods or paths are made unique by appending the HTTP method (`thingGet`, `thingPost`), then a numeric suffix if needed. Unshared ids are unchanged.
- The DTO scan is sorted, so the generated specification is reproducible.
- Command output no longer contains emojis.

The fixes of 2.0 (DTO schemas, route regexes in paths, write failures that now exit non-zero) are listed in the [CHANGELOG](CHANGELOG.md).
