<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Font;

use Fylgja\FontsProvider\ConfigException;
use Fylgja\FontsProvider\DownloadStatus;
use Fylgja\FontsProvider\FontsProvider;
use Fylgja\FontsProvider\Options;
use Fylgja\FontsProvider\Render\Preload;
use Fylgja\FontsProvider\Result;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\Model\Skin\FontsProviderFactory;

/**
 * Downloads the fonts of the Appearance font fields into pub/media/nebula/fonts and stores the
 * resulting CSS and preloads per scope, so a page renders them with no request to a font host.
 */
class FontGenerator
{
    public const XML_GENERATED = 'nebula_nft/fonts/generated';

    public const MEDIA_DIR = 'nebula/fonts';

    public function __construct(
        private readonly FontSettings $settings,
        private readonly FontsProviderFactory $providerFactory,
        private readonly Filesystem $filesystem,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WriterInterface $configWriter,
        private readonly Json $json
    ) {
    }

    /**
     * Validate families without any request.
     *
     * @param array<string,array<string,mixed>> $families by role, from FontSettings::families()
     * @return list<string> one message per problem, prefixed with the role's label
     */
    public function errors(array $families): array
    {
        if ($families === []) {
            return [];
        }

        return $this->label(array_keys($families), $this->provider()->normalize(array_values($families))->errors);
    }

    /**
     * Generate and store the fonts of one scope. A run that skipped a family or failed a download
     * keeps the stored result, so a font host that is down never removes a working font. Other
     * warnings, such as a fallback face that could not be measured, still store the fonts.
     *
     * @param string $scopeType 'default', 'websites' or 'stores'
     * @param int $scopeId
     * @return array{saved: bool, warnings: list<string>} warnings prefixed with the role's label
     *         where the library names one
     * @throws ConfigException when the stored fields are invalid
     */
    public function generate(string $scopeType, int $scopeId): array
    {
        $families = $this->settings->families($scopeType, $scopeId);
        if ($families === []) {
            $this->clear($scopeType, $scopeId);

            return ['saved' => true, 'warnings' => []];
        }

        $result = $this->provider()->generate(
            array_values($families),
            new Options(urlBase: $this->urlBase($scopeType, $scopeId))
        );
        $warnings = $this->label(array_keys($families), $result->warnings);
        if (!$this->complete(count($families), $result)) {
            return ['saved' => false, 'warnings' => $warnings];
        }

        $this->configWriter->save(self::XML_GENERATED, $this->json->serialize([
            'css' => $result->fontFaceCss(),
            'variables' => $result->variables(),
            'preloads' => array_map(static fn (Preload $preload): string => $preload->url, $result->preloads()),
        ]), $scopeType, $scopeId);

        return ['saved' => true, 'warnings' => $warnings];
    }

    /**
     * Whether every family resolved with faces and every file is on disk.
     *
     * @param int $expected
     * @param Result $result
     * @return bool
     */
    private function complete(int $expected, Result $result): bool
    {
        if (count($result->families) < $expected) {
            return false;
        }
        foreach ($result->families as $family) {
            if ($family->faces === []) {
                return false;
            }
        }
        foreach ($result->downloads as $download) {
            if ($download->status === DownloadStatus::Failed) {
                return false;
            }
        }

        return true;
    }

    /**
     * Remove the stored fonts of a scope, so it inherits its parent's again.
     *
     * @param string $scopeType
     * @param int $scopeId
     */
    public function clear(string $scopeType, int $scopeId): void
    {
        $this->configWriter->delete(self::XML_GENERATED, $scopeType, $scopeId);
    }

    /**
     * The stored fonts of the current store.
     *
     * @return array{css: string, variables: array<string,string>, preloads: list<string>}
     */
    public function stored(): array
    {
        $empty = ['css' => '', 'variables' => [], 'preloads' => []];
        $raw = (string) $this->scopeConfig->getValue(self::XML_GENERATED, ScopeInterface::SCOPE_STORE);
        if ($raw === '') {
            return $empty;
        }
        try {
            $data = $this->json->unserialize($raw);
        } catch (\InvalidArgumentException) {
            return $empty;
        }

        return is_array($data) ? array_replace($empty, array_intersect_key($data, $empty)) : $empty;
    }

    private function provider(): FontsProvider
    {
        return $this->providerFactory->create(
            $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->getAbsolutePath(self::MEDIA_DIR)
        );
    }

    /**
     * The media path of the fonts folder as a page of the scope sees it. Only the path, so every
     * store domain serves the files from its own origin and the CSP needs no font host.
     */
    private function urlBase(string $scopeType, int $scopeId): string
    {
        $store = match ($scopeType) {
            ScopeInterface::SCOPE_STORES => $this->storeManager->getStore($scopeId),
            ScopeInterface::SCOPE_WEBSITES => $this->storeManager->getStore((int) $this->storeManager
                ->getGroup((string) $this->storeManager->getWebsite($scopeId)->getDefaultGroupId())->getDefaultStoreId()),
            default => $this->storeManager->getDefaultStoreView(),
        };
        $mediaUrl = $store === null ? '/media/' : (string) $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

        return rtrim((string) parse_url($mediaUrl, PHP_URL_PATH), '/') . '/' . self::MEDIA_DIR;
    }

    /**
     * Replace the library's `fonts[i]` with the label of the role at index i.
     *
     * @param list<string> $roles
     * @param list<string> $messages
     * @return list<string>
     */
    private function label(array $roles, array $messages): array
    {
        return array_map(static fn (string $message): string => (string) preg_replace_callback(
            '/fonts\[(\d+)\]/',
            static fn (array $m): string => (string) __(FontSettings::ROLES[$roles[(int) $m[1]]] ?? $m[0]),
            $message
        ), $messages);
    }
}
