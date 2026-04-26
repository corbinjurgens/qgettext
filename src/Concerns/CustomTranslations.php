<?php

namespace Corbinjurgens\QGetText\Concerns;

use Gettext\Translations;
use Gettext\Translation;

class CustomTranslations extends Translations {

	/**
	 * Separator placed between context and original in a Translation id.
	 * Mirrors gettext/gettext's internal convention.
	 */
	const ID_SEPARATOR = "\x04";

	/**
	 * Re-class an existing Translations instance into this subclass,
	 * preserving description, translations, headers and flags.
	 */
	public static function move(Translations $translations){
		$new = new static();
		$new->description = $translations->description;
		$new->translations = $translations->translations;
		$new->headers = $translations->headers;
		$new->flags = $translations->flags;
		return $new;
	}

	/**
	 * Split a translation id into [context, original]. Translation ids are
	 * formatted as "context\x04original" when a context is present, or just
	 * "original" otherwise.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function parseId(string $id): array {
		if (strpos($id, self::ID_SEPARATOR) === false) return ['', $id];
		[$context, $original] = explode(self::ID_SEPARATOR, $id, 2);
		return [$context, $original];
	}

	/**
	 * Remap translations using a map of old id => new id, preserving any
	 * translated strings under the new id. Old ids that don't exist are
	 * silently skipped.
	 *
	 * @param array<string,string> $map
	 */
	public function remap(array $map){
		foreach($map as $oldId => $newId){
			if (!isset($this->translations[$oldId])) continue;

			$existing = $this->translations[$oldId];
			[$context, $original] = self::parseId($newId);
			$replacement = Translation::create($context, $original)->mergeWith($existing);

			$this->remove($existing);
			$this->add($replacement);
		}
	}

	/**
	 * Add or merge under an explicit id rather than the one derived from
	 * $translation->getId(). Useful when merging translations whose source
	 * text has changed.
	 */
	public function addOrMergeId(string $id, Translation $translation, int $mergeStrategy = 0){
		if (isset($this->translations[$id])){
			return $this->translations[$id] = $this->translations[$id]->mergeWith($translation, $mergeStrategy);
		}
		return $this->translations[$id] = $translation;
	}

}
