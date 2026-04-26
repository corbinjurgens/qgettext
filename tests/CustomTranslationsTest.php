<?php

namespace Corbinjurgens\QGetText\Tests;

use Corbinjurgens\QGetText\Concerns\CustomTranslations;
use Gettext\Translation;
use PHPUnit\Framework\TestCase;

class CustomTranslationsTest extends TestCase {

    public function test_move_copies_state_into_new_instance(): void {
        $original = CustomTranslations::create('messages', 'en_US');
        $original->add(Translation::create(null, 'Hello'));
        $original->getHeaders()->set('X-Test', 'yes');

        $moved = CustomTranslations::move($original);

        $this->assertInstanceOf(CustomTranslations::class, $moved);
        $this->assertSame('yes', $moved->getHeaders()->get('X-Test'));
        $this->assertCount(1, $moved->getTranslations());
    }

    public function test_remap_handles_translation_without_context(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $old = Translation::create(null, 'Old greeting');
        $old->translate('Alter Gruss');
        $translations->add($old);

        // No \004 in either id since neither has a context
        $oldId = "\004Old greeting";
        $newId = "\004New greeting";

        $translations->remap([$oldId => $newId]);

        $remapped = $translations->find(null, 'New greeting');
        $this->assertNotNull($remapped, 'Remapped translation should exist under the new id');
        $this->assertSame('Alter Gruss', $remapped->getTranslation());
        $this->assertNull($translations->find(null, 'Old greeting'));
    }

    public function test_remap_handles_translation_with_context(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $old = Translation::create('button', 'Save');
        $old->translate('Speichern');
        $translations->add($old);

        $oldId = "button\004Save";
        $newId = "button\004Save changes";
        $translations->remap([$oldId => $newId]);

        $remapped = $translations->find('button', 'Save changes');
        $this->assertNotNull($remapped);
        $this->assertSame('Speichern', $remapped->getTranslation());
    }

    public function test_remap_skips_unknown_old_ids(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $translations->add(Translation::create(null, 'Hello'));

        // No exception, no change
        $translations->remap(["\004Unknown" => "\004Other"]);

        $this->assertCount(1, $translations->getTranslations());
        $this->assertNotNull($translations->find(null, 'Hello'));
    }

    public function test_addOrMergeId_with_custom_id(): void {
        $translations = CustomTranslations::create('messages', 'en_US');

        $first = Translation::create(null, 'Hello');
        $first->translate('Hallo');
        $translations->addOrMergeId("\004Hello", $first);

        $second = Translation::create(null, 'Hello');
        $second->getReferences()->add('app/foo.php', 12);
        $translations->addOrMergeId("\004Hello", $second);

        $found = $translations->find(null, 'Hello');
        $this->assertSame('Hallo', $found->getTranslation());
        $this->assertSame(['app/foo.php' => [12]], $found->getReferences()->toArray());
    }
}
