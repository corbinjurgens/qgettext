<?php

namespace Corbinjurgens\QGetText\Concerns;

/**
 * Single source of truth for paths and locale iteration.
 *
 * Layout under qgettext.path:
 *   <localePath>/base/<domain>.po                  Master po files (the merge source)
 *   <localePath>/base/data.json                    Rename history
 *   <localePath>/<locale>/LC_MESSAGES/<domain>.po  Per-locale source po
 *   <localePath>/<locale>/LC_MESSAGES/<domain>.mo  Compiled mo for runtime
 */
trait Tools {

	const BASE_DIR = 'base';
	const LC_DIR = 'LC_MESSAGES';
	const HISTORY_FILE = 'data.json';

	public static function localePath(){
		return rtrim(config('qgettext.path') ?? base_path('resources/lang/locale'), '/\\');
	}

	public static function basePath(){
		return static::localePath() . DIRECTORY_SEPARATOR . static::BASE_DIR;
	}

	public static function localeMessagesPath($locale){
		return static::localePath() . DIRECTORY_SEPARATOR . $locale . DIRECTORY_SEPARATOR . static::LC_DIR;
	}

	/**
	 * Path to a domain's po file. Pass $locale = null for the base po.
	 */
	public static function poFile($domain, $locale = null){
		$dir = $locale === null ? static::basePath() : static::localeMessagesPath($locale);
		return $dir . DIRECTORY_SEPARATOR . $domain . '.po';
	}

	/**
	 * Path to a domain's compiled mo file.
	 */
	public static function moFile($domain, $locale){
		return static::localeMessagesPath($locale) . DIRECTORY_SEPARATOR . $domain . '.mo';
	}

	public static function historyFile(){
		return static::basePath() . DIRECTORY_SEPARATOR . static::HISTORY_FILE;
	}

	/**
	 * Iterate over every configured target locale (excludes the source locale).
	 */
	public static function eachLocale(callable $callback){
		foreach(config('qgettext.locales', []) as $locale){
			$callback($locale);
		}
	}

	public static function ensureDir($path){
		if (!is_dir($path)){
			mkdir($path, 0755, true);
		}
	}

}
