<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The product page form's target and button label, per page that renders it.
 *
 * The product page, editing a cart line and editing a wishlist item share one template, which picks
 * the form action and the submit label in a single block. That block runs here as the template has
 * it, against a stub request, so a rename that leaves the button reading a variable nobody sets
 * (it then prints "Add to Cart" while editing a cart line) fails here rather than on a shop.
 */
final class ProductFormSubmitTest extends TestCase
{
    private const TEMPLATE = __DIR__
        . '/../../../magento2-theme-frontend-nft/Magento_Catalog/templates/product/view.phtml';

    /**
     * @return array<string, array{0: string, 1: int, 2: string, 3: string}>
     */
    public static function pageProvider(): array
    {
        return [
            'product page' => ['catalog_product_view', 0, 'add-to-cart', 'Add to Cart'],
            'editing a cart line' => ['checkout_cart_configure', 5, 'checkout/cart/updateItemOptions/5', 'Update Cart'],
            'editing a wishlist item' => [
                'wishlist_index_configure',
                7,
                'wishlist/index/updateItemOptions/7',
                'Update Wish List',
            ],
        ];
    }

    #[DataProvider('pageProvider')]
    public function testTheFormPostsToAndSaysWhatThePageIsFor(
        string $action,
        int $itemId,
        string $expectedAction,
        string $expectedLabel
    ): void {
        [$formAction, $label] = $this->runDecision($action, $itemId);

        $this->assertSame($expectedAction, $formAction);
        $this->assertSame($expectedLabel, $label);
    }

    public function testTheSubmitButtonPrintsTheDecidedLabel(): void
    {
        $source = (string) file_get_contents(self::TEMPLATE);

        $this->assertMatchesRegularExpression(
            "/partials\/button\.phtml', \[[^\]]*'label' => \\\$submitLabel\b/",
            $source
        );
    }

    /**
     * Runs the template's own wishlist check and form decision block with a stub block.
     *
     * @param string $action the request's full action name
     * @param int $itemId the request's id param
     * @return array{0: string, 1: string} form action and submit label
     */
    private function runDecision(string $action, int $itemId): array
    {
        $source = (string) file_get_contents(self::TEMPLATE);
        $this->assertSame(1, preg_match('/^\$isWishlistConfigure = [^;]+;$/m', $source, $wishlist));
        $this->assertSame(1, preg_match('/^\s*(\$isConfigureMode = .*?)\?>/ms', $source, $decision));

        $file = tempnam(sys_get_temp_dir(), 'nft-form') . '.php';
        file_put_contents($file, "<?php\n" . $wishlist[0] . "\n" . $decision[1]);

        $request = new class ($action, $itemId) {
            public function __construct(private readonly string $action, private readonly int $id)
            {
            }

            public function getFullActionName(): string
            {
                return $this->action;
            }

            public function getParam(string $name): ?int
            {
                return $name === 'id' && $this->id ? $this->id : null;
            }
        };
        $block = new class ($request) {
            public function __construct(private readonly object $request)
            {
            }

            public function getRequest(): object
            {
                return $this->request;
            }

            /**
             * @param array<string, int> $params
             */
            public function getUrl(string $route, array $params = []): string
            {
                return $route . '/' . ($params['id'] ?? '');
            }

            public function getAddToCartUrl(mixed $product): string
            {
                return 'add-to-cart';
            }
        };

        try {
            $run = static function (object $block, mixed $product) use ($file): array {
                include $file;

                return [$formAction ?? null, isset($submitLabel) ? (string) $submitLabel : null];
            };

            return $run($block, null);
        } finally {
            unlink($file);
        }
    }
}
