<?php

declare(strict_types=1);

namespace DoctrineModule\Form\Element;

use Jield\Form\Element\Select as SelectElement;
use Override;
use Webmozart\Assert\Assert;

/** @psalm-import-type ValueOptions from \Jield\Form\Element\Select */
class ObjectSelect extends SelectElement
{
    use GetProxy;

    #[Override]
    public function setOptions(iterable $options): static
    {
        $this->getProxy()->setOptions(options: Assert::isArray($options));

        return parent::setOptions(options: $options);
    }

    /** @return $this */
    #[Override]
    public function setOption(string $key, mixed $value): static
    {
        $this->getProxy()->setOptions(options: [$key => $value]);

        parent::setOption(key: $key, value: $value);
        return $this;
    }

    /**
     * {@inheritDoc}
     * @throws \RuntimeException
     */
    #[Override]
    public function setValue($value): static
    {
        $multiple = $this->getAttribute(key: 'multiple');

        if ($multiple !== true && $multiple !== 'multiple') {
            return parent::setValue(value: $this->getProxy()->getValue(value: $value));
        }

        return parent::setValue(value: $this->getProxy()->getValues($value));
    }

    /**
     * {@inheritDoc}
     *
     * @return ValueOptions
     * @throws \Exception
     */
    #[Override]
    public function getValueOptions(): array
    {
        if ($this->valueOptions !== []) {
            return $this->valueOptions;
        }

        /** @var ValueOptions $proxyValueOptions */
        $proxyValueOptions = $this->getProxy()->getValueOptions();

        if (!($proxyValueOptions === [])) {
            $this->setValueOptions(options: $proxyValueOptions);
        }

        return $this->valueOptions;
    }
}
