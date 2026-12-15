<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Model\Checkout;

class AddressLines
{
    public const CUSTOM_ATTRIBUTES_DATA_SCOPE = 'shippingAddress.custom_attributes.';

    protected ?array $visibleCustomAttributesMetadata = null;

    public function __construct(
        protected \Magento\Customer\Api\AddressMetadataInterface $addressMetadata,
        protected \Magento\Customer\Model\Session $customerSession,
        protected \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout $processedJsLayout
    ) {
    }

    public function getLines(\Magento\Customer\Model\Address\AbstractAddress $address): array
    {
        if (!$address->getFirstname()) {
            return [];
        }

        $lines = [$this->getNameLine($address)];

        if ($address->getCompany()) {
            $lines[] = (string)$address->getCompany();
        }

        $lines[] = implode(', ', array_filter((array)$address->getStreet()));
        $lines[] = trim(sprintf('%s, %s %s', $address->getCity(), $address->getRegion(), $address->getPostcode()));
        $lines[] = (string)$address->getCountryModel()->getName();
        $lines[] = (string)$address->getTelephone();

        if ($address->getVatId()) {
            $lines[] = sprintf('%s: %s', __('VAT'), $address->getVatId());
        }

        return array_merge($lines, $this->getCustomAttributeLines($address));
    }

    protected function getNameLine(\Magento\Customer\Model\Address\AbstractAddress $address): string
    {
        $nameParts = [
            $address->getPrefix(),
            $address->getFirstname(),
            $address->getMiddlename(),
            $address->getLastname(),
            $address->getSuffix(),
        ];

        return implode(' ', array_filter(array_map(fn ($namePart) => trim((string)$namePart), $nameParts)));
    }

    protected function getCustomAttributeLines(\Magento\Customer\Model\Address\AbstractAddress $address): array
    {
        $customerAddress = $this->getCustomerAddress($address);

        if ($customerAddress === null) {
            return $this->getFormAttributeLines($address);
        }

        return $this->getCustomerAddressAttributeLines($customerAddress);
    }

    protected function getCustomerAddressAttributeLines(\Magento\Customer\Model\Address $customerAddress): array
    {
        $lines = [];

        foreach ($this->getVisibleCustomAttributesMetadata() as $attributeMetadata) {
            $value = $customerAddress->getData($attributeMetadata->getAttributeCode());

            if ($value === null) {
                continue;
            }

            $optionLabel = $this->getOptionLabel($attributeMetadata, $value);
            $lines[] = $this->getAttributeLabel(['label' => $optionLabel, 'value' => $value]);
        }

        return $lines;
    }

    protected function getVisibleCustomAttributesMetadata(): array
    {
        if ($this->visibleCustomAttributesMetadata === null) {
            $this->visibleCustomAttributesMetadata = array_filter(
                $this->addressMetadata->getCustomAttributesMetadata(),
                fn (\Magento\Customer\Api\Data\AttributeMetadataInterface $metadata) => $metadata->isVisible()
            );
        }

        return $this->visibleCustomAttributesMetadata;
    }

    protected function getOptionLabel(
        \Magento\Customer\Api\Data\AttributeMetadataInterface $attributeMetadata,
        mixed $value
    ): string {
        if (is_array($value) || (string)$value === '') {
            return '';
        }

        $values = explode(',', (string)$value);
        $labels = [];

        foreach ((array)$attributeMetadata->getOptions() as $option) {
            if (in_array((string)$option->getValue(), $values, true)) {
                $labels[] = (string)($option->getLabel() ?? $option->getValue());
            }
        }

        return implode(', ', $labels);
    }

    protected function getCustomerAddress(
        \Magento\Customer\Model\Address\AbstractAddress $address
    ): ?\Magento\Customer\Model\Address {
        if ($address instanceof \Magento\Customer\Model\Address) {
            return $address;
        }

        $customerAddressId = (int)$address->getCustomerAddressId();

        if (!$customerAddressId || !$this->customerSession->isLoggedIn()) {
            return null;
        }

        return $this->customerSession->getCustomer()->getAddressItemById($customerAddressId) ?: null;
    }

    protected function getFormAttributeLines(\Magento\Customer\Model\Address\AbstractAddress $address): array
    {
        $fieldsetPath = \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\Shipping::FIELDSET_PATH;
        $fields = $this->processedJsLayout->getComponent($fieldsetPath)['children'] ?? [];
        $lines = [];

        foreach ($fields as $code => $field) {
            if (!str_starts_with((string)($field['dataScope'] ?? ''), self::CUSTOM_ATTRIBUTES_DATA_SCOPE)) {
                continue;
            }

            $lines[] = $this->getFormAttributeValue($address, (string)$code, $field);
        }

        return $lines;
    }

    protected function getFormAttributeValue(
        \Magento\Customer\Model\Address\AbstractAddress $address,
        string $code,
        array $field
    ): string {
        $quote = $address instanceof \Magento\Quote\Model\Quote\Address ? $address->getQuote() : null;
        $defaultValue = $field['value'] ?? $field['options'][0]['value'] ?? '';
        $value = $address->getData($code) ?: $quote?->getData($code) ?: $defaultValue;

        return $this->getAttributeLabel(['value' => $value]);
    }

    protected function getAttributeLabel(array $attribute): string
    {
        $label = ($attribute['label'] ?? '') ?: ($attribute['value'] ?? '');

        return is_array($label) ? implode(', ', $label) : (string)$label;
    }
}
