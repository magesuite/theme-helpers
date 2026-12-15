<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder;

class LoginOrGuest implements \Magento\Framework\View\Element\Block\ArgumentInterface
{
    public const STEP_PATH = 'components/checkout/steps/login-or-guest';
    public const REGISTER_SECTION_PATH = 'components/checkout/steps/login-or-guest/register-new-account';
    public const GUEST_EMAIL_PATH = 'components/checkout/steps/login-or-guest/continue-as-guest/customer-email';
    public const DEFAULT_COLUMN_COUNT = 2;

    public function __construct(
        protected \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout $processedJsLayout,
        protected \Magento\Customer\Model\Session $customerSession
    ) {
    }

    public function shouldRender(): bool
    {
        return $this->processedJsLayout->hasEnabledComponent(self::STEP_PATH) && !$this->customerSession->isLoggedIn();
    }

    public function showRegisterSection(): bool
    {
        return $this->processedJsLayout->hasEnabledComponent(self::REGISTER_SECTION_PATH);
    }

    public function showEmailFieldForGuest(): bool
    {
        return $this->processedJsLayout->hasEnabledComponent(self::GUEST_EMAIL_PATH);
    }

    public function getColumnCount(): int
    {
        $registerColumn = $this->showRegisterSection() ? 1 : 0;

        return self::DEFAULT_COLUMN_COUNT + $registerColumn;
    }
}
