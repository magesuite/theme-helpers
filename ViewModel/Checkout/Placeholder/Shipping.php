<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder;

class Shipping implements \Magento\Framework\View\Element\Block\ArgumentInterface
{
    public const FIELDSET_PATH = 'components/checkout/steps/shipping-step/shippingAddress/shipping-address-fieldset';
    public const FIRST_STEP_EMAIL_PATH = \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\LoginOrGuest::GUEST_EMAIL_PATH;
    public const SHIPPING_EMAIL_PATH = 'components/checkout/steps/shipping-step/shippingAddress/customer-email';
    public const DATA_SCOPE = 'shippingAddress';
    protected const REGION_FIELDS = ['region', 'region_id'];
    protected const CUSTOMER_TYPE_FIELD = 'customer_type';
    protected const BUSINESS_CUSTOMER_TYPE = 'business';
    protected const BUSINESS_ONLY_FIELDS = ['company', 'vat_id'];

    public function __construct(
        protected \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout $processedJsLayout,
        protected \Magento\Customer\Model\Session $customerSession,
        protected \Magento\Checkout\Model\Session $checkoutSession,
        protected \Magento\Directory\Helper\Data $directoryHelper,
        protected \Magento\Shipping\Model\Config $shippingConfig,
        protected \MageSuite\ThemeHelpers\Model\Checkout\AddressLines $addressLines
    ) {
    }

    public function isCustomerLoggedIn(): bool
    {
        return $this->customerSession->isLoggedIn();
    }

    public function hasEmailOnFirstStep(): bool
    {
        return $this->processedJsLayout->hasEnabledComponent(self::FIRST_STEP_EMAIL_PATH);
    }

    public function getEmailNotices(): array
    {
        $config = $this->processedJsLayout->getComponent(self::SHIPPING_EMAIL_PATH)['config'] ?? [];
        $notices = [
            [
                'class' => (string)($config['notice_class'] ?? 'notice'),
                'text' => (string)($config['notice'] ?? ''),
            ],
            [
                'class' => (string)($config['account_notice_class'] ?? 'note'),
                'text' => (string)($config['account_notice'] ?? ''),
            ],
        ];

        return array_values(array_filter($notices, fn (array $notice) => $notice['text'] !== ''));
    }

    public function showAddressList(): bool
    {
        return $this->customerSession->isLoggedIn() && count($this->customerSession->getCustomer()->getAddresses()) > 0;
    }

    public function getCustomerAddresses(): array
    {
        if (!$this->customerSession->isLoggedIn()) {
            return [];
        }

        $customer = $this->customerSession->getCustomer();
        $shippingAddress = $this->getQuote()->getShippingAddress();
        $selectedId = (int)($shippingAddress->getCustomerAddressId() ?: $customer->getDefaultShipping());
        $addresses = [];

        foreach ($customer->getAddresses() as $address) {
            $addresses[] = [
                'lines' => $this->addressLines->getLines($address),
                'selected' => (int)$address->getId() === $selectedId,
            ];
        }

        return $this->markFirstAddressWhenNoneSelected($addresses);
    }

    public function getFields(): array
    {
        $fieldset = $this->processedJsLayout->getComponent(self::FIELDSET_PATH)['children'] ?? [];
        $fields = [];

        foreach ($fieldset as $code => $field) {
            if (!$this->isFieldRendered((string)$code, $field)) {
                continue;
            }

            $fields[] = [
                'name' => sprintf('%s.%s', self::DATA_SCOPE, $code),
                'label' => (string)$field['label'],
                'required' => $this->isFieldRequired((string)$code, $field),
                'notice' => (string)($field['config']['notice'] ?? ''),
                'lines' => array_map(fn (array $line) => (string)($line['label'] ?? ''), $field['children'] ?? []),
                'sortOrder' => (int)($field['sortOrder'] ?? 0),
            ];
        }

        usort($fields, fn (array $first, array $second) => $first['sortOrder'] <=> $second['sortOrder']);

        return $fields;
    }

    public function getExpectedShippingMethodsCount(): int
    {
        $quoteRates = $this->checkoutSession->getQuote()->getShippingAddress()->getAllShippingRates();

        return count($quoteRates) ?: max(1, count($this->shippingConfig->getActiveCarriers()));
    }

    protected function isFieldRendered(string $code, array $field): bool
    {
        if (empty($field['label']) || ($field['visible'] ?? true) === false) {
            return false;
        }

        if (!$this->processedJsLayout->hasEnabledComponent(sprintf('%s/%s', self::FIELDSET_PATH, $code))) {
            return false;
        }

        if (in_array($code, self::REGION_FIELDS, true)) {
            return $code === 'region_id' && $this->isRegionVisible();
        }

        return !in_array($code, self::BUSINESS_ONLY_FIELDS, true) || !$this->areBusinessOnlyFieldsHidden();
    }

    protected function areBusinessOnlyFieldsHidden(): bool
    {
        $customerTypePath = sprintf('%s/%s', self::FIELDSET_PATH, self::CUSTOMER_TYPE_FIELD);

        if (!$this->processedJsLayout->hasEnabledComponent($customerTypePath)) {
            return false;
        }

        $options = $this->processedJsLayout->getComponent($customerTypePath)['options'] ?? [];
        $customerType = $this->getQuote()->getData(self::CUSTOMER_TYPE_FIELD) ?: ($options[0]['value'] ?? '');

        return $customerType !== self::BUSINESS_CUSTOMER_TYPE;
    }

    protected function isFieldRequired(string $code, array $field): bool
    {
        if ($code === 'region_id') {
            return $this->directoryHelper->isRegionRequired($this->getEffectiveCountryId());
        }

        return (bool)($field['required'] ?? $field['validation']['required-entry'] ?? false);
    }

    protected function isRegionVisible(): bool
    {
        $countryId = $this->getEffectiveCountryId();

        return $this->directoryHelper->isShowNonRequiredState() || $this->directoryHelper->isRegionRequired($countryId);
    }

    protected function getEffectiveCountryId(): string
    {
        $countryId = (string)$this->getQuote()->getShippingAddress()->getCountryId();

        return $countryId ?: (string)$this->directoryHelper->getDefaultCountry();
    }

    protected function markFirstAddressWhenNoneSelected(array $addresses): array
    {
        foreach ($addresses as $address) {
            if ($address['selected']) {
                return $addresses;
            }
        }

        if (count($addresses) === 1) {
            $addresses[0]['selected'] = true;
        }

        return $addresses;
    }

    protected function getQuote(): \Magento\Quote\Model\Quote
    {
        return $this->checkoutSession->getQuote();
    }
}
