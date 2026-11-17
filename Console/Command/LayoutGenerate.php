<?php

declare(strict_types=1);

namespace Nebula\NftCore\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Nebula\NftCore\Model\LayoutComposer;
use Nebula\NftCore\Model\LayoutDefinitionValidator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Option B: compile NFT JSON page definitions into Magento layout XML.
 *
 * Reads the module's view/frontend/nft-layout/<handle>.json and writes the
 * compiled layout into the NFT theme's <module>/layout/<handle>.xml, which
 * Magento merges normally. It must target the theme, not the module: the base
 * layout reset strips blocks from every module base layout (including ours), but
 * theme layout files are left intact. Run after editing a definition (the build
 * step); the runtime layout cache does the rest.
 *
 * Each definition is validated against the layout schema before compiling, and a
 * content hash sidecar lets the command skip definitions that have not changed
 * (use --force to regenerate everything).
 */
class LayoutGenerate extends Command
{
    public function __construct(
        private readonly LayoutComposer $composer,
        private readonly LayoutDefinitionValidator $validator,
        private readonly ComponentRegistrar $registrar,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * The SHIPPED theme, deliberately not the active chain (T-06): this compiles committed JSON
     * definitions into committed layout XML inside this repository's theme source. A child theme
     * inherits the generated layout through Magento's own theme fallback, so generating into the
     * child would duplicate files it already resolves.
     */
    private const THEME = 'frontend/Nebula/Nft';

    /**
     * Bumped when the compiler output changes so committed files regenerate even
     * if the source JSON is untouched. Mixed into the hash sidecar.
     */
    private const COMPILER_VERSION = '3';

    protected function configure(): void
    {
        $this->setName('nebula:nft-layout:generate');
        $this->setDescription('Compile NFT JSON page definitions into Magento layout XML.');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Regenerate every definition, ignoring the hash cache.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $force = (bool) $input->getOption('force');
        $moduleDir = $this->registrar->getPath(ComponentRegistrar::MODULE, 'Nebula_NftCore');
        $themeDir = $this->registrar->getPath(ComponentRegistrar::THEME, self::THEME);
        $sourceDir = $moduleDir . '/view/frontend/nft-layout';

        if (!is_dir($sourceDir)) {
            $output->writeln('<comment>No nft-layout definitions found.</comment>');
            return Command::SUCCESS;
        }
        if (!$themeDir) {
            $output->writeln('<error>Theme ' . self::THEME . ' not found.</error>');
            return Command::FAILURE;
        }

        $generated = 0;
        $skipped = 0;
        $failed = 0;

        foreach (glob($sourceDir . '/*.json') as $file) {
            $raw = (string) file_get_contents($file);
            $definition = json_decode($raw, true);
            if (!is_array($definition)) {
                $output->writeln('<error>invalid JSON</error>  ' . basename($file));
                $failed++;
                continue;
            }

            $errors = $this->validator->validate($definition);
            if ($errors) {
                $output->writeln('<error>invalid</error>      ' . basename($file));
                foreach ($errors as $error) {
                    $output->writeln('              - ' . $error);
                }
                $failed++;
                continue;
            }

            $handle = $definition['handle'] ?? pathinfo($file, PATHINFO_FILENAME);
            // Theme layout files are namespaced by a module dir; the handle name
            // is what merges. Magento_Theme is always present, so default to it.
            $moduleNamespace = $definition['module'] ?? 'Magento_Theme';
            $outputDir = $themeDir . '/' . $moduleNamespace . '/layout';
            if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
                $output->writeln('<error>Could not create ' . $outputDir . '</error>');
                return Command::FAILURE;
            }

            $outputFile = $outputDir . '/' . $handle . '.xml';
            $hashFile = $outputFile . '.md5';
            $hash = md5(self::COMPILER_VERSION . "\0" . $raw);

            if (
                !$force
                && is_file($outputFile)
                && is_file($hashFile)
                && trim((string) file_get_contents($hashFile)) === $hash
            ) {
                $output->writeln('<comment>unchanged</comment>   ' . $moduleNamespace . '/layout/' . $handle . '.xml');
                $skipped++;
                continue;
            }

            $xml = $this->composer->compile($definition);
            file_put_contents($outputFile, $xml);
            file_put_contents($hashFile, $hash . "\n");
            $output->writeln('<info>generated</info>   ' . $moduleNamespace . '/layout/' . $handle . '.xml');
            $generated++;
        }

        $output->writeln(sprintf(
            "\n<info>%d generated, %d unchanged%s.</info>",
            $generated,
            $skipped,
            $failed ? ", <error>$failed failed</error>" : ''
        ));

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
