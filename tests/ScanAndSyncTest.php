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
        // Reset static state on the container so tests are independent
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
        QGetTextContainer::$started_emulated_list = [];
        QGetTextContainer::$locale_native = null;
        QGetTextContainer::$locale = null;
        QGetTextContainer::$force_locale = null;
    }

    public function test_keyByDomain_keys_translations(): void {
        $a = CustomTranslations::create('messages', 'en_US');
        $b = CustomTranslations::create('emails', 'en_US');
        $result = QGetTextContainer::keyByDomain([$a, $b]);
        $this->assertSame(['messages' => $a, 'emails' => $b], $result);
    }

    public function test_compare_finds_new_and_existing_only(): void {
        $new = CustomTranslations::create('messages', 'en_US');
        $new->add(Translation::create(null, 'Keep'));
        $new->add(Translation::create(null, 'Added'));

        $existing = CustomTranslations::create('messages', 'en_US');
        $existing->add(Translation::create(null, 'Keep'));
        $existing->add(Translation::create(null, 'Removed'));

        [$new_only, $existing_only] = QGetTextContainer::compare($new, $existing);

        $this->assertSame(["\004Added"], $new_only);
        $this->assertSame(["\004Removed"], $existing_only);
    }

    public function test_localePath_basePath_localeMessagesPath(): void {
        $this->assertSame($this->tmp, QGetTextContainer::localePath());
        $this->assertSame($this->tmp . DIRECTORY_SEPARATOR . 'base', QGetTextContainer::basePath());
        $this->assertSame(
            $this->tmp . DIRECTORY_SEPARATOR . 'de_DE' . DIRECTORY_SEPARATOR . 'LC_MESSAGES',
            QGetTextContainer::localeMessagesPath('de_DE')
        );
    }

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

    public function test_update_writes_base_and_per_locale_po_files(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $translations->add(Translation::create(null, 'Hello'));

        QGetTextContainer::update([$translations]);

        $this->assertFileExists($this->tmp . '/base/messages.po');
        $this->assertFileExists($this->tmp . '/de_DE/LC_MESSAGES/messages.po');

        // Per-locale file should declare its language
        $loaded = QGetTextContainer::fromPo($this->tmp . '/de_DE/LC_MESSAGES/messages.po', 'messages');
        $this->assertSame('de_DE', $loaded->getLanguage());
    }

    public function test_update_preserves_existing_locale_translations_on_re_run(): void {
        // First sync seeds the base + de_DE files
        $first = CustomTranslations::create('messages', 'en_US');
        $first->add(Translation::create(null, 'Hello'));
        QGetTextContainer::update([$first]);

        // Translator manually fills in the German translation
        $deFile = $this->tmp . '/de_DE/LC_MESSAGES/messages.po';
        $de = QGetTextContainer::fromPo($deFile, 'messages');
        $de->find(null, 'Hello')->translate('Hallo');
        QGetTextContainer::toPo($de, $deFile);

        // Second sync adds a new string but should not wipe 'Hallo'
        $second = CustomTranslations::create('messages', 'en_US');
        $second->add(Translation::create(null, 'Hello'));
        $second->add(Translation::create(null, 'Goodbye'));
        QGetTextContainer::update([$second]);

        $reloaded = QGetTextContainer::fromPo($deFile, 'messages');
        $this->assertSame('Hallo', $reloaded->find(null, 'Hello')->getTranslation());
        $this->assertNotNull($reloaded->find(null, 'Goodbye'));
    }

    public function test_dump_compiles_po_to_mo(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $hello = Translation::create(null, 'Hello');
        $hello->translate('Hallo');
        $translations->add($hello);

        QGetTextContainer::update([$translations]);
        QGetTextContainer::dump();

        $mo = $this->tmp . '/de_DE/LC_MESSAGES/messages.mo';
        $this->assertFileExists($mo);
    }

    public function test_current_returns_empty_when_base_missing(): void {
        $this->assertSame([], QGetTextContainer::current());
    }

    public function test_current_loads_existing_base_po_files(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $translations->add(Translation::create(null, 'Hello'));
        QGetTextContainer::update([$translations]);

        $current = QGetTextContainer::current();
        $this->assertCount(1, $current);
        $this->assertSame('messages', $current[0]->getDomain());
        $this->assertNotNull($current[0]->find(null, 'Hello'));
    }

    public function test_shift_remaps_existing_locale_translations(): void {
        // Seed locale file with an old key already translated
        $original = CustomTranslations::create('messages', 'en_US');
        $oldHello = Translation::create(null, 'Old greeting');
        $oldHello->translate('Alter Gruss');
        $original->add($oldHello);
        QGetTextContainer::update([$original]);

        // New translations object (the "scanned" state) has only the new id
        $renamed = CustomTranslations::create('messages', 'en_US');
        $renamed->add(Translation::create(null, 'New greeting'));

        QGetTextContainer::shift($renamed, ["\004Old greeting" => "\004New greeting"]);

        $de = QGetTextContainer::fromPo($this->tmp . '/de_DE/LC_MESSAGES/messages.po', 'messages');
        $this->assertNull($de->find(null, 'Old greeting'));
        $found = $de->find(null, 'New greeting');
        $this->assertNotNull($found);
        $this->assertSame('Alter Gruss', $found->getTranslation());
    }

    public function test_shiftData_writes_data_json(): void {
        QGetTextContainer::shiftCompare(
            ["\004Old" => "\004New"],
            'messages'
        );

        $data = $this->tmp . '/base/data.json';
        $this->assertFileExists($data);
        $contents = json_decode(file_get_contents($data), true);
        $this->assertSame(["\004Old" => "\004New"], $contents['domains']['messages']['changes'][0]);
    }
}
