<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Store details from Siteation StoreInfo (Stores > Configuration > General > Store Information plus the
 * module's extra fields and opening hours), normalised for the footer info band and the contact page.
 *
 * Every list is empty when the module is absent or the field is blank, so a template renders nothing
 * for it. The StoreInfo view models are read by duck typing so the theme does not depend on the module.
 */
class StoreDetails implements ArgumentInterface
{
    public const INFO_CLASS = 'Siteation\StoreInfo\ViewModel\StoreInfo';
    public const HOURS_CLASS = 'Siteation\StoreInfo\ViewModel\StoreInfoHours';

    public function __construct(
        private readonly OptionalViewModel $optional,
    ) {
    }

    /**
     * The store name from Store Information.
     *
     * @return string
     */
    public function name(): string
    {
        return $this->read('getStoreName');
    }

    /**
     * Postal address lines: street, street addition, postcode and city, region, country.
     *
     * @return list<string>
     */
    public function addressLines(): array
    {
        $lines = [
            $this->read('getStreetLine1'),
            $this->read('getStreetLine2'),
            trim($this->read('getPostcode') . ' ' . $this->read('getCity')),
            $this->read('getRegion'),
            $this->read('getCountry'),
        ];

        return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
    }

    /**
     * Ways to reach the store, each with a ready link: phone, extra phone, WhatsApp, e-mail.
     *
     * @return list<array{type: string, label: string, value: string, url: string}>
     */
    public function contacts(): array
    {
        $info = $this->info();
        if (!$info) {
            return [];
        }
        $dial = static fn (string $number): string => (string) preg_replace('/[^0-9+]/', '', $number);
        $rows = [];
        foreach (['phone' => 'getPhone', 'extra_phone' => 'getExtraPhone'] as $type => $getter) {
            $number = $this->read($getter);
            if ($number !== '' && $dial($number) !== '') {
                $rows[] = [
                    'type' => $type,
                    'label' => (string) ($type === 'phone' ? __('Phone') : __('Alternative phone')),
                    'value' => $number,
                    'url' => 'tel:' . $dial($number),
                ];
            }
        }
        $whatsapp = $this->read('getWhatsApp');
        $digits = (string) preg_replace('/\D/', '', $whatsapp);
        if ($digits !== '') {
            $rows[] = ['type' => 'whatsapp', 'label' => (string) __('WhatsApp'), 'value' => $whatsapp, 'url' => 'https://wa.me/' . $digits];
        }
        $email = $this->read('getEmail');
        if ($email !== '') {
            $rows[] = ['type' => 'email', 'label' => (string) __('E-mail'), 'value' => $email, 'url' => 'mailto:' . $email];
        }

        return $rows;
    }

    /**
     * Opening hours: the per-day table when StoreInfo's opening hours are on, else the single
     * Store Information hours line as one row without a day.
     *
     * @return list<array{day: string, hours: string}>
     */
    public function hours(): array
    {
        $hours = $this->optional->get($this->hoursClass());
        if (!$hours || !method_exists($hours, 'enabled') || !method_exists($hours, 'getHours')) {
            return [];
        }
        $perDay = method_exists($hours, 'getDailyHours') ? 'getDailyHours' : 'getOpeningHours';
        if ($hours->enabled() && method_exists($hours, $perDay)) {
            $rows = [];
            // getOpeningHours() fills an empty day with the general hours line, which reads as that day's hours.
            foreach ((array) $hours->$perDay() as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $code = (string) ($entry['day'] ?? '');
                $day = method_exists($hours, 'getFullNameOfDay') ? (string) $hours->getFullNameOfDay($code) : $code;
                $time = trim((string) ($entry['hours'] ?? ''));
                if ($day !== '') {
                    $rows[] = ['day' => $day, 'hours' => $time !== '' ? $time : (string) __('Closed')];
                }
            }
            if ($rows) {
                return $rows;
            }
        }
        $line = trim((string) $hours->getHours());

        return $line !== '' ? [['day' => '', 'hours' => $line]] : [];
    }

    /**
     * Registration numbers: VAT, Chamber of Commerce, IBAN.
     *
     * @return list<array{label: string, value: string}>
     */
    public function company(): array
    {
        $rows = [];
        foreach (['getVatNumber' => __('VAT number'), 'getCoCNumber' => __('CoC number'), 'getIbanNumber' => __('IBAN')] as $getter => $label) {
            $value = $this->read($getter);
            if ($value !== '') {
                $rows[] = ['label' => (string) $label, 'value' => $value];
            }
        }

        return $rows;
    }

    /**
     * Whether any detail is filled in.
     *
     * @return bool
     */
    public function hasAny(): bool
    {
        return $this->addressLines() || $this->contacts() || $this->hours() || $this->company();
    }

    /**
     * @return object|null
     */
    private function info(): ?object
    {
        /** @var class-string $class */
        $class = self::INFO_CLASS;

        return $this->optional->get($class);
    }

    /**
     * @return class-string
     */
    private function hoursClass(): string
    {
        /** @var class-string $class */
        $class = self::HOURS_CLASS;

        return $class;
    }

    /**
     * One trimmed string from the StoreInfo view model, empty when the getter is missing.
     *
     * @param string $getter Method name on the StoreInfo view model
     * @return string
     */
    private function read(string $getter): string
    {
        $info = $this->info();

        return $info && method_exists($info, $getter) ? trim((string) $info->{$getter}()) : '';
    }
}
