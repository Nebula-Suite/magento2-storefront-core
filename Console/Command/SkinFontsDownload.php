<?php

declare(strict_types=1);

namespace Nebula\NftCore\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Nebula\NftCore\Model\Skin\FontDownloader;
use Nebula\NftCore\Model\Skin\Registry;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Self hosts the fonts a skin declares: woff2 files into the skin module and the `@font-face`
 * rules into its module.css. Run it when a manifest's fonts change, then commit the result.
 */
class SkinFontsDownload extends Command
{
    private const ARG_SKIN = 'skin';

    private const OPT_MODULE = 'module';

    private const OPT_FORCE = 'force';

    public function __construct(
        private readonly Registry $registry,
        private readonly FontDownloader $downloader,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:nft:skin-fonts:download');
        $this->setDescription('Download the Fontsource fonts a skin declares and write their @font-face rules.');
        $this->addArgument(self::ARG_SKIN, InputArgument::REQUIRED, 'The skin key.');
        $this->addOption(
            self::OPT_MODULE,
            null,
            InputOption::VALUE_REQUIRED,
            'The module to write into (Vendor_Module). Defaults to the module that registers the skin.'
        );
        $this->addOption(self::OPT_FORCE, 'f', InputOption::VALUE_NONE, 'Download files that already exist.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $key = (string) $input->getArgument(self::ARG_SKIN);
        $skin = $this->registry->get($key);
        if ($skin === null) {
            $output->writeln(sprintf('<error>Unknown skin "%s". Known: %s</error>', $key, implode(', ', $this->registry->keys())));
            return Command::FAILURE;
        }

        $module = $input->getOption(self::OPT_MODULE) ?: $this->registry->moduleOf($key);
        $moduleDir = $module === null ? null : $this->componentRegistrar->getPath(ComponentRegistrar::MODULE, (string) $module);
        if ($moduleDir === null) {
            $output->writeln('<error>This skin is not shipped by a module. Pass --module=Vendor_Module.</error>');
            return Command::FAILURE;
        }

        $roles = array_filter($skin['fonts']['roles'], static fn (array $role): bool => isset($role['download']));
        if ($roles === []) {
            $output->writeln(sprintf('<comment>Skin "%s" declares no font with a provider. Nothing to do.</comment>', $key));
            return Command::SUCCESS;
        }

        try {
            $result = $this->downloader->download($skin['fonts'], $moduleDir, (bool) $input->getOption(self::OPT_FORCE));
        } catch (\RuntimeException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        foreach ($result['files'] as $file) {
            $output->writeln('  downloaded ' . $file);
        }
        foreach ($result['skipped'] as $file) {
            $output->writeln('  kept       ' . $file);
        }
        foreach ($result['warnings'] as $warning) {
            $output->writeln('<comment>' . $warning . '</comment>');
        }
        $output->writeln(sprintf(
            '<info>%d downloaded, %d kept. @font-face rules written to %s/view/frontend/web/css/module.css.</info>',
            count($result['files']),
            count($result['skipped']),
            $module
        ));

        return Command::SUCCESS;
    }
}
