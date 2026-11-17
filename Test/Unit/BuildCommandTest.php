<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Console\Command\Build;
use Nebula\NftCore\Model\Tailwind\SourceGenerator;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class BuildCommandTest extends TestCase
{
    public function testOptionsAreConfigured(): void
    {
        $generator = $this->createMock(SourceGenerator::class);
        $registrar = $this->createMock(ComponentRegistrarInterface::class);
        $file = $this->createMock(FileDriver::class);

        $command = new Build($generator, $registrar, $file);

        $this->assertSame('nebula:nft:build', $command->getName());
        $this->assertTrue($command->getDefinition()->hasOption('scanned-only'));
        $this->assertTrue($command->getDefinition()->hasOption('skip-resets'));
        $this->assertTrue($command->getDefinition()->hasOption('force'));
        $this->assertTrue($command->getDefinition()->hasOption('no-compile'));
    }

    public function testExecuteOrchestratesPipelineWithNoCompile(): void
    {
        $generator = $this->createMock(SourceGenerator::class);
        $generator->expects($this->once())
            ->method('generate')
            ->with(false)
            ->willReturn([
                'scanned' => ['frontend/Nebula/Nft' => 120],
                'skippedThemes' => [],
                'modules' => 2,
            ]);

        $registrar = $this->createMock(ComponentRegistrarInterface::class);
        $file = $this->createMock(FileDriver::class);

        $command = new Build($generator, $registrar, $file);

        $app = new Application();
        $app->setAutoExit(false);
        $app->add($command);

        $mockLayoutCmd = new class extends Command {
            public bool $executed = false;
            public bool $forcePassed = false;
            protected function configure(): void
            {
                $this->setName('nebula:nft-layout:generate');
                $this->addOption('force');
            }
            protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
            {
                $this->executed = true;
                $this->forcePassed = (bool) $input->getOption('force');
                return Command::SUCCESS;
            }
        };

        $mockStripCmd = new class extends Command {
            public bool $executed = false;
            protected function configure(): void
            {
                $this->setName('nebula:layout-strip:build');
                $this->addArgument('theme');
            }
            protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
            {
                $this->executed = true;
                return Command::SUCCESS;
            }
        };

        $app->add($mockLayoutCmd);
        $app->add($mockStripCmd);

        $input = new ArrayInput([
            'command' => 'nebula:nft:build',
            '--no-compile' => true,
            '--force' => true,
        ]);
        $output = new BufferedOutput();

        $exitCode = $app->run($input, $output);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertTrue($mockLayoutCmd->executed);
        $this->assertTrue($mockLayoutCmd->forcePassed);
        $this->assertTrue($mockStripCmd->executed);
        $display = $output->fetch();
        $this->assertStringContainsString('Compiling NFT layout definitions...', $display);
        $this->assertStringContainsString('Generating stripped module layout files...', $display);
        $this->assertStringContainsString('Generating Tailwind sources...', $display);
        $this->assertStringContainsString('Regenerated all artifacts. Compilation skipped.', $display);
    }

    public function testSkipResetsOptionSkipsTheLayoutStrip(): void
    {
        $generator = $this->createMock(SourceGenerator::class);
        $generator->expects($this->once())
            ->method('generate')
            ->with(false)
            ->willReturn([
                'scanned' => ['frontend/Nebula/Nft' => 50],
                'skippedThemes' => [],
                'modules' => 1,
            ]);

        $registrar = $this->createMock(ComponentRegistrarInterface::class);
        $file = $this->createMock(FileDriver::class);

        $command = new Build($generator, $registrar, $file);

        $app = new Application();
        $app->setAutoExit(false);
        $app->add($command);

        $mockStripCmd = new class extends Command {
            public bool $executed = false;
            protected function configure(): void
            {
                $this->setName('nebula:layout-strip:build');
            }
            protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
            {
                $this->executed = true;
                return Command::SUCCESS;
            }
        };

        $app->add($mockStripCmd);

        $input = new ArrayInput([
            'command' => 'nebula:nft:build',
            '--no-compile' => true,
            '--skip-resets' => true,
        ]);
        $output = new BufferedOutput();

        $exitCode = $app->run($input, $output);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertFalse($mockStripCmd->executed);
        $display = $output->fetch();
        $this->assertStringNotContainsString('Generating stripped module layout files...', $display);
    }
}
