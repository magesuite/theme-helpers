<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Test\Integration\ViewModel\Checkout\Placeholder;

#[\Magento\TestFramework\Fixture\AppArea('frontend')]
#[\Magento\TestFramework\Fixture\DbIsolation(true)]
class CartItemsTest extends \PHPUnit\Framework\TestCase
{
    protected \Magento\TestFramework\ObjectManager $objectManager;
    protected \Magento\Checkout\Model\Session $checkoutSession;

    public function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\ObjectManager::getInstance();
        $this->checkoutSession = $this->objectManager->create(\Magento\Checkout\Model\Session::class);
    }

    #[\Magento\TestFramework\Fixture\Config('checkout/options/max_items_display_count', '2', 'store', 'default')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['name' => 'First'], as: 'first')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['name' => 'Second'], as: 'second')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Catalog\Test\Fixture\Product::class, ['name' => 'Third'], as: 'third')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\GuestCart::class, as: 'cart')]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$first.id$'])]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$second.id$'])]
    #[\Magento\TestFramework\Fixture\DataFixture(\Magento\Quote\Test\Fixture\AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$third.id$'])]
    public function testItShowsOnlyTheLastConfiguredNumberOfItems(): void
    {
        $this->useCart('cart');

        $viewModel = $this->createViewModel();

        $this->assertSame(['Second', 'Third'], array_column($viewModel->getItems(), 'name'));
        $this->assertTrue($viewModel->isLimited());
        $this->assertSame(3, $viewModel->getLineItemsCount());
    }

    protected function useCart(string $fixtureName): void
    {
        $cart = \Magento\TestFramework\Fixture\DataFixtureStorageManager::getStorage()->get($fixtureName);
        $this->checkoutSession->setQuoteId($cart->getId());
    }

    protected function createViewModel(): \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\CartItems
    {
        return $this->objectManager->create(
            \MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder\CartItems::class,
            ['checkoutSession' => $this->checkoutSession]
        );
    }
}
