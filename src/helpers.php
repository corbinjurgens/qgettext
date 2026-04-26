<?php

// Requires QGetText facade

if (!function_exists('_qgettext_format')){
   /**
    * sprintf only when extra arguments are passed, otherwise return as-is.
    * This avoids breaking on literal '%' characters in untranslated strings.
    */
   function _qgettext_format(string $string, array $args){
      return $args ? sprintf($string, ...$args) : $string;
   }
}

if (!function_exists('t')){
   function t(string $original, ...$args){
      return _qgettext_format(QGetText::gettext($original), $args);
   }
}

if (!function_exists('n')){
   function n(string $original, string $plural, int $value, ...$args){
      return _qgettext_format(QGetText::ngettext($original, $plural, $value), $args);
   }
}

if (!function_exists('p')){
   function p(string $context, string $original, ...$args){
      return _qgettext_format(QGetText::pgettext($context, $original), $args);
   }
}

if (!function_exists('d')){
   function d(string $domain, string $original, ...$args){
      return _qgettext_format(QGetText::dgettext($domain, $original), $args);
   }
}

if (!function_exists('dn')){
   function dn(string $domain, string $original, string $plural, int $value, ...$args){
      return _qgettext_format(QGetText::dngettext($domain, $original, $plural, $value), $args);
   }
}

if (!function_exists('dp')){
   function dp(string $domain, string $context, string $original, ...$args){
      return _qgettext_format(QGetText::dpgettext($domain, $context, $original), $args);
   }
}

if (!function_exists('np')){
   function np(string $context, string $original, string $plural, int $value, ...$args){
      return _qgettext_format(QGetText::npgettext($context, $original, $plural, $value), $args);
   }
}

if (!function_exists('dnp')){
   function dnp(string $domain, string $context, string $original, string $plural, int $value, ...$args){
      return _qgettext_format(QGetText::dnpgettext($domain, $context, $original, $plural, $value), $args);
   }
}

if (!function_exists('noop')){
   function noop(string $original, ...$args){
      return _qgettext_format(QGetText::noop($original), $args);
   }
}
