<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Customer\Block\Widget\Company;
use Magento\Customer\Block\Widget\Fax;
use Magento\Customer\Block\Widget\Name;
use Magento\Customer\Block\Widget\Telephone;
use PHPUnit\Framework\TestCase;

/**
 * The account address form follows the address attribute configuration.
 *
 * `customer/address/*_show` (hidden, optional, required) decides whether company, telephone, fax,
 * prefix, middlename and suffix appear and whether they are required; the VAT field follows
 * `customer/create_account/vat_frontend_visibility`. Core reads that through its address widgets and
 * the address view model, and so does the template. The whole template renders here against stubs
 * of those, so a field that ignores its configuration fails here: with company required and no
 * company input, every save in My Account was refused server side.
 */
final class AddressFormAttributesTest extends TestCase
{
    private const TEMPLATE = __DIR__
        . '/../../../magento2-theme-frontend-nft/Magento_Customer/templates/address/edit.phtml';

    public function testRequiredAttributesRenderAsRequiredFields(): void
    {
        $html = $this->render([
            'company' => 'req', 'telephone' => 'req', 'fax' => 'req',
            'prefix' => 'req', 'middlename' => 'req', 'suffix' => 'req', 'vat_id' => 'req',
        ]);

        foreach (['company', 'telephone', 'fax', 'prefix', 'middlename', 'suffix', 'vat_id'] as $code) {
            $this->assertStringContainsString('<field name="' . $code . '" required="1"', $html, $code);
        }
    }

    public function testOptionalAttributesRenderAsOptionalFields(): void
    {
        $html = $this->render([
            'company' => 'opt', 'telephone' => 'opt', 'fax' => 'opt',
            'prefix' => 'opt', 'middlename' => 'opt', 'suffix' => 'opt', 'vat_id' => 'opt',
        ]);

        foreach (['company', 'telephone', 'fax', 'prefix', 'middlename', 'suffix', 'vat_id'] as $code) {
            $this->assertStringContainsString('<field name="' . $code . '" required="0"', $html, $code);
        }
    }

    public function testHiddenAttributesAreNotRendered(): void
    {
        $html = $this->render([]);

        foreach (['company', 'telephone', 'fax', 'prefix', 'middlename', 'suffix', 'vat_id'] as $code) {
            $this->assertStringNotContainsString('name="' . $code . '"', $html, $code);
        }
        $this->assertStringContainsString('<field name="firstname" required="1"', $html);
        $this->assertStringContainsString('<field name="lastname" required="1"', $html);
    }

    public function testPrefixWithConfiguredOptionsIsASelectKeepingTheSavedValue(): void
    {
        $html = $this->render(['prefix' => 'req'], ['Mr.' => 'Mr.', 'Ms.' => 'Ms.'], ['prefix' => 'Ms.']);

        $this->assertMatchesRegularExpression('/<select name="prefix" id="prefix" required\b/', $html);
        $this->assertMatchesRegularExpression('/<option value="Ms\." selected>/', $html);
        $this->assertStringNotContainsString('<field name="prefix"', $html);
    }

    public function testSavedValuesArePrefilled(): void
    {
        $html = $this->render(['company' => 'opt', 'vat_id' => 'opt'], [], [
            'company' => 'Analytical Engines Ltd',
            'vat_id' => 'GB123',
        ]);

        $this->assertStringContainsString('<field name="company" required="0" value="Analytical Engines Ltd"', $html);
        $this->assertStringContainsString('<field name="vat_id" required="0" value="GB123"', $html);
    }

    /**
     * Renders the template with every attribute configured as given; absent means hidden.
     *
     * @param array<string, string> $show attribute code => 'opt' or 'req'
     * @param array<string, string> $prefixOptions configured prefix options, empty for a text input
     * @param array<string, string> $values saved address values by attribute code
     * @return string the rendered form
     */
    private function render(array $show, array $prefixOptions = [], array $values = []): string
    {
        $visible = static fn(string $code): bool => isset($show[$code]);
        $required = static fn(string $code): bool => ($show[$code] ?? '') === 'req';

        $name = $this->createStub(Name::class);
        $name->method('setData')->willReturnSelf();
        $name->method('showPrefix')->willReturn($visible('prefix'));
        $name->method('isPrefixRequired')->willReturn($required('prefix'));
        $name->method('getPrefixOptions')->willReturn($prefixOptions ?: false);
        $name->method('showMiddlename')->willReturn($visible('middlename'));
        $name->method('isMiddlenameRequired')->willReturn($required('middlename'));
        $name->method('showSuffix')->willReturn($visible('suffix'));
        $name->method('isSuffixRequired')->willReturn($required('suffix'));
        $name->method('getSuffixOptions')->willReturn(false);
        $name->method('getStoreLabel')->willReturnArgument(0);

        $widgets = [Name::class => $name];
        foreach ([Company::class => 'company', Telephone::class => 'telephone', Fax::class => 'fax'] as $class => $code) {
            $widget = $this->createStub($class);
            $widget->method('isEnabled')->willReturn($visible($code));
            $widget->method('isRequired')->willReturn($required($code));
            $widget->method('getStoreLabel')->willReturnArgument(0);
            $widgets[$class] = $widget;
        }

        $partial = new class {
            /**
             * @param array<string, mixed> $data
             */
            public function render(string $template, array $data): string
            {
                if (!str_contains($template, 'form-field')) {
                    return '';
                }

                return sprintf(
                    '<field name="%s" required="%d" value="%s">',
                    $data['name'],
                    (int) ($data['required'] ?? false),
                    (string) ($data['value'] ?? '')
                );
            }
        };
        $assets = new class {
            public function moduleScript(string $path): string
            {
                return '';
            }
        };
        $layout = new class ($widgets, $partial, $assets) {
            /**
             * @param array<string, object> $widgets
             */
            public function __construct(
                private readonly array $widgets,
                private readonly object $partial,
                private readonly object $assets
            ) {
            }

            public function createBlock(string $class): object
            {
                return $this->widgets[$class]
                    ?? (str_ends_with($class, 'Partial') ? $this->partial : $this->assets);
            }

            public function getBlock(string $name): bool
            {
                return true;
            }
        };

        $addressConfig = new class ($visible('vat_id'), $required('vat_id')) {
            public function __construct(private readonly bool $vatVisible, private readonly bool $vatRequired)
            {
            }

            /**
             * @return string[]
             */
            public function dataGetCountriesWithOptionalZip(bool $asJson): array
            {
                return [];
            }

            public function addressGetStreetLines(): int
            {
                return 2;
            }

            public function addressIsVatAttributeVisible(): bool
            {
                return $this->vatVisible;
            }

            public function addressGetAttributeValidationClass(string $code): string
            {
                return $this->vatRequired ? 'required-entry' : '';
            }
        };

        $address = new class ($values) {
            /**
             * @param array<string, string> $values
             */
            public function __construct(private readonly array $values)
            {
            }

            /**
             * @param mixed[] $args
             */
            public function __call(string $method, array $args): ?string
            {
                $code = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', substr($method, 3)));

                return $this->values[$code] ?? null;
            }
        };

        $block = new class ($layout, $address, $addressConfig) {
            public function __construct(
                private readonly object $layout,
                private readonly object $address,
                private readonly object $addressConfig
            ) {
            }

            public function getLayout(): object
            {
                return $this->layout;
            }

            public function getAddress(): object
            {
                return $this->address;
            }

            public function getData(string $key): ?object
            {
                return $key === 'address_config' ? $this->addressConfig : null;
            }

            public function getAttributeData(): object
            {
                return new class {
                    public function getFrontendLabel(string $code): string
                    {
                        return $code;
                    }
                };
            }

            public function getRegionProvider(): null
            {
                return null;
            }

            public function getCountryCollection(): object
            {
                return new class {
                    /**
                     * @return array<int, array{value: string, label: string}>
                     */
                    public function toOptionArray(bool $empty): array
                    {
                        return [['value' => 'NL', 'label' => 'Netherlands']];
                    }
                };
            }

            /**
             * @param mixed[] $args
             */
            public function __call(string $method, array $args): string
            {
                return '';
            }
        };
        $escaper = new class {
            public function escapeHtml(mixed $value): string
            {
                return htmlspecialchars((string) $value, ENT_QUOTES);
            }

            public function escapeHtmlAttr(mixed $value): string
            {
                return htmlspecialchars((string) $value, ENT_QUOTES);
            }

            public function escapeUrl(mixed $value): string
            {
                return (string) $value;
            }
        };

        $run = static function (object $block, object $escaper): string {
            ob_start();
            include self::TEMPLATE;

            return (string) ob_get_clean();
        };

        return $run($block, $escaper);
    }
}
