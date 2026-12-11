<?php

declare(strict_types=1);

namespace Caelrik\Ui\Adapters\Laravel;

use Caelrik\Ui\Setup\SetupCheck;
use Illuminate\Console\Command;

/**
 * php artisan caelrik:check: the PHP extensions, the assets published in
 * public/vendor/caelrik from the installed version, and what CSRF protection needs: an
 * application key and sessions kept between requests (SetupCheck).
 *
 *     php artisan caelrik:check
 *     php artisan caelrik:check --cdn       # the page loads the assets from the CDN
 */
final class CheckCommand extends Command
{
    /** @var string */
    protected $signature = 'caelrik:check
        {directory? : Where the assets are published (default: public/vendor/caelrik)}
        {--cdn : The page loads the assets from the CDN}';

    /** @var string */
    protected $description = 'Checks that Caelrik UI is set up: extensions, assets and CSRF';

    /**
     * Runs the check, writes its report, and returns 1 when it found an error, else 0.
     */
    public function handle(): int
    {
        $check = new SetupCheck();
        $directory = $this->argument('directory');
        $config = $this->laravel->make('config');
        $results = [
            ...$check->php(),
            ...($this->option('cdn')
                ? $check->cdn()
                : $check->assets(
                    is_string($directory) ? $directory : $this->laravel->publicPath('vendor/caelrik'),
                    'php artisan vendor:publish --tag=caelrik-assets --force',
                )),
            ...$check->laravelCsrf(
                is_string($key = $config->get('app.key')) ? $key : null,
                (string) $config->get('session.driver', 'file'),
            ),
        ];
        $this->output->write(SetupCheck::report($results));

        return SetupCheck::exitCode($results);
    }
}
