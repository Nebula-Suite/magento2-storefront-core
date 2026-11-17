<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Downloadable\Block\Catalog\Product\Links;
use Magento\Downloadable\Model\Link;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Nebula\NftCore\Model\QtyLeft;
use Nebula\NftCore\ViewModel\BundleData;
use Nebula\NftCore\ViewModel\DownloadableData;
use Nebula\NftCore\ViewModel\ProductImage;
use PHPUnit\Framework\TestCase;

/**
 * The downloadable link picker's cards: what each link card says about price and its sample.
 *
 * The price comes from the links block's own jsonConfig, the same number the running total adds,
 * so the card and the total cannot disagree. Links sold together are all in the product price, so
 * every card says "Included" whatever price the link row carries.
 */
class DownloadableCardsTest extends TestCase
{
    public function testSeparateLinksShowWhatTheyAddAndWhichAreChecked(): void
    {
        $cards = $this->viewModel()->cards($this->linksBlock(true, [
            $this->link(3, 'Chapter One', sampleUrl: 'https://example.com/one.pdf'),
            $this->link(4, 'Bonus track'),
        ], checked: [4]));

        $this->assertSame([3, 4], array_column($cards, 'id'));
        $this->assertSame(['Chapter One', 'Bonus track'], array_column($cards, 'title'));
        $this->assertSame(['+ $4.50', 'Included'], array_column($cards, 'price'));
        $this->assertSame(['CO', 'BT'], array_column($cards, 'initials'));
        $this->assertSame([false, true], array_column($cards, 'checked'));
        $this->assertSame(['/sample/3', ''], array_column($cards, 'sampleUrl'));
    }

    public function testALinkThatCostsNothingExtraStartsTicked(): void
    {
        $cards = $this->viewModel()->cards($this->linksBlock(true, [
            $this->link(3, 'Chapter One'),
            $this->link(4, 'Bonus track'),
        ]));

        $this->assertSame([false, true], array_column($cards, 'checked'));
    }

    public function testEditingACartItemKeepsTheCustomersOwnChoice(): void
    {
        $cards = $this->viewModel()->cards($this->linksBlock(true, [
            $this->link(3, 'Chapter One'),
            $this->link(4, 'Bonus track'),
        ], checked: [3], preconfigured: [3]));

        $this->assertSame([true, false], array_column($cards, 'checked'), 'The customer left the free link out.');
    }

    public function testLinksSoldTogetherTickNothing(): void
    {
        $cards = $this->viewModel()->cards($this->linksBlock(false, [$this->link(4, 'Bonus track')]));

        $this->assertSame([false], array_column($cards, 'checked'));
    }

    public function testAFileLinkNamesItsFileTypeAndAUrlLinkSaysSo(): void
    {
        $cards = $this->viewModel()->cards($this->linksBlock(true, [
            $this->link(3, 'Chapter One', linkFile: '/c/h/chapter-one.PDF'),
            $this->link(4, 'Bonus track', linkUrl: 'https://example.com/bonus.zip'),
            $this->link(5, 'Odd', linkFile: '/o/d/odd'),
        ]));

        $this->assertSame(['PDF', 'URL', ''], array_column($cards, 'fileType'));
    }

    public function testLinksSoldTogetherAreAllIncluded(): void
    {
        $cards = $this->viewModel()->cards($this->linksBlock(false, [$this->link(3, 'Chapter One')]));

        $this->assertSame(['Included'], array_column($cards, 'price'));
    }

    public function testAnUploadedSampleFileCountsAsASample(): void
    {
        $cards = $this->viewModel()->cards($this->linksBlock(true, [$this->link(3, 'One', sampleFile: '/o/n/one.pdf')]));

        $this->assertSame('/sample/3', $cards[0]['sampleUrl']);
    }

    private function viewModel(): DownloadableData
    {
        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(
            static fn (float $amount): string => '$' . number_format($amount, 2, '.', '')
        );
        $bundleData = new BundleData(
            $this->createStub(ProductImage::class),
            $this->createStub(StockRegistryInterface::class),
            $this->createStub(ScopeConfigInterface::class),
            $currency,
            $this->createStub(QtyLeft::class)
        );

        return new DownloadableData($this->createStub(FormatInterface::class), $bundleData);
    }

    /**
     * @param list<Link> $links
     * @param list<int> $checked
     * @param list<int>|null $preconfigured the links a cart item being edited carries
     */
    private function linksBlock(bool $separate, array $links, array $checked = [], ?array $preconfigured = null): Links
    {
        $product = $this->createStub(Product::class);
        $product->method('getPreconfiguredValues')->willReturn(
            new \Magento\Framework\DataObject($preconfigured === null ? [] : ['links' => $preconfigured])
        );
        $block = $this->createStub(Links::class);
        $block->method('getProduct')->willReturn($product);
        $block->method('getLinksPurchasedSeparately')->willReturn($separate);
        $block->method('getLinks')->willReturn($links);
        $block->method('getJsonConfig')->willReturn((string) json_encode(['links' => [
            3 => ['finalPrice' => 4.5],
            4 => ['finalPrice' => 0],
        ]]));
        $block->method('getIsLinkChecked')->willReturnCallback(
            static fn (Link $link): bool => in_array((int) $link->getId(), $checked, true)
        );
        $block->method('getLinkSampleUrl')->willReturnCallback(
            static fn (Link $link): string => '/sample/' . $link->getId()
        );

        return $block;
    }

    private function link(
        int $id,
        string $title,
        string $sampleUrl = '',
        string $sampleFile = '',
        string $linkFile = '',
        string $linkUrl = ''
    ): Link {
        $link = (new \ReflectionClass(Link::class))->newInstanceWithoutConstructor();
        $link->setData([
            'link_id' => $id,
            'title' => $title,
            'sample_url' => $sampleUrl,
            'sample_file' => $sampleFile,
            'link_type' => $linkUrl !== '' ? 'url' : 'file',
            'link_file' => $linkFile,
            'link_url' => $linkUrl,
        ]);
        $link->setId($id);

        return $link;
    }
}
