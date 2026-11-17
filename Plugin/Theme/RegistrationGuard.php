<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Theme;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\ResourceModel\Theme as ThemeResource;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;
use Magento\Theme\Model\Theme;
use Magento\Theme\Model\Theme\Registration;
use Psr\Log\LoggerInterface;

/**
 * Replaces Magento's physical theme check so a Nebula theme is never demoted to virtual, and a theme
 * demoted earlier is promoted back once its files are present again.
 *
 * Core demotes any physical theme it cannot find on disk and never reverses that. A demoted theme
 * without a physical ancestor takes the whole storefront down with "Unable to find a physical
 * ancestor", and because theme rows are cached without tags the outage only shows after the next
 * cache flush (nebula-frontend#1380).
 */
class RegistrationGuard
{
    /** @var list<string> */
    public const GUARDED_PREFIXES = ['Nebula/'];

    private const CACHE_BY_ID = 'theme-by-id-';

    private const CACHE_BY_PATH = 'theme';

    public function __construct(
        private readonly CollectionFactory $themeCollectionFactory,
        private readonly ThemeResource $themeResource,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Demotes missing non Nebula themes as core does, keeps missing Nebula themes physical, and
     * promotes every demoted theme whose files are back.
     *
     * `$proceed` is not called: the core loop is three lines and calling it would demote the guarded
     * themes before this plugin could keep them.
     *
     * @param Registration $subject
     * @param callable $proceed
     * @return Registration
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundCheckPhysicalThemes(Registration $subject, callable $proceed): Registration
    {
        /** @var Theme $theme */
        foreach ($this->themeCollectionFactory->create() as $theme) {
            $type = (int) $theme->getData('type');
            $fullPath = (string) $theme->getFullPath();

            if ($type === ThemeInterface::TYPE_PHYSICAL && !$this->isOnDisk($fullPath)) {
                if ($this->isGuarded($theme)) {
                    $this->logger->warning(sprintf(
                        'Nebula theme "%s" (id %d) has no files on disk; kept physical instead of demoting it to virtual.',
                        $fullPath,
                        (int) $theme->getId()
                    ));
                    continue;
                }
                $this->saveType($theme, ThemeInterface::TYPE_VIRTUAL);
                continue;
            }

            if ($type === ThemeInterface::TYPE_VIRTUAL && $fullPath !== '' && $this->isOnDisk($fullPath)) {
                $this->logger->info(sprintf(
                    'Theme "%s" (id %d) was virtual with its files present; restored to physical.',
                    $fullPath,
                    (int) $theme->getId()
                ));
                $this->saveType($theme, ThemeInterface::TYPE_PHYSICAL);
            }
        }

        return $subject;
    }

    /**
     * Whether a theme belongs to the Nebula stack and must never be demoted.
     *
     * @param Theme $theme
     * @return bool
     */
    public function isGuarded(Theme $theme): bool
    {
        $themePath = (string) $theme->getThemePath();
        foreach (self::GUARDED_PREFIXES as $prefix) {
            if (str_starts_with($themePath, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $fullPath
     * @return bool
     */
    private function isOnDisk(string $fullPath): bool
    {
        return $fullPath !== ''
            && $this->componentRegistrar->getPath(ComponentRegistrar::THEME, $fullPath) !== null;
    }

    /**
     * Saves the new type and drops both cached copies of the row (by id and by full path, as
     * `ThemeProvider` stores them), which no cache type tag would ever clean.
     *
     * @param Theme $theme
     * @param int $type
     * @return void
     */
    private function saveType(Theme $theme, int $type): void
    {
        $theme->setData('type', $type);
        $this->themeResource->save($theme);
        $this->cache->remove(self::CACHE_BY_ID . $theme->getId());
        $fullPath = (string) $theme->getFullPath();
        if ($fullPath !== '') {
            $this->cache->remove(self::CACHE_BY_PATH . $fullPath);
        }
    }
}
