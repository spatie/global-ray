<?php

namespace Spatie\GlobalRay;

include_once __DIR__ . "/../Support/Ray.php";
include_once __DIR__ . "/../Support/Dump.php";

use Spatie\GlobalRay\Support\Dump;
use Spatie\GlobalRay\Support\Ray;

class PharLoader
{
    public static function load(string $pharPath, array $unlessDetectedPackages)
    {
        $composerJson = self::getComposerPath();

        if (file_exists($composerJson)) {
            $composer = json_decode(file_get_contents($composerJson), true);

            foreach (['require', 'require-dev'] as $require) {
                foreach ($composer[$require] ?? [] as $package => $version) {
                    if (in_array($package, $unlessDetectedPackages)) {
                        return;
                    }
                }
            }
        }

        if (file_exists($pharPath)) {
            include_once $pharPath;
        }
    }

    public static function isRunningInLaravelAwareApp()
    {
        return defined('STDIN')
            && strpos($_SERVER['argv'][0] ?? '', 'tinker.phar') !== false;
    }

    public static function getComposerPath()
    {
        $composerPath = getcwd() . '/composer.json';

        if (strpos($composerPath, 'valet') === false || ! isset($_SERVER['HTTP_HOST'])) {
            return $composerPath;
        }

        $configPath = static::getConfigPath();

        if (! is_file($configPath) || ! is_readable($configPath)) {
            return $composerPath;
        }

        $valetConfig = json_decode(file_get_contents($configPath));

        if (! is_array($valetConfig->paths ?? null) || ! is_string($valetConfig->tld ?? null)) {
            return $composerPath;
        }

        foreach ($valetConfig->paths as $path) {
            if (! is_string($path)) {
                continue;
            }

            $projectComposerPath = $path . '/' . str_replace('.' . $valetConfig->tld, '/', $_SERVER['HTTP_HOST']) . 'composer.json';

            if (file_exists($projectComposerPath)) {
                return $projectComposerPath;
            }
        }

        return $composerPath;
    }

    public static function getConfigPath()
    {
        // Windows sets USERPROFILE instead of HOME, and web SAPIs may expose neither
        $home = $_SERVER['HOME'] ?? $_SERVER['USERPROFILE'] ?? (getenv('HOME') ?: getenv('USERPROFILE')) ?: '';

        $valetConfigPath = $home . '/.config/valet/config.json';
        $herdConfigPath = $home . '/Library/Application Support/Herd/config/valet/config.json';

        return file_exists($herdConfigPath) ? $herdConfigPath : $valetConfigPath;
    }
}

try {
    if (! PharLoader::isRunningInLaravelAwareApp()) {
        PharLoader::load(Dump::getPharPath(), [
            'laravel/framework',
            'illuminate/support',
            'symfony/var-dumper',
        ]);
    }

    PharLoader::load(Ray::getPharPath(), [
        'spatie/ray',
        'spatie/yii-ray',
        'spatie/craft-ray',
        'spatie/laravel-ray',
        'spatie/wordpress-ray',
    ]);

    // This empties the global configuration used in Composer autoloader
    // file `autoload_real.php`. Without it, conflicts may appear
    // with projects using same dependencies as this package.
    $GLOBALS['__composer_autoload_files'] = [];
} catch (\Throwable $exception) {
}
