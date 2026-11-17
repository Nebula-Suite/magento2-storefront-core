<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Nebula\NftCore\Model\Token\TokenList;
use Nebula\NftCore\Model\Token\ValueValidator;

/**
 * Config backend for the Design Tokens fields: refuses a value the storefront would drop and stores
 * the value the storefront will use, so the admin hears about a typo instead of the token silently
 * falling back to the theme default.
 */
class TokenValue extends AppearanceCache
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param TokenList $tokenList
     * @param AbstractResource|null $resource
     * @param AbstractDb<\Magento\Framework\DataObject>|null $resourceCollection
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly TokenList $tokenList,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $raw = trim((string) $this->getValue());
        $definition = null;
        foreach ($this->tokenList->all() as $candidate) {
            if ($candidate->configPath === $this->getPath()) {
                $definition = $candidate;
                break;
            }
        }

        if ($raw !== '' && $definition !== null) {
            $valid = ValueValidator::validate($definition, $raw, array_keys($this->tokenList->all()));
            if ($valid === '') {
                throw new LocalizedException(
                    __('"%1" is not a valid value for %2.', $raw, __($definition->label))
                );
            }
            $this->setValue($valid);
        }

        return parent::beforeSave();
    }
}
