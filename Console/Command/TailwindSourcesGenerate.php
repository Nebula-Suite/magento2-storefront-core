<?php

declare(strict_types=1);

namespace Nebula\NftCore\Console\Command;

use Nebula\NftCore\Model\Tailwind\SourceGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generate the Tailwind `@source` partial(s) for Nebula CMS components.
 *
 * Discovers every module that ships Nebula components (or opts in via the
 * `nebula_tailwind_generate_before` event) and writes a committed
 * <theme>/web/css/generated/nebula-source.css that the theme's sources.css imports.
 * Run after adding/removing a component-bearing module, then rebuild the theme CSS.
 * See docs/architecture/tailwind-architecture.md (Phase 2).
 */
class TailwindSourcesGenerate extends Command
{
    public function __construct(
        private readonly SourceGenerator $generator,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:nft-tailwind:sources');
        $this->setDescription(
            'Generate Tailwind @source partials for Nebula CMS component modules '
            . 'and the scanned template-class safelist (retires the hand-maintained tailwind-safelist.txt).'
        );
        $this->addOption(
            'scanned-only',
            null,
            InputOption::VALUE_NONE,
            'Regenerate ONLY the template-class safelist (tailwind-scanned.txt); leave '
            . 'nebula-source.css and the manifest untouched. Use this to refresh the theme '
            . 'safelist in a dev checkout without drifting nebula-source.css to the '
            . 'locally-registered module set — and use it for an INTEGRATION run, where the '
            . 'safelist is the only artefact a merged tree needs and nebula-source.css must '
            . 'stay the committed empty file.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $scannedOnly = (bool) $input->getOption('scanned-only');
        $result = $this->generator->generate($scannedOnly);

        if ($scannedOnly) {
            $output->writeln('<info>Scanned-only: regenerating the template-class safelist only '
                . '(nebula-source.css and the manifest left untouched).</info>');
        } else {
            $output->writeln(sprintf('<info>%d component module(s) discovered.</info>', $result['modules']));
            foreach ($result['themes'] as $code => $file) {
                $output->writeln('  <info>wrote</info> ' . $code . ' → ' . $file);
            }
        }
        foreach ($result['scanned'] as $code => $count) {
            $output->writeln(sprintf('  <info>scanned</info> %s → %d template class token(s)', $code, $count));
        }
        foreach ($result['skippedThemes'] as $code) {
            $output->writeln('  <comment>skipped (theme not found)</comment> ' . $code);
        }
        if (!$scannedOnly) {
            $output->writeln('  <info>manifest</info> ' . $result['manifest']);
        }
        $output->writeln("\n<info>Done. Rebuild the theme CSS (npm run build:css) to pick up changes.</info>");

        return Command::SUCCESS;
    }
}
