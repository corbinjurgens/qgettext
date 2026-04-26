<?php

namespace Corbinjurgens\QGetText\Commands;

use Illuminate\Console\Command;
use Corbinjurgens\QGetText\QGetTextContainer as QGetText;

class Scan extends Command {

	/**
	 * The name and signature of the console command.
	 *
	 * Modes:
	 *   scan  - Scan the project source for translation calls and write base po files
	 *   sync  - Run scan, then interactively merge with existing po files,
	 *           detecting renamed source strings, and write per-locale po files
	 *   dump  - Compile per-locale po files to mo files
	 *
	 * @var string
	 */
	protected $signature = 'gettext {mode : One of scan, sync, dump}';

	/**
	 * @var string
	 */
	protected $description = 'Scan the application source code for gettext translations as configured in qgettext';

	public function handle(){
		$mode = $this->argument('mode');
		switch ($mode){
			case 'scan':
				QGetText::scan();
				$this->info('Scan complete');
				return 0;
			case 'sync':
				QGetText::sync($this);
				$this->info('Sync complete');
				return 0;
			case 'dump':
				QGetText::dump();
				$this->info('Po converted to Mo');
				return 0;
		}
		$this->error("Unknown mode: $mode. Expected one of scan, sync, dump.");
		return 1;
	}
}
