<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface as LocaleResolver;
use Magento\Framework\Session\Config\ConfigInterface as SessionConfig;
use Magento\Framework\Validator\Ip as IpValidator;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\ViewModel\CatalogConfig;
use Nebula\NftCore\ViewModel\Cookie;
use Nebula\NftCore\ViewModel\Locale;
use Nebula\NftCore\ViewModel\StoreConfig;

/**
 * The four view models that read configuration and hand it to the page.
 *
 * Each is a handful of lines, and each has the same failure mode: **it reads, so it cannot fail
 * loudly.** A config path with a typo resolves to null, a value read at default scope instead of
 * store scope returns the value the other store view was configured with, and a template renders
 * either one without complaint. There is no exception, no log line, and no visual difference
 * between "the merchant turned this off" and "we asked the wrong question".
 *
 * So what is asserted here is mostly the ARGUMENTS, not the return values. Every one of these
 * reads store scope, and the paths under `nebula_nft/catalog/*` are the contract with
 * `system.xml` — rename a field there and nothing in this repository says so.
 *
 * `Cookie` is the one with real logic, and it earns it: Magento dot-prefixes a cookie domain so
 * subdomains share the session, but a dot-prefixed IP address is not a valid domain and a browser
 * silently drops the cookie. The client-side writer feeds off these values, so the rule has to
 * hold on this side too.
 */
final class StorefrontConfigReadersTest extends TestCase
{
    // ── StoreConfig: the generic accessor ────────────────────────────────────────────────────

    public function testStoreConfigAsksForStoreScopeAndNotTheDefaultOne(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with('general/store_information/name', ScopeInterface::SCOPE_STORE)
            ->willReturn('The Test Store');

        $this->assertSame(
            'The Test Store',
            (new StoreConfig($scopeConfig))->getStoreConfig('general/store_information/name')
        );
    }

    public function testStoreConfigReturnsWhateverConfigHeldWithoutInterpretingIt(): void
    {
        // The point of the generic accessor is that a template can read anything, so a value it
        // does not understand must survive the trip. Casting here would make `0` and `''`
        // indistinguishable from "unset", which is a distinction some templates need.
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->exactly(3))
            ->method('getValue')
            ->willReturnOnConsecutiveCalls(null, '0', ['a' => 1]);

        $reader = new StoreConfig($scopeConfig);

        $this->assertNull($reader->getStoreConfig('a/path/never/set'));
        $this->assertSame('0', $reader->getStoreConfig('a/path/set/to/zero'));
        $this->assertSame(['a' => 1], $reader->getStoreConfig('a/path/holding/a/group'));
    }

    public function testStoreConfigFlagGoesThroughIsSetFlagRatherThanCastingTheValue(): void
    {
        // `isSetFlag` is what understands Magento's several spellings of yes. A `(bool)` on the
        // raw value would call the string "0" true, which is the classic version of this bug.
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('dev/js/merge_files', ScopeInterface::SCOPE_STORE)
            ->willReturn(false);
        $scopeConfig->expects($this->never())->method('getValue');

        $this->assertFalse((new StoreConfig($scopeConfig))->isSetFlag('dev/js/merge_files'));
    }

    // ── CatalogConfig: the three toggles behind the product card ─────────────────────────────

    #[DataProvider('catalogToggles')]
    public function testCatalogConfigReadsTheDocumentedPathInStoreScope(string $method, string $path): void
    {
        // Only the documented path (and core's list switch, which gates the card swatches) reads
        // as on, so a toggle reading any other path, or another scope, comes back false.
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $read, string $scope): bool => $scope === ScopeInterface::SCOPE_STORE
                && in_array($read, [$path, 'catalog/frontend/show_swatches_in_product_list'], true)
        );

        $this->assertTrue((new CatalogConfig($scopeConfig))->$method());
    }

    public function testCoreProductListSwatchSwitchHidesCardSwatchesWhateverNftSays(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnMap([
            ['catalog/frontend/show_swatches_in_product_list', ScopeInterface::SCOPE_STORE, null, false],
            ['nebula_nft/catalog/show_card_swatches', ScopeInterface::SCOPE_STORE, null, true],
            ['nebula_nft/catalog/show_card_buttons', ScopeInterface::SCOPE_STORE, null, false],
        ]);
        $config = new CatalogConfig($scopeConfig);

        $this->assertFalse($config->showCardSwatches());
        $this->assertFalse($config->cardHasAffordances());
    }

    /**
     * The paths are the contract with `etc/adminhtml/system.xml`. They are spelled out here rather
     * than read from the class, because a test that asks the class what path it uses agrees with
     * every rename, including the one that silently detaches a field from its setting.
     *
     * @return array<string, array{0:string, 1:string}>
     */
    public static function catalogToggles(): array
    {
        return [
            'expand the first filter' => ['expandFirstFilter', 'nebula_nft/catalog/expand_first_filter'],
            'swatches on the card' => ['showCardSwatches', 'nebula_nft/catalog/show_card_swatches'],
            'buttons on the card' => ['showCardButtons', 'nebula_nft/catalog/show_card_buttons'],
            'options disclosure' => ['optionsDisclosure', 'nebula_nft/catalog/options_disclosure'],
            'options disclosure collapsed' => ['optionsDisclosureCollapsed', 'nebula_nft/catalog/options_disclosure_collapsed'],
            'review form disclosure' => ['reviewFormDisclosure', 'nebula_nft/catalog/review_form_disclosure'],
        ];
    }

    #[DataProvider('catalogToggles')]
    public function testEveryCatalogPathTheViewModelReadsIsDeclaredAsAFieldAndGivenADefault(
        string $method,
        string $path
    ): void {
        // The other half of the same contract, and the half no assertion about a mock can make: a
        // path can be read in store scope, correctly, forever, and still be a path nothing in
        // system.xml declares. Then the field is unreachable in the admin and the value is
        // whatever config.xml said, which looks exactly like a merchant who left the default.
        [, $group, $field] = explode('/', $path);

        $system = new \SimpleXMLElement(file_get_contents(__DIR__ . '/../../etc/adminhtml/system.xml') ?: '');
        $this->assertCount(
            1,
            $system->xpath(sprintf('//section[@id="nebula_nft"]/group[@id="%s"]/field[@id="%s"]', $group, $field)),
            sprintf('%s() reads %s, which system.xml does not offer as a field', $method, $path)
        );

        $config = new \SimpleXMLElement(file_get_contents(__DIR__ . '/../../etc/config.xml') ?: '');
        $this->assertCount(
            1,
            $config->xpath(sprintf('/config/default/nebula_nft/%s/%s', $group, $field)),
            sprintf('%s() reads %s, which config.xml gives no default — so an unconfigured store gets null', $method, $path)
        );
    }

    #[DataProvider('cardAffordances')]
    public function testTheCardStaysASingleLinkOnlyWhenBothAffordancesAreOff(
        bool $swatches,
        bool $buttons,
        bool $expected
    ): void {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnMap([
            ['catalog/frontend/show_swatches_in_product_list', ScopeInterface::SCOPE_STORE, null, true],
            ['nebula_nft/catalog/show_card_swatches', ScopeInterface::SCOPE_STORE, null, $swatches],
            ['nebula_nft/catalog/show_card_buttons', ScopeInterface::SCOPE_STORE, null, $buttons],
        ]);

        $this->assertSame($expected, (new CatalogConfig($scopeConfig))->cardHasAffordances());
    }

    /**
     * @return array<string, array{0:bool, 1:bool, 2:bool}>
     */
    public static function cardAffordances(): array
    {
        return [
            'neither' => [false, false, false],
            'swatches only' => [true, false, true],
            'buttons only' => [false, true, true],
            'both' => [true, true, true],
        ];
    }

    // ── Locale: the tag the Intl API and the lang attribute both need ────────────────────────

    #[DataProvider('locales')]
    public function testLocaleIsHandedOutAsABcp47Tag(string $magento, string $expected): void
    {
        $resolver = $this->createStub(LocaleResolver::class);
        $resolver->method('getLocale')->willReturn($magento);

        $this->assertSame($expected, (new Locale($resolver))->getLocale());
    }

    /**
     * @return array<string, array{0:string, 1:string}>
     */
    public static function locales(): array
    {
        return [
            // The whole job: Magento stores `en_US`, and both `Intl.NumberFormat` and the `lang`
            // attribute want `en-US`. An underscore reaches JS as an invalid tag, which throws a
            // RangeException at the point of formatting rather than at the point of the mistake.
            'the usual case' => ['en_US', 'en-US'],
            'a locale that is already a tag' => ['nl-NL', 'nl-NL'],
            // Every underscore, not the first: a script-qualified locale carries two.
            'script and region' => ['sr_Cyrl_RS', 'sr-Cyrl-RS'],
        ];
    }

    // ── Cookie: the settings the client-side writer has to match ─────────────────────────────

    #[DataProvider('cookieDomains')]
    public function testCookieDomainIsDotPrefixedForHostsAndLeftAloneForAddresses(
        string $configured,
        bool $isIp,
        string $expected,
        string $why
    ): void {
        $sessionConfig = $this->createStub(SessionConfig::class);
        $sessionConfig->method('getCookieDomain')->willReturn($configured);

        $ipValidator = $this->createStub(IpValidator::class);
        $ipValidator->method('isValid')->willReturn($isIp);

        $this->assertSame($expected, (new Cookie($sessionConfig, $ipValidator))->getDomain(), $why);
    }

    /**
     * @return array<string, array{0:string, 1:bool, 2:string, 3:string}>
     */
    public static function cookieDomains(): array
    {
        return [
            'a host name' => [
                'example.test',
                false,
                '.example.test',
                'a leading dot is what lets a subdomain see the session cookie',
            ],
            'a host name already dotted' => [
                '.example.test',
                false,
                '.example.test',
                'prefixing twice produces `..example.test`, which matches nothing',
            ],
            'an IPv4 address' => [
                '127.0.0.1',
                true,
                '127.0.0.1',
                'a dot-prefixed IP is not a valid cookie domain and the browser drops the cookie silently',
            ],
            'nothing configured' => [
                '',
                false,
                '',
                'an empty domain means "this host only"; a bare "." would be a domain of nothing',
            ],
        ];
    }

    public function testCookieCastsWhatSessionConfigReturnsBecauseATemplateWillPrintIt(): void
    {
        // Session config is typed loosely enough to hand back null or a numeric string, and these
        // four values are read straight into the #nft-globals island. A null lifetime printed into
        // JSON is `null`, and the client-side writer's arithmetic on it is NaN.
        $sessionConfig = $this->createStub(SessionConfig::class);
        $sessionConfig->method('getCookieDomain')->willReturn('example.test');
        $sessionConfig->method('getCookiePath')->willReturn(null);
        $sessionConfig->method('getCookieLifetime')->willReturn('3600');
        $sessionConfig->method('getCookieSecure')->willReturn('1');

        $cookie = new Cookie($sessionConfig, $this->createStub(IpValidator::class));

        $this->assertSame('', $cookie->getPath());
        $this->assertSame(3600, $cookie->getLifetime());
        $this->assertTrue($cookie->getSecure());
    }
}
