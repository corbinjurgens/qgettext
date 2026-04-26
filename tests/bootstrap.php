<?php

require __DIR__ . '/../vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;

/**
 * Minimal "application" object that exposes just what Laravel's global helpers
 * (base_path, config, app, etc.) need from the container.
 */
class QGetTextTestApp extends Container {
    protected string $basePath;

    public function __construct(string $basePath){
        $this->basePath = $basePath;
    }

    public function basePath(string $path = ''): string {
        return $path === '' ? $this->basePath : $this->basePath . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }

    public function configPath(string $path = ''): string {
        return $this->basePath('config' . ($path === '' ? '' : DIRECTORY_SEPARATOR . $path));
    }

    public function getLocale(): string {
        return $this['config']->get('app.locale', 'en');
    }

    public function setLocale(string $locale): void {
        $this['config']->set('app.locale', $locale);
        $this['events']->dispatch(new \Illuminate\Foundation\Events\LocaleUpdated($locale));
    }

    public function runningInConsole(): bool { return true; }
}

if (!function_exists('qgettext_test_app')){
    /**
     * Build (or rebuild) the test container, optionally seeded with config.
     */
    function qgettext_test_app(array $config = [], string $basePath = null): QGetTextTestApp {
        $base = $basePath ?? sys_get_temp_dir();
        $container = new QGetTextTestApp($base);
        Container::setInstance($container);

        $container->instance('app', $container);
        $container->instance('path.base', $base);
        $container->instance('config', new ConfigRepository($config));
        $container->instance('events', new Dispatcher($container));
        $container->instance('files', new Filesystem());

        // Minimal log binding for `Log::error` / `Log::info` calls
        $container->instance('log', new class {
            public array $errors = [];
            public array $info = [];
            public function error($m, array $c = []): void { $this->errors[] = (string) $m; }
            public function info($m, array $c = []): void { $this->info[] = (string) $m; }
            public function debug($m, array $c = []): void {}
            public function warning($m, array $c = []): void {}
        });

        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($container);

        return $container;
    }
}

if (!function_exists('config')){
    function config($key = null, $default = null){
        $repo = \Illuminate\Container\Container::getInstance()->make('config');
        if ($key === null) return $repo;
        if (is_array($key)){
            foreach ($key as $k => $v) $repo->set($k, $v);
            return null;
        }
        return $repo->get($key, $default);
    }
}

if (!function_exists('base_path')){
    function base_path(string $path = ''): string {
        $app = \Illuminate\Container\Container::getInstance();
        return $app->basePath($path);
    }
}

if (!function_exists('config_path')){
    function config_path(string $path = ''): string {
        return base_path('config' . ($path === '' ? '' : DIRECTORY_SEPARATOR . $path));
    }
}

if (!function_exists('app')){
    function app(string $abstract = null){
        $c = \Illuminate\Container\Container::getInstance();
        return $abstract === null ? $c : $c->make($abstract);
    }
}

if (!function_exists('event')){
    function event(...$args){
        return \Illuminate\Container\Container::getInstance()->make('events')->dispatch(...$args);
    }
}

if (!function_exists('qgettext_temp_dir')){
    function qgettext_temp_dir(string $prefix = 'qgettext_'): string {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid($prefix, true);
        mkdir($dir, 0755, true);
        return $dir;
    }
}

if (!function_exists('qgettext_rrmdir')){
    function qgettext_rrmdir(string $dir): void {
        if (!is_dir($dir)) return;
        $items = scandir($dir);
        foreach ($items as $item){
            if ($item === '.' || $item === '..') continue;
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($path) ? qgettext_rrmdir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
