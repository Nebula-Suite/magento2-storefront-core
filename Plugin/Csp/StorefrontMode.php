<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Csp;

use Magento\Csp\Api\Data\ModeConfiguredInterface;
use Magento\Csp\Api\ModeConfigManagerInterface;
use Magento\Csp\Model\Mode\Data\ModeConfigured;
use Magento\Framework\App\ResourceConnection;
use Nebula\NftCore\Model\ActiveTheme;

/**
 * Keeps NFT's enforce mode on NFT's own store views.
 *
 * `etc/config.xml` ships `csp/mode/storefront/report_only 0`, where Magento's own default is 1.
 * Enforcing is right for NFT and was verified across the storefront on 2026-07-12, but a
 * `<default>` block reaches every store view in the installation. A view on another theme would get
 * its policy enforced rather than reported for the first time because a module was installed, and
 * the first thing to break is a third-party extension loading a script from a host nobody
 * whitelisted, since Magento ships report-only precisely so that stays a console line.
 *
 * So: on a storefront that is not NFT's, and only when the merchant has expressed no opinion, this
 * hands back report-only. Both halves of that matter.
 *
 * **A merchant's opinion wins in both directions.** A stored value at any scope, however it was
 * set, means somebody chose. Then this plugin steps back, whichever way they chose and whichever
 * theme the view runs. `ScopeConfigInterface` cannot answer this: it merges `config.xml` defaults
 * with stored rows and returns one value, so at that call site NFT's own shipped default reads
 * exactly like a merchant's decision. That is the same trap the variant engine hit in 2026-07, and
 * the answer is the same: ask a question `config.xml` cannot fake. Here that is whether a row
 * exists.
 *
 * Registered frontend-only, so the admin policy never reaches this.
 */
class StorefrontMode
{
    private const XML_PATH_REPORT_ONLY = 'csp/mode/storefront/report_only';

    private ?bool $merchantHasChosen = null;

    public function __construct(
        private readonly ActiveTheme $activeTheme,
        private readonly ResourceConnection $resource,
    ) {
    }

    /**
     * @param ModeConfigManagerInterface $subject
     * @param ModeConfiguredInterface $result
     * @return ModeConfiguredInterface
     */
    public function afterGetConfigured(
        ModeConfigManagerInterface $subject,
        ModeConfiguredInterface $result
    ): ModeConfiguredInterface {
        // `!== false` rather than a truthiness test: a request whose theme cannot be determined
        // keeps whatever mode was configured. Downgrading on "unknown" put every full-page-cache
        // hit into report-only, which is where most page views are.
        if ($result->isReportOnly() || $this->activeTheme->isNft() !== false || $this->merchantHasChosen()) {
            return $result;
        }

        // Constructed rather than taken from ModeConfiguredFactory: Magento_Csp binds no
        // preference for this DTO, and the generated factory is not resolvable from a unit test,
        // which would leave the one branch that matters here unasserted.
        return new ModeConfigured(true, $result->getReportUri());
    }

    /**
     * Whether `core_config_data` holds a storefront CSP mode row, at any scope.
     */
    private function merchantHasChosen(): bool
    {
        if ($this->merchantHasChosen !== null) {
            return $this->merchantHasChosen;
        }

        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('core_config_data'), 'config_id')
            ->where('path = ?', self::XML_PATH_REPORT_ONLY)
            ->limit(1);

        // fetchOne() is declared as returning string and returns false when there is no row, so
        // the cast rather than a comparison against either spelling.
        return $this->merchantHasChosen = (bool) $connection->fetchOne($select);
    }
}
