<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\ViewModel\OptionalViewModel;
use Nebula\NftCore\ViewModel\StoreDetails;
use PHPUnit\Framework\TestCase;

/**
 * Every StoreInfo field reaches the footer band and contact page, and a blank field drops out.
 */
class StoreDetailsTest extends TestCase
{
    public function testAbsentModuleYieldsNothing(): void
    {
        $details = $this->details(null, null);

        self::assertFalse($details->hasAny());
        self::assertSame('', $details->name());
    }

    public function testEveryFilledFieldIsReturned(): void
    {
        $details = $this->details($this->info(), $this->hours(true, 'Mon to Fri 9 to 5'));

        self::assertSame('Nebula Store', $details->name());
        self::assertSame(['Main Street 1', 'Unit 2', '1234 AB Amsterdam', 'Noord-Holland', 'Netherlands'], $details->addressLines());
        self::assertSame([
            ['type' => 'phone', 'label' => 'Phone', 'value' => '+31 (0)20 123 4567', 'url' => 'tel:+310201234567'],
            ['type' => 'extra_phone', 'label' => 'Alternative phone', 'value' => '020 765 4321', 'url' => 'tel:0207654321'],
            ['type' => 'whatsapp', 'label' => 'WhatsApp', 'value' => '+31 6 12345678', 'url' => 'https://wa.me/31612345678'],
            ['type' => 'email', 'label' => 'E-mail', 'value' => 'hello@example.com', 'url' => 'mailto:hello@example.com'],
        ], $details->contacts());
        self::assertSame([
            ['label' => 'VAT number', 'value' => 'NL001234567B01'],
            ['label' => 'CoC number', 'value' => '12345678'],
            ['label' => 'IBAN', 'value' => 'NL91ABNA0417164300'],
        ], $details->company());
        self::assertSame([['day' => 'Monday', 'hours' => '09:00 - 17:00'], ['day' => 'Sunday', 'hours' => 'Closed']], $details->hours());
    }

    public function testDisabledDailyHoursFallBackToTheStoreInformationLine(): void
    {
        $details = $this->details($this->info(), $this->hours(false, 'Mon to Fri 9 to 5'));

        self::assertSame([['day' => '', 'hours' => 'Mon to Fri 9 to 5']], $details->hours());
    }

    public function testBlankFieldsDropOut(): void
    {
        $details = $this->details($this->info(['getStreetLine2' => '', 'getExtraPhone' => ' ', 'getWhatsApp' => '', 'getIbanNumber' => '']), $this->hours(false, ''));

        self::assertNotContains('Unit 2', $details->addressLines());
        self::assertSame(['phone', 'email'], array_column($details->contacts(), 'type'));
        self::assertSame(['VAT number', 'CoC number'], array_column($details->company(), 'label'));
        self::assertSame([], $details->hours());
    }

    /**
     * @param array<string, string> $overrides Getter => value
     * @return object
     */
    private function info(array $overrides = []): object
    {
        $values = $overrides + [
            'getStoreName' => 'Nebula Store',
            'getStreetLine1' => 'Main Street 1',
            'getStreetLine2' => 'Unit 2',
            'getPostcode' => '1234 AB',
            'getCity' => 'Amsterdam',
            'getRegion' => 'Noord-Holland',
            'getCountry' => 'Netherlands',
            'getPhone' => '+31 (0)20 123 4567',
            'getExtraPhone' => '020 765 4321',
            'getWhatsApp' => '+31 6 12345678',
            'getEmail' => 'hello@example.com',
            'getVatNumber' => 'NL001234567B01',
            'getCoCNumber' => '12345678',
            'getIbanNumber' => 'NL91ABNA0417164300',
        ];

        return new class ($values) {
            /**
             * @param array<string, string> $values
             */
            public function __construct(private readonly array $values)
            {
            }

            public function getStoreName(): string
            {
 return $this->values['getStoreName']; }
            public function getStreetLine1(): string
            {
 return $this->values['getStreetLine1']; }
            public function getStreetLine2(): string
            {
 return $this->values['getStreetLine2']; }
            public function getPostcode(): string
            {
 return $this->values['getPostcode']; }
            public function getCity(): string
            {
 return $this->values['getCity']; }
            public function getRegion(): string
            {
 return $this->values['getRegion']; }
            public function getCountry(): string
            {
 return $this->values['getCountry']; }
            public function getPhone(): string
            {
 return $this->values['getPhone']; }
            public function getExtraPhone(): string
            {
 return $this->values['getExtraPhone']; }
            public function getWhatsApp(): string
            {
 return $this->values['getWhatsApp']; }
            public function getEmail(): string
            {
 return $this->values['getEmail']; }
            public function getVatNumber(): string
            {
 return $this->values['getVatNumber']; }
            public function getCoCNumber(): string
            {
 return $this->values['getCoCNumber']; }
            public function getIbanNumber(): string
            {
 return $this->values['getIbanNumber']; }
        };
    }

    /**
     * @param bool $enabled Whether the per-day table is on
     * @param string $line The Store Information hours line
     * @return object
     */
    private function hours(bool $enabled, string $line): object
    {
        return new class ($enabled, $line) {
            public function __construct(private readonly bool $enabled, private readonly string $line)
            {
            }

            public function enabled(): bool
            {
                return $this->enabled;
            }

            public function getHours(): string
            {
                return $this->line;
            }

            /**
             * @return list<array{day: string, hours: string}>
             */
            public function getDailyHours(): array
            {
                return [['day' => 'Mo', 'hours' => '09:00 - 17:00'], ['day' => 'Su', 'hours' => ''], ['day' => 'Xx', 'hours' => '1']];
            }

            /**
             * @return list<array{day: string, hours: string}>
             */
            public function getOpeningHours(): array
            {
                return array_map(fn (array $d): array => ['day' => $d['day'], 'hours' => $d['hours'] ?: $this->line], $this->getDailyHours());
            }

            public function getFullNameOfDay(string $code): string
            {
                return ['Mo' => 'Monday', 'Su' => 'Sunday'][$code] ?? '';
            }
        };
    }

    /**
     * @param object|null $info StoreInfo stand-in
     * @param object|null $hours StoreInfoHours stand-in
     * @return StoreDetails
     */
    private function details(?object $info, ?object $hours): StoreDetails
    {
        $optional = $this->createStub(OptionalViewModel::class);
        $optional->method('get')->willReturnCallback(
            static fn (string $class): ?object => $class === StoreDetails::INFO_CLASS ? $info : $hours
        );

        return new StoreDetails($optional);
    }
}
