<?php

declare(strict_types=1);

namespace Caelrik\Ui\Adapters\Symfony;

use Caelrik\Ui\Setup\SetupCheck;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * php bin/console caelrik:check: the PHP extensions, the assets installed in
 * public/bundles/caelrik from the installed version, and CSRF protection (SetupCheck).
 *
 *     php bin/console caelrik:check
 *     php bin/console caelrik:check --cdn       # the page loads the assets from the CDN
 */
#[AsCommand(name: 'caelrik:check', description: 'Checks that Caelrik UI is set up: extensions, assets and CSRF')]
final class CheckCommand extends Command
{
    /**
     * The command, for the app in $projectDir.
     *
     * @param string $projectDir The app's root (kernel.project_dir).
     * @param object|null $csrfTokenManager The security.csrf.token_manager service; null when
     *     CSRF protection is off.
     */
    public function __construct(
        private readonly string $projectDir,
        private readonly ?object $csrfTokenManager = null,
        private readonly SetupCheck $check = new SetupCheck(),
    ) {
        parent::__construct();
    }

    /**
     * Its argument, the assets' directory, and its --cdn option.
     */
    protected function configure(): void
    {
        $this->addArgument(
            'directory',
            InputArgument::OPTIONAL,
            'Where the assets are installed, relative to the project',
            'public/bundles/caelrik',
        );
        $this->addOption('cdn', null, InputOption::VALUE_NONE, 'The page loads the assets from the CDN');
    }

    /**
     * Runs the check, writes its report, and returns 1 when it found an error, else 0.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $directory = (string) $input->getArgument('directory');
        // A relative directory is in the project.
        $absolute = preg_match('#^([A-Za-z]:)?[/\\\\]#', $directory) === 1;
        $path = $absolute ? $directory : $this->projectDir . '/' . $directory;
        $results = [
            ...$this->check->php(),
            ...($input->getOption('cdn')
                ? $this->check->cdn()
                : $this->check->assets($path, 'php bin/console assets:install')),
            ...$this->check->symfonyCsrf($this->csrfTokenManager !== null),
        ];
        $output->write(SetupCheck::report($results), false, OutputInterface::OUTPUT_RAW);

        return SetupCheck::exitCode($results);
    }
}
