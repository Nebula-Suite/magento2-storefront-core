<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\Renderer\Placeholder;
use Magento\Framework\UrlInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\ViewModel\CartConfig;
use Nebula\NftCore\ViewModel\ShippingEstimator;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * The cart totals' Delivery row (nebula-frontend#593).
 *
 * Core lists no shipping line until a method is chosen, so the cart total reads as if delivery
 * were free. The placeholder fills that gap and must give way to the real shipping line the
 * moment there is one, or the cart shows delivery twice.
 */
final class CartConfigTest extends TestCase
{
    private const CORE_ORDER = ['subtotal', 'discount', 'shipping', 'tax', 'grand_total'];

    /** @var array<string, mixed> */
    private array $config = [];

    /** @var array<int, string> */
    private array $mediaFiles = [];

    protected function setUp(): void
    {
        Phrase::setRenderer(new Placeholder());
        $this->config = ['nebula_nft/cart/delivery_row' => '1'];
    }

    /**
     * @param array<int,string> $codes
     */
    #[DataProvider('deliveryRowCases')]
    public function testTheDeliveryRowStandsInForShippingUntilAMethodIsChosen(
        bool $enabled,
        bool $virtual,
        ?string $method,
        array $codes,
        ?string $expected
    ): void {
        $this->config['nebula_nft/cart/delivery_row'] = $enabled ? '1' : '0';

        $this->assertSame($expected, $this->cartConfig()->deliveryRowBefore($this->quote($virtual, $method), $codes));
    }

    /** @return array<string, array{0:bool, 1:bool, 2:?string, 3:array<int,string>, 4:?string}> */
    public static function deliveryRowCases(): array
    {
        return [
            'no method, shipping slot present' => [true, false, null, self::CORE_ORDER, 'shipping'],
            'no method, no shipping slot' => [true, false, null, ['subtotal', 'discount', 'tax', 'grand_total'], 'tax'],
            'no method, no tax either' => [true, false, null, ['subtotal', 'grand_total'], 'grand_total'],
            'method chosen, shipping line shows instead' => [true, false, 'flatrate_flatrate', self::CORE_ORDER, null],
            'free method chosen still counts as chosen' => [true, false, 'freeshipping_freeshipping', self::CORE_ORDER, null],
            'virtual quote never ships' => [true, true, null, ['subtotal', 'tax', 'grand_total'], null],
            'switched off' => [false, false, null, self::CORE_ORDER, null],
        ];
    }

    public function testTheDefaultTextIsDeliveryCalculatedAtCheckout(): void
    {
        $cartConfig = $this->cartConfig();

        $this->assertSame('Delivery', $cartConfig->deliveryRowLabel());
        $this->assertSame('Calculated at checkout', $cartConfig->deliveryRowValue());
    }

    public function testTheMerchantsOwnWordingWinsAndBlankFallsBackToTheDefault(): void
    {
        $this->config['nebula_nft/cart/delivery_row_label'] = ' Shipping ';
        $this->config['nebula_nft/cart/delivery_row_value'] = '   ';
        $cartConfig = $this->cartConfig();

        $this->assertSame('Shipping', $cartConfig->deliveryRowLabel());
        $this->assertSame('Calculated at checkout', $cartConfig->deliveryRowValue());
    }

    public function testEveryCartPathIsStoreScopedDeclaredInTheAdminAndDefaulted(): void
    {
        $scopes = [];
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            function (string $path, string $scope) use (&$scopes): bool {
                $scopes[$path] = $scope;

                return true;
            }
        );
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope) use (&$scopes): string {
                $scopes[$path] = $scope;

                return '';
            }
        );
        $cartConfig = new CartConfig($scopeConfig, $this->estimator(), $this->urlBuilder(), $this->filesystem());
        $cartConfig->showsDeliveryRow($this->quote(false, null));
        $cartConfig->deliveryRowLabel();
        $cartConfig->deliveryRowValue();
        $cartConfig->eyebrow();
        $cartConfig->hasEmptyBlock();
        $cartConfig->emptyButtonUrl();
        $cartConfig->emptyImageUrl();

        $this->assertSame([
            'nebula_nft/cart/delivery_row' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/delivery_row_label' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/delivery_row_value' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/eyebrow' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/empty_title' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/empty_message' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/empty_button_label' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/empty_button_url' => ScopeInterface::SCOPE_STORE,
            'nebula_nft/cart/empty_image' => ScopeInterface::SCOPE_STORE,
        ], $scopes);

        $system = new \SimpleXMLElement(file_get_contents(__DIR__ . '/../../etc/adminhtml/system.xml') ?: '');
        $config = new \SimpleXMLElement(file_get_contents(__DIR__ . '/../../etc/config.xml') ?: '');
        foreach (array_keys($scopes) as $path) {
            [, $group, $field] = explode('/', $path);
            $this->assertCount(
                1,
                $system->xpath(sprintf('//section[@id="nebula_nft"]/group[@id="%s"]/field[@id="%s"]', $group, $field)),
                sprintf('%s is not offered as a field in system.xml', $path)
            );
            $this->assertCount(
                1,
                $config->xpath(sprintf('/config/default/nebula_nft/%s/%s', $group, $field)),
                sprintf('%s has no default in config.xml', $path)
            );
        }

        $this->assertSame('0', (string) $config->xpath('/config/default/nebula_nft/cart/delivery_row')[0]);
    }

    public function testNothingSetRendersNoEyebrowAndKeepsTheStockEmptyCart(): void
    {
        $cartConfig = $this->cartConfig();

        $this->assertSame('', $cartConfig->eyebrow());
        $this->assertFalse($cartConfig->hasEmptyBlock());
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('emptyBlockCases')]
    public function testAnyOfTitleMessageOrButtonTextTurnsTheEmptyBlockOn(array $values, bool $expected): void
    {
        $this->config = $values + $this->config;

        $this->assertSame($expected, $this->cartConfig()->hasEmptyBlock());
    }

    /** @return array<string, array{0:array<string, string>, 1:bool}> */
    public static function emptyBlockCases(): array
    {
        return [
            'title' => [['nebula_nft/cart/empty_title' => 'Your bag is empty'], true],
            'message' => [['nebula_nft/cart/empty_message' => 'Find something you love.'], true],
            'button text' => [['nebula_nft/cart/empty_button_label' => 'Shop now'], true],
            'only a link' => [['nebula_nft/cart/empty_button_url' => 'sale.html'], false],
            'blank' => [['nebula_nft/cart/empty_title' => '  '], false],
        ];
    }

    #[DataProvider('imageCases')]
    public function testTheImageResolvesFromTheUploadFolderOrTheMediaRootAndSkipsMissingFiles(?string $value, string $expected): void
    {
        $this->config['nebula_nft/cart/empty_image'] = $value;
        $this->mediaFiles = ['nebula/cart/stores/1/bag.webp', 'import/seed/sample/ritual.webp'];

        $this->assertSame($expected, $this->cartConfig()->emptyImageUrl());
    }

    /** @return array<string, array{0:?string, 1:string}> */
    public static function imageCases(): array
    {
        return [
            'unset' => [null, ''],
            'upload' => ['stores/1/bag.webp', 'https://shop.test/media/nebula/cart/stores/1/bag.webp'],
            'seeded media path' => ['import/seed/sample/ritual.webp', 'https://shop.test/media/import/seed/sample/ritual.webp'],
            'missing file' => ['gone.webp', ''],
            'traversal' => ['../app/etc/env.php', ''],
        ];
    }

    #[DataProvider('buttonUrlCases')]
    public function testTheButtonLinkResolvesPathsOnTheStoreAndKeepsFullUrls(?string $value, string $expected): void
    {
        $this->config['nebula_nft/cart/empty_button_url'] = $value;

        $this->assertSame($expected, $this->cartConfig()->emptyButtonUrl());
    }

    /** @return array<string, array{0:?string, 1:string}> */
    public static function buttonUrlCases(): array
    {
        return [
            'unset' => [null, 'https://shop.test/'],
            'path' => ['sale.html', 'https://shop.test/sale.html'],
            'leading slash' => ['/skincare.html', 'https://shop.test/skincare.html'],
            'full url' => ['https://example.com/x', 'https://example.com/x'],
        ];
    }

    private function urlBuilder(): UrlInterface
    {
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getBaseUrl')->willReturnCallback(
            fn (array $params = []): string => isset($params['_type']) ? 'https://shop.test/media/' : 'https://shop.test/'
        );
        $urlBuilder->method('getUrl')->willReturnCallback(
            fn (string $route, array $params): string => 'https://shop.test/' . $params['_direct']
        );

        return $urlBuilder;
    }

    private function cartConfig(): CartConfig
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            fn (string $path): bool => (bool) ($this->config[$path] ?? false)
        );
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path): mixed => $this->config[$path] ?? null
        );

        return new CartConfig($scopeConfig, $this->estimator(), $this->urlBuilder(), $this->filesystem());
    }

    private function filesystem(): Filesystem
    {
        $media = $this->createStub(ReadInterface::class);
        $media->method('isFile')->willReturnCallback(fn (string $path): bool => in_array($path, $this->mediaFiles, true));
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($media);

        return $filesystem;
    }

    private function estimator(): ShippingEstimator
    {
        return new ShippingEstimator(
            $this->createStub(CountryCollectionFactory::class),
            $this->createStub(DirectoryHelper::class)
        );
    }

    private function quote(bool $virtual, ?string $method): Quote
    {
        $address = (new \ReflectionClass(Address::class))->newInstanceWithoutConstructor();
        $address->setData(['shipping_method' => $method]);
        $quote = $this->createStub(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('isVirtual')->willReturn($virtual);

        return $quote;
    }
}
