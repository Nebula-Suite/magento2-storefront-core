<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Nebula\NftCore\Model\Font\FontGenerator;
use Nebula\NftCore\Model\Font\FontSettings;

/**
 * The family field of a font role. Validates the role's fields as one family before anything is
 * saved, without a request to a font host, and refuses the save with the library's messages.
 * Downloading happens after the save, in Observer\GenerateFonts.
 */
class FontFamily extends Value
{
    private const PENDING_UPLOAD = 'pending.woff2';

    /**
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly FontSettings $settings,
        private readonly FontGenerator $generator,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * @return $this
     * @throws LocalizedException when the role's fields do not make a valid family
     */
    public function beforeSave()
    {
        $this->setValue(trim((string) $this->getValue()));
        $role = $this->role();
        if ($role === null || $this->getValue() === '') {
            return parent::beforeSave();
        }

        $form = ['family' => $this->getValue()];
        foreach (FontSettings::FIELDS as $field) {
            /** @var mixed $value a file field holds an array */
            $value = $this->getFieldsetDataValue($role . '_font_' . $field);
            if ($value !== null && $field !== 'family') {
                $form[$field] = $field === 'file' && is_array($value) ? ($value['value'] ?? '') : $value;
            }
        }
        // A file uploaded in this save has no stored name yet; FontFile checks the upload itself.
        if (($form['file'] ?? '') === '') {
            $form['file'] = self::PENDING_UPLOAD;
        }

        $families = $this->settings->families((string) $this->getScope(), (int) $this->getScopeId(), [$role => $form]);
        $errors = $this->generator->errors(isset($families[$role]) ? [$role => $families[$role]] : []);
        if ($errors !== []) {
            throw new LocalizedException(__('%1', implode(' ', $errors)));
        }

        return parent::beforeSave();
    }

    private function role(): ?string
    {
        foreach (array_keys(FontSettings::ROLES) as $role) {
            if ($this->getPath() === FontSettings::path($role, 'family')) {
                return $role;
            }
        }

        return null;
    }
}
