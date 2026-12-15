<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Plugin\Magento\Checkout\Block\Onepage;

class CaptureProcessedJsLayout
{
    public function __construct(
        protected \MageSuite\ThemeHelpers\Model\Checkout\ProcessedJsLayout $processedJsLayout
    ) {
    }

    public function afterGetJsLayout(\Magento\Checkout\Block\Onepage $subject, string $result): string
    {
        $this->processedJsLayout->setSerialized($result);

        return $result;
    }
}
