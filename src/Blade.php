<?php

namespace Corbinjurgens\QGetText;

use Illuminate\View\Compilers\BladeCompiler as LaravelBladeCompiler;

class Blade extends LaravelBladeCompiler {

   use Concerns\CustomScanner;

   public function __construct(){
      parent::__construct(app('files'), config('view.compiled'));
   }

   public function scanFile(string $filename){
      $template_str = file_get_contents($filename);
      try{
         $template_compiled = parent::compileString($template_str);
      }catch(\Throwable $e){
         return;
      }

      $this->phpScanner->scanString($template_compiled, $filename);
   }
}
