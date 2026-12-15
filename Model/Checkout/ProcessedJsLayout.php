<?php

declare(strict_types=1);

namespace MageSuite\ThemeHelpers\Model\Checkout;

class ProcessedJsLayout
{
    protected string $serializedJsLayout = '';
    protected ?array $jsLayout = null;

    public function __construct(
        protected \Magento\Framework\Serialize\SerializerInterface $serializer
    ) {
    }

    public function setSerialized(string $serializedJsLayout): void
    {
        $this->serializedJsLayout = $serializedJsLayout;
        $this->jsLayout = null;
    }

    public function getComponent(string $path): array
    {
        $component = $this->getJsLayout();

        foreach (explode('/', $path) as $key) {
            $component = $component['children'][$key] ?? $component[$key] ?? null;

            if (!is_array($component)) {
                return [];
            }
        }

        return $component;
    }

    public function hasEnabledComponent(string $path): bool
    {
        $component = $this->getJsLayout();

        foreach (explode('/', $path) as $key) {
            $component = $component['children'][$key] ?? $component[$key] ?? null;

            if (!is_array($component) || $this->isDisabled($component)) {
                return false;
            }
        }

        return true;
    }

    protected function isDisabled(array $component): bool
    {
        $config = $component['config'] ?? [];

        return ($component['componentDisabled'] ?? false) === true || ($config['componentDisabled'] ?? false) === true;
    }

    protected function getJsLayout(): array
    {
        if ($this->jsLayout === null) {
            $this->jsLayout = $this->unserializeJsLayout();
        }

        return $this->jsLayout;
    }

    protected function unserializeJsLayout(): array
    {
        if ($this->serializedJsLayout === '') {
            return [];
        }

        return (array)$this->serializer->unserialize($this->serializedJsLayout);
    }
}
