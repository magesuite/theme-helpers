<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Test\Integration\ViewModel\Checkout;

#[\Magento\TestFramework\Fixture\AppArea('frontend')]
#[\Magento\TestFramework\Fixture\DbIsolation(true)]
class PlaceholderTest extends \PHPUnit\Framework\TestCase
{
    protected \Magento\TestFramework\ObjectManager $objectManager;
    protected \Magento\Checkout\Model\Session $checkoutSession;
    protected \Magento\Customer\Model\Session $customerSession;
    protected \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout $processedJsLayout;

    public function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\ObjectManager::getInstance();
        $this->checkoutSession = $this->objectManager->get(\Magento\Checkout\Model\Session::class);
        $this->customerSession = $this->objectManager->get(\Magento\Customer\Model\Session::class);
        $this->processedJsLayout = $this->objectManager->create(
            \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout::class
        );
        $this->resetSessions();
    }

    public function tearDown(): void
    {
        $this->resetSessions();
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Virtual::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItSkipsShippingStepForVirtualQuote(): void
    {
        $this->useCart('cart');

        $steps = $this->createViewModel()->getSteps(\MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder::STEP_PAYMENT);

        $this->assertNotContains('shipping', array_column($steps, 'code'));
        $this->assertSame('_active', end($steps)['state']);
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Virtual::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItShowsGuestEmailOnPaymentStepForVirtualQuote(): void
    {
        $this->useCart('cart');

        $this->assertFalse($this->createViewModel()->showGuestEmailOnPaymentStep());

        $this->processedJsLayout->setSerialized(json_encode([
            'components' => ['checkout' => ['children' => ['steps' => ['children' => ['billing-step' => ['children' => [
                'payment' => ['children' => ['customer-email' => ['tooltip' => ['description' => 'Confirmation']]]],
            ]]]]]]],
        ]));

        $this->assertTrue($this->createViewModel()->showGuestEmailOnPaymentStep());
        $this->assertSame('Confirmation', $this->createViewModel()->getGuestEmailTooltip());
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItMarksPreviousStepsCompleteAndCurrentStepActive(): void
    {
        $this->useCart('cart');

        $steps = $this->createViewModel()->getSteps(\MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder::STEP_SHIPPING);
        $statesByCode = array_column($steps, 'state', 'code');

        $this->assertSame('_active', $statesByCode['shipping']);
        $this->assertSame('', $statesByCode['payment']);
        $this->assertFalse($this->createViewModel()->isPaymentStepReachable());
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItOmitsShippingTotalUntilShippingMethodIsSelected(): void
    {
        $this->useCart('cart');

        $totalCodes = array_column($this->createViewModel()->getTotals(), 'code');

        $this->assertNotContains('shipping', $totalCodes);
        $this->assertSame('grand', end($totalCodes));
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Checkout\Test\Fixture\SetShippingAddress::class, ['cart_id' => '$cart.id$'])]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Checkout\Test\Fixture\SetDeliveryMethod::class, ['cart_id' => '$cart.id$'])]
    public function testItAddsShippingTotalWithMethodTitleOnceSelected(): void
    {
        $this->useCart('cart');

        $totalsByCode = array_column($this->createViewModel()->getTotals(), null, 'code');

        $this->assertArrayHasKey('shipping', $totalsByCode);
        $this->assertNotEmpty($totalsByCode['shipping']['note']);
        $this->assertTrue($this->createViewModel()->isPaymentStepReachable());

        $addressLines = $this->createViewModel()->getShippingAddressLines();

        $this->assertContains('Magento', $addressLines);
        $this->assertContains('Montgomery, Alabama 36104', $addressLines);
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Checkout\Test\Fixture\SetShippingAddress::class, ['cart_id' => '$cart.id$'])]
    public function testItShowsCountryNameAfterCityLine(): void
    {
        $this->useCart('cart');

        $addressLines = $this->createViewModel()->getShippingAddressLines();
        $cityLineIndex = array_search('Montgomery, Alabama 36104', $addressLines, true);

        $this->assertSame('United States', $addressLines[$cityLineIndex + 1]);
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Checkout\Test\Fixture\SetShippingAddress::class, ['cart_id' => '$cart.id$'])]
    public function testItAppendsCustomAttributeFromAddressFormAfterTelephoneLine(): void
    {
        $this->useCart('cart');
        $this->setCustomAttributeFieldInJsLayout('customer_type', [['value' => 'private'], ['value' => 'business']]);
        $this->checkoutSession->getQuote()->setData('customer_type', 'business');

        $addressLines = $this->createViewModel()->getShippingAddressLines();
        $shippingAddress = $this->checkoutSession->getQuote()->getShippingAddress();

        $this->assertSame((string)$shippingAddress->getTelephone(), $addressLines[count($addressLines) - 2]);
        $this->assertSame('business', end($addressLines));
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\SalesRule\Test\Fixture\Rule::class, ['coupon_code' => 'PLACEHOLDER10', 'simple_action' => \Magento\SalesRule\Model\Rule::BY_PERCENT_ACTION, 'discount_amount' => 10, 'extension_attributes' => []], as: 'rule')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\ApplyCoupon::class, ['cart_id' => '$cart.id$', 'coupon_codes' => ['PLACEHOLDER10']])]
    public function testItAddsDiscountRowWithCouponCodeAfterSubtotal(): void
    {
        $this->useCart('cart');

        $totals = $this->createViewModel()->getTotals();
        $codes = array_column($totals, 'code');
        $discount = array_column($totals, null, 'code')['discount'] ?? null;

        $this->assertNotNull($discount);
        $this->assertSame(array_search('sub', $codes, true) + 1, array_search('discount', $codes, true));
        $this->assertSame('PLACEHOLDER10', $discount['note']);
        $this->assertStringContainsString('-', $discount['value']);
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Customer\Test\Fixture\Customer::class, as: 'customer')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\CustomerCart::class, ['customer_id' => '$customer.id$'], as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testShippingIsTheInitialStepForLoggedInCustomer(): void
    {
        $customer = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get('customer');
        $this->customerSession->loginById($customer->getId());
        $this->useCart('cart');
        $this->setLoginStepInJsLayout();

        $this->assertTrue($this->createViewModel()->isInitialStep('shipping'));
        $this->assertFalse($this->createViewModel()->isInitialStep('payment'));
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Customer\Test\Fixture\Customer::class, ['addresses' => [['default_shipping' => true, 'default_billing' => false, 'city' => 'Shippingtown'], ['default_shipping' => false, 'default_billing' => true, 'city' => 'Billingtown']]], as: 'customer')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\CustomerCart::class, ['customer_id' => '$customer.id$'], as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItUsesCustomerDefaultBillingAddressForBillingDetails(): void
    {
        $customer = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get('customer');
        $this->customerSession->loginById($customer->getId());
        $this->useCart('cart');

        $viewModel = $this->createViewModel();
        $billingAddressLines = implode('|', $viewModel->getBillingAddressLines());

        $this->assertStringContainsString('Billingtown', $billingAddressLines);
        $this->assertStringNotContainsString('Shippingtown', $billingAddressLines);
        $this->assertTrue($viewModel->hasSeparateBillingAddress());
    }

    #[\Magento\TestFramework\Fixture\Config('payment/free/active', '1', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\Config('payment/checkmo/active', '1', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Virtual::class, ['price' => 0], as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItOffersOnlyFreePaymentForZeroTotalQuote(): void
    {
        $this->useCart('cart');

        $methods = $this->createViewModel()->getPaymentMethods();

        $this->assertSame(['free'], array_column($methods, 'code'));
        $this->assertTrue($methods[0]['active']);
    }

    #[\Magento\TestFramework\Fixture\Config('payment/checkmo/active', '1', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\Config('payment/banktransfer/active', '1', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Virtual::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItLeavesPaymentMethodUnselectedForVirtualQuote(): void
    {
        $this->useCart('cart');

        $methods = $this->createViewModel()->getPaymentMethods();

        $this->assertGreaterThan(1, count($methods));
        $this->assertNotContains(true, array_column($methods, 'active'));
    }

    #[\Magento\TestFramework\Fixture\Config('tax/cart_display/zero_tax', '1', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Virtual::class, as: 'product')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$'])]
    public function testItAddsZeroTaxRowWhenZeroTaxIsDisplayed(): void
    {
        $this->useCart('cart');

        $this->assertContains('tax', array_column($this->createViewModel()->getTotals(), 'code'));
    }

    protected function setLoginStepInJsLayout(): void
    {
        $this->processedJsLayout->setSerialized(json_encode([
            'components' => ['checkout' => ['children' => ['steps' => ['children' => [
                'login-or-guest' => ['component' => 'MageSuite_LoginOrGuestCheckoutStep/js/view/login-or-guest'],
            ]]]]],
        ]));
    }

    protected function setCustomAttributeFieldInJsLayout(string $code, array $options): void
    {
        $field = ['dataScope' => sprintf('shippingAddress.custom_attributes.%s', $code), 'options' => $options];

        $this->processedJsLayout->setSerialized(json_encode([
            'components' => ['checkout' => ['children' => ['steps' => ['children' => [
                'shipping-step' => ['children' => ['shippingAddress' => ['children' => [
                    'shipping-address-fieldset' => ['children' => [$code => $field]],
                ]]]],
            ]]]]],
        ]));
    }

    protected function resetSessions(): void
    {
        $this->customerSession->logout();
        $this->customerSession->setCustomerId(null);
        $this->checkoutSession->clearQuote();
        $this->checkoutSession->clearStorage();
    }

    protected function useCart(string $fixtureName): void
    {
        $cart = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get($fixtureName);
        $this->checkoutSession->setQuoteId($cart->getId());
    }

    protected function createViewModel(): \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder
    {
        return $this->objectManager->create(
            \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder::class,
            [
                'checkoutSession' => $this->checkoutSession,
                'customerSession' => $this->customerSession,
                'processedJsLayout' => $this->processedJsLayout,
                'addressLines' => $this->objectManager->create(
                    \MageSuite\ThemeHelpers\Model\Checkout\AddressLines::class,
                    ['customerSession' => $this->customerSession, 'processedJsLayout' => $this->processedJsLayout]
                ),
            ]
        );
    }
}
