<?php

namespace Corbinjurgens\QGetText\Concerns;

use Corbinjurgens\QGetText\Concerns\CustomTranslations;
use Gettext\Translations;
use Gettext\Scanner\PhpScanner;
use Gettext\Scanner\JsScanner;
use Gettext\Scanner\Scanner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

trait ScanAndSync {

	// ---------------------------------------------------------------------
	// Public entry points
	// ---------------------------------------------------------------------

	/**
	 * Scan the configured source directories and return one Translations
	 * instance per configured domain.
	 *
	 * @return Translations[]
	 */
	public static function scan(){
		$translations = static::buildEmptyTranslations();
		$phpScanner = static::buildScanner(PhpScanner::class, $translations, 'php_mapping');
		$jsScanner = static::buildScanner(JsScanner::class, $translations, 'js_mapping');

		foreach(static::sourceFiles() as $filepath){
			static::scanOneFile($filepath, $phpScanner, $jsScanner);
		}

		return $translations;
	}

	/**
	 * Sync scanned translations with existing po files. When a Command is
	 * supplied any new strings that look like renames will prompt the user.
	 */
	public static function sync(?Command $command = null){
		$scanned = static::keyByDomain(static::scan());
		$existing = static::keyByDomain(static::loadBaseTranslations());

		if ($command !== null && $existing){
			foreach(array_intersect_key($scanned, $existing) as $domain => $new){
				[$newOnly, $existingOnly] = static::compare($new, $existing[$domain]);
				$renames = static::promptForRenames($new, $existing[$domain], $newOnly, $existingOnly, $command);
				if ($renames){
					static::applyRenamesToLocales($new, $renames);
					static::recordRenameHistory($renames, $domain);
				}
			}
		}

		static::writeBaseTranslations($scanned);
		static::writeLocaleTranslations($scanned);
	}

	/**
	 * Compile every per-locale po file to its companion mo file.
	 */
	public static function dump(){
		static::eachLocale(function($locale){
			$dir = static::localeMessagesPath($locale);
			if (!is_dir($dir)) return;
			foreach(static::poFilesIn($dir) as $domain => $path){
				static::toMo(static::fromPo($path, $domain), static::moFile($domain, $locale));
			}
		});
	}

	// ---------------------------------------------------------------------
	// Translations IO
	// ---------------------------------------------------------------------

	/**
	 * Write the master (base) po per domain.
	 *
	 * @param Translations[] $translations
	 */
	public static function writeBaseTranslations(array $translations){
		static::ensureDir(static::basePath());
		foreach($translations as $t){
			static::toPo($t, static::poFile($t->getDomain()));
		}
	}

	/**
	 * Write per-locale po files for every configured locale, merging into
	 * any existing po so previously translated strings are preserved.
	 *
	 * @param Translations[] $translations
	 */
	public static function writeLocaleTranslations(array $translations){
		static::eachLocale(function($locale) use ($translations){
			static::ensureDir(static::localeMessagesPath($locale));
			foreach($translations as $t){
				$file = static::poFile($t->getDomain(), $locale);
				$merged = file_exists($file)
					? $t->mergeWith(static::fromPo($file))
					: (clone $t)->setLanguage($locale);
				static::toPo($merged, $file);
			}
		});
	}

	/**
	 * Load the master (base) translations from disk.
	 *
	 * @return Translations[]
	 */
	public static function loadBaseTranslations(){
		$base = static::basePath();
		if (!is_dir($base)) return [];

		$result = [];
		foreach(static::poFilesIn($base) as $domain => $path){
			$result[] = static::fromPo($path, $domain);
		}
		return $result;
	}

	/**
	 * @param Translations[] $translations
	 * @return array<string,Translations>
	 */
	public static function keyByDomain(array $translations){
		$result = [];
		foreach($translations as $t){
			$result[$t->getDomain()] = $t;
		}
		return $result;
	}

	/**
	 * Find which translation ids appear only in $new vs only in $existing.
	 *
	 * @return array{0: string[], 1: string[]} [newOnly, existingOnly]
	 */
	public static function compare(Translations $new, Translations $existing){
		$newMap = $new->getTranslations();
		$existingMap = $existing->getTranslations();
		return [
			array_keys(array_diff_key($newMap, $existingMap)),
			array_keys(array_diff_key($existingMap, $newMap)),
		];
	}

	// ---------------------------------------------------------------------
	// Renames: apply to disk + record history
	// ---------------------------------------------------------------------

	/**
	 * Apply a rename map (old id => new id) to every per-locale po file
	 * for the given domain, preserving translated strings under the new id.
	 *
	 * @param array<string,string> $renames
	 */
	public static function applyRenamesToLocales(Translations $translations, array $renames){
		if (!$renames) return;
		$domain = $translations->getDomain();
		static::eachLocale(function($locale) use ($domain, $renames){
			$file = static::poFile($domain, $locale);
			if (!file_exists($file)) return;
			$current = static::fromPo($file);
			$current->remap($renames);
			static::toPo($current, $file);
		});
	}

	/**
	 * Append a rename entry to the history file.
	 *
	 * @param array<string,string> $renames
	 */
	public static function recordRenameHistory(array $renames, $domain){
		static::mutateHistory(function($data) use ($renames, $domain){
			$data['domains'][$domain]['changes'][] = $renames;
			return $data;
		});
	}

	/**
	 * Read, transform and re-write the history file.
	 */
	public static function mutateHistory(callable $transform){
		static::ensureDir(static::basePath());
		$file = static::historyFile();
		$data = file_exists($file) ? (json_decode(file_get_contents($file), true) ?? []) : [];
		file_put_contents($file, json_encode($transform($data)));
	}

	// ---------------------------------------------------------------------
	// Interactive rename detection (UI)
	// ---------------------------------------------------------------------

	/**
	 * Walk the user through any new strings, offering to map each onto an
	 * existing translation when it looks like a renamed source string.
	 *
	 * @param string[] $newOnly      Translation ids only in $new
	 * @param string[] $existingOnly Translation ids only in $existing
	 * @return array<string,string>|false  rename map, or false if cancelled
	 */
	public static function promptForRenames(Translations $new, Translations $existing, array $newOnly, array $existingOnly, Command $command){
		if (!$newOnly) return [];

		$newMap = $new->getTranslations();
		$existingMap = $existing->getTranslations();

		$command->info("There are new texts in your base code. Beginning merge process");
		$command->info("Be sure to carefully check if any of the 'new' texts are actually changed text");
		$command->comment("-------");

		$renames = [];
		$total = count($newOnly);

		foreach($newOnly as $i => $newId){
			static::printNewTextPrompt($command, $newId, $existingOnly, $i + 1, $total);

			$answer = static::askForCandidate($command, $newMap[$newId], $existingMap, $existingOnly);
			if ($answer === 'skip-all') return [];
			if ($answer === 'cancel') return false;
			if ($answer === null) continue; // user pressed enter, no rename

			$oldId = $existingOnly[$answer];
			if (!static::confirmReferences($command, $newId, $oldId, $newMap[$newId], $existingMap[$oldId])){
				return false;
			}

			$renames[$oldId] = $newId;
			unset($existingOnly[$answer]);
		}

		$command->info("All done");
		return $renames;
	}

	private static function printNewTextPrompt(Command $command, $newId, array $existingOnly, $position, $total){
		$command->comment("Text $position of $total");
		$command->info("See the following new text:");
		$command->newLine();
		$command->line($newId);
		$command->newLine();
		$command->info("Is this new text changed from a previous text:");
		$command->newLine();
		foreach($existingOnly as $key => $old){
			$command->info(($key + 1) . ":");
			$command->line($old);
		}
	}

	/**
	 * Returns the integer index into $existingOnly of a chosen candidate, or:
	 *   null        — user pressed enter, no rename for this new id
	 *   'skip-all'  — user typed 'skip', stop the whole process
	 *   'cancel'    — user cancelled at a confirmation step
	 */
	private static function askForCandidate(Command $command, $newTranslation, array $existingMap, array $existingOnly){
		$prompt = "Or is it unrelated? Enter the number of the old text that it equates to, or press enter to proceed as is...";
		$res = $command->ask($prompt);

		while(true){
			if ($res === null || $res === '') return null;
			if ($res === 'skip') return 'skip-all';
			if ($res === 'help'){
				$command->info("To view current text references, enter 'info', or 'info 1' to view a specific text. Enter 'skip' to skip all if you know there are no changed texts");
				$res = $command->ask("Try again:");
				continue;
			}
			if ($res === 'info'){
				$command->info(join("\n", static::formatReferences($newTranslation)));
				$res = $command->ask("Enter the number or press enter to skip...");
				continue;
			}
			if (strpos($res, 'info') === 0){
				$arg = trim(substr($res, 4));
				if (!is_numeric($arg) || !isset($existingOnly[$arg - 1])){
					$command->error("'$arg' is not a valid candidate number");
					$res = $command->ask("Try again:");
					continue;
				}
				$command->info(join("\n", static::formatReferences($existingMap[$existingOnly[$arg - 1]])));
				$res = $command->ask("Enter the number or press enter to skip...");
				continue;
			}
			if (is_numeric($res) && isset($existingOnly[$res - 1])){
				return $res - 1;
			}
			$command->error($res === '' ? "Empty answer" : "'$res' is not a valid candidate number");
			$res = $command->ask("Try again:");
		}
	}

	/**
	 * If the source-file references differ between old and new, surface that
	 * to the user before accepting the rename. Returns false on cancel.
	 */
	private static function confirmReferences(Command $command, $newId, $oldId, $newTrans, $oldTrans){
		$newRefs = $newTrans->getReferences()->toArray();
		$oldRefs = $oldTrans->getReferences()->toArray();
		if ($newRefs === $oldRefs) return true;

		$command->info("The references between old and new text are not the same. There is a chance you have missed updating one of the texts");
		$command->newLine();
		$command->table(
			['Old text:', 'New text:'],
			[
				[$oldId, $newId],
				[
					join(",", static::formatReferences($oldTrans)),
					join(",", static::formatReferences($newTrans)),
				],
			]
		);
		return $command->choice("Is everything OK? Press n to cancel process, or Y (default) to continue as is", ['Y', 'n'], 'Y') !== 'n';
	}

	/**
	 * Render a translation's source references as ["file.php:1,2,3", ...]
	 */
	protected static function formatReferences($translation){
		$refs = $translation->getReferences()->toArray();
		$out = [];
		foreach($refs as $file => $lines){
			$out[] = $file . ':' . join(',', $lines);
		}
		return $out;
	}

	// ---------------------------------------------------------------------
	// Scan helpers
	// ---------------------------------------------------------------------

	/**
	 * @return CustomTranslations[] one per configured domain
	 */
	private static function buildEmptyTranslations(){
		$translations = [];
		$source = config('qgettext.source_locale');
		foreach(config('qgettext.domains', []) as $domain){
			$translations[] = CustomTranslations::create($domain, $source);
		}
		return $translations;
	}

	/**
	 * @template T of Scanner
	 * @param class-string<T> $class
	 * @param Translations[]  $translations
	 * @param string          $mappingKey  qgettext.scan.<mappingKey> overrides the global mapping
	 * @return T
	 */
	private static function buildScanner($class, array $translations, $mappingKey){
		$scanner = new $class(...$translations);
		$scanner->setDefaultDomain(static::getDefaultDomain());
		$scanner->setFunctions(
			config("qgettext.scan.$mappingKey", []) + config('qgettext.scan.mapping', [])
		);
		return $scanner;
	}

	/**
	 * Files that match qgettext.scan.in / qgettext.scan.pattern.
	 *
	 * @return iterable<string> absolute file paths
	 */
	private static function sourceFiles(){
		$finder = (new Finder())
			->files()
			->in(config('qgettext.scan.in', base_path()))
			->name(config('qgettext.scan.pattern', '*.php'));
		foreach($finder as $file){
			yield $file->getRealPath();
		}
	}

	/**
	 * Decide which scanner to use for $filepath and run it. Custom handlers
	 * (e.g. blade) take precedence over the raw php / js scanners.
	 */
	private static function scanOneFile($filepath, PhpScanner $phpScanner, JsScanner $jsScanner){
		foreach(config('qgettext.scan.custom', []) as $suffix => $handler){
			if (Str::endsWith($filepath, $suffix)){
				static::safelyScan($filepath, function() use ($handler, $phpScanner, $jsScanner, $filepath){
					$instance = new $handler();
					$instance->loadScanners($phpScanner, $jsScanner);
					$instance->scanFile($filepath);
				});
				return;
			}
		}
		foreach(config('qgettext.scan.php', []) as $suffix){
			if (Str::endsWith($filepath, $suffix)){
				static::safelyScan($filepath, fn() => $phpScanner->scanFile($filepath));
				return;
			}
		}
		foreach(config('qgettext.scan.js', []) as $suffix){
			if (Str::endsWith($filepath, $suffix)){
				static::safelyScan($filepath, fn() => $jsScanner->scanFile($filepath));
				return;
			}
		}
	}

	private static function safelyScan($filepath, callable $action){
		try {
			$action();
		} catch (\Throwable $e) {
			Log::error("[qgettext] failed to scan $filepath: " . $e->getMessage());
		}
	}

	/**
	 * Map of domain => absolute path for every *.po file directly under $dir.
	 *
	 * @return array<string,string>
	 */
	private static function poFilesIn($dir){
		$result = [];
		foreach((new Finder())->files()->in($dir)->name('*.po') as $file){
			$result[pathinfo($file->getRelativePathname(), PATHINFO_FILENAME)] = $file->getRealPath();
		}
		return $result;
	}

}
