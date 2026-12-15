<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\ViewModel\Checkout\Placeholder;

class CartItems implements \Magento\Framework\View\Element\Block\ArgumentInterface
{
    public const XML_PATH_MAX_ITEMS_DISPLAY_COUNT = 'checkout/options/max_items_display_count';
    public const XML_PATH_USE_QTY = 'checkout/cart_link/use_qty';
    public const THUMBNAIL_IMAGE_ID = 'mini_cart_product_thumbnail';
    protected const STORE_SCOPE = \Magento\Store\Model\ScopeInterface::SCOPE_STORE;

    public function __construct(
        protected \Magento\Checkout\Model\Session $checkoutSession,
        protected \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        protected \Magento\Framework\View\ConfigInterface $viewConfig,
        protected \Magento\Framework\Pricing\PriceCurrencyInterface $priceCurrency,
        protected \Magento\Catalog\Helper\Product\ConfigurationPool $productConfigurationPool,
        protected \Magento\Tax\Model\Config $taxConfig
    ) {
    }

    public function getItems(): array
    {
        $items = [];
        $visibleItems = array_slice($this->getQuote()->getAllVisibleItems(), -$this->getMaxItemsToDisplay());

        foreach ($visibleItems as $item) {
            $items[] = [
                'name' => (string)$item->getName(),
                'qty' => (float)$item->getQty(),
                'subtotal_excl_tax' => $this->formatPrice((float)$item->getRowTotal()),
                'subtotal_incl_tax' => $this->formatPrice((float)$item->getRowTotalInclTax()),
                'options' => $this->getItemOptions($item),
            ];
        }

        return $items;
    }

    public function getMaxItemsToDisplay(): int
    {
        return (int)$this->scopeConfig->getValue(self::XML_PATH_MAX_ITEMS_DISPLAY_COUNT, self::STORE_SCOPE);
    }

    public function isLimited(): bool
    {
        return $this->getMaxItemsToDisplay() < $this->getLineItemsCount();
    }

    public function getLineItemsCount(): int
    {
        return count($this->getQuote()->getAllVisibleItems());
    }

    public function getSummaryItemsCount(): float
    {
        $useQty = $this->scopeConfig->isSetFlag(self::XML_PATH_USE_QTY, self::STORE_SCOPE);

        return $useQty ? (float)$this->getQuote()->getItemsQty() : (float)$this->getLineItemsCount();
    }

    public function isItemPriceInclTaxDisplayed(): bool
    {
        return $this->taxConfig->displayCartPricesInclTax() || $this->taxConfig->displayCartPricesBoth();
    }

    public function isItemPriceExclTaxDisplayed(): bool
    {
        return $this->taxConfig->displayCartPricesExclTax() || $this->taxConfig->displayCartPricesBoth();
    }

    public function getThumbnailSize(): array
    {
        $attributes = $this->viewConfig->getViewConfig()->getMediaAttributes(
            'Magento_Catalog',
            \Magento\Catalog\Helper\Image::MEDIA_TYPE_CONFIG_NODE,
            self::THUMBNAIL_IMAGE_ID
        );

        return ['width' => (int)($attributes['width'] ?? 0), 'height' => (int)($attributes['height'] ?? 0)];
    }

    protected function getItemOptions(\Magento\Quote\Model\Quote\Item $item): array
    {
        $options = [];

        $configurationHelper = $this->productConfigurationPool->getByProductType($item->getProductType());

        foreach ($configurationHelper->getOptions($item) as $option) {
            $options[] = [
                'label' => (string)($option['label'] ?? ''),
                'value' => strip_tags(implode(', ', (array)($option['value'] ?? ''))),
            ];
        }

        return $options;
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
