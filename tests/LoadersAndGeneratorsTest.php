<?php

namespace Corbinjurgens\QGetText\Tests;

use Corbinjurgens\QGetText\Concerns\CustomTranslations;
use Corbinjurgens\QGetText\QGetTextContainer;
use Gettext\Translation;
use PHPUnit\Framework\TestCase;

class LoadersAndGeneratorsTest extends TestCase {

    private string $tmp;

    protected function setUp(): void {
        $this->tmp = qgettext_temp_dir();
    }

    protected function tearDown(): void {
        qgettext_rrmdir($this->tmp);
    }

    public function test_po_round_trip_preserves_translations(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $hello = Translation::create(null, 'Hello');
        $hello->translate('Hallo');
        $translations->add($hello);

        $apple = Translation::create(null, '%d apple');
        $apple->setPlural('%d apples');
        $translations->add($apple);

        $path = $this->tmp . '/messages.po';
        QGetTextContainer::toPo($translations, $path);
        $this->assertFileExists($path);

        $loaded = QGetTextContainer::fromPo($path, 'messages');
        $this->assertInstanceOf(CustomTranslations::class, $loaded);
        $this->assertSame('messages', $loaded->getDomain());
        $this->assertSame('Hallo', $loaded->find(null, 'Hello')->getTranslation());
        $this->assertSame('%d apples', $loaded->find(null, '%d apple')->getPlural());
    }

    public function test_mo_round_trip(): void {
        $translations = CustomTranslations::create('messages', 'en_US');
        $hello = Translation::create(null, 'Hello');
        $hello->translate('Hallo');
        $translations->add($hello);

        $path = $this->tmp . '/messages.mo';
        QGetTextContainer::toMo($translations, $path);
        $this->assertFileExists($path);

        $loaded = QGetTextContainer::fromMo($path, 'messages');
        $this->assertSame('Hallo', $loaded->find(null, 'Hello')->getTranslation());
    }
}
