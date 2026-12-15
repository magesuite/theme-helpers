<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Block\Checkout;

class Placeholder extends \Magento\Framework\View\Element\Template
{
    public function __construct(
        \Magento\Framework\View\Element\Template\Context $context,
        protected \Psr\Log\LoggerInterface $logger,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _toHtml(): string
    {
        try {
            return parent::_toHtml();
        } catch (\Throwable $exception) {
            $this->logger->error(
                sprintf('Checkout step placeholder %s was not rendered', $this->getNameInLayout()),
                ['exception' => $exception]
            );

            return '';
        }
    }
}
