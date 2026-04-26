<?php

namespace Corbinjurgens\QGetText\Concerns;

use Illuminate\Support\Facades\Event;
use Illuminate\Foundation\Events\LocaleUpdated;
use Gettext\GettextTranslator;
use Gettext\Translator;
use Gettext\Generator\ArrayGenerator;

trait StartupAndLoad {

	// ---------------------------------------------------------------------
	// Locale state
	// ---------------------------------------------------------------------

	/** Locale derived from the app or set explicitly via setLocale() */
	static $locale;

	/** When set, takes precedence over $locale (escape hatch for callers that
	 *  need to translate as a different locale temporarily) */
	static $force_locale;

	/** Custom mapper from app locale to gettext locale, e.g. 'en' -> 'en_US' */
	public static $localeGetter;

	static $booted = false;

	public static function setLocale($locale){
		return static::$locale = static::$localeGetter
			? (static::$localeGetter)($locale)
			: $locale;
	}

	public static function getLocale(){
		return static::$force_locale ?? static::$locale;
	}

	public static function getMode(){
		return config('qgettext.mode', static::NATIVE_MODE);
	}

	public static function getDefaultDomain(){
		return config('qgettext.default_domain', 'messages');
	}

	// ---------------------------------------------------------------------
	// Lifecycle
	// ---------------------------------------------------------------------

	/**
	 * Initialise locale state and return a translator ready to use.
	 */
	public static function startup($locale = null){
		static::boot($locale);
		return static::getMode() === static::EMULATED_MODE
			? static::startupEmulated()
			: static::startupNative();
	}

	protected static function boot($locale = null){
		if (static::$booted) return;
		static::$booted = true;

		Event::listen(function(LocaleUpdated $event){
			static::setLocale($event->locale);
		});
		static::setLocale($locale ?? app()->getLocale());
	}

	/**
	 * On every translator call, ensure the underlying translator is pointing
	 * at the current locale (and lazy-load any required mo files).
	 */
	public static function load($translator, $name, $arguments){
		static::getMode() === static::EMULATED_MODE
			? static::loadEmulated($translator, $name, $arguments)
			: static::loadNative($translator);
	}

	// ---------------------------------------------------------------------
	// Native gettext mode
	// ---------------------------------------------------------------------

	static $translator;

	/** Last locale handed to setlocale(); used to decide whether to update */
	static $locale_native;

	public static function startupNative(){
		if (static::$translator) return static::$translator;

		$translator = new GettextTranslator(static::getLocale());
		$default = static::getDefaultDomain();
		foreach(config('qgettext.domains', []) as $domain){
			$translator->loadDomain($domain, static::localePath(), $domain === $default);
		}
		return static::$translator = $translator;
	}

	public static function loadNative($translator){
		$current = static::getLocale();
		if (static::$locale_native !== $current){
			$translator->setLanguage($current);
			static::$locale_native = $current;
		}
	}

	// ---------------------------------------------------------------------
	// Emulated (pure PHP) mode
	// ---------------------------------------------------------------------

	/** translator instance per locale */
	static $translators_emulated = [];

	/** insertion-ordered list of loaded locales, used for max_emulated eviction */
	static $emulated_locale_history = [];

	/** [locale][domain] => bool, marks domains already loaded into the translator */
	static $loaded_emulated = [];

	/**
	 * For gettext functions that take a domain argument, the index of that
	 * argument. Used to discover which domain a call is targetting so the
	 * matching mo file can be lazy-loaded.
	 */
	static $domainArgIndex = [
		'dgettext'    => 0,
		'dngettext'   => 0,
		'dpgettext'   => 0,
		'dnpgettext'  => 0,
	];

	public static function startupEmulated(){
		$locale = static::getLocale();
		if (isset(static::$translators_emulated[$locale])){
			return static::$translators_emulated[$locale];
		}

		static::evictOldestEmulatedIfFull($locale);

		$translator = new Translator();
		$translator->defaultDomain(static::getDefaultDomain());
		return static::$translators_emulated[$locale] = $translator;
	}

	protected static function evictOldestEmulatedIfFull($incoming){
		static::$emulated_locale_history[] = $incoming;
		$limit = (int) (config('qgettext.max_emulated', 0) ?? 0);
		if ($limit <= 0 || count(static::$emulated_locale_history) <= $limit) return;

		$evicted = array_shift(static::$emulated_locale_history);
		unset(static::$translators_emulated[$evicted]);
	}

	public static function loadEmulated($translator, $name, $arguments){
		$locale = static::getLocale();
		$domain = isset(static::$domainArgIndex[$name])
			? $arguments[static::$domainArgIndex[$name]]
			: static::getDefaultDomain();

		if (isset(static::$loaded_emulated[$locale][$domain])){
			return static::$loaded_emulated[$locale][$domain];
		}

		$file = static::moFile($domain, $locale);
		if (!file_exists($file)){
			return static::$loaded_emulated[$locale][$domain] = false;
		}

		$translator->addTranslations(
			(new ArrayGenerator())->generateArray(static::fromMo($file, $domain))
		);
		return static::$loaded_emulated[$locale][$domain] = true;
	}
}
