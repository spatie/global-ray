<?php

use Spatie\GlobalRay\PharLoader;

beforeEach(function () {
    include_once __DIR__ . '/../../src/scripts/global-ray-loader.php';

    $this->server = $_SERVER;
    $this->cwd = getcwd();
    $this->environment = [getenv('HOME'), getenv('USERPROFILE')];

    $_SERVER['HTTP_HOST'] = 'example.test';

    $this->home = __DIR__ . '/../temp/home';
    $this->site = __DIR__ . '/../temp/valet-site';
    $this->herd = $this->home . '/Library/Application Support/Herd/config/valet';
    $this->project = $this->home . '/sites/example';
    is_dir($this->home . '/.config/valet') || mkdir($this->home . '/.config/valet', 0777, true);
    is_dir($this->site) || mkdir($this->site, 0777, true);
    is_dir($this->herd) || mkdir($this->herd, 0777, true);
    is_dir($this->project) || mkdir($this->project, 0777, true);

    set_error_handler(function (int $severity, string $message) {
        throw new ErrorException($message, 0, $severity);
    }, E_WARNING | E_NOTICE);
});

afterEach(function () {
    restore_error_handler();

    $_SERVER = $this->server;
    chdir($this->cwd);

    foreach (['HOME', 'USERPROFILE'] as $index => $variable) {
        putenv($this->environment[$index] === false ? $variable : $variable . '=' . $this->environment[$index]);
    }

    foreach ([$this->home . '/.config/valet/config.json', $this->herd . '/config.json', $this->project . '/composer.json'] as $file) {
        if (is_dir($file)) {
            rmdir($file);
        } elseif (file_exists($file)) {
            unlink($file);
        }
    }
});

it('falls back to USERPROFILE when HOME is not set', function () {
    unset($_SERVER['HOME']);
    $_SERVER['USERPROFILE'] = $this->home;

    expect(PharLoader::getConfigPath())->toBe($this->home . '/.config/valet/config.json');
});

it('does not warn when neither HOME nor USERPROFILE is set', function () {
    unset($_SERVER['HOME'], $_SERVER['USERPROFILE']);
    putenv('HOME');
    putenv('USERPROFILE');

    expect(PharLoader::getConfigPath())->toBe('/.config/valet/config.json');
});

it('falls back to environment variables', function (string $variable) {
    unset($_SERVER['HOME'], $_SERVER['USERPROFILE']);
    putenv('HOME');
    putenv('USERPROFILE');
    putenv($variable . '=' . $this->home);

    expect(PharLoader::getConfigPath())->toBe($this->home . '/.config/valet/config.json');
})->with(['HOME', 'USERPROFILE']);

it('keeps HOME precedence and prefers the macOS Herd config over Valet', function () {
    $_SERVER['HOME'] = $this->home;
    $_SERVER['USERPROFILE'] = $this->site;
    putenv('HOME=' . $this->site);
    putenv('USERPROFILE=' . $this->site);

    expect(PharLoader::getConfigPath())->toBe($this->home . '/.config/valet/config.json');

    file_put_contents($this->herd . '/config.json', '{}');

    expect(PharLoader::getConfigPath())->toBe($this->herd . '/config.json');
});

it('returns the local composer.json when the valet config does not exist', function () {
    $_SERVER['HOME'] = $this->home;
    chdir($this->site);

    expect(PharLoader::getComposerPath())->toBe(getcwd() . '/composer.json');
});

it('returns the local composer.json when the valet config is invalid', function (string $config) {
    $_SERVER['HOME'] = $this->home;
    $_SERVER['HTTP_HOST'] = 'example.test';
    file_put_contents($this->home . '/.config/valet/config.json', $config);
    chdir($this->site);

    expect(PharLoader::getComposerPath())->toBe(getcwd() . '/composer.json');
})->with([
    'malformed JSON' => '{',
    'null' => 'null',
    'no paths' => '{"tld":"test"}',
    'no tld' => '{"paths":[]}',
    'string paths' => '{"paths":"invalid","tld":"test"}',
    'object paths' => '{"paths":{},"tld":"test"}',
    'invalid path' => '{"paths":[[]],"tld":"test"}',
    'invalid tld' => '{"paths":["/unused"],"tld":[]}',
]);

it('returns the local composer.json when the config path is a directory', function () {
    $_SERVER['HOME'] = $this->home;
    mkdir($this->home . '/.config/valet/config.json');
    chdir($this->site);

    expect(PharLoader::getComposerPath())->toBe(getcwd() . '/composer.json');
});

it('resolves the project composer.json using valid Valet and Herd configs', function (bool $herd) {
    $_SERVER['HOME'] = $this->home;
    $_SERVER['HTTP_HOST'] = 'example.test';
    file_put_contents($this->project . '/composer.json', '{}');
    file_put_contents(($herd ? $this->herd : $this->home . '/.config/valet') . '/config.json', json_encode([
        'paths' => [$this->home . '/missing', $this->home . '/sites'],
        'tld' => 'test',
    ]));
    chdir($this->site);

    expect(PharLoader::getComposerPath())->toBe($this->project . '/composer.json');
})->with([false, true]);

it('returns the local composer.json outside a Valet request', function () {
    $_SERVER['HOME'] = $this->home;
    unset($_SERVER['HTTP_HOST']);
    file_put_contents($this->home . '/.config/valet/config.json', json_encode([
        'paths' => [$this->home . '/sites'],
        'tld' => 'test',
    ]));
    chdir($this->site);

    expect(PharLoader::getComposerPath())->toBe(getcwd() . '/composer.json');
});
