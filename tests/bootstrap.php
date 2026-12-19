<?php

declare(strict_types=1);

$appRoot = dirname(__DIR__);

// Kategorie-A-Bundle (ADR 0004) zuerst registrieren, damit die Vendor-PSR-4-Präfixe
// vor dem app-lokalen Autoloader aufgelöst werden.
if (is_file($appRoot . '/vendor/flz-shared/php/vendor/autoload.php')) {
    require_once $appRoot . '/vendor/flz-shared/php/vendor/autoload.php';
}

spl_autoload_register(static function(string $class) use ($appRoot): void {
    $prefixes = [
        'OCA\\FlzPermissionMatrix\\Tests\\' => $appRoot . '/tests/',
        'OCA\\FlzPermissionMatrix\\' => $appRoot . '/lib/',
        'OCA\\FlzDataProtection\\' => $appRoot . '/tests/stubs/FlzDataProtection/',
        'OCA\\FlzOrganization\\' => $appRoot . '/tests/stubs/FlzOrganization/',
    ];
    foreach ($prefixes as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
        $path = $directory . $relative . '.php';
        if (is_file($path)) {
            require_once $path;
        }
        return;
    }
});

function assertSameValue(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . '\nExpected: ' . var_export($expected, true) . '\nActual: ' . var_export($actual, true));
    }
}

function assertContainsText(string $needle, string $haystack, string $message): void {
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException($message . '\nMissing: ' . $needle);
    }
}

require_once __DIR__ . '/Support/template_source.php';
