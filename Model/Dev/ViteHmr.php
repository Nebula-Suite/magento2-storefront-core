<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Dev;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Dev-only toggle for the Vite HMR dev server. State is a flag file under var/
 * (uncached, so no config-cache flush is needed to flip it). HMR is honoured
 * ONLY in developer mode, so a stray flag file can never affect a staging or
 * production storefront. Consumed by Block\Assets (which asset URL to emit) and
 * Model\Csp\ViteHmrCollector (the dev-server CSP relaxation).
 */
class ViteHmr
{
    private const FLAG = 'nft_vite_hmr.json';
    private const DEFAULT_ORIGIN = 'http://localhost:5173';

    public function __construct(
        private readonly State $appState,
        private readonly Filesystem $filesystem,
        private readonly Json $json
    ) {
    }

    /** True only in developer mode with the flag file present. */
    public function isEnabled(): bool
    {
        try {
            if ($this->appState->getMode() !== State::MODE_DEVELOPER) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        return $this->varDir()->isExist(self::FLAG);
    }

    /** Dev server origin, e.g. http://localhost:5173. */
    public function origin(): string
    {
        $origin = $this->read()['origin'] ?? self::DEFAULT_ORIGIN;

        return rtrim((string) $origin, '/');
    }

    /** WebSocket origin for the HMR socket (ws://host:port). */
    public function wsOrigin(): string
    {
        return (string) preg_replace('#^http#', 'ws', $this->origin());
    }

    public function enable(?string $origin): void
    {
        $this->varDir()->writeFile(
            self::FLAG,
            $this->json->serialize(['origin' => $origin ? rtrim($origin, '/') : self::DEFAULT_ORIGIN])
        );
    }

    public function disable(): void
    {
        $dir = $this->varDir();
        if ($dir->isExist(self::FLAG)) {
            $dir->delete(self::FLAG);
        }
    }

    /** @return array<string,mixed> */
    private function read(): array
    {
        $dir = $this->varDir();
        if (!$dir->isExist(self::FLAG)) {
            return [];
        }
        try {
            $data = $this->json->unserialize($dir->readFile(self::FLAG));

            return is_array($data) ? $data : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function varDir(): WriteInterface
    {
        return $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
