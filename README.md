# wpcli-scaffold-template-command

Generic WP-CLI scaffold engine driven by **YAML + Mustache** template packs.

```bash
wp scaffold template <vendor/repo> <slug> [--param=value ...]
```

## How it works

A **template pack** is any GitHub repository (or local directory) containing:

```
my-template-pack/
├── scaffold.yml       ← declares parameters, computed values, variable mapping and files
└── templates/
    ├── thing.mustache
    └── ...
```

The engine:
1. Clones (or updates) the pack from GitHub into `~/.wp-cli/scaffold-templates/`
2. Reads `scaffold.yml` with the bundled YAML parser (`Mustangostang\Spyc`)
3. Resolves all variables (defaults → derive → CLI flags → computed)
4. Renders each `.mustache` file with the bundled Mustache engine (`Mustache_Engine`)
5. Writes files to the output directory
6. Runs post-actions (activate plugin/theme, etc.)

No extra Composer dependencies — both parsers are bundled inside `wp-cli.phar`.

## Installation

```bash
wp package install camaleaun/wpcli-scaffold-template-command
```

## Usage

```bash
# From GitHub (latest main)
wp scaffold template camaleaun/wp-scaffold-plugin my-plugin

# Pin to tag or branch
wp scaffold template camaleaun/wp-scaffold-plugin@v1.1.0 my-plugin

# Pass template parameters
wp scaffold template camaleaun/wp-scaffold-plugin my-plugin \
  --plugin_name="My Plugin" \
  --plugin_author="Jane Doe" \
  --plugin_author_uri="https://example.com" \
  --activate

# Use a local template pack
wp scaffold template ./path/to/my-template my-thing

# Overwrite existing files
wp scaffold template camaleaun/wp-scaffold-plugin my-plugin --force

# Multi-pack repo: :subpath selects the pack (owner/repo is a placeholder)
wp scaffold template owner/repo:plugin my-plugin
wp scaffold template owner/repo@1.2.0:theme my-theme
```

### Pack parameters

Every parameter declared in the pack's `scaffold.yml` can be passed as
`--<name>=<value>` (or `--<name>` for a `type: flag` parameter).

`--param=<name>=<value>` passes a parameter explicitly. It can be repeated, and
`--param=<name>` alone sets a flag. It wins over `--<name>=<value>` for the same
parameter. Use it when the parameter is named like:

- a **WP-CLI global option** (`color`, `path`, `url`, `user`, `quiet`, `debug`,
  `skip-plugins`, `skip-themes`, `http`, `ssh`, `prompt`, ...): WP-CLI consumes
  those before the command runs, so `--url=...` never reaches the template. The
  command warns when a pack declares such a parameter and it was not passed
  with `--param`;
- an **option of this command** (`git`, `owner`, `repo-pattern`, `dir`, `force`):
  `--param=dir=src` reaches the template without changing the output directory.

```bash
wp scaffold template owner/repo my-thing --param=url=https://example.com --param=color=blue
```

Repeating `--param` needs WP-CLI 3; WP-CLI 2 keeps only the last one.

### Typo warnings

The command's synopsis lists only `<template> <slug> [--<field>=<value>]`, on
purpose: WP-CLI 3 warns `--ci looks like a typo of --git` for any free-form
parameter within two edits of a documented option. The command checks typos
itself instead, against its own options **and** the pack's parameters, so
`--ci`, `--id` or `--tag` pass silently when the pack declares them while
`--forse` still warns. `wp help scaffold template` documents every option.

## scaffold.yml reference

```yaml
name: vendor/repo
description: Human-readable description
version: 1
engine: ">=1.0.0"   # minimum engine version required

# ── Parameters ────────────────────────────────────────────────────────────────
# Exposed as CLI flags. `default: ~` means derived at runtime via `derive`.
parameters:
  plugin_name:
    description: "What to put in the 'Plugin Name:' header"
    default: ~
    derive: "ucwords(str_replace('-', ' ', slug))"   # evaluated when default is null
  plugin_author:
    default: "YOUR NAME HERE"
  skip-tests:
    type: flag        # boolean flag, not a string value
    default: false
  ci:
    default: github
    options: [github, gitlab, circle, bitbucket]

# ── Computed ──────────────────────────────────────────────────────────────────
# Derived automatically — not exposed as CLI flags.
# Available functions: str_replace, strtoupper, strtolower, ucwords, implode, explode, strpos
# Concatenation operator: ~
# Special variables always available: slug, wp_version
# Write expressions with backslashes as plain (unquoted) scalars: the bundled
# YAML parser keeps backslashes in double-quoted strings as they are.
computed:
  plugin_namespace: str_replace(' ', '\\', plugin_name)
  plugin_const_prefix: "strtoupper(str_replace('-', '_', slug))"
  textdomain: slug

# ── Variables ─────────────────────────────────────────────────────────────────
# Explicit mapping: template placeholder → parameter or computed name.
# Placeholders not listed here resolve by matching their own name directly.
variables:
  plugin_name: plugin_name       # {{plugin_name}} → value of plugin_name
  slug: slug                     # {{slug}} → positional <slug> argument

# ── Files ─────────────────────────────────────────────────────────────────────
files:
  core:                          # always generated
    items:
      - dest: "{{slug}}.php"     # dest is also Mustache-rendered
        template: plugin.mustache

  tests:
    skip_when: { flag: skip-tests }   # entire group skipped when --skip-tests
    items:
      - dest: phpunit.xml
        template: plugin-phpunit.mustache

  ci:
    select_by: { param: ci }     # only emit the item matching --ci value
    items:
      - dest: .github/workflows/tests.yml
        template: plugin-ci-github.mustache
        when: github
      - dest: .gitlab-ci.yml
        template: plugin-ci-gitlab.mustache
        when: gitlab

# ── Post-actions ──────────────────────────────────────────────────────────────
post_actions:
  - action: plugin_activate
    when: { flag: activate }
  - action: theme_activate
    when: { flag: activate }
```

## Template packs

| Pack | Command |
|---|---|
| [camaleaun/wp-scaffold-plugin](https://github.com/camaleaun/wp-scaffold-plugin) | `wp scaffold template camaleaun/wp-scaffold-plugin` |

## Testing

Tested with Behat (`wp-cli/wp-cli-tests`):

```bash
composer prepare-tests
composer behat

# Without a MySQL server
WP_CLI_TEST_DBTYPE=sqlite composer behat
```

Remote references in the resolution scenarios run with `GIT_ALLOW_PROTOCOL=file`,
so they never reach the network. The scenarios tagged `@network` (the
*wp-scaffold-plugin integration* section) download the real
`camaleaun/wp-scaffold-plugin` pack and need GitHub access:

- Full scaffold from camaleaun/wp-scaffold-plugin
- plugin_name placeholder derives from slug
- plugin_name placeholder uses explicit flag
- --skip-tests omits test file group
- --ci=github generates GitHub Actions workflow
- --ci=gitlab generates the GitLab CI file only

Skip them offline with:

```bash
WP_CLI_TEST_DBTYPE=sqlite composer behat -- --tags='~@network'
```
