<?php

namespace Corbinjurgens\QGetText\Tests;

use Corbinjurgens\QGetText\QGetTextContainer;
use PHPUnit\Framework\TestCase;

/**
 * Helpers (`t`, `n`, `p`, `d`, `dn`, `dp`, `np`, `dnp`, `noop`) wrap the
 * QGetText facade and run sprintf only when args are passed. We bypass the
 * facade by stubbing the gettext extension (emulated mode) with a known
 * translation.
 */
class HelpersTest extends TestCase {

    private string $tmp;

    protected function setUp(): void {
        $this->tmp = qgettext_temp_dir();

        // Build a tiny mo file in the configured locale path
        $translations = \Corbinjurgens\QGetText\Concerns\CustomTranslations::create('messages', 'en_US');
        $hello = \Gettext\Translation::create(null, 'Hello %s');
        $hello->translate('Hallo %s');
        $translations->add($hello);

        $literal = \Gettext\Translation::create(null, '100% off');
        $literal->translate('100% Rabatt');
        $translations->add($literal);

        $apple = \Gettext\Translation::create(null, '%d apple');
        $apple->setPlural('%d apples');
        $apple->translate('%d Apfel');
        $apple->translatePlural('%d Aepfel');
        $translations->add($apple);

        $LC = $this->tmp . '/de_DE/LC_MESSAGES';
        mkdir($LC, 0755, true);
        QGetTextContainer::toMo($translations, $LC . '/messages.mo');

        qgettext_test_app([
            'app' => ['locale' => 'de_DE', 'name' => 'TestApp'],
            'qgettext' => [
                'source_locale' => 'en_US',
                'locales' => ['de_DE'],
                'default_domain' => 'messages',
                'domains' => ['messages'],
                'path' => $this->tmp,
                'mode' => QGetTextContainer::EMULATED_MODE,
                'max_emulated' => 0,
            ],
        ], $this->tmp);

        // Bind the QGetText facade target manually
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('qgettext');
        $container = \Illuminate\Container\Container::getInstance();
        $container->singleton('qgettext', QGetTextContainer::class);

        // Make the QGetText alias resolve in tests
        if (!class_exists('QGetText', false)){
            class_alias(\Corbinjurgens\QGetText\Facade::class, 'QGetText');
        }

        $this->resetStaticState();
        QGetTextContainer::setLocale('de_DE');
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

    public function test_t_translates_and_formats_when_args_passed(): void {
        $this->assertSame('Hallo Welt', t('Hello %s', 'Welt'));
    }

    public function test_t_does_not_run_sprintf_when_no_args(): void {
        // Literal '%' must survive untouched when no args are passed
        $this->assertSame('100% Rabatt', t('100% off'));
    }

    public function test_t_falls_back_to_original_when_no_translation(): void {
        $this->assertSame('Untranslated', t('Untranslated'));
    }

    public function test_n_handles_plural(): void {
        $this->assertSame('1 Apfel', n('%d apple', '%d apples', 1, 1));
        $this->assertSame('3 Aepfel', n('%d apple', '%d apples', 3, 3));
    }
}
