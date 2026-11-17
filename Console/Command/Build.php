<?php

declare(strict_types=1);

namespace Nebula\NftCore\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Nebula\NftCore\Model\Tailwind\SourceGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * One command that regenerates the theme's generated inputs, stripped module layout files,
 * NFT layout definitions, and then compiles it.
 *
 * Generation needs a booted Magento — module discovery goes through `ComponentRegistrar`
 * and layout metadata — and compilation needs Node. This command orchestrates the full
 * generation pipeline (Layout XML compilation, layout strip, Tailwind sources)
 * before compiling the storefront assets.
 */
class Build extends Command
{
    private const THEME = 'frontend/Nebula/Nft';

    public function __construct(
        private readonly SourceGenerator $generator,
        private readonly ComponentRegistrarInterface $registrar,
        private readonly File $file,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:nft:build');
        $this->setDescription(
            'Regenerate all theme artifacts (layout XML, layout strip, Tailwind inputs) and compile assets.'
        );
        $this->addOption(
            'scanned-only',
            null,
            InputOption::VALUE_NONE,
            'Regenerate only the template-class safelist, leaving nebula-source.css and the layout strip '
            . 'untouched. Use this in a development checkout or for an integration run.'
        );
        $this->addOption(
            'skip-resets',
            null,
            InputOption::VALUE_NONE,
            'Skip generating the stripped module layout files (nebula:layout-strip:build).'
        );
        $this->addOption(
            'force',
            null,
            InputOption::VALUE_NONE,
            'Force regeneration of all layout definitions, ignoring hash caches.'
        );
        $this->addOption(
            'no-compile',
            null,
            InputOption::VALUE_NONE,
            'Regenerate artifacts and stop, without running the theme build.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $scannedOnly = (bool) $input->getOption('scanned-only');
        $force = (bool) $input->getOption('force');
        $application = $this->getApplication();

        // 1. Compile NFT layout JSON definitions into layout XML
        if ($application && $application->has('nebula:nft-layout:generate')) {
            $output->writeln('<info>Compiling NFT layout definitions...</info>');
            $layoutCmd = $application->find('nebula:nft-layout:generate');
            $layoutInput = new ArrayInput($force ? ['--force' => true] : []);
            $layoutCmd->run($layoutInput, $output);
        }

        // 2. Generate the stripped module layout files. They are content-addressed, so there is no
        // force: an edited source gets a new file on its own.
        if (!$scannedOnly && !(bool) $input->getOption('skip-resets') && $application && $application->has('nebula:layout-strip:build')) {
            $output->writeln('<info>Generating stripped module layout files...</info>');
            $application->find('nebula:layout-strip:build')->run(new ArrayInput([]), $output);
        }

        // 3. Generate Tailwind sources and template class safelist
        $output->writeln('<info>Generating Tailwind sources...</info>');
        $result = $this->generator->generate($scannedOnly);

        foreach ($result['scanned'] as $code => $count) {
            $output->writeln(sprintf('<info>scanned</info> %s → %d template class token(s)', $code, $count));
        }
        foreach ($result['skippedThemes'] as $code) {
            $output->writeln('<comment>skipped (theme not found)</comment> ' . $code);
        }
        if (!$scannedOnly) {
            $output->writeln(sprintf('<info>discovered</info> %d component module(s)', $result['modules']));
        }

        if ($input->getOption('no-compile')) {
            $output->writeln('<info>Regenerated all artifacts. Compilation skipped.</info>');
            return Command::SUCCESS;
        }

        return $this->compile($output);
    }

    /**
     * Run the theme's own build, in the theme's own web directory.
     */
    private function compile(OutputInterface $output): int
    {
        $themeDir = $this->registrar->getPath(ComponentRegistrar::THEME, self::THEME);
        $web = $themeDir === null ? null : $themeDir . '/web';

        if ($web === null || !$this->file->isDirectory($web)) {
            $output->writeln('<error>Theme ' . self::THEME . ' is not registered, so there is nothing to compile.</error>');
            return Command::FAILURE;
        }

        // A Composer install ships dist/ prebuilt and carries no node_modules, which is the
        // supported state rather than a broken one. Saying so beats npm's own error.
        if (!$this->file->isDirectory($web . '/node_modules')) {
            $output->writeln('<error>No node_modules in ' . $web . '.</error>');
            $output->writeln(
                '<comment>The theme ships its assets prebuilt, so a standard install has no Node '
                . 'toolchain. Run `npm ci` there first, or use --no-compile.</comment>'
            );
            return Command::FAILURE;
        }

        $output->writeln('<info>Building</info> ' . $web);
        $process = new Process(['npm', 'run', 'build'], $web, null, null, null);
        $process->run(static function (string $type, string $buffer) use ($output): void {
            $output->write($buffer);
        });

        if (!$process->isSuccessful()) {
            $output->writeln('<error>Theme build failed.</error>');
            return Command::FAILURE;
        }

        $output->writeln('<info>Done.</info>');

        return Command::SUCCESS;
    }
}
