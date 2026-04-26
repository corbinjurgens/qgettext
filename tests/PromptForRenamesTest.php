<?php

namespace Corbinjurgens\QGetText\Tests;

use Corbinjurgens\QGetText\Concerns\CustomTranslations;
use Corbinjurgens\QGetText\QGetTextContainer;
use Gettext\Translation;
use Illuminate\Console\Command;
use PHPUnit\Framework\TestCase;

/**
 * Drives QGetTextContainer::promptForRenames() with a fake Command that
 * replays scripted answers, so the interactive flow can be tested without
 * an actual terminal.
 */
class PromptForRenamesTest extends TestCase {

    protected function setUp(): void {
        qgettext_test_app([
            'qgettext' => [
                'source_locale' => 'en_US',
                'locales' => [],
                'default_domain' => 'messages',
                'domains' => ['messages'],
            ],
        ]);
    }

    public function test_user_pressing_enter_means_no_rename(): void {
        $cmd = new ScriptedCommand([null, null]); // two new strings, both proceed-as-is
        [$new, $existing, $newOnly, $existingOnly] = $this->buildPair(
            ['Apple', 'Banana'], // new only
            ['Cherry']           // existing only
        );

        $renames = QGetTextContainer::promptForRenames($new, $existing, $newOnly, $existingOnly, $cmd);
        $this->assertSame([], $renames);
    }

    public function test_skip_short_circuits_with_no_renames(): void {
        $cmd = new ScriptedCommand(['skip']);
        [$new, $existing, $newOnly, $existingOnly] = $this->buildPair(['New text'], ['Old text']);

        $this->assertSame([], QGetTextContainer::promptForRenames($new, $existing, $newOnly, $existingOnly, $cmd));
    }

    public function test_choosing_a_candidate_records_the_rename(): void {
        // existingOnly comes back ordered alphabetically; pick #1
        $cmd = new ScriptedCommand(['1']);
        [$new, $existing, $newOnly, $existingOnly] = $this->buildPair(['New greeting'], ['Old greeting']);

        $renames = QGetTextContainer::promptForRenames($new, $existing, $newOnly, $existingOnly, $cmd);
        $this->assertSame(["\004Old greeting" => "\004New greeting"], $renames);
    }

    public function test_invalid_then_valid_number_eventually_succeeds(): void {
        $cmd = new ScriptedCommand(['99', 'foo', '1']);
        [$new, $existing, $newOnly, $existingOnly] = $this->buildPair(['New'], ['Old']);

        $renames = QGetTextContainer::promptForRenames($new, $existing, $newOnly, $existingOnly, $cmd);
        $this->assertSame(["\004Old" => "\004New"], $renames);
    }

    public function test_each_old_id_can_only_be_picked_once(): void {
        // Two new strings, only one old candidate. After the first rename
        // the candidate is removed, so the second iteration can no longer pick it.
        $cmd = new ScriptedCommand(['1', null]); // pick 1 for first, skip second
        [$new, $existing, $newOnly, $existingOnly] = $this->buildPair(['NewA', 'NewB'], ['OldA']);

        $renames = QGetTextContainer::promptForRenames($new, $existing, $newOnly, $existingOnly, $cmd);
        $this->assertSame(["\004OldA" => "\004NewA"], $renames);
    }

    public function test_returns_empty_when_there_are_no_new_only_ids(): void {
        $cmd = new ScriptedCommand([]);
        [$new, $existing, $newOnly, $existingOnly] = $this->buildPair([], ['Removed']);

        $this->assertSame([], QGetTextContainer::promptForRenames($new, $existing, $newOnly, $existingOnly, $cmd));
    }

    /**
     * Build matching ($new, $existing, $newOnly ids, $existingOnly ids)
     * given lists of source strings.
     */
    private function buildPair(array $newOnlyTexts, array $existingOnlyTexts): array {
        $new = CustomTranslations::create('messages', 'en_US');
        $existing = CustomTranslations::create('messages', 'en_US');

        // Add a shared baseline so neither side is completely empty on the diff
        $new->add(Translation::create(null, 'Shared'));
        $existing->add(Translation::create(null, 'Shared'));

        foreach($newOnlyTexts as $text) $new->add(Translation::create(null, $text));
        foreach($existingOnlyTexts as $text) $existing->add(Translation::create(null, $text));

        [$newOnly, $existingOnly] = QGetTextContainer::compare($new, $existing);
        return [$new, $existing, $newOnly, $existingOnly];
    }
}

/**
 * A fake Console Command that replays a scripted list of answers and
 * silently absorbs all output methods.
 */
class ScriptedCommand extends Command {
    private array $answers;
    public $output = [];

    public function __construct(array $answers){
        parent::__construct();
        $this->answers = $answers;
    }

    public function ask($question, $default = null, $multiline = false){
        if (empty($this->answers)){
            throw new \RuntimeException("ScriptedCommand ran out of answers at: $question");
        }
        return array_shift($this->answers);
    }

    public function choice($question, array $choices, $default = null, $attempts = null, $multiple = false){
        return $default;
    }

    public function info($string, $verbosity = null): void { $this->output[] = "info: $string"; }
    public function comment($string, $verbosity = null): void { $this->output[] = "comment: $string"; }
    public function line($string, $style = null, $verbosity = null): void { $this->output[] = "line: $string"; }
    public function error($string, $verbosity = null): void { $this->output[] = "error: $string"; }
    public function newLine($count = 1): static { return $this; }
    public function table($headers, $rows, $tableStyle = 'default', array $columnStyles = []) { return null; }
}
