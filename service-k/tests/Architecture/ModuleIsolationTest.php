<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Модуль не читает внутренности другого модуля.
 * Shared доступен всем. BuyerRequest может брать публичные контракты и DTO Offer/Invoice.
 * Services/Contracts не зависят от Illuminate и моделей.
 */
final class ModuleIsolationTest extends TestCase
{
    /**
     * @var array<string, list<string>>
     */
    private const FORBIDDEN_IMPORTS = [
        'app/Modules/Shared' => [
            'App\\Modules\\BuyerRequest\\',
            'App\\Modules\\Offer\\',
            'App\\Modules\\Invoice\\',
        ],
        'app/Modules/Offer' => [
            'App\\Modules\\BuyerRequest\\',
            'App\\Modules\\Invoice\\',
        ],
        'app/Modules/Invoice' => [
            'App\\Modules\\BuyerRequest\\',
            'App\\Modules\\Offer\\',
        ],
        'app/Modules/BuyerRequest' => [
            'App\\Modules\\Offer\\Services\\',
            'App\\Modules\\Offer\\Repositories\\',
            'App\\Modules\\Offer\\Http\\',
            'App\\Modules\\Offer\\Providers\\',
            'App\\Modules\\Invoice\\Services\\',
            'App\\Modules\\Invoice\\Repositories\\',
            'App\\Modules\\Invoice\\Http\\',
            'App\\Modules\\Invoice\\Providers\\',
        ],
    ];

    /** @var list<string> */
    private const CORE_DIRS = [
        'app/Modules/Shared/Services',
        'app/Modules/Shared/Contracts',
        'app/Modules/Shared/DTO',
        'app/Modules/Shared/Enums',
        'app/Modules/BuyerRequest/Services',
        'app/Modules/BuyerRequest/Contracts',
        'app/Modules/BuyerRequest/DTO',
        'app/Modules/BuyerRequest/Enums',
        'app/Modules/Offer/Services',
        'app/Modules/Offer/Contracts',
        'app/Modules/Offer/DTO',
        'app/Modules/Offer/Enums',
        'app/Modules/Invoice/Services',
        'app/Modules/Invoice/Contracts',
        'app/Modules/Invoice/DTO',
        'app/Modules/Invoice/Enums',
    ];

    #[Test]
    public function modules_do_not_import_foreign_internals(): void
    {
        $root = dirname(__DIR__, 2);
        $leaks = [];

        foreach (self::FORBIDDEN_IMPORTS as $relativeDir => $needles) {
            foreach ($this->phpFiles($root, $relativeDir) as $relative => $contents) {
                foreach ($needles as $needle) {
                    if (str_contains($contents, $needle)) {
                        $leaks[] = $relative.' ('.$needle.')';
                    }
                }
            }
        }

        sort($leaks);

        $this->assertSame([], $leaks, "Нарушены границы модулей:\n  ".implode("\n  ", $leaks));
    }

    #[Test]
    public function services_and_contracts_have_no_laravel_or_models(): void
    {
        $root = dirname(__DIR__, 2);
        $leaks = [];

        foreach (self::CORE_DIRS as $relativeDir) {
            foreach ($this->phpFiles($root, $relativeDir) as $relative => $contents) {
                if (str_contains($contents, 'Illuminate\\') || str_contains($contents, 'App\\Models\\')) {
                    $leaks[] = $relative;
                }
            }
        }

        sort($leaks);

        $this->assertSame([], $leaks, "Illuminate/Models в ядре модулей:\n  ".implode("\n  ", $leaks));
    }

    /**
     * @return array<string, string>
     */
    private function phpFiles(string $root, string $relativeDir): array
    {
        $dir = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $files[$relative] = (string) file_get_contents($file->getPathname());
        }

        return $files;
    }
}
