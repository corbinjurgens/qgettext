<?php

namespace Corbinjurgens\QGetText\Tests;

use Corbinjurgens\QGetText\Concerns\CustomTranslations;
use Corbinjurgens\QGetText\QGetTextContainer;
use Gettext\Translation;
use PHPUnit\Framework\TestCase;

class ScanAndSyncTest extends TestCase {

    private string $tmp;

    protected function setUp(): void {
        $this->tmp = qgettext_temp_dir();
        qgettext_test_app([
            'qgettext' => [
                'source_locale' => 'en_US',
                'locales' => ['de_DE'],
                'default_domain' => 'messages',
                'domains' => ['messages'],
                'path' => $this->tmp,
                'mode' => QGetTextContainer::EMULATED_MODE,
                'scan' => [
                    'in' => [$this->tmp . '/source'],
                    'custom' => [],
                    'php' => ['.php'],
                    'js' => [],
                    'pattern' => ['*.php'],
                    'mapping' => [
                        't' => 'gettext',
                        'n' => 'ngettext',
                    ],
                ],
            ],
        ], $this->tmp);
        $this->resetStaticState();
    }

    protected function tearDown(): void {
        qgettext_rrmdir($this->tmp);
    }

    private function resetStaticState(): void {
        QGetTextContainer::$booted = false;
        QGetTextContainer::$translator = null;
        QGetTextContainer::$translators_emulated = [];
        QGetTextContainer::$loaded_emulated = [];
        QGetTextContainer::$emulated_locale_history = [];
        QGetTextContainer::$locale_native = null;
        QGetTextContainer::$locale = null;
        QGetTextContainer::$force_locale = null;
    }

    // ------------------------------------------------------------------
    // Pure helpers
    // ------------------------------------------------------------------

    public function test_keyByDomain_keys_translations(): void {
        $a = CustomTranslations::create('messages', 'en_US');
        $b = CustomTranslations::create('emails', 'en_US');
        $this->assertSame(
            ['messages' => $a, 'emails' => $b],
            QGetTextContainer::keyByDomain([$a, $b])
        );
    }

    public function test_compare_finds_new_and_existing_only(): void {
        $new = CustomTranslations::create('messages', 'en_US');
        $new->add(Translation::create(null, 'Keep'));
        $new->add(Translation::create(null, 'Added'));

        $existing = CustomTranslations::create('messages', 'en_US');
        $existing->add(Translation::create(null, 'Keep'));
        $existing->add(Translation::create(null, 'Removed'));

        [$newOnly, $existingOnly] = QGetTextContainer::compare($new, $existing);

        $this->assertSame(["\004Added"], $newOnly);
        $this->assertSame(["\004Removed"], $existingOnly);
    }

    // ------------------------------------------------------------------
    // Path helpers (single source of truth)
    // ------------------------------------------------------------------

    public function test_path_helpers_compose_consistently(): void {
        $sep = DIRECTORY_SEPARATOR;
        $this->assertSame($this->tmp, QGetTextContainer::localePath());
        $this->assertSame($this->tmp . $sep . 'base', QGetTextContainer::basePath());
        $this->assertSame(
            $this->tmp . $sep . 'de_DE' . $sep . 'LC_MESSAGES',
            QGetTextContainer::localeMessagesPath('de_DE')
        );
        $this->assertSame(
            $this->tmp . $sep . 'base' . $sep . 'messages.po',
            QGetTextContainer::poFile('messages')
        );
        $this->assertSame(
            $this->tmp . $sep . 'de_DE' . $sep . 'LC_MESSAGES' . $sep . 'messages.po',
            QGetTextContainer::poFile('messages', 'de_DE')
        );
        $this->assertSame(
            $this->tmp . $sep . 'de_DE' . $sep . 'LC_MESSAGES' . $sep . 'messages.mo',
            QGetTextContainer::moFile('messages', 'de_DE')
        );
        $this->assertSame(
            $this->tmp . $sep . 'base' . $sep . 'data.json',
            QGetTextContainer::historyFile()
        );
    }

    public function test_eachLocale_iterates_only_target_locales(): void {
        $seen = [];
        QGetTextContainer::eachLocale(function($locale) use (&$seen){ $seen[] = $locale; });
        $this->assertSame(['de_DE'], $seen);
    }

    // ------------------------------------------------------------------
    // Scan
    // ------------------------------------------------------------------

    public function test_scan_extracts_translations_from_php(): void {
        mkdir($this->tmp . '/source', 0755, true);
        file_put_contents(
            $this->tmp . '/source/example.php',
            "<?php\n echo t('Hello world');\n echo n('%d apple', '%d apples', 3);\n"
        );

        $translations = QGetTextContainer::scan();
        $this->assertCount(1, $translations);
        $messages = $translations[0];
        $this->assertSame('messages', $messages->getDomain());
        $this->assertNotNull($messages->find(null, 'Hello world'));

        $apple = $messages->find(null, '%d apple');
        $this->assertNotNull($apple);
        $this->assertSame('%d apples', $apple->getPlural());
    }

    // ------------------------------------------------------------------
    // Write
    // ------------------------------------------------------------------

    public function test_writeBaseTranslations_writes_only_base(): void {
        $t = CustomTranslations::create('messages', 'en_US');
        $t->add(Translation::create(null, 'Hello'));

        QGetTextContainer::writeBaseTranslations([$t]);

        $this->assertFileExists($this->tmp . '/base/messages.po');
        $this->assertFileDoesNotExist($this->tmp . '/de_DE/LC_MESSAGES/messages.po');
    }

    public function test_writeLocaleTranslations_writes_per_locale_with_language_set(): void {
        $t = CustomTranslations::create('messages', 'en_US');
        $t->add(Translation::create(null, 'Hello'));

        QGetTextContainer::writeLocaleTranslations([$t]);

        $loaded = QGetTextContainer::fromPo($this->tmp . '/de_DE/LC_MESSAGES/messages.po', 'messages');
        $this->assertSame('de_DE', $loaded->getLanguage());
    }

    public function test_writeLocaleTranslations_preserves_existing_translations_on_re_run(): void {
        $first = CustomTranslations::create('messages', 'en_US');
        $first->add(Translation::create(null, 'Hello'));
        QGetTextContainer::writeLocaleTranslations([$first]);

        // Translator manually fills in the German translation
        $deFile = $this->tmp . '/de_DE/LC_MESSAGES/messages.po';
        $de = QGetTextContainer::fromPo($deFile, 'messages');
        $de->find(null, 'Hello')->translate('Hallo');
        QGetTextContainer::toPo($de, $deFile);

        // Second write adds a new string but must not wipe 'Hallo'
        $second = CustomTranslations::create('messages', 'en_US');
        $second->add(Translation::create(null, 'Hello'));
        $second->add(Translation::create(null, 'Goodbye'));
        QGetTextContainer::writeLocaleTranslations([$second]);

        $reloaded = QGetTextContainer::fromPo($deFile, 'messages');
        $this->assertSame('Hallo', $reloaded->find(null, 'Hello')->getTranslation());
        $this->assertNotNull($reloaded->find(null, 'Goodbye'));
    }

    // ------------------------------------------------------------------
    // Dump
    // ------------------------------------------------------------------

    public function test_dump_compiles_po_to_mo(): void {
        $t = CustomTranslations::create('messages', 'en_US');
        $hello = Translation::create(null, 'Hello');
        $hello->translate('Hallo');
        $t->add($hello);

        QGetTextContainer::writeLocaleTranslations([$t]);
        QGetTextContainer::dump();

        $this->assertFileExists($this->tmp . '/de_DE/LC_MESSAGES/messages.mo');
    }

    // ------------------------------------------------------------------
    // Load base translations
    // ------------------------------------------------------------------

    public function test_loadBaseTranslations_returns_empty_when_base_missing(): void {
        $this->assertSame([], QGetTextContainer::loadBaseTranslations());
    }

    public function test_loadBaseTranslations_loads_existing_po_files(): void {
        $t = CustomTranslations::create('messages', 'en_US');
        $t->add(Translation::create(null, 'Hello'));
        QGetTextContainer::writeBaseTranslations([$t]);

        $loaded = QGetTextContainer::loadBaseTranslations();
        $this->assertCount(1, $loaded);
        $this->assertSame('messages', $loaded[0]->getDomain());
        $this->assertNotNull($loaded[0]->find(null, 'Hello'));
    }

    // ------------------------------------------------------------------
    // Renames: locale po + history
    // ------------------------------------------------------------------

    public function test_applyRenamesToLocales_remaps_each_locale_po(): void {
        $original = CustomTranslations::create('messages', 'en_US');
        $oldHello = Translation::create(null, 'Old greeting');
        $oldHello->translate('Alter Gruss');
        $original->add($oldHello);
        QGetTextContainer::writeLocaleTranslations([$original]);

        $renamed = CustomTranslations::create('messages', 'en_US');
        $renamed->add(Translation::create(null, 'New greeting'));

        QGetTextContainer::applyRenamesToLocales($renamed, ["\004Old greeting" => "\004New greeting"]);

        $de = QGetTextContainer::fromPo($this->tmp . '/de_DE/LC_MESSAGES/messages.po', 'messages');
        $this->assertNull($de->find(null, 'Old greeting'));
        $found = $de->find(null, 'New greeting');
        $this->assertNotNull($found);
        $this->assertSame('Alter Gruss', $found->getTranslation());
    }

    public function test_applyRenamesToLocales_is_a_noop_when_map_is_empty(): void {
        QGetTextContainer::applyRenamesToLocales(
            CustomTranslations::create('messages', 'en_US'),
            []
        );
        // No exception, no files written
        $this->assertFileDoesNotExist($this->tmp . '/de_DE/LC_MESSAGES/messages.po');
    }

    public function test_recordRenameHistory_appends_to_history_file(): void {
        QGetTextContainer::recordRenameHistory(["\004Old" => "\004New"], 'messages');

        $contents = json_decode(file_get_contents(QGetTextContainer::historyFile()), true);
        $this->assertSame(["\004Old" => "\004New"], $contents['domains']['messages']['changes'][0]);
    }

    public function test_recordRenameHistory_appends_multiple_entries(): void {
        QGetTextContainer::recordRenameHistory(["\004A" => "\004A2"], 'messages');
        QGetTextContainer::recordRenameHistory(["\004B" => "\004B2"], 'messages');

        $contents = json_decode(file_get_contents(QGetTextContainer::historyFile()), true);
        $this->assertCount(2, $contents['domains']['messages']['changes']);
    }
}
