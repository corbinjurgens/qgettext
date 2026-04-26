<?php
return [
	// When uploading the language to your cloud. If null, app.name is used instead
	'name' => null,

	// The source locale used throughout your html and code
	'source_locale' => 'en_US',

	// Locales to maintain (other than the source locale)
	'locales' => [
		'ja_JP'
	],

	// Default domain from the list of domains
	'default_domain' => 'messages',
	'domains' => [
		'messages'
	],

	// Whether to use "emulated" mode (which uses a PHP-only gettext implementation),
	// or "native" mode (PHP's built-in gettext extension).
	// Emulated is the default because native requires the locale to be installed
	// on the server and to match exactly.
	'mode' => Corbinjurgens\QGetText\QGetTextContainer::EMULATED_MODE,

	// Max number of loaded languages at one time, to prevent loading too many
	// languages in memory. Only applies to emulated mode. Set 0 for no limit.
	'max_emulated' => 3,

	// Absolute path to the locale directory. The expected layout is:
	//   <path>/base/<domain>.po              Master po files (the merge source)
	//   <path>/<locale>/LC_MESSAGES/...      Per-locale po/mo files
	// When using git, configure .gitignore appropriately on this folder so syncing
	// does not produce uncommitted changes you do not want.
	'path' => null,

	'scan' => [
		// Folders to scan for translation calls
		'in' => [
			base_path('app'),
			base_path('resources'),
			base_path('routes'),
		],
		// File extensions that require pre-processing before scanning
		// (e.g. blade compiles to plain PHP first, then scans the result)
		'custom' => [
			'.blade.php' => \Corbinjurgens\QGetText\Blade::class,
		],
		// Extensions to be processed as PHP
		'php' => [
			'.php',
		],
		// Extensions to be processed as JavaScript
		'js' => [
			'.js',
			'.ts',
		],
		// File name patterns Finder should look for
		'pattern' => [
			'*.php',
			'*.js',
			'*.ts',
		],
		// Custom function names used in your code, mapped to gettext functions.
		// This is used by the scanner to extract translatable strings.
		'mapping' => [
			't' => 'gettext',
			'n' => 'ngettext',
			'p' => 'pgettext',
			'd' => 'dgettext',
			'dn' => 'dngettext',
			'dp' => 'dpgettext',
			'np' => 'npgettext',
			'dnp' => 'dnpgettext',
			'noop' => 'gettext',
		],
		// If JS or PHP uses different functions you may specify
		//'js_mapping' => [],
		//'php_mapping' => [],
	],
];
