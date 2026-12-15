<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Setup;

use Caelrik\Ui\Adapters\Symfony\CheckCommand;
use Caelrik\Ui\Setup\CheckConsole;
use Caelrik\Ui\Setup\CheckResult;
use Caelrik\Ui\Setup\SetupCheck;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Console\Tester\CommandTester;

final class SetupCheckTest extends TestCase
{
    private string $dir;
    private string $bundle;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/caelrik-check-' . bin2hex(random_bytes(4));
        // A small bundle, as the package's public/ folder: a source map is not checked.
        $this->bundle = $this->dir . '/bundle';
        $this->write($this->bundle, [
            'caelrik.css' => 'css',
            'caelrik.js' => 'js',
            'caelrik.js.map' => 'map',
            'chunks/grid.js' => 'grid',
        ]);
    }

    protected function tearDown(): void
    {
        $remove = static function (string $path) use (&$remove): void {
            foreach (glob($path . '/{,.}[!.,!..]*', GLOB_BRACE) ?: [] as $entry) {
                is_dir($entry) ? $remove($entry) : unlink($entry);
            }
            rmdir($path);
        };
        $remove($this->dir);
    }

    /** @param array<string, string> $files */
    private function write(string $root, array $files): void
    {
        foreach ($files as $name => $content) {
            @mkdir(dirname($root . '/' . $name), 0777, true);
            file_put_contents($root . '/' . $name, $content);
        }
    }

    private function check(): SetupCheck
    {
        return new SetupCheck($this->bundle);
    }

    public function testExtensions(): void
    {
        $results = $this->check()->php(['json', 'mbstring', 'fileinfo', 'iconv']);
        self::assertSame([], array_filter($results, static fn (CheckResult $r): bool => $r->status !== 'ok'));

        $results = $this->check()->php(['json', 'iconv']);
        $mbstring = array_values(array_filter($results, static fn (CheckResult $r): bool => str_contains($r->message, 'mbstring')));
        self::assertSame(CheckResult::ERROR, $mbstring[0]->status);
        self::assertSame('Install or enable the mbstring extension (php.ini: extension=mbstring).', $mbstring[0]->fix);
        $fileinfo = array_values(array_filter($results, static fn (CheckResult $r): bool => str_contains($r->message, 'fileinfo')));
        self::assertSame(CheckResult::WARNING, $fileinfo[0]->status);
        self::assertStringContainsString('UploadHandler', $fileinfo[0]->message);
    }

    public function testAssetsNotPublished(): void
    {
        [$result] = $this->check()->assets($this->dir . '/public/vendor/caelrik', 'publish!');

        self::assertSame(CheckResult::ERROR, $result->status);
        self::assertStringStartsWith('No assets in', $result->message);
        self::assertSame('Publish them: publish!', $result->fix);
    }

    public function testAssetsPublishedFromThisVersion(): void
    {
        $this->write($this->dir . '/public', ['caelrik.css' => 'css', 'caelrik.js' => 'js', 'chunks/grid.js' => 'grid']);

        [$result] = $this->check()->assets($this->dir . '/public/', 'publish!');

        self::assertSame(CheckResult::OK, $result->status, $result->message);
        self::assertStringStartsWith('Assets published in ' . $this->dir . '/public, from ', $result->message);
    }

    public function testMissingAssetFiles(): void
    {
        $this->write($this->dir . '/public', ['caelrik.css' => 'css', 'caelrik.js' => 'js']);

        [$result] = $this->check()->assets($this->dir . '/public', 'publish!');

        self::assertSame(CheckResult::ERROR, $result->status);
        self::assertSame('1 asset file is missing in ' . $this->dir . '/public: chunks/grid.js.', $result->message);
    }

    public function testAssetsOfAnotherVersion(): void
    {
        $this->write($this->dir . '/public', ['caelrik.css' => 'old css', 'caelrik.js' => 'old js', 'chunks/grid.js' => 'grid']);

        [$result] = $this->check()->assets($this->dir . '/public', 'publish!');

        self::assertSame(CheckResult::ERROR, $result->status);
        self::assertStringContainsString('2 files differ (caelrik.css, caelrik.js)', $result->message);
        self::assertSame('Publish them again after each update: publish!', $result->fix);
    }

    public function testAPackageWithoutBuiltAssets(): void
    {
        [$result] = (new SetupCheck($this->dir . '/nothing'))->assets($this->dir . '/public', 'publish!');

        self::assertSame(CheckResult::ERROR, $result->status);
        self::assertStringContainsString('npm run build', (string) $result->fix);
    }

    public function testCsrf(): void
    {
        $check = $this->check();
        [$key, $session] = $check->laravelCsrf('', 'array');
        self::assertSame([CheckResult::ERROR, CheckResult::WARNING], [$key->status, $session->status]);
        self::assertSame('Run: php artisan key:generate', $key->fix);

        [$key, $session] = $check->laravelCsrf('base64:abc', 'database');
        self::assertSame([CheckResult::OK, CheckResult::OK], [$key->status, $session->status]);

        self::assertSame(CheckResult::WARNING, $check->symfonyCsrf(false)[0]->status);
        self::assertSame(CheckResult::OK, $check->symfonyCsrf(true)[0]->status);
    }

    public function testReportAndExitCode(): void
    {
        $ok = [CheckResult::ok('PHP 8.4')];
        self::assertSame(
            "[ok] PHP 8.4\n\nCaelrik UI is set up.\n" . SetupCheck::PAGE_SCRIPTS . "\n",
            SetupCheck::report($ok),
        );
        self::assertStringContainsString('jQuery 3.7 or 4 too on pages with a File Manager', SetupCheck::PAGE_SCRIPTS);
        self::assertSame(0, SetupCheck::exitCode($ok));

        $warned = [...$ok, CheckResult::warning('No fileinfo.', 'Enable it.')];
        self::assertStringEndsWith(
            "[warning] No fileinfo.\n        Enable it.\n\nCaelrik UI is set up, with 1 warning.\n" . SetupCheck::PAGE_SCRIPTS . "\n",
            SetupCheck::report($warned),
        );
        self::assertSame(0, SetupCheck::exitCode($warned));

        $failed = [...$warned, CheckResult::error('No assets.', 'Publish them.')];
        self::assertStringEndsWith("\n1 error, 1 warning: fix the errors above.\n", SetupCheck::report($failed));
        self::assertStringNotContainsString('jQuery', SetupCheck::report($failed));
        self::assertSame(1, SetupCheck::exitCode($failed));
    }

    public function testTheCommandOfAnyApp(): void
    {
        $run = function (array $argv): array {
            $out = fopen('php://memory', 'w+');
            $err = fopen('php://memory', 'w+');
            $code = (new CheckConsole($out, $err, $this->check()))->run($argv);
            rewind($out);
            rewind($err);

            return [$code, stream_get_contents($out), stream_get_contents($err)];
        };

        [$code, $out] = $run([$this->dir . '/public']);
        self::assertSame(1, $code);
        self::assertStringContainsString(
            'Publish them: mkdir -p ' . $this->dir . '/public && cp -r vendor/caelrik/ui/public/. ' . $this->dir . '/public',
            $out,
        );

        $this->write($this->dir . '/public', ['caelrik.css' => 'css', 'caelrik.js' => 'js', 'chunks/grid.js' => 'grid']);
        self::assertSame(0, $run([$this->dir . '/public'])[0]);

        [$code, , $err] = $run(['a', 'b']);
        self::assertSame(2, $code);
        self::assertStringStartsWith('Invalid usage: a b', $err);
        self::assertStringContainsString('caelrik-check --cdn', $run(['--help'])[1]);
    }

    public function testTheSymfonyCommand(): void
    {
        $this->write($this->dir . '/app/public/bundles/caelrik', ['caelrik.css' => 'css', 'caelrik.js' => 'js', 'chunks/grid.js' => 'grid']);

        $tester = new CommandTester(new CheckCommand($this->dir . '/app', new stdClass(), $this->check()));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('[ok] Assets published in ' . $this->dir . '/app/public/bundles/caelrik', $tester->getDisplay());
        self::assertStringContainsString('[ok] CSRF protection is on', $tester->getDisplay());

        $tester = new CommandTester(new CheckCommand($this->dir . '/app', null, $this->check()));
        self::assertSame(1, $tester->execute(['directory' => 'web/caelrik']));
        self::assertStringContainsString('No assets in ' . $this->dir . '/app/web/caelrik', $tester->getDisplay());
        self::assertStringContainsString('Publish them: php bin/console assets:install', $tester->getDisplay());
        self::assertStringContainsString('[warning] CSRF protection is off', $tester->getDisplay());
    }
}
