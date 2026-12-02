Feature: wp scaffold template

  # ── Template reference resolution ─────────────────────────────────────────────
  # Remote references run with GIT_ALLOW_PROTOCOL=file so git refuses to reach
  # the network: these scenarios only check how the reference is resolved, which
  # the command logs before cloning.

  Scenario: Local relative path
    Given a WP install
    And a local-tpl/scaffold.yml file:
      """
      name: test/local
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}.txt"
              template: out.mustache
      """
    And a local-tpl/out.mustache file:
      """
      slug={{slug}}
      """
    When I run `wp scaffold template {RUN_DIR}/local-tpl hello`
    Then STDOUT should contain:
      """
      Created: hello.txt
      """

  Scenario: Local path that does not exist produces error
    Given a WP install
    When I try `wp scaffold template ./no-such-dir my-thing`
    Then STDERR should contain:
      """
      Error: Local template path not found
      """
    And the return code should be 1

  Scenario: vendor/repo uses GitHub by default
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template camaleaun/wp-scaffold-plugin my-plugin`
    Then STDOUT should contain:
      """
      github.com/camaleaun/wp-scaffold-plugin
      """

  Scenario: vendor/repo with --git=gitlab uses gitlab.com
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template acme/my-tpl my-thing --git=gitlab`
    Then STDOUT should contain:
      """
      gitlab.com/acme/my-tpl
      """

  Scenario: vendor/repo with --git=bitbucket uses bitbucket.org
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template acme/my-tpl my-thing --git=bitbucket`
    Then STDOUT should contain:
      """
      bitbucket.org/acme/my-tpl
      """

  Scenario: vendor/repo@ref pins to a specific ref
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template camaleaun/wp-scaffold-plugin@1.0.0 my-plugin`
    Then STDOUT should contain:
      """
      1.0.0
      """

  Scenario: Full HTTPS URL is used as-is
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template https://github.com/camaleaun/wp-scaffold-plugin my-plugin`
    Then STDOUT should contain:
      """
      https://github.com/camaleaun/wp-scaffold-plugin
      """

  Scenario: Full HTTPS URL with @ref pins to ref
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template https://github.com/camaleaun/wp-scaffold-plugin@1.0.0 my-plugin`
    Then STDOUT should contain:
      """
      1.0.0
      """

  Scenario: Full SSH URL GitHub
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template git@github.com:camaleaun/wp-scaffold-plugin.git my-plugin`
    Then STDOUT should contain:
      """
      git@github.com:camaleaun/wp-scaffold-plugin.git
      """

  Scenario: Full SSH URL GitLab
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template git@gitlab.com:acme/my-tpl.git my-thing`
    Then STDOUT should contain:
      """
      gitlab.com
      """

  Scenario: Bare repo with --owner resolves to vendor/repo
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template plugin my-plugin --owner=camaleaun`
    Then STDOUT should contain:
      """
      camaleaun/plugin
      """

  Scenario: Bare repo + --owner + --repo-pattern with prefix
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template plugin my-plugin --owner=camaleaun --repo-pattern=wp-scaffold-{}`
    Then STDOUT should contain:
      """
      camaleaun/wp-scaffold-plugin
      """

  Scenario: --repo-pattern with suffix
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template plugin my-plugin --owner=acme --repo-pattern={}-scaffold`
    Then STDOUT should contain:
      """
      acme/plugin-scaffold
      """

  Scenario: --repo-pattern with prefix and suffix
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template block my-block --owner=acme --repo-pattern=my-{}-tpl`
    Then STDOUT should contain:
      """
      acme/my-block-tpl
      """

  Scenario: --repo-pattern={} is identity (no transformation)
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template my-plugin my-plugin --owner=acme --repo-pattern={}`
    Then STDOUT should contain:
      """
      acme/my-plugin
      """

  Scenario: Bare repo without --owner produces error
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template plugin my-plugin`
    Then STDERR should contain:
      """
      Error: Template 'plugin' has no owner
      """
    And the return code should be 1

  Scenario: Invalid vendor/repo/extra format produces error
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template not/valid/extra my-plugin`
    Then STDERR should contain:
      """
      Error: Invalid template reference
      """
    And the return code should be 1

  Scenario: wp-cli.yml sets owner, git and repo-pattern as defaults
    Given a WP install
    And a wp-cli.yml file:
      """
      scaffold template:
        owner: camaleaun
        git: github
        repo-pattern: wp-scaffold-{}
      """
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template plugin my-plugin`
    Then STDOUT should contain:
      """
      camaleaun/wp-scaffold-plugin
      """

  Scenario: CLI flag overrides wp-cli.yml default owner
    Given a WP install
    And a wp-cli.yml file:
      """
      scaffold template:
        owner: camaleaun
        repo-pattern: wp-scaffold-{}
      """
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template plugin my-plugin --owner=acme`
    Then STDOUT should contain:
      """
      acme/wp-scaffold-plugin
      """

  # ── scaffold.yml validation ────────────────────────────────────────────────────

  Scenario: scaffold.yml not found produces error
    Given a WP install
    And an empty empty-tpl directory
    When I try `wp scaffold template {RUN_DIR}/empty-tpl my-thing`
    Then STDERR should contain:
      """
      Error: scaffold.yml not found
      """
    And the return code should be 1

  Scenario: scaffold.yml without files section produces error
    Given a WP install
    And a bad-tpl/scaffold.yml file:
      """
      name: bad/template
      version: 1
      """
    When I try `wp scaffold template {RUN_DIR}/bad-tpl my-thing`
    Then STDERR should contain:
      """
      Error: scaffold.yml must define at least one file group under `files:`
      """
    And the return code should be 1

  Scenario: Missing template file produces warning and continues with remaining files
    Given a WP install
    And a broken-tpl/scaffold.yml file:
      """
      name: test/broken
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}-missing.txt"
              template: missing.mustache
            - dest: "{{slug}}-ok.txt"
              template: ok.mustache
      """
    And a broken-tpl/ok.mustache file:
      """
      ok
      """
    When I try `wp scaffold template {RUN_DIR}/broken-tpl my-thing`
    Then STDERR should contain:
      """
      Warning: Template file not found, skipping: missing.mustache
      """
    And STDOUT should contain:
      """
      Created: my-thing-ok.txt
      """

  # ── File generation ────────────────────────────────────────────────────────────

  Scenario: dest is Mustache-rendered with slug
    Given a WP install
    And a dest-tpl/scaffold.yml file:
      """
      name: test/dest
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}.php"
              template: out.mustache
      """
    And a dest-tpl/out.mustache file:
      """
      ok
      """
    When I run `wp scaffold template {RUN_DIR}/dest-tpl my-plugin`
    Then STDOUT should contain:
      """
      Created: my-plugin.php
      """

  Scenario: Existing file without --force is skipped
    Given a WP install
    And a skip-existing-tpl/scaffold.yml file:
      """
      name: test/skip-existing
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}.txt"
              template: out.mustache
      """
    And a skip-existing-tpl/out.mustache file:
      """
      ok
      """
    When I run `wp scaffold template {RUN_DIR}/skip-existing-tpl my-thing`
    And I run `wp scaffold template {RUN_DIR}/skip-existing-tpl my-thing`
    Then STDOUT should contain:
      """
      Skipped (already exists): my-thing.txt
      """

  Scenario: --force overwrites existing files
    Given a WP install
    And a force-tpl/scaffold.yml file:
      """
      name: test/force
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}.txt"
              template: out.mustache
      """
    And a force-tpl/out.mustache file:
      """
      ok
      """
    When I run `wp scaffold template {RUN_DIR}/force-tpl my-thing`
    And I run `wp scaffold template {RUN_DIR}/force-tpl my-thing --force`
    Then STDOUT should contain:
      """
      Created: my-thing.txt
      """
    And STDOUT should not contain:
      """
      Skipped
      """

  Scenario: --dir places output outside plugins directory
    Given a WP install
    And a dir-tpl/scaffold.yml file:
      """
      name: test/dir
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}.txt"
              template: out.mustache
      """
    And a dir-tpl/out.mustache file:
      """
      ok
      """
    And an empty custom-out directory
    When I run `wp scaffold template {RUN_DIR}/dir-tpl my-thing --dir={RUN_DIR}/custom-out`
    Then the {RUN_DIR}/custom-out/my-thing/my-thing.txt file should exist

  Scenario: --dir that does not exist produces error
    Given a WP install
    And a dir-tpl/scaffold.yml file:
      """
      name: test/dir
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}.txt"
              template: out.mustache
      """
    When I try `wp scaffold template {RUN_DIR}/dir-tpl my-thing --dir={RUN_DIR}/no-such-dir`
    Then STDERR should contain:
      """
      Error: Directory does not exist
      """
    And the return code should be 1

  # ── Variable resolution ────────────────────────────────────────────────────────

  Scenario: slug is always available as positional argument
    Given a WP install
    And a slug-tpl/scaffold.yml file:
      """
      name: test/slug
      version: 1
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a slug-tpl/out.mustache file:
      """
      {{slug}}
      """
    When I run `wp scaffold template {RUN_DIR}/slug-tpl my-thing`
    Then the wp-content/plugins/my-thing/out.txt file should contain:
      """
      my-thing
      """

  Scenario: Parameter default is used when flag not passed
    Given a WP install
    And a default-tpl/scaffold.yml file:
      """
      name: test/default
      version: 1
      parameters:
        shade:
          default: blue
      variables:
        shade: shade
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a default-tpl/out.mustache file:
      """
      {{shade}}
      """
    When I run `wp scaffold template {RUN_DIR}/default-tpl my-thing`
    Then the wp-content/plugins/my-thing/out.txt file should contain:
      """
      blue
      """

  Scenario: CLI flag overrides parameter default
    Given a WP install
    And a override-tpl/scaffold.yml file:
      """
      name: test/override
      version: 1
      parameters:
        shade:
          default: blue
      variables:
        shade: shade
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a override-tpl/out.mustache file:
      """
      {{shade}}
      """
    When I run `wp scaffold template {RUN_DIR}/override-tpl my-thing --shade=red`
    Then the wp-content/plugins/my-thing/out.txt file should contain:
      """
      red
      """

  Scenario: derive fills null default from slug
    Given a WP install
    And a derive-tpl/scaffold.yml file:
      """
      name: test/derive
      version: 1
      parameters:
        plugin_name:
          default: ~
          derive: "ucwords(str_replace('-', ' ', slug))"
      variables:
        plugin_name: plugin_name
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a derive-tpl/out.mustache file:
      """
      {{plugin_name}}
      """
    When I run `wp scaffold template {RUN_DIR}/derive-tpl my-awesome-plugin`
    Then the wp-content/plugins/my-awesome-plugin/out.txt file should contain:
      """
      My Awesome Plugin
      """

  Scenario: derive is skipped when flag is explicitly passed
    Given a WP install
    And a derive-skip-tpl/scaffold.yml file:
      """
      name: test/derive-skip
      version: 1
      parameters:
        plugin_name:
          default: ~
          derive: "ucwords(str_replace('-', ' ', slug))"
      variables:
        plugin_name: plugin_name
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a derive-skip-tpl/out.mustache file:
      """
      {{plugin_name}}
      """
    When I run `wp scaffold template {RUN_DIR}/derive-skip-tpl my-plugin --plugin_name="Custom Name"`
    Then the wp-content/plugins/my-plugin/out.txt file should contain:
      """
      Custom Name
      """

  Scenario: computed is evaluated after all parameters are resolved
    Given a WP install
    And a computed-tpl/scaffold.yml file:
      """
      name: test/computed
      version: 1
      parameters:
        plugin_name:
          default: ~
          derive: "ucwords(str_replace('-', ' ', slug))"
      computed:
        plugin_upper: "strtoupper(plugin_name)"
      variables:
        plugin_name: plugin_name
        plugin_upper: plugin_upper
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a computed-tpl/out.mustache file:
      """
      {{plugin_name}}|{{plugin_upper}}
      """
    When I run `wp scaffold template {RUN_DIR}/computed-tpl my-plugin`
    Then the wp-content/plugins/my-plugin/out.txt file should contain:
      """
      My Plugin|MY PLUGIN
      """

  Scenario: computed concatenation operator ~
    Given a WP install
    And a concat-tpl/scaffold.yml file:
      """
      name: test/concat
      version: 1
      parameters:
        plugin_name:
          default: ~
          derive: "ucwords(str_replace('-', ' ', slug))"
      computed:
        ns_test: plugin_name ~ '\\Tests'
      variables:
        ns_test: ns_test
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a concat-tpl/out.mustache file:
      """
      {{ns_test}}
      """
    When I run `wp scaffold template {RUN_DIR}/concat-tpl my-plugin`
    Then the wp-content/plugins/my-plugin/out.txt file should contain:
      """
      My Plugin\Tests
      """

  Scenario: variables mapping renames placeholder
    Given a WP install
    And a vars-tpl/scaffold.yml file:
      """
      name: test/vars
      version: 1
      parameters:
        author_name:
          default: Jane
      variables:
        display_author: author_name
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a vars-tpl/out.mustache file:
      """
      {{display_author}}
      """
    When I run `wp scaffold template {RUN_DIR}/vars-tpl my-thing`
    Then the wp-content/plugins/my-thing/out.txt file should contain:
      """
      Jane
      """

  Scenario: placeholder without variables entry resolves by name
    Given a WP install
    And a direct-tpl/scaffold.yml file:
      """
      name: test/direct
      version: 1
      parameters:
        greeting:
          default: hello
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a direct-tpl/out.mustache file:
      """
      {{greeting}}
      """
    When I run `wp scaffold template {RUN_DIR}/direct-tpl my-thing`
    Then the wp-content/plugins/my-thing/out.txt file should contain:
      """
      hello
      """

  # ── File group behaviour ───────────────────────────────────────────────────────

  Scenario: skip_when flag skips entire group
    Given a WP install
    And a skipgroup-tpl/scaffold.yml file:
      """
      name: test/skipgroup
      version: 1
      parameters:
        skip-extras:
          type: flag
          default: false
      files:
        core:
          items:
            - dest: core.txt
              template: out.mustache
        extras:
          skip_when: { flag: skip-extras }
          items:
            - dest: extras.txt
              template: out.mustache
      """
    And a skipgroup-tpl/out.mustache file:
      """
      ok
      """
    When I run `wp scaffold template {RUN_DIR}/skipgroup-tpl my-thing --skip-extras`
    Then STDOUT should contain:
      """
      Created: core.txt
      """
    And STDOUT should not contain:
      """
      extras.txt
      """

  Scenario: select_by param emits only the matching item
    Given a WP install
    And a select-tpl/scaffold.yml file:
      """
      name: test/select
      version: 1
      parameters:
        ci:
          default: github
          options: [github, gitlab]
      files:
        ci:
          select_by: { param: ci }
          items:
            - dest: github-ci.txt
              template: out.mustache
              when: github
            - dest: gitlab-ci.txt
              template: out.mustache
              when: gitlab
      """
    And a select-tpl/out.mustache file:
      """
      ok
      """
    When I run `wp scaffold template {RUN_DIR}/select-tpl my-thing --ci=gitlab`
    Then STDOUT should contain:
      """
      Created: gitlab-ci.txt
      """
    And STDOUT should not contain:
      """
      github-ci.txt
      """

  Scenario: select_by uses default when flag not passed
    Given a WP install
    And a select-default-tpl/scaffold.yml file:
      """
      name: test/select-default
      version: 1
      parameters:
        ci:
          default: github
          options: [github, gitlab]
      files:
        ci:
          select_by: { param: ci }
          items:
            - dest: github-ci.txt
              template: out.mustache
              when: github
            - dest: gitlab-ci.txt
              template: out.mustache
              when: gitlab
      """
    And a select-default-tpl/out.mustache file:
      """
      ok
      """
    When I run `wp scaffold template {RUN_DIR}/select-default-tpl my-thing`
    Then STDOUT should contain:
      """
      Created: github-ci.txt
      """
    And STDOUT should not contain:
      """
      gitlab-ci.txt
      """

  # ── Post-actions ───────────────────────────────────────────────────────────────

  Scenario: post_action plugin_activate activates after scaffold
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    And a activate-tpl/scaffold.yml file:
      """
      name: test/activate
      version: 1
      parameters:
        activate:
          type: flag
          default: false
      files:
        core:
          items:
            - dest: "{{slug}}.php"
              template: plugin.mustache
      post_actions:
        - action: plugin_activate
          when: { flag: activate }
      """
    And a activate-tpl/plugin.mustache file:
      """
      <?php
      /* Plugin Name: Test Activate */
      """
    When I run `wp scaffold template {RUN_DIR}/activate-tpl my-activate-plugin --activate`
    Then STDOUT should contain:
      """
      Success:
      """
    When I run `wp plugin get my-activate-plugin --field=status`
    Then STDOUT should be:
      """
      active
      """

  Scenario: post_action is skipped when flag not passed
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    And a no-activate-tpl/scaffold.yml file:
      """
      name: test/no-activate
      version: 1
      parameters:
        activate:
          type: flag
          default: false
      files:
        core:
          items:
            - dest: "{{slug}}.php"
              template: plugin.mustache
      post_actions:
        - action: plugin_activate
          when: { flag: activate }
      """
    And a no-activate-tpl/plugin.mustache file:
      """
      <?php
      /* Plugin Name: Test No Activate */
      """
    When I run `wp scaffold template {RUN_DIR}/no-activate-tpl my-no-activate-plugin`
    And I run `wp plugin get my-no-activate-plugin --field=status`
    Then STDOUT should be:
      """
      inactive
      """

  # ── Subpath (multi-pack repos) ────────────────────────────────────────────────

  Scenario: Local multi-pack via :subpath selects plugin pack
    Given a WP install
    And a multi-pack/plugin/scaffold.yml file:
      """
      name: test/plugin
      version: 1
      files:
        core:
          items:
            - dest: "{{slug}}.php"
              template: plugin.mustache
      """
    And a multi-pack/plugin/plugin.mustache file:
      """
      plugin
      """
    And a multi-pack/theme/scaffold.yml file:
      """
      name: test/theme
      version: 1
      files:
        core:
          items:
            - dest: style.css
              template: style.mustache
      """
    And a multi-pack/theme/style.mustache file:
      """
      theme
      """
    When I run `wp scaffold template {RUN_DIR}/multi-pack:plugin my-plugin`
    Then STDOUT should contain:
      """
      Created: my-plugin.php
      """
    And STDOUT should not contain:
      """
      style.css
      """

  Scenario: Local multi-pack :theme subpath
    Given a WP install
    And a multi2/theme/scaffold.yml file:
      """
      name: test/theme
      version: 1
      files:
        core:
          items:
            - dest: style.css
              template: style.mustache
      """
    And a multi2/theme/style.mustache file:
      """
      theme
      """
    When I run `wp scaffold template {RUN_DIR}/multi2:theme my-theme`
    Then STDOUT should contain:
      """
      Created: style.css
      """

  Scenario: :subpath that does not exist produces error
    Given a WP install
    And a multi3/scaffold.yml file:
      """
      name: test/root
      version: 1
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    When I try `wp scaffold template {RUN_DIR}/multi3:no-such-subpath my-thing`
    Then STDERR should contain:
      """
      Error: Subpath not found in template pack: no-such-subpath
      """
    And the return code should be 1

  Scenario: vendor/repo:subpath in short ref
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template acme/wp-packs:plugin my-plugin`
    Then STDOUT should contain:
      """
      acme/wp-packs
      """

  Scenario: vendor/repo@ref:subpath combines pin and subpath
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template acme/wp-packs@1.0.0:plugin my-plugin`
    Then STDOUT should contain:
      """
      1.0.0
      """

  Scenario: Full HTTPS URL with @ref:subpath
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template https://github.com/acme/wp-packs@1.0.0:plugin my-plugin`
    Then STDOUT should contain:
      """
      1.0.0
      """

  Scenario: SSH URL with @ref:subpath
    Given a WP install
    When I try `GIT_ALLOW_PROTOCOL=file wp scaffold template git@github.com:acme/wp-packs.git@1.0.0:plugin my-plugin`
    Then STDOUT should contain:
      """
      1.0.0
      """

  # ── Arguments ──────────────────────────────────────────────────────────────────

  Scenario: help still documents every option
    Given a WP install
    When I run `wp help scaffold template`
    Then STDOUT should contain:
      """
      [--git=<provider>]
      """
    And STDOUT should contain:
      """
      [--param=<name=value>...]
      """

  Scenario: Pack parameters close to a command option are not reported as typos
    Given a WP install
    And a near-tpl/scaffold.yml file:
      """
      name: test/near
      version: 1
      parameters:
        ci:
          default: github
        id:
          default: none
        tag:
          default: none
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a near-tpl/out.mustache file:
      """
      ci={{ci}} id={{id}} tag={{tag}}
      """
    When I run `wp scaffold template {RUN_DIR}/near-tpl my-thing --dir={RUN_DIR} --ci=gitlab --id=7 --tag=v1`
    Then the {RUN_DIR}/my-thing/out.txt file should contain:
      """
      ci=gitlab id=7 tag=v1
      """

  Scenario: Typos of command options and pack parameters are still reported
    Given a WP install
    And a typo-tpl/scaffold.yml file:
      """
      name: test/typo
      version: 1
      parameters:
        plugin_name:
          default: Thing
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a typo-tpl/out.mustache file:
      """
      ok
      """
    When I try `wp scaffold template {RUN_DIR}/typo-tpl my-thing --dir={RUN_DIR} --forse --plugin_nme=X`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: --forse looks like a typo of --force
      """
    And STDERR should contain:
      """
      Warning: --plugin_nme looks like a typo of --plugin_name
      """

  Scenario: Invalid --git value produces error
    Given a WP install
    When I try `wp scaffold template acme/my-tpl my-thing --git=sourceforge`
    Then STDERR should contain:
      """
      Error: Invalid value specified for 'git'
      """
    And the return code should be 1

  Scenario: --param passes parameters named like WP-CLI global options
    Given a WP install
    And a global-tpl/scaffold.yml file:
      """
      name: test/global
      version: 1
      parameters:
        color:
          default: red
        url:
          default: none
        dir:
          default: none
        skip-extras:
          type: flag
          default: false
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
        extras:
          skip_when: { flag: skip-extras }
          items:
            - dest: extras.txt
              template: out.mustache
      """
    And a global-tpl/out.mustache file:
      """
      color={{color}} url={{url}} dir={{dir}}
      """
    When I run `wp scaffold template {RUN_DIR}/global-tpl my-thing --dir={RUN_DIR} --param=color=blue --param=url=https://example.com/x=y --param=dir=inner --param=skip-extras`
    Then the {RUN_DIR}/my-thing/out.txt file should contain:
      """
      color=blue url=https://example.com/x=y dir=inner
      """
    And the {RUN_DIR}/my-thing/extras.txt file should not exist

  Scenario: Pack parameter named like a WP-CLI global option produces a warning
    Given a WP install
    And a global-warn-tpl/scaffold.yml file:
      """
      name: test/global-warn
      version: 1
      parameters:
        color:
          default: red
      files:
        core:
          items:
            - dest: out.txt
              template: out.mustache
      """
    And a global-warn-tpl/out.mustache file:
      """
      color={{color}}
      """
    When I try `wp scaffold template {RUN_DIR}/global-warn-tpl my-thing --dir={RUN_DIR} --color`
    Then the return code should be 0
    And STDERR should contain:
      """
      Warning: Template pack parameter 'color' has the name of a WP-CLI global option, so --color never reaches the template. Pass it as --param=color=<value>.
      """
    And the {RUN_DIR}/my-thing/out.txt file should contain:
      """
      color=red
      """

  # ── wp-scaffold-plugin integration ────────────────────────────────────────────
  # These scenarios download the real camaleaun/wp-scaffold-plugin pack, so they
  # need GitHub access. They are tagged @network: skip them offline with
  #   composer behat -- --tags='~@network'
  # The pack is pinned to v1.1.0 so its future changes do not break them.

  @network
  Scenario: Full scaffold from camaleaun/wp-scaffold-plugin
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    When I run `wp scaffold template camaleaun/wp-scaffold-plugin@v1.1.0 my-plugin --plugin_name="My Plugin" --plugin_author="Jane Doe" --activate`
    Then STDOUT should contain:
      """
      https://github.com/camaleaun/wp-scaffold-plugin.git at v1.1.0
      """
    And STDOUT should contain:
      """
      Success: Created
      """
    And STDOUT should contain:
      """
      Plugin 'my-plugin' activated.
      """
    And the {PLUGIN_DIR}/my-plugin/my-plugin.php file should exist
    And the {PLUGIN_DIR}/my-plugin/src/Autoloader.php file should exist
    And the {PLUGIN_DIR}/my-plugin/src/Packages.php file should exist
    And the {PLUGIN_DIR}/my-plugin/src/Constants.php file should exist
    And the {PLUGIN_DIR}/my-plugin/composer.json file should exist
    And the {PLUGIN_DIR}/my-plugin/phpunit.xml file should exist
    And the {PLUGIN_DIR}/my-plugin/tests/bootstrap.php file should exist
    And the {PLUGIN_DIR}/my-plugin/.github/workflows/tests.yml file should exist
    And the {PLUGIN_DIR}/my-plugin/my-plugin.php file should contain:
      """
      Author:            Jane Doe
      """

    When I run `wp plugin get my-plugin --field=status`
    Then STDOUT should be:
      """
      active
      """

  @network
  Scenario: plugin_name placeholder derives from slug
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    When I run `wp scaffold template camaleaun/wp-scaffold-plugin@v1.1.0 my-plugin`
    Then the {PLUGIN_DIR}/my-plugin/my-plugin.php file should contain:
      """
      Plugin Name:       My Plugin
      """
    And the {PLUGIN_DIR}/my-plugin/my-plugin.php file should contain:
      """
      Text Domain:       my-plugin
      """
    And the {PLUGIN_DIR}/my-plugin/src/Autoloader.php file should contain:
      """
      namespace My\Plugin;
      """
    And the {PLUGIN_DIR}/my-plugin/composer.json file should contain:
      """
      "My\\Plugin\\": "src/"
      """
    And the {PLUGIN_DIR}/my-plugin/src/Constants.php file should contain:
      """
      MY_PLUGIN_
      """

    When I run `php -r 'json_decode( file_get_contents( "{PLUGIN_DIR}/my-plugin/composer.json" ) ); exit( JSON_ERROR_NONE === json_last_error() ? 0 : 1 );'`
    Then the return code should be 0

    When I run `wp plugin activate my-plugin`
    Then STDOUT should contain:
      """
      Plugin 'my-plugin' activated.
      """

  @network
  Scenario: plugin_name placeholder uses explicit flag
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    When I run `wp scaffold template camaleaun/wp-scaffold-plugin@v1.1.0 my-plugin --plugin_name="Awesome Plugin"`
    Then the {PLUGIN_DIR}/my-plugin/my-plugin.php file should contain:
      """
      Plugin Name:       Awesome Plugin
      """
    And the {PLUGIN_DIR}/my-plugin/src/Autoloader.php file should contain:
      """
      namespace Awesome\Plugin;
      """

  @network
  Scenario: --skip-tests omits test file group
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    When I run `wp scaffold template camaleaun/wp-scaffold-plugin@v1.1.0 my-plugin --skip-tests`
    Then the {PLUGIN_DIR}/my-plugin/my-plugin.php file should exist
    And the {PLUGIN_DIR}/my-plugin/tests directory should not exist
    And the {PLUGIN_DIR}/my-plugin/phpunit.xml file should not exist

  @network
  Scenario: --ci=github generates GitHub Actions workflow
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    When I run `wp scaffold template camaleaun/wp-scaffold-plugin@v1.1.0 my-plugin --ci=github`
    Then the {PLUGIN_DIR}/my-plugin/.github/workflows/tests.yml file should exist
    And the {PLUGIN_DIR}/my-plugin/.github/workflows/tests.yml file should contain:
      """
      ${{ matrix.php }}
      """
    And the {PLUGIN_DIR}/my-plugin/.gitlab-ci.yml file should not exist

  @network
  Scenario: --ci=gitlab generates the GitLab CI file only
    Given a WP install
    And I run `wp plugin path`
    And save STDOUT as {PLUGIN_DIR}
    When I run `wp scaffold template camaleaun/wp-scaffold-plugin@v1.1.0 my-plugin --ci=gitlab`
    Then the {PLUGIN_DIR}/my-plugin/.gitlab-ci.yml file should exist
    And the {PLUGIN_DIR}/my-plugin/.github/workflows/tests.yml file should not exist
