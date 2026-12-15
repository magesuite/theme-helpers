<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Test\Integration\ViewModel\Checkout\Placeholder;

#[\Magento\TestFramework\Fixture\AppArea('frontend')]
#[\Magento\TestFramework\Fixture\DbIsolation(true)]
class LoginOrGuestTest extends \PHPUnit\Framework\TestCase
{
    protected \Magento\TestFramework\ObjectManager $objectManager;
    protected \Magento\Customer\Model\Session $customerSession;
    protected \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout $processedJsLayout;

    public function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\ObjectManager::getInstance();
        $this->customerSession = $this->objectManager->get(\Magento\Customer\Model\Session::class);
        $this->processedJsLayout = $this->objectManager->create(
            \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout::class
        );
        $this->resetCustomerSession();
    }

    public function tearDown(): void
    {
        $this->resetCustomerSession();
    }

    public function testItRendersForGuestWhenLoginStepIsInLayout(): void
    {
        $this->setJsLayout($this->getJsLayoutWithLoginStep([]));

        $this->assertTrue($this->createViewModel()->shouldRender());
    }

    public function testItDoesNotRenderWhenLoginStepIsMissingFromLayout(): void
    {
        $this->setJsLayout(['components' => ['checkout' => ['children' => ['steps' => ['children' => []]]]]]);

        $this->assertFalse($this->createViewModel()->shouldRender());
    }

    public function testItDoesNotRenderWhenLoginStepComponentIsDisabled(): void
    {
        $jsLayout = $this->getJsLayoutWithLoginStep([]);
        $jsLayout['components']['checkout']['children']['steps']['children']['login-or-guest']['config'] = ['componentDisabled' => true];
        $this->setJsLayout($jsLayout);

        $this->assertFalse($this->createViewModel()->shouldRender());
    }

    public function testItHidesGuestEmailFieldWhenItsParentIsDisabled(): void
    {
        $this->setJsLayout($this->getJsLayoutWithLoginStep([
            'continue-as-guest' => [
                'config' => ['componentDisabled' => true],
                'children' => ['customer-email' => ['component' => 'Magento_Checkout/js/view/form/element/email']],
            ],
        ]));

        $this->assertFalse($this->createViewModel()->showEmailFieldForGuest());
    }

    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Customer\Test\Fixture\Customer::class, as: 'customer')]
    public function testItDoesNotRenderForLoggedInCustomer(): void
    {
        $customer = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get('customer');
        $this->customerSession->loginById($customer->getId());
        $this->setJsLayout($this->getJsLayoutWithLoginStep([]));

        $this->assertFalse($this->createViewModel()->shouldRender());
    }

    public function testItAddsColumnForRegisterSection(): void
    {
        $this->setJsLayout($this->getJsLayoutWithLoginStep([]));
        $this->assertSame(2, $this->createViewModel()->getColumnCount());

        $this->setJsLayout($this->getJsLayoutWithLoginStep([
            'register-new-account' => ['component' => 'MageSuite_LoginOrGuestCheckoutStep/js/view/register-new-account'],
        ]));
        $this->assertSame(3, $this->createViewModel()->getColumnCount());

        $this->setJsLayout($this->getJsLayoutWithLoginStep([
            'register-new-account' => ['config' => ['componentDisabled' => true]],
        ]));
        $this->assertSame(2, $this->createViewModel()->getColumnCount());
    }

    protected function getJsLayoutWithLoginStep(array $children): array
    {
        return [
            'components' => [
                'checkout' => [
                    'children' => [
                        'steps' => [
                            'children' => [
                                'login-or-guest' => [
                                    'component' => 'MageSuite_LoginOrGuestCheckoutStep/js/view/login-or-guest',
                                    'children' => $children,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    protected function resetCustomerSession(): void
    {
        $this->customerSession->logout();
        $this->customerSession->setCustomerId(null);
    }

    protected function setJsLayout(array $jsLayout): void
    {
        $this->processedJsLayout->setSerialized(json_encode($jsLayout));
    }

    protected function createViewModel(): \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\LoginOrGuest
    {
        return $this->objectManager->create(
            \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\LoginOrGuest::class,
            ['processedJsLayout' => $this->processedJsLayout, 'customerSession' => $this->customerSession]
        );
    }
}
