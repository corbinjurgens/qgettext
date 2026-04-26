<?php

namespace Corbinjurgens\QGetText\Concerns;

trait Tools {

	/**
	 * This site's name
	 *
	 * @return string
	 */
	public static function name(){
		return config('qgettext.name') ?? config('app.name');
	}

	/**
	 * Absolute path to the locale directory
	 * Layout:
	 *   <localePath>/base/<domain>.po           Master po files (used as merge source)
	 *   <localePath>/<locale>/LC_MESSAGES/...   Per-locale po/mo files
	 *
	 * @return string
	 */
	public static function localePath(){
		return rtrim(config('qgettext.path') ?? base_path('resources/lang/locale'), '/\\');
	}

	/**
	 * Absolute path to the base po directory
	 *
	 * @return string
	 */
	public static function basePath(){
		return static::localePath() . DIRECTORY_SEPARATOR . 'base';
	}

	/**
	 * Absolute path to a locale's LC_MESSAGES directory
	 *
	 * @return string
	 */
	public static function localeMessagesPath($locale){
		return static::localePath() . DIRECTORY_SEPARATOR . $locale . DIRECTORY_SEPARATOR . 'LC_MESSAGES';
	}

	/**
	 * Ensure a directory exists, recursively creating it if necessary
	 */
	public static function ensureDir($path){
		if (!is_dir($path)){
			mkdir($path, 0755, true);
		}
	}

}
