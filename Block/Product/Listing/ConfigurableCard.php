<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Product\Listing;

use Magento\Swatches\Block\Product\Renderer\Configurable;

/**
 * Per-product configurable data for a grid card.
 *
 * Magento's Listing\Configurable strips variant images from the listing config
 * and reloads them through an AJAX media callback (driven by swatch-renderer.js).
 * NFT does the same, but with its own eval-free callback: getJsonConfig() omits
 * the (large) per-variant images map from the inline island, and the theme's
 * nftConfigurable component fetches it lazily from Controller\Product\Media the
 * first time a swatch is used (see getImagesConfig()). On a typical category page
 * the images map is ~a third of the whole HTML payload, so deferring it is a big
 * transfer win; the callback response is product-tagged and publicly cacheable,
 * so Varnish/FPC serves it without hitting PHP again.
 *
 * unsetData('allow_products') before each build is the same reset Magento's
 * Listing\Configurable performs, so allow_products is recomputed for the current
 * product rather than reused from the previous loop iteration — which is what
 * makes the block correct when reused inside the product loop.
 */
class ConfigurableCard extends Configurable
{
    /**
     * The full parent config (with images), rebuilt for the current product.
     *
     * @return array<string, mixed>
     */
    private function buildConfig(): array
    {
        $this->unsetData('allow_products');

        return json_decode((string) parent::getJsonConfig(), true) ?: [];
    }

    /**
     * Inline island config WITHOUT the variant images map (deferred to the
     * media callback). Keeps productId, so the component knows what to fetch.
     *
     * @inheritDoc
     */
    public function getJsonConfig()
    {
        $config = $this->buildConfig();
        unset($config['images']);

        return json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /**
     * The variant images map alone, for the AJAX media callback. Same shape and
     * (card-sized) URLs the images used to carry inline, so nftConfigurable can
     * merge the response straight into its config.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getImagesConfig(): array
    {
        return $this->buildConfig()['images'] ?? [];
    }
}
