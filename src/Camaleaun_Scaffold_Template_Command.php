<?php

use WP_CLI\Utils;

/**
 * Generates project scaffolding from a remote template pack.
 *
 * A template pack is any Git repository (or local directory) containing
 * a `scaffold.yml` and a `templates/` directory with Mustache files.
 *
 * Both Mustache (Mustache_Engine) and YAML (Mustangostang\Spyc) are bundled
 * inside wp-cli.phar — no extra Composer dependencies required in this package.
 *
 * ## EXAMPLES
 *
 *     # Full vendor/repo — GitHub by default
 *     $ wp scaffold template camaleaun/wp-scaffold-plugin my-plugin
 *
 *     # Repo only — resolves with --owner + --repo-pattern from wp-cli.yml
 *     $ wp scaffold template plugin my-plugin
 *
 *     # Full remote URL (GitHub / GitLab / Bitbucket, HTTPS or SSH)
 *     $ wp scaffold template https://github.com/camaleaun/wp-scaffold-plugin my-plugin
 *     $ wp scaffold template git@gitlab.com:acme/wp-scaffold-plugin.git my-plugin
 *
 *     # Local path
 *     $ wp scaffold template ./my-template my-thing
 *
 * @package camaleaun/wpcli-scaffold-template-command
 */
class Camaleaun_Scaffold_Template_Command extends WP_CLI_Command {

	/**
	 * Local cache directory for cloned template packs.
	 *
	 * @var string
	 */
	private $cache_dir;

	/**
	 * Accepted values of --git.
	 */
	const GIT_PROVIDERS = [ 'github', 'gitlab', 'bitbucket' ];

	/**
	 * Options of the command itself (not passed to the pack by name only).
	 */
	const COMMAND_OPTIONS = [ 'git', 'owner', 'repo-pattern', 'dir', 'force', 'param' ];

	public function __construct() {
		$this->cache_dir = rtrim( getenv( 'HOME' ) ?: sys_get_temp_dir(), '/' )
			. '/.wp-cli/scaffold-templates';
	}

	/**
	 * Generates project scaffolding from a template pack.
	 *
	 * Downloads (or updates) the template pack, reads its `scaffold.yml`,
	 * resolves all variables and renders each Mustache template into the
	 * target directory.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : Template pack reference. Accepted formats:
	 *   - `vendor/repo`                      vendor/repo on --git host (default: github)
	 *   - `vendor/repo@ref`                  pin to branch, tag or commit
	 *   - `repo`                             repo only — owner from --owner
	 *   - `https://host/vendor/repo[.git]`   full HTTPS remote URL
	 *   - `git@host:vendor/repo.git`         full SSH remote URL
	 *   - `./path` or `/abs/path`            local directory
	 *
	 * Append `:<subpath>` to any format to use a subdirectory of the repo
	 * as the pack root (for multi-pack repos):
	 *   - `vendor/repo:plugin`               use repo/plugin/ as pack root
	 *   - `vendor/repo@1.0.0:theme`          pin + subpath
	 *   - `https://host/vendor/repo:block`   full URL + subpath
	 *   - `./my-packs:plugin`                local multi-pack + subpath
	 *
	 * <slug>
	 * : Slug for the generated project (directory name, text-domain, etc.).
	 *
	 * [--git=<provider>]
	 * : Git hosting provider used when the template is a short `vendor/repo`
	 * or bare `repo` reference.
	 * ---
	 * default: github
	 * options:
	 *   - github
	 *   - gitlab
	 *   - bitbucket
	 * ---
	 *
	 * [--owner=<owner>]
	 * : Default owner (user or organisation) used when the template reference
	 * contains no slash, e.g. `wp scaffold template plugin my-plugin --owner=acme`.
	 * Best set in wp-cli.yml so you never have to type it.
	 *
	 * [--repo-pattern=<pattern>]
	 * : Pattern where `{}` is replaced by the bare repo name.
	 * `plugin` + `--repo-pattern=wp-scaffold-{}` => `wp-scaffold-plugin`.
	 * `plugin` + `--repo-pattern={}-scaffold`    => `plugin-scaffold`.
	 * `plugin` + `--repo-pattern=my-{}-tpl`      => `my-plugin-tpl`.
	 * Safe to use unquoted — `{}` is never expanded by the shell.
	 * Best set in wp-cli.yml so you never have to type it.
	 *
	 * [--dir=<dirname>]
	 * : Output directory. Defaults to the WordPress plugins directory.
	 *
	 * [--force]
	 * : Overwrite files that already exist.
	 *
	 * [--param=<name=value>...]
	 * : Passes a template pack parameter explicitly. Repeat it for several
	 * parameters; `--param=<name>` alone sets a flag. Needed for parameters
	 * named like a WP-CLI global option (`color`, `path`, `url`, `user`,
	 * `quiet`, `debug`, `skip-plugins`, ...), which WP-CLI consumes before the
	 * command runs, and for parameters named like an option of this command.
	 * Wins over `--<name>=<value>` for the same parameter.
	 *
	 * [--<field>=<value>]
	 * : Any parameter declared in the template pack's scaffold.yml.
	 *
	 * ## EXAMPLES
	 *
	 *     # vendor/repo — GitHub (default)
	 *     $ wp scaffold template camaleaun/wp-scaffold-plugin my-plugin
	 *
	 *     # bare repo — owner + pattern from wp-cli.yml
	 *     $ wp scaffold template plugin my-plugin
	 *
	 *     # pass pack parameters
	 *     $ wp scaffold template camaleaun/wp-scaffold-plugin my-plugin --plugin_name="My Plugin" --ci=github
	 *
	 *     # pack parameter named like a WP-CLI global option (--url, --color, ...)
	 *     $ wp scaffold template owner/repo my-thing --param=url=https://example.com --param=color=blue
	 *
	 *     # multi-pack repo — :subpath selects which pack to use (owner/repo is a placeholder)
	 *     $ wp scaffold template owner/repo:plugin my-plugin
	 *     $ wp scaffold template owner/repo:theme  my-theme
	 *
	 *     # pin to tag + subpath
	 *     $ wp scaffold template owner/repo@1.2.0:plugin my-plugin
	 *
	 *     # full HTTPS URL
	 *     $ wp scaffold template https://github.com/camaleaun/wp-scaffold-plugin my-plugin
	 *
	 *     # SSH URL
	 *     $ wp scaffold template git@gitlab.com:acme/my-tpl.git my-thing
	 *
	 *     # GitLab provider
	 *     $ wp scaffold template acme/my-tpl my-thing --git=gitlab
	 *
	 *     # local multi-pack
	 *     $ wp scaffold template ./my-packs:plugin my-plugin
	 *
	 *     # wp-cli.yml defaults (set once, never repeat)
	 *     # scaffold template:
	 *     #   owner: camaleaun
	 *     #   git: github
	 *     #   repo-pattern: wp-scaffold-{}
	 *
	 * @when after_wp_load
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		list( $template_ref, $slug ) = $args;

		if ( in_array( $slug, [ '.', '..' ], true ) ) {
			WP_CLI::error( 'Invalid slug. Cannot be "." or "..".' );
		}

		$git = Utils\get_flag_value( $assoc_args, 'git', 'github' );
		if ( ! in_array( $git, self::GIT_PROVIDERS, true ) ) {
			WP_CLI::error(
				sprintf(
					"Invalid value specified for 'git' (Git hosting provider). Accepted: %s.",
					implode( ', ', self::GIT_PROVIDERS )
				)
			);
		}

		// Pack parameters passed with --param=<name>=<value>.
		$params = $this->parse_param_args( $assoc_args['param'] ?? null );

		// ── 1. Resolve template pack path ────────────────────────────────────
		$pack_path = $this->resolve_pack( $template_ref, $assoc_args );

		// ── 2. Load and validate scaffold.yml ────────────────────────────────
		$spec                = $this->load_spec( $pack_path );
		$spec['__pack_path'] = $pack_path; // passed to resolve_vars for computed.php lookup

		$this->warn_global_option_params( $spec, $params );
		$this->warn_unknown_args( $spec, $assoc_args );

		// Arguments seen by the pack: every --<name>, then --param on top.
		$pack_args = $assoc_args;
		unset( $pack_args['param'] );
		$pack_args = array_merge( $pack_args, $params );

		// ── 3. Resolve all variables ──────────────────────────────────────────
		$vars = $this->resolve_vars( $spec, $slug, $pack_args );

		// ── 4. Resolve output directory ───────────────────────────────────────
		$out_dir = $this->resolve_output_dir( $spec, $slug, $assoc_args );

		// ── 5. Generate files ─────────────────────────────────────────────────
		$force         = (bool) Utils\get_flag_value( $assoc_args, 'force', false );
		$files_written = $this->generate_files( $spec, $pack_path, $out_dir, $vars, $force, $pack_args );

		if ( empty( $files_written ) ) {
			WP_CLI::log( 'All files were skipped.' );
		} else {
			WP_CLI::success( sprintf( 'Created %d file(s) in %s', count( $files_written ), $out_dir ) );
		}

		// ── 6. Post-actions ───────────────────────────────────────────────────
		$this->run_post_actions( $spec, $slug, $pack_args );
	}

	// ── Arguments ─────────────────────────────────────────────────────────────

	/**
	 * Parses --param values (`name=value`, or `name` alone for a flag).
	 *
	 * WP-CLI 3 collects a repeated --param into an array.
	 *
	 * @param  mixed $raw Value of --param: null, true, a string or a list of strings.
	 * @return array<string,mixed> Parameter name => value.
	 */
	private function parse_param_args( $raw ): array {
		if ( null === $raw || false === $raw ) {
			return [];
		}
		$params = [];
		foreach ( (array) $raw as $entry ) {
			if ( ! is_string( $entry ) || '' === $entry ) {
				WP_CLI::error( 'Invalid --param. Use --param=<name>=<value>, or --param=<name> for a flag.' );
			}
			$parts = explode( '=', $entry, 2 );
			$name  = $parts[0];
			if ( '' === $name ) {
				WP_CLI::error( "Invalid --param={$entry}. Use --param=<name>=<value>." );
			}
			$params[ $name ] = $parts[1] ?? true;
		}
		return $params;
	}

	/**
	 * Names of the WP-CLI global options (consumed by WP-CLI, never by the command).
	 *
	 * @return list<string>
	 */
	private static function global_option_names(): array {
		$names = [];
		foreach ( WP_CLI::get_configurator()->get_spec() as $key => $details ) {
			if ( isset( $details['runtime'] ) && false !== $details['runtime'] ) {
				$names[] = (string) $key;
			}
		}
		return $names;
	}

	/**
	 * Names the pack understands: declared parameters, plus the flags and
	 * parameters referenced by `skip_when`, `select_by` and `post_actions`.
	 *
	 * @param  array<string,mixed> $spec
	 * @return list<string>
	 */
	private static function pack_arg_names( array $spec ): array {
		$names = array_map( 'strval', array_keys( $spec['parameters'] ?? [] ) );
		foreach ( $spec['files'] ?? [] as $group ) {
			if ( isset( $group['skip_when']['flag'] ) ) {
				$names[] = (string) $group['skip_when']['flag'];
			}
			if ( isset( $group['select_by']['param'] ) ) {
				$names[] = (string) $group['select_by']['param'];
			}
		}
		foreach ( $spec['post_actions'] ?? [] as $action_def ) {
			if ( isset( $action_def['when']['flag'] ) ) {
				$names[] = (string) $action_def['when']['flag'];
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Warns about pack parameters named like a WP-CLI global option.
	 *
	 * WP-CLI consumes --color, --url, --path, ... before the command runs, so
	 * such a parameter only reaches the template through --param.
	 *
	 * @param array<string,mixed> $spec
	 * @param array<string,mixed> $params Parameters passed with --param.
	 */
	private function warn_global_option_params( array $spec, array $params ): void {
		$globals = self::global_option_names();
		foreach ( array_keys( $spec['parameters'] ?? [] ) as $name ) {
			$name = (string) $name;
			if ( in_array( $name, $globals, true ) && ! array_key_exists( $name, $params ) ) {
				WP_CLI::warning(
					sprintf(
						"Template pack parameter '%1\$s' has the name of a WP-CLI global option, so --%1\$s never reaches the template. Pass it as --param=%1\$s=<value>.",
						$name
					)
				);
			}
		}
	}

	/**
	 * Warns about arguments that look like a typo of a known one.
	 *
	 * Replaces WP-CLI's own check, which only knows the command options and so
	 * flags pack parameters such as --ci (two edits from --git).
	 *
	 * @param array<string,mixed> $spec
	 * @param array<string,mixed> $assoc_args
	 */
	private function warn_unknown_args( array $spec, array $assoc_args ): void {
		$known = array_values( array_unique( array_merge( self::COMMAND_OPTIONS, self::pack_arg_names( $spec ) ) ) );
		foreach ( array_keys( $assoc_args ) as $key ) {
			$key = (string) $key;
			if ( in_array( $key, $known, true ) ) {
				continue;
			}
			$suggestion = Utils\get_suggestion( $key, $known, 2, false );
			if ( '' === $suggestion || 0 === strpos( $key, $suggestion ) || 0 === strpos( $suggestion, $key ) ) {
				continue;
			}
			WP_CLI::warning( sprintf( '--%s looks like a typo of --%s', $key, $suggestion ) );
		}
	}

	// ── Pack resolution ───────────────────────────────────────────────────────

	/**
	 * Returns the local path to a template pack, cloning or updating as needed.
	 *
	 * Resolution pipeline:
	 *   1. Local path     (starts with . or /)
	 *   2. Full remote URL (https:// or git@)
	 *   3. vendor/repo[@ref]  — host from --git
	 *   4. repo[@ref]         — owner from --owner, repo name optionally transformed by --repo-pattern (e.g. wp-scaffold-{})
	 *
	 * @param array<string,mixed> $assoc_args
	 */
	private function resolve_pack( string $template_ref, array $assoc_args ): string {

		// ── 0. Extract optional :subpath suffix ──────────────────────────────
		// Syntax: <ref>:<subpath> — the subpath must not be empty. Applies to
		// every ref format.
		// Examples:
		//   owner/repo:plugin
		//   owner/repo@1.0.0:plugin
		//   https://github.com/acme/repo@1.0.0:theme
		//   git@github.com:acme/repo.git@1.0.0:block   ← host colon is before the /
		$subpath = '';
		if ( preg_match( '#^(.*[^:]):([^:].*)$#', $template_ref, $sm ) ) {
			// Make sure this isn't the host-colon in a SSH URL (git@host:vendor/repo)
			// SSH colons always appear before the first '/', subpath colons after.
			// For remote URLs the colon only separates a subpath when it comes after
			// the repo path; the scheme colon (https:), a port (host:8080/) and the
			// SSH host colon (git@host:vendor/repo) all come before the first '/'.
			$candidate_ref     = $sm[1];
			$candidate_subpath = $sm[2];
			$is_host_colon     = false;
			if ( preg_match( '#^(https?://|git@)#', $template_ref, $pm ) ) {
				$after_prefix  = (string) substr( $candidate_ref, strlen( $pm[1] ) );
				$is_host_colon = false === strpos( $after_prefix, '/' );
			}
			if ( ! $is_host_colon ) {
				$template_ref = $candidate_ref;
				$subpath      = trim( $candidate_subpath, '/' );
			}
		}

		// ── 1. Local path ─────────────────────────────────────────────────────
		if ( self::starts_with( $template_ref, '.' ) || self::starts_with( $template_ref, '/' ) ) {
			$path = realpath( $template_ref );
			if ( ! $path || ! is_dir( $path ) ) {
				WP_CLI::error( "Local template path not found: {$template_ref}" );
			}
			return $this->apply_subpath( $path, $subpath );
		}

		// ── 2. Full remote URL (HTTPS or SSH) ─────────────────────────────────
		if ( self::starts_with( $template_ref, 'https://' ) || self::starts_with( $template_ref, 'http://' )
			|| self::starts_with( $template_ref, 'git@' ) ) {
			list( $clone_url, $ref ) = $this->split_ref_from_url( $template_ref );
			$cache_key               = $this->url_to_cache_key( $clone_url, $ref );
			$pack_path               = $this->clone_or_update( $clone_url, $ref, $cache_key, $template_ref );
			return $this->apply_subpath( $pack_path, $subpath );
		}

		// ── 3 & 4. Short reference: [vendor/]repo[@ref] ───────────────────────
		$ref     = 'HEAD';
		$raw_ref = $template_ref;

		// Split off @ref suffix (but not inside a URL — already handled above).
		if ( false !== strpos( $template_ref, '@' ) ) {
			$at_pos  = strrpos( $template_ref, '@' );
			$raw_ref = substr( $template_ref, 0, $at_pos );
			$ref     = substr( $template_ref, $at_pos + 1 );
		}

		// Determine vendor and repo.
		if ( false !== strpos( $raw_ref, '/' ) ) {
			// ── 3. vendor/repo ────────────────────────────────────────────────
			list( $vendor, $repo_name ) = explode( '/', $raw_ref, 2 );
		} else {
			// ── 4. Bare repo — apply owner + naming pattern ───────────────────
			$vendor    = Utils\get_flag_value( $assoc_args, 'owner', '' );
			$repo_name = $this->apply_repo_pattern( $raw_ref, $assoc_args );

			if ( ! $vendor ) {
				WP_CLI::error(
					"Template '{$template_ref}' has no owner. " .
					'Pass --owner=<owner> or set it in wp-cli.yml under "scaffold template:".'
				);
			}
		}

		if ( ! preg_match( '#^[A-Za-z0-9_.-]+$#', $vendor )
			|| ! preg_match( '#^[A-Za-z0-9_.-]+$#', $repo_name ) ) {
			WP_CLI::error( "Invalid template reference: {$template_ref}." );
		}

		$host      = $this->git_host( (string) Utils\get_flag_value( $assoc_args, 'git', 'github' ) );
		$clone_url = "https://{$host}/{$vendor}/{$repo_name}.git";
		$cache_key = "{$vendor}--{$repo_name}" . ( 'HEAD' === $ref ? '' : '@' . $ref );
		$pack_path = $this->clone_or_update( $clone_url, $ref, $cache_key, "{$vendor}/{$repo_name}" );

		return $this->apply_subpath( $pack_path, $subpath );
	}

	/**
	 * Applies --repo-pattern to a bare repo name.
	 *
	 * Every `{}` in the pattern is replaced by the bare name.
	 * When no pattern is set the name is returned as-is.
	 *
	 * Uses `{}` (not `*`) to avoid shell glob expansion when the flag
	 * is passed without quotes, e.g. --repo-pattern=wp-scaffold-{}
	 *
	 * @param  array<string,mixed> $assoc_args
	 */
	private function apply_repo_pattern( string $name, array $assoc_args ): string {
		$pattern = Utils\get_flag_value( $assoc_args, 'repo-pattern', '' );
		if ( $pattern ) {
			return str_replace( '{}', $name, $pattern );
		}
		return $name;
	}

	/**
	 * Appends a subpath to a pack root, validating the result is a directory.
	 *
	 * @param string $pack_root Absolute path to the cloned/local repo root.
	 * @param string $subpath   Relative subpath extracted from the ref (may be empty).
	 */
	private function apply_subpath( string $pack_root, string $subpath ): string {
		if ( '' === $subpath ) {
			return $pack_root;
		}
		$full = $pack_root . '/' . $subpath;
		if ( ! is_dir( $full ) ) {
			WP_CLI::error( "Subpath not found in template pack: {$subpath}" );
		}
		return $full;
	}

	/**
	 * Returns the clone URL and ref from a full remote URL that may end in @ref.
	 *
	 * @return array{0: string, 1: string} [clone_url, ref]
	 */
	private function split_ref_from_url( string $url ): array {
		$ref = 'HEAD';
		// @ref suffix only when it appears after the repo path, not inside the host.
		if ( preg_match( '#^(https?://[^@]+|git@[^@]+)@([^@/]+)$#', $url, $m ) ) {
			return [ preg_replace( '#\.git$#', '', $m[1] ) . '.git', $m[2] ];
		}
		// Normalise: ensure .git suffix.
		$clone_url = preg_replace( '#\.git$#', '', $url ) . '.git';
		return [ $clone_url, $ref ];
	}

	/**
	 * Derives a filesystem-safe cache key from a clone URL and ref.
	 */
	private function url_to_cache_key( string $clone_url, string $ref ): string {
		// Strip protocol and .git, replace path separators.
		$key = preg_replace( '#^(https?://|git@)#', '', $clone_url );
		$key = str_replace( [ ':', '/', '.git' ], [ '--', '--', '' ], $key );
		if ( 'HEAD' !== $ref ) {
			$key .= '@' . $ref;
		}
		return $key;
	}

	/**
	 * Returns the hostname for a named Git provider.
	 */
	private function git_host( string $provider ): string {
		switch ( strtolower( $provider ) ) {
			case 'gitlab':
				return 'gitlab.com';
			case 'bitbucket':
				return 'bitbucket.org';
			default:
				return 'github.com'; // 'github' or anything unrecognised.
		}
	}

	/**
	 * Clones a repo or fetches + checks out the latest, then returns the local path.
	 */
	private function clone_or_update( string $clone_url, string $ref, string $cache_key, string $label ): string {
		$local_path = $this->cache_dir . '/' . $cache_key;
		$source     = $clone_url . ( 'HEAD' === $ref ? '' : " at {$ref}" );
		$git_dir    = escapeshellarg( $local_path );

		if ( is_dir( $local_path . '/.git' ) ) {
			WP_CLI::log( "Updating template pack {$label} from {$source}..." );
			$this->shell( "git -C {$git_dir} fetch --quiet origin" );
			$checkout = ( 'HEAD' === $ref ) ? 'FETCH_HEAD' : escapeshellarg( $ref );
			$this->shell( "git -C {$git_dir} checkout --quiet {$checkout}" );
		} else {
			WP_CLI::log( "Downloading template pack {$label} from {$source}..." );
			wp_mkdir_p( $this->cache_dir );
			$depth = ( 'HEAD' === $ref ) ? '--depth=1' : '';
			$this->shell(
				sprintf(
					'git clone --quiet %s %s %s',
					$depth,
					escapeshellarg( $clone_url ),
					escapeshellarg( $local_path )
				)
			);
			if ( 'HEAD' !== $ref ) {
				$this->shell( "git -C {$git_dir} checkout --quiet " . escapeshellarg( $ref ) );
			}
		}

		return $local_path;
	}

	// ── Spec loading ──────────────────────────────────────────────────────────

	/**
	 * Loads and validates scaffold.yml from the pack directory.
	 *
	 * @return array<string,mixed>
	 */
	private function load_spec( string $pack_path ): array {
		$yaml_path = $pack_path . '/scaffold.yml';

		if ( ! file_exists( $yaml_path ) ) {
			WP_CLI::error( "scaffold.yml not found in template pack at {$pack_path}" );
		}

		$spec = \Mustangostang\Spyc::YAMLLoad( $yaml_path );

		if ( empty( $spec['files'] ) ) {
			WP_CLI::error( 'scaffold.yml must define at least one file group under `files:`' );
		}

		return $spec;
	}

	// ── Variable resolution ───────────────────────────────────────────────────

	/**
	 * Resolves all template variables from CLI args, parameters and computed rules.
	 *
	 * Resolution order (later wins):
	 *   1. Parameter defaults from scaffold.yml
	 *   2. `derive` expressions (when default is null and user didn't pass the flag)
	 *   3. User-supplied CLI flags
	 *   4a. computed.php — if the file exists in the pack it is included and called
	 *       with the current $vars; its return value replaces $vars entirely.
	 *       When computed.php is present, `computed:` in scaffold.yml is ignored.
	 *   4b. `computed:` YAML expressions — used only when computed.php is absent.
	 *
	 * computed.php must return a callable:
	 *   <?php return function(array $vars): array { ...; return $vars; };
	 *
	 * @param  array<string,mixed> $spec
	 * @param  array<string,mixed> $assoc_args
	 * @return array<string,mixed>
	 */
	private function resolve_vars( array $spec, string $slug, array $assoc_args ): array {
		$vars = [
			'slug'       => $slug,
			'wp_version' => get_bloginfo( 'version' ),
		];

		// 1. Parameter defaults.
		foreach ( $spec['parameters'] ?? [] as $name => $def ) {
			if ( isset( $def['type'] ) && 'flag' === $def['type'] ) {
				continue; // flags resolved separately in post_actions / generate_files
			}
			$vars[ $name ] = $def['default'] ?? null;
		}

		// 2. Derive expressions (only when default is null and user didn't supply the flag).
		foreach ( $spec['parameters'] ?? [] as $name => $def ) {
			if ( ! isset( $def['derive'] ) ) {
				continue;
			}
			if ( ! isset( $assoc_args[ $name ] ) && null === ( $vars[ $name ] ?? null ) ) {
				$vars[ $name ] = $this->evaluate_expr( $def['derive'], $vars );
			}
		}

		// 3. User-supplied CLI flags override defaults.
		foreach ( $spec['parameters'] ?? [] as $name => $def ) {
			if ( isset( $def['type'] ) && 'flag' === $def['type'] ) {
				continue;
			}
			if ( isset( $assoc_args[ $name ] ) ) {
				$vars[ $name ] = $assoc_args[ $name ];
			}
		}

		// 4. Computed — computed.php wins over computed: YAML.
		$computed_php = ( $spec['__pack_path'] ?? '' ) . '/computed.php';
		if ( file_exists( $computed_php ) ) {
			$fn = require $computed_php;
			if ( ! is_callable( $fn ) ) {
				WP_CLI::error( 'computed.php must return a callable: function(array $vars): array { ... }' );
			}
			$vars = $fn( $vars );
		} else {
			foreach ( $spec['computed'] ?? [] as $name => $expr ) {
				$vars[ $name ] = $this->evaluate_expr( $expr, $vars );
			}
		}

		// 5. Apply explicit variable mapping from scaffold.yml (if present).
		// Variables not listed resolve by matching their own name directly.
		$mapped = [];
		foreach ( $spec['variables'] ?? [] as $placeholder => $source ) {
			$mapped[ $placeholder ] = $vars[ $source ] ?? $vars[ $placeholder ] ?? null;
		}
		// Merge: explicit mapping wins, then fall back to direct name match.
		return array_merge( $vars, $mapped );
	}

	/**
	 * Evaluates a simple expression string against a variable map.
	 *
	 * Supported functions: str_replace, strtoupper, strtolower, ucwords.
	 * Supported operator: ~ (string concatenation).
	 * Variable names are resolved from $vars.
	 *
	 * Quoted literals go through stripslashes(), and the bundled YAML parser
	 * keeps backslashes in double-quoted strings, so write expressions with
	 * backslashes as plain (unquoted) YAML scalars.
	 *
	 * Examples (as written in scaffold.yml):
	 *   ucwords(str_replace('-', ' ', slug))   → ucwords(str_replace('-', ' ', $vars['slug']))
	 *   str_replace(' ', '\\', plugin_name)    → str_replace(' ', '\\', $vars['plugin_name'])
	 *   plugin_namespace ~ '\\Tests'           → $vars['plugin_namespace'] . '\\Tests'
	 *
	 * @param  array<string,mixed> $vars
	 */
	private function evaluate_expr( string $expr, array $vars ): string {
		// Handle concatenation operator ~
		if ( false !== strpos( $expr, ' ~ ' ) ) {
			$parts = explode( ' ~ ', $expr );
			return implode(
				'',
				array_map(
					function ( $p ) use ( $vars ) {
						return $this->evaluate_expr( trim( $p ), $vars );
					},
					$parts
				)
			);
		}

		// Quoted string literal.
		if ( preg_match( "/^'(.*)'$/s", $expr, $m ) ) {
			return stripslashes( $m[1] );
		}

		// Known variable name.
		if ( isset( $vars[ $expr ] ) ) {
			return (string) $vars[ $expr ];
		}

		// Function call: name(arg1, arg2, ...)
		if ( preg_match( '/^(\w+)\((.+)\)$/s', $expr, $m ) ) {
			$fn   = $m[1];
			$raw  = $m[2];
			$argv = $this->parse_args( $raw, $vars );

			$allowed = [ 'str_replace', 'strtoupper', 'strtolower', 'ucwords', 'implode', 'explode', 'strpos' ];
			if ( ! in_array( $fn, $allowed, true ) ) {
				WP_CLI::error( "scaffold.yml computed: unsupported function '{$fn}'." );
			}

			return (string) $fn( ...$argv );
		}

		// Bare unquoted value (fallback).
		return $expr;
	}

	/**
	 * Parses a comma-separated argument list for evaluate_expr().
	 *
	 * Splits only on commas that are at depth-0 (not inside parentheses or
	 * single-quoted strings), so nested calls like:
	 *   strtoupper(str_replace('-', '_', slug))
	 * are handled correctly.
	 *
	 * @param  array<string,mixed> $vars
	 * @return list<string>
	 */
	private function parse_args( string $raw, array $vars ): array {
		$parts  = [];
		$depth  = 0;   // parenthesis nesting depth
		$in_str = false;
		$buf    = '';
		$len    = strlen( $raw );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $raw[ $i ];

			if ( $in_str ) {
				$buf .= $ch;
				if ( '\\' === $ch && $i + 1 < $len ) {
					// Consume the escaped character as a single unit so that
					// '\\' (escaped backslash) never leaves a lone \ before
					// the closing quote.
					++$i;
					$buf .= $raw[ $i ];
					continue;
				}
				if ( '\'' === $ch ) {
					$in_str = false;
				}
				continue;
			}

			if ( '\'' === $ch ) {
				$in_str = true;
				$buf   .= $ch;
				continue;
			}

			if ( '(' === $ch ) {
				++$depth;
				$buf .= $ch;
				continue;
			}

			if ( ')' === $ch ) {
				--$depth;
				$buf .= $ch;
				continue;
			}

			if ( ',' === $ch && 0 === $depth ) {
				// Top-level comma — flush current token.
				$parts[] = trim( $buf );
				$buf     = '';
				continue;
			}

			$buf .= $ch;
		}

		if ( '' !== trim( $buf ) ) {
			$parts[] = trim( $buf );
		}

		$argv = [];
		foreach ( $parts as $part ) {
			$argv[] = $this->evaluate_expr( $part, $vars );
		}
		return $argv;
	}

	// ── Output directory ──────────────────────────────────────────────────────

	private function resolve_output_dir( array $spec, string $slug, array $assoc_args ): string {
		$dir = Utils\get_flag_value( $assoc_args, 'dir', null );
		if ( $dir ) {
			if ( ! is_dir( $dir ) ) {
				WP_CLI::error( "Directory does not exist: {$dir}" );
			}
			return rtrim( $dir, '/' ) . '/' . $slug;
		}
		// Default to WP plugins dir when WordPress is loaded, tmp otherwise.
		$base = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : ( sys_get_temp_dir() . '/scaffold-output' );
		wp_mkdir_p( $base );
		return $base . '/' . $slug;
	}

	// ── File generation ───────────────────────────────────────────────────────

	/**
	 * Renders all enabled file groups and writes them to disk.
	 *
	 * @param  array<string,mixed> $spec
	 * @param  array<string,mixed> $vars
	 * @param  array<string,mixed> $assoc_args
	 * @return list<string> Paths of files actually written.
	 */
	private function generate_files( array $spec, string $pack_path, string $out_dir, array $vars, bool $force, array $assoc_args ): array {
		$templates_dir = $pack_path;
		$mustache      = new Mustache_Engine();
		$written       = [];

		foreach ( $spec['files'] as $group_name => $group ) {
			$items = $group['items'] ?? [];

			// skip_when: { flag: skip-tests }
			if ( isset( $group['skip_when']['flag'] ) ) {
				$flag = $group['skip_when']['flag'];
				if ( Utils\get_flag_value( $assoc_args, $flag, false ) ) {
					continue;
				}
			}

			// select_by: { param: ci } — only emit the matching item.
			if ( isset( $group['select_by']['param'] ) ) {
				$param    = $group['select_by']['param'];
				$selected = $vars[ $param ] ?? ( $spec['parameters'][ $param ]['default'] ?? null );
				$items    = array_filter(
					$items,
					function ( $item ) use ( $selected ) {
						return ( $item['when'] ?? null ) === $selected;
					}
				);
			}

			foreach ( $items as $item ) {
				$dest_rel  = $mustache->render( $item['dest'], $vars );
				$dest_path = $out_dir . '/' . $dest_rel;
				$tpl_path  = $templates_dir . '/' . $item['template'];

				if ( ! file_exists( $tpl_path ) ) {
					WP_CLI::warning( "Template file not found, skipping: {$item['template']}" );
					continue;
				}

				if ( file_exists( $dest_path ) && ! $force ) {
					WP_CLI::log( "Skipped (already exists): {$dest_rel}" );
					continue;
				}

				wp_mkdir_p( dirname( $dest_path ) );

				$rendered = $mustache->render( file_get_contents( $tpl_path ), $vars );

				if ( false === file_put_contents( $dest_path, $rendered ) ) {
					WP_CLI::error( "Could not write file: {$dest_path}" );
				}

				$written[] = $dest_rel;
				WP_CLI::log( "Created: {$dest_rel}" );
			}
		}

		return $written;
	}

	// ── Post-actions ─────────────────────────────────────────────────────────

	private function run_post_actions( array $spec, string $slug, array $assoc_args ): void {
		foreach ( $spec['post_actions'] ?? [] as $action_def ) {
			$action = $action_def['action'] ?? '';

			// Evaluate `when` condition.
			if ( isset( $action_def['when']['flag'] ) ) {
				$flag = $action_def['when']['flag'];
				if ( ! Utils\get_flag_value( $assoc_args, $flag, false ) ) {
					continue;
				}
			}

			switch ( $action ) {
				case 'plugin_activate':
					WP_CLI::run_command( [ 'plugin', 'activate', $slug ] );
					break;
				case 'plugin_activate_network':
					WP_CLI::run_command( [ 'plugin', 'activate', $slug ], [ 'network' => true ] );
					break;
				case 'theme_activate':
					WP_CLI::run_command( [ 'theme', 'activate', $slug ] );
					break;
				default:
					WP_CLI::warning( "Unknown post_action: {$action}" );
			}
		}
	}

	// ── Helpers ──────────────────────────────────────────────────────────────────

	/**
	 * PHP 7 compatible str_starts_with().
	 */
	private static function starts_with( string $haystack, string $needle ): bool {
		return 0 === strncmp( $haystack, $needle, strlen( $needle ) );
	}

	private function shell( string $cmd ): void {
		$output     = [];
		$return_var = 0;
		exec( escapeshellcmd( $cmd ) . ' 2>&1', $output, $return_var );
		if ( 0 !== $return_var ) {
			WP_CLI::error( 'Command failed: ' . $cmd . "\n" . implode( "\n", $output ) );
		}
	}
}
