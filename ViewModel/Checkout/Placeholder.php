<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\ViewModel\Checkout;

class Placeholder implements \Magento\Framework\View\Element\Block\ArgumentInterface
{
    public const STEP_LOGIN = 'login-or-guest';
    public const STEP_SHIPPING = 'shipping';
    public const STEP_PAYMENT = 'payment';
    public const FREE_PAYMENT_METHOD = 'free';
    public const FALLBACK_TIMEOUT = 20000;
    public const LOGIN_STEP_PATH = \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\LoginOrGuest::STEP_PATH;
    public const PAYMENT_EMAIL_PATH = 'components/checkout/steps/billing-step/payment/customer-email';

    public function __construct(
        protected \Magento\Checkout\Model\Session $checkoutSession,
        protected \Magento\Customer\Model\Session $customerSession,
        protected \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout $processedJsLayout,
        protected \Magento\Quote\Api\PaymentMethodManagementInterface $paymentMethodManagement,
        protected \Magento\Framework\Pricing\PriceCurrencyInterface $priceCurrency,
        protected \Magento\CheckoutAgreements\Model\AgreementsConfigProvider $agreementsConfigProvider,
        protected \Magento\Tax\Model\Config $taxConfig,
        protected \MageSuite\ThemeHelpers\Model\Checkout\AddressLines $addressLines
    ) {
    }

    public function hasItems(): bool
    {
        return $this->getQuote()->hasItems();
    }

    public function isLoginStepEnabled(): bool
    {
        return $this->processedJsLayout->hasEnabledComponent(self::LOGIN_STEP_PATH);
    }

    public function isVirtualQuote(): bool
    {
        return $this->getQuote()->isVirtual();
    }

    public function showGuestEmailOnPaymentStep(): bool
    {
        if (!$this->isVirtualQuote() || $this->customerSession->isLoggedIn()) {
            return false;
        }

        return $this->processedJsLayout->hasEnabledComponent(self::PAYMENT_EMAIL_PATH);
    }

    public function getGuestEmailTooltip(): string
    {
        $tooltip = $this->processedJsLayout->getComponent(self::PAYMENT_EMAIL_PATH)['tooltip'] ?? [];

        return is_array($tooltip) ? (string)($tooltip['description'] ?? '') : '';
    }

    public function isPaymentStepReachable(): bool
    {
        $quote = $this->getQuote();

        return $quote->isVirtual() || (bool)$quote->getShippingAddress()->getShippingMethod();
    }

    public function isInitialStep(string $step): bool
    {
        $codes = array_column($this->getSteps($step), 'code');

        if ($codes[0] === self::STEP_LOGIN && $this->customerSession->isLoggedIn()) {
            array_shift($codes);
        }

        return ($codes[0] ?? null) === $step;
    }

    public function getSteps(string $activeStep): array
    {
        $codes = [self::STEP_SHIPPING, self::STEP_PAYMENT];

        if ($this->isLoginStepEnabled()) {
            array_unshift($codes, self::STEP_LOGIN);
        }

        if ($this->isVirtualQuote()) {
            $codes = array_values(array_diff($codes, [self::STEP_SHIPPING]));
        }

        $titles = [
            self::STEP_LOGIN => __('Login'),
            self::STEP_SHIPPING => __('Shipping'),
            self::STEP_PAYMENT => __('Review & Payments'),
        ];
        $activeIndex = (int)array_search($activeStep, $codes, true);
        $steps = [];

        foreach ($codes as $index => $code) {
            $steps[] = [
                'code' => $code,
                'title' => $titles[$code],
                'state' => $this->getStepState($index, $activeIndex),
            ];
        }

        return $steps;
    }

    public function getTotals(): array
    {
        $quote = $this->getQuote();
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
        $totals = array_merge($this->getSubtotalRows($address), $this->getDiscountRows($address));

        if (!$quote->isVirtual() && $this->getShippingMethodTitle()) {
            $totals = array_merge($totals, $this->getShippingRows($address));
        }

        return array_merge($totals, $this->getTaxRows($address), $this->getGrandTotalRows($address));
    }

    public function getShippingAddressLines(): array
    {
        return $this->getAddressLines($this->getQuote()->getShippingAddress());
    }

    public function getBillingAddressLines(): array
    {
        $quote = $this->getQuote();
        $billingAddress = $quote->getBillingAddress();

        if ($billingAddress->getFirstname()) {
            return $this->getAddressLines($billingAddress);
        }

        $defaultBillingAddress = $this->getCustomerDefaultBillingAddress();

        if ($defaultBillingAddress !== null) {
            return $this->getAddressLines($defaultBillingAddress);
        }

        return $quote->isVirtual() ? [] : $this->getShippingAddressLines();
    }

    public function hasSeparateBillingAddress(): bool
    {
        $quote = $this->getQuote();

        if ($quote->isVirtual()) {
            return true;
        }

        $defaultBillingAddress = $this->getCustomerDefaultBillingAddress();

        if ($defaultBillingAddress === null) {
            return false;
        }

        return (int)$defaultBillingAddress->getId() !== (int)$quote->getShippingAddress()->getCustomerAddressId();
    }

    protected function getCustomerDefaultBillingAddress(): ?\Magento\Customer\Model\Address
    {
        if (!$this->customerSession->isLoggedIn()) {
            return null;
        }

        return $this->customerSession->getCustomer()->getDefaultBillingAddress() ?: null;
    }

    protected function getAddressLines(\Magento\Customer\Model\Address\AbstractAddress $address): array
    {
        return $this->addressLines->getLines($address);
    }

    public function getShippingMethodTitle(): string
    {
        $address = $this->getQuote()->getShippingAddress();
        $rate = $address->getShippingRateByCode((string)$address->getShippingMethod());

        if (!$rate) {
            return (string)$address->getShippingDescription();
        }

        return trim(sprintf('%s - %s', $rate->getCarrierTitle(), $rate->getMethodTitle()), ' -');
    }

    public function getPaymentMethods(): array
    {
        $quote = $this->getQuote();
        $selected = (string)$quote->getPayment()->getMethod();
        $methods = [];

        foreach ($this->getAvailablePaymentMethods($quote) as $method) {
            $methods[] = [
                'code' => (string)$method->getCode(),
                'title' => (string)$method->getTitle(),
                'active' => false,
            ];
        }

        $selectFirstByDefault = count($methods) === 1 || !$quote->isVirtual();

        return $this->markActivePaymentMethod($methods, $selected, $selectFirstByDefault);
    }

    protected function getAvailablePaymentMethods(\Magento\Quote\Model\Quote $quote): array
    {
        $methods = $this->paymentMethodManagement->getList($quote->getId());
        $isFree = fn (\Magento\Payment\Model\MethodInterface $method) => $method->getCode() === self::FREE_PAYMENT_METHOD;
        $freeMethods = array_filter($methods, $isFree);

        if (!$freeMethods) {
            return $methods;
        }

        if ((float)$quote->getGrandTotal() > 0) {
            return array_diff_key($methods, $freeMethods);
        }

        return $freeMethods;
    }

    public function getAgreements(): array
    {
        $config = $this->agreementsConfigProvider->getConfig()['checkoutAgreements'] ?? [];

        if (empty($config['isEnabled'])) {
            return [];
        }

        $manualMode = \Magento\CheckoutAgreements\Model\AgreementModeOptions::MODE_MANUAL;
        $agreements = [];

        foreach ($config['agreements'] ?? [] as $agreement) {
            $agreements[] = [
                'required' => (int)($agreement['mode'] ?? 0) === $manualMode,
                'text' => (string)($agreement['checkboxText'] ?? ''),
            ];
        }

        return $agreements;
    }

    protected function getSubtotalRows(\Magento\Quote\Model\Quote\Address $address): array
    {
        $title = (string)__('Cart Subtotal');
        $exclTax = (float)$address->getSubtotal();
        $inclTax = (float)$address->getSubtotalInclTax();

        if ($this->taxConfig->displayCartSubtotalBoth()) {
            $exclTitle = $this->addTaxSuffix($title, false);
            $inclTitle = $this->addTaxSuffix($title, true);

            return [
                $this->createTotalRow('sub', 'totals sub excl', $exclTitle, $exclTax),
                $this->createTotalRow('sub', 'totals sub incl', $inclTitle, $inclTax),
            ];
        }

        $amount = $this->taxConfig->displayCartSubtotalInclTax() ? $inclTax : $exclTax;

        return [$this->createTotalRow('sub', 'totals sub', $title, $amount)];
    }

    protected function getDiscountRows(\Magento\Quote\Model\Quote\Address $address): array
    {
        $amount = (float)$address->getDiscountAmount();

        if (!$amount) {
            return [];
        }

        $description = (string)$address->getDiscountDescription();
        $label = $description !== '' ? (string)__('Discount (%1)', $description) : (string)__('Discount');
        $couponCode = (string)$address->getQuote()->getCouponCode();

        return [$this->createTotalRow('discount', 'totals discount', $label, $amount, $couponCode)];
    }

    protected function getShippingRows(\Magento\Quote\Model\Quote\Address $address): array
    {
        $title = (string)__('Shipping');
        $note = $this->getShippingMethodTitle();
        $exclTax = (float)$address->getShippingAmount();
        $inclTax = (float)$address->getShippingInclTax();

        if ($this->taxConfig->displayCartShippingBoth()) {
            $exclTitle = $this->addTaxSuffix($title, false);
            $inclTitle = $this->addTaxSuffix($title, true);

            return [
                $this->createTotalRow('shipping', 'totals shipping excl', $exclTitle, $exclTax, $note),
                $this->createTotalRow('shipping', 'totals shipping incl', $inclTitle, $inclTax, $note),
            ];
        }

        $inclTaxDisplayed = $this->taxConfig->displayCartShippingInclTax();
        $rowClass = $inclTaxDisplayed ? 'totals shipping incl' : 'totals shipping excl';
        $amount = $inclTaxDisplayed ? $inclTax : $exclTax;

        return [$this->createTotalRow('shipping', $rowClass, $title, $amount, $note)];
    }

    protected function getTaxRows(\Magento\Quote\Model\Quote\Address $address): array
    {
        $amount = (float)$address->getTaxAmount();

        if ($amount <= 0 && !$this->taxConfig->displayCartZeroTax()) {
            return [];
        }

        return [$this->createTotalRow('tax', 'totals-tax', (string)__('Tax'), $amount)];
    }

    protected function getGrandTotalRows(\Magento\Quote\Model\Quote\Address $address): array
    {
        $quote = $address->getQuote();
        $grandTotal = (float)$quote->getGrandTotal();

        if (!$this->taxConfig->displayCartTaxWithGrandTotal()) {
            return [$this->createTotalRow('grand', 'grand totals', (string)__('Order Total'), $grandTotal)];
        }

        $exclTaxTotal = max(0.0, $grandTotal - (float)$address->getTaxAmount());

        return [
            $this->createTotalRow('grand', 'grand totals incl', (string)__('Order Total Incl. Tax'), $grandTotal),
            $this->createTotalRow('grand', 'grand totals excl', (string)__('Order Total Excl. Tax'), $exclTaxTotal),
        ];
    }

    protected function createTotalRow(
        string $code,
        string $class,
        string $label,
        float $amount,
        string $note = ''
    ): array {
        return [
            'code' => $code,
            'class' => $class,
            'label' => $label,
            'value' => $this->formatPrice($amount),
            'note' => $note,
        ];
    }

    protected function addTaxSuffix(string $title, bool $inclTax): string
    {
        return sprintf('%s %s', $title, $inclTax ? __('Incl. Tax') : __('Excl. Tax'));
    }

    protected function markActivePaymentMethod(array $methods, string $selected, bool $selectFirstByDefault): array
    {
        $activeIndex = array_search($selected, array_column($methods, 'code'), true);

        if ($activeIndex === false) {
            $activeIndex = $selectFirstByDefault ? 0 : null;
        }

        if ($activeIndex !== null && isset($methods[$activeIndex])) {
            $methods[$activeIndex]['active'] = true;
        }

        return $methods;
    }

    protected function getStepState(int $index, int $activeIndex): string
    {
        if ($index === $activeIndex) {
            return '_active';
        }

        return $index < $activeIndex ? '_complete' : '';
    }

    protected function formatPrice(float $amount): string
    {
        return (string)$this->priceCurrency->format($amount, false);
    }

    protected function getQuote(): \Magento\Quote\Model\Quote
    {
        return $this->checkoutSession->getQuote();
    }
}
