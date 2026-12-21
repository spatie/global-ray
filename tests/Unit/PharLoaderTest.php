<?php

use Spatie\GlobalRay\PharLoader;

beforeEach(function () {
    include_once __DIR__ . '/../../src/scripts/global-ray-loader.php';

    $this->server = $_SERVER;
    $this->cwd = getcwd();

    $this->home = __DIR__ . '/../temp/home';
    $this->site = __DIR__ . '/../temp/valet-site';
    is_dir($this->home . '/.config/valet') || mkdir($this->home . '/.config/valet', 0777, true);
    is_dir($this->site) || mkdir($this->site, 0777, true);

    set_error_handler(function (int $severity, string $message) {
        throw new ErrorException($message, 0, $severity);
    });
});

afterEach(function () {
    restore_error_handler();

    $_SERVER = $this->server;
    chdir($this->cwd);

    $config = $this->home . '/.config/valet/config.json';
    file_exists($config) && unlink($config);
});

it('falls back to USERPROFILE when HOME is not set', function () {
    unset($_SERVER['HOME']);
    $_SERVER['USERPROFILE'] = $this->home;

    expect(PharLoader::getConfigPath())->toBe($this->home . '/.config/valet/config.json');
});

it('does not warn when neither HOME nor USERPROFILE is set', function () {
    unset($_SERVER['HOME'], $_SERVER['USERPROFILE']);

    expect(PharLoader::getConfigPath())->toEndWith('/.config/valet/config.json');
});

it('returns the local composer.json when the valet config does not exist', function () {
    $_SERVER['HOME'] = $this->home;
    chdir($this->site);

    expect(PharLoader::getComposerPath())->toBe(getcwd() . '/composer.json');
});

it('returns the local composer.json when the valet config has no paths', function () {
    $_SERVER['HOME'] = $this->home;
    file_put_contents($this->home . '/.config/valet/config.json', '{"tld": "test"}');
    chdir($this->site);

    expect(PharLoader::getComposerPath())->toBe(getcwd() . '/composer.json');
});
