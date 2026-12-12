<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * The API reference of the documentation site (site/tools/reference.php) lists every public
 * class and method of src/, so adding a method documents it; what is marked @internal is left
 * out, as it can change in any release.
 */
final class SiteReferenceTest extends TestCase
{
    private string $output;

    protected function setUp(): void
    {
        $this->output = sys_get_temp_dir() . '/caelrik-reference-' . bin2hex(random_bytes(4));
        $script = dirname(__DIR__, 2) . '/site/tools/reference.php';
        exec(sprintf('%s %s %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($script), escapeshellarg($this->output)), $lines, $code);
        self::assertSame(0, $code, implode("\n", $lines));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->output . '/*') ?: []);
        rmdir($this->output);
    }

    public function testEveryPublicClassAndMethodIsDocumented(): void
    {
        $pages = '';
        foreach (glob($this->output . '/*.md') ?: [] as $page) {
            $pages .= file_get_contents($page);
        }

        $missing = [];
        $shown = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen(dirname(__DIR__, 2) . '/src/'), -4);
            $class = 'Caelrik\\Ui\\' . str_replace(['/', '\\'], '\\', $relative);
            try {
                $reflection = new ReflectionClass($class);
            } catch (Throwable) {
                continue; // an adapter whose framework is not installed (the script stubs it)
            }
            $page = self::classSection($pages, $class);
            $listed = $page !== '';
            if (self::isInternal($reflection->getDocComment())) {
                if ($listed) {
                    $shown[] = $class;
                }
                continue;
            }
            if (!$listed) {
                $missing[] = $class;
                continue;
            }
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $name = $method->getName();
                $documented = !str_starts_with($name, '__') || $name === '__construct';
                if ($method->getDeclaringClass()->getName() !== $class || !$documented) {
                    continue;
                }
                $methodListed = str_contains($page, "#### $name\n");
                if (self::isInternal($method->getDocComment())) {
                    if ($methodListed) {
                        $shown[] = $class . '::' . $name;
                    }
                } elseif (!$methodListed) {
                    $missing[] = $class . '::' . $name;
                }
            }
        }

        self::assertSame([], $missing, 'Public, not in the reference.');
        // Caelrik's own classes and methods, which can change in any release, are not listed.
        self::assertSame([], $shown, '@internal, yet in the reference.');
        self::assertStringContainsString('marked `@internal`', (string) file_get_contents($this->output . '/index.md'));
    }

    private static function isInternal(string|false $comment): bool
    {
        return $comment !== false && preg_match('/^\s*\*\s*@internal\b/m', $comment) === 1;
    }

    /**
     * A class's part of the pages, from its heading to the next class's, found by its full name
     * under the heading: two namespaces may have a class of the same short name (Grid, CheckCommand).
     */
    private static function classSection(string $pages, string $class): string
    {
        foreach (preg_split('/\n(?=## )/', $pages) ?: [] as $section) {
            if (preg_match('/^## \w+\n\n`[a-z ]+' . preg_quote($class, '/') . '`/', $section) === 1) {
                return $section;
            }
        }

        return '';
    }

    /**
     * A docblock of @param and @return lines only says nothing on the site: each method says
     * what it does. A method that implements an interface's or overrides a parent's (render(),
     * toArray(), jsonSerialize()) is described there.
     */
    public function testEveryPublicMethodSaysWhatItDoes(): void
    {
        $missing = [];
        $root = dirname(__DIR__, 2) . '/src/';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $class = 'Caelrik\\Ui\\' . str_replace(['/', '\\'], '\\', substr($file->getPathname(), strlen($root), -4));
            try {
                $reflection = new ReflectionClass($class);
            } catch (Throwable) {
                continue;
            }
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $name = $method->getName();
                if (
                    $method->getDeclaringClass()->getName() !== $class
                    || (str_starts_with($name, '__') && $name !== '__construct')
                    || $method->hasPrototype()
                ) {
                    continue;
                }
                $text = preg_replace('#^\s*/\*\*|\*/\s*$|^\s*\*#m', '', (string) $method->getDocComment());
                $first = trim(strtok(trim((string) $text), "\n") ?: '');
                if ($first === '' || str_starts_with($first, '@')) {
                    $missing[] = $class . '::' . $name;
                }
            }
        }

        self::assertSame([], $missing);
    }

    public function testDocblocksAreSafeForTheSite(): void
    {
        $components = (string) file_get_contents($this->output . '/components.md');

        self::assertStringStartsWith("# Caelrik\\Ui\\Components\n\n::: v-pre\n", $components, 'Twig examples ({{ }}) are not evaluated.');
        self::assertStringContainsString('`{"data": $chart->toData()}`', $components, 'Inline code is not escaped.');
        self::assertStringContainsString("dataset(string \$label, array \$data, array \$options = []): self", $components);
        self::assertStringNotContainsString('<script', $components);
        self::assertFileExists($this->output . '/reference.json');
        self::assertFileExists($this->output . '/index.md');
    }
}
