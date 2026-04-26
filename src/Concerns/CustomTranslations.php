<?php

namespace Corbinjurgens\QGetText\Concerns;

use Gettext\Translations;
use Gettext\Translation;

class CustomTranslations extends Translations {

    /**
     * Move a built translation instance into a CustomTranslations instance,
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
     * Remap translations using a map of old id => new id.
     * Translation ids are formatted as "context\004original" or just "original"
     * when there is no context. Both forms are handled.
     */
    public function remap(array $map){
        $mapped = [];
        foreach($map as $old_id => $new_id){
            if (!isset($this->translations[$old_id])) continue;
            $mapped[$old_id] = $this->translations[$old_id];
        }

        foreach($mapped as $old_id => $translation){
            $new_id = $map[$old_id];
            if (strpos($new_id, "\004") !== false){
                list($context, $original) = explode("\004", $new_id, 2);
            } else {
                $context = '';
                $original = $new_id;
            }
            $new_translation = Translation::create($context, $original);
            $this->remove($translation);
            $new_translation = $new_translation->mergeWith($translation);
            $this->add($new_translation);
        }
    }

    /**
     * addOrMerge but allow a custom id rather than deriving from $translation->getId();
     * useful for merging translations whose source text has changed.
     */
    public function addOrMergeId(string $id, Translation $translation, int $mergeStrategy = 0){
        if (isset($this->translations[$id])) {
            return $this->translations[$id] = $this->translations[$id]->mergeWith($translation, $mergeStrategy);
        }
        return $this->translations[$id] = $translation;
    }

}
