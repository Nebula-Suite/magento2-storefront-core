<?php

declare(strict_types=1);

namespace Nebula\NftCore\Console\Command;

use Nebula\NftCore\Model\Theme\UninstalledThemes;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Names the theme rows whose files are not installed, before somebody activates one.
 *
 * The failure this exists for is a storefront 500 reading `Required parameter 'theme_dir' was not
 * passed`, thrown from the view fallback the first time a template is looked up. The sentence
 * describes a missing parameter; the cause is a theme row claiming a directory the install does
 * not have. Nothing connects the two, and the distance between them sent a careful reading of the
 * framework to a proposed framework patch (nebula-frontend#190).
 *
 * Exit code is deliberate: a row nobody selected is reported and passes, because it costs nothing
 * until it is chosen; a row selected at any scope fails, because that scope's storefront is
 * already throwing or will throw as soon as its cache is cold.
 */
class ThemeAudit extends Command
{
    public function __construct(
        private readonly UninstalledThemes $uninstalledThemes,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:nft:theme-audit');
        $this->setDescription('Report theme rows whose files are not installed on this instance.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $found = $this->uninstalledThemes->find();

        if ($found === []) {
            $output->writeln('<info>Every theme row that claims a directory has one.</info>');
            return Command::SUCCESS;
        }

        $output->writeln(sprintf(
            '<comment>%d theme row(s) claim a directory this install does not have:</comment>',
            count($found)
        ));

        $live = false;
        foreach ($found as $theme) {
            $assigned = $theme['assignedTo'] === []
                ? 'not selected'
                : 'SELECTED at ' . implode(', ', $theme['assignedTo']);
            $live = $live || $theme['assignedTo'] !== [];

            $output->writeln(sprintf(
                '  %-4s %-9s %-32s %s',
                $theme['id'],
                $theme['type'],
                $theme['path'],
                $assigned
            ));
        }

        $output->writeln('');
        $output->writeln(
            'These rows arrive with a database that was restored onto an install not carrying the'
            . ' theme files. Magento then flips a physical theme whose files are gone to "virtual"'
            . ' and keeps its path, so the row still claims a directory.'
        );
        $output->writeln(
            'A virtual theme created by Magento carries NO path and is not listed here. NFT never'
            . ' uses virtual themes: skins are token sets on the physical Nebula/Nft theme.'
        );
        $output->writeln(
            'Nebula themes are no longer demoted (RegistrationGuard), and any listed row is promoted'
            . ' back to physical by the next setup:upgrade once its files are installed.'
        );
        $output->writeln(
            'A row can also list because its theme was RENAMED or moved, so the path is stale'
            . ' rather than the files absent. Check the name above against the themes this install'
            . ' does have before going looking for files that were never missing.'
        );

        if (!$live) {
            $output->writeln('<info>None of them is selected, so nothing is broken today.</info>');
            return Command::SUCCESS;
        }

        $output->writeln(
            '<error>A selected row throws "Required parameter \'theme_dir\' was not passed" on the'
            . ' first template lookup. Install that theme, or select one whose files exist.</error>'
        );

        return Command::FAILURE;
    }
}
