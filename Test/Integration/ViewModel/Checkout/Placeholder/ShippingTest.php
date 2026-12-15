<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Test\Integration\ViewModel\Checkout\Placeholder;

#[\Magento\TestFramework\Fixture\AppArea('frontend')]
#[\Magento\TestFramework\Fixture\DbIsolation(true)]
class ShippingTest extends \PHPUnit\Framework\TestCase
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

    #[\Magento\TestFramework\Fixture\Config('general/country/default', 'DE', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\Config('general/region/state_required', 'US', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\Config('general/region/display_all', 0, 'store', 'default')]
    public function testItListsVisibleLabelledFieldsInSortOrderWithStreetLines(): void
    {
        $this->setJsLayout($this->getJsLayoutWithFieldset([
            'telephone' => ['label' => 'Phone', 'sortOrder' => '120', 'config' => ['notice' => 'For delivery questions.']],
            'company' => ['validation' => ['min_text_length' => '0']],
            'region_id' => ['label' => 'State', 'sortOrder' => '90', 'visible' => true],
            'region' => ['visible' => false],
            'street' => [
                'label' => 'Street',
                'sortOrder' => '70',
                'required' => true,
                'children' => [
                    ['label' => 'Street: Line 1', 'validation' => ['required-entry' => true]],
                    ['label' => 'Street: Line 2', 'validation' => []],
                ],
            ],
            'firstname' => ['label' => 'First Name', 'sortOrder' => '20', 'validation' => ['required-entry' => true]],
        ]));

        $fields = $this->createViewModel()->getFields();
        $expectedNames = ['shippingAddress.firstname', 'shippingAddress.street', 'shippingAddress.telephone'];

        $this->assertSame($expectedNames, array_column($fields, 'name'));
        $this->assertSame(['Street: Line 1', 'Street: Line 2'], $fields[1]['lines']);
        $this->assertTrue($fields[1]['required']);
        $this->assertSame('For delivery questions.', $fields[2]['notice']);
    }

    #[\Magento\TestFramework\Fixture\Config('general/country/default', 'US', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\Config('general/region/state_required', 'US', 'store', 'default')]
    public function testItRendersRegionFieldWhenDefaultCountryRequiresIt(): void
    {
        $this->setJsLayout($this->getJsLayoutWithFieldset([
            'region_id' => ['label' => 'State', 'sortOrder' => '90', 'visible' => true],
            'region' => ['visible' => false],
        ]));

        $this->assertSame(['shippingAddress.region_id'], array_column($this->createViewModel()->getFields(), 'name'));
    }

    #[\Magento\TestFramework\Fixture\Config('general/country/default', 'DE', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\Config('general/region/state_required', 'US', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\Config('general/region/display_all', 1, 'store', 'default')]
    public function testItRendersOptionalRegionFieldAsNotRequired(): void
    {
        $this->setJsLayout($this->getJsLayoutWithFieldset([
            'region_id' => ['label' => 'State', 'visible' => true, 'validation' => ['required-entry' => true]],
        ]));

        $fields = $this->createViewModel()->getFields();

        $this->assertSame(['shippingAddress.region_id'], array_column($fields, 'name'));
        $this->assertFalse($fields[0]['required']);
    }

    public function testItHidesBusinessOnlyFieldsUntilBusinessCustomerTypeIsChosen(): void
    {
        $this->setJsLayout($this->getJsLayoutWithFieldset([
            'customer_type' => ['label' => 'Type', 'options' => [['value' => 'private'], ['value' => 'business']]],
            'company' => ['label' => 'Company'],
            'vat_id' => ['label' => 'VAT'],
        ]));

        $privateFields = array_column($this->createViewModel()->getFields(), 'name');
        $this->checkoutSession->getQuote()->setData('customer_type', 'business');
        $businessFields = array_column($this->createViewModel()->getFields(), 'name');

        $this->assertSame(['shippingAddress.customer_type'], $privateFields);
        $this->assertCount(3, $businessFields);
    }

    public function testItDetectsEmailFieldMovedToFirstStep(): void
    {
        $this->setJsLayout($this->getJsLayoutWithFieldset([]));
        $this->assertFalse($this->createViewModel()->hasEmailOnFirstStep());

        $jsLayout = $this->getJsLayoutWithFieldset([]);
        $jsLayout['components']['checkout']['children']['steps']['children']['login-or-guest'] = [
            'children' => ['continue-as-guest' => ['children' => ['customer-email' => ['component' => 'email']]]],
        ];
        $this->setJsLayout($jsLayout);
        $this->assertTrue($this->createViewModel()->hasEmailOnFirstStep());
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Customer\Test\Fixture\Customer::class, ['addresses' => [['default_shipping' => false], ['default_shipping' => true]]], as: 'customer')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\CustomerCart::class, ['customer_id' => '$customer.id$'], as: 'cart')]
    public function testItMarksDefaultShippingAddressAsSelected(): void
    {
        $customer = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get('customer');
        $cart = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get('cart');
        $this->customerSession->loginById($customer->getId());
        $this->checkoutSession->setQuoteId($cart->getId());
        $this->setJsLayout($this->getJsLayoutWithFieldset([]));

        $viewModel = $this->createViewModel();
        $addresses = $viewModel->getCustomerAddresses();

        $this->assertTrue($viewModel->showAddressList());
        $this->assertSame([false, true], array_column($addresses, 'selected'));
        $this->assertNotEmpty($addresses[1]['lines']);
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Customer\Test\Fixture\Customer::class, ['addresses' => [['default_shipping' => false], ['default_shipping' => false]]], as: 'customer')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\CustomerCart::class, ['customer_id' => '$customer.id$'], as: 'cart')]
    public function testItSelectsNoAddressWhenSeveralExistWithoutDefault(): void
    {
        $customer = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get('customer');
        $cart = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get('cart');
        $this->customerSession->loginById($customer->getId());
        $this->checkoutSession->setQuoteId($cart->getId());
        $this->setJsLayout($this->getJsLayoutWithFieldset([]));

        $this->assertSame([false, false], array_column($this->createViewModel()->getCustomerAddresses(), 'selected'));
    }

    public function testItHidesAddressListForGuest(): void
    {
        $this->setJsLayout($this->getJsLayoutWithFieldset([]));

        $this->assertFalse($this->createViewModel()->showAddressList());
    }

    protected function getJsLayoutWithFieldset(array $fieldset): array
    {
        return [
            'components' => [
                'checkout' => [
                    'children' => [
                        'steps' => [
                            'children' => [
                                'shipping-step' => [
                                    'children' => [
                                        'shippingAddress' => [
                                            'children' => [
                                                'shipping-address-fieldset' => ['children' => $fieldset],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    protected function resetSessions(): void
    {
        $this->customerSession->logout();
        $this->customerSession->setCustomerId(null);
        $this->checkoutSession->clearQuote();
        $this->checkoutSession->clearStorage();
    }

    protected function setJsLayout(array $jsLayout): void
    {
        $this->processedJsLayout->setSerialized(json_encode($jsLayout));
    }

    protected function createViewModel(): \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\Shipping
    {
        return $this->objectManager->create(
            \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\Shipping::class,
            [
                'processedJsLayout' => $this->processedJsLayout,
                'checkoutSession' => $this->checkoutSession,
                'customerSession' => $this->customerSession,
            ]
        );
    }
}
