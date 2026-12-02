<?php

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

$wpcli_scaffold_template_autoloader = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $wpcli_scaffold_template_autoloader ) ) {
	require_once $wpcli_scaffold_template_autoloader;
}

// The synopsis lists only the positional arguments and the generic token, on
// purpose. WP-CLI 3 warns "--x looks like a typo of --y" for any free-form
// parameter within two edits of a documented option (`--ci` vs `--git` or
// `--dir`), and template packs declare arbitrary parameters. With no named
// options in the synopsis WP-CLI has nothing to compare against; the command
// validates its own options and checks for typos against the options plus the
// pack's parameters instead. `wp help` still documents every option.
WP_CLI::add_command(
	'scaffold template',
	'Camaleaun_Scaffold_Template_Command',
	[
		'synopsis' => '<template> <slug> [--<field>=<value>]',
	]
);
