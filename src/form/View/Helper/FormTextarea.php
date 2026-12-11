<?php

declare(strict_types=1);

namespace Jield\Form\View\Helper;

use Jield\Form\ElementInterface;
use Jield\Form\Exception;
use Webmozart\Assert\Assert;

use function sprintf;

class FormTextarea extends AbstractHelper
{
    /**
     * Attributes valid for the input tag
     */
    protected array $validTagAttributes = [
        'autocomplete' => true,
        'autofocus' => true,
        'cols' => true,
        'dirname' => true,
        'disabled' => true,
        'form' => true,
        'inputmode' => true,
        'maxlength' => true,
        'minlength' => true,
        'name' => true,
        'placeholder' => true,
        'readonly' => true,
        'required' => true,
        'rows' => true,
        'wrap' => true,
    ];

    /**
     * Invoke helper as functor
     *
     * Proxies to {@link render()}.
     *
     * @template T as null|ElementInterface
     * @psalm-param T $element
     * @psalm-return (T is null ? static : string)
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __invoke(?ElementInterface $element = null): string|static
    {
        if (!$element) {
            return $this;
        }

        return $this->render(element: $element);
    }

    /**
     * Render a form <textarea> element from the provided $element
     *
     * @throws Exception\DomainException
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function render(ElementInterface $element): string
    {
        $name = $element->getName();
        if ($name === null || $name === '') {
            throw new Exception\DomainException(message: sprintf(
                '%s requires that the element has an assigned name; none discovered',
                __METHOD__,
            ));
        }

        $attributes = $element->getAttributes();
        $attributes['name'] = $name;
        $content = (string) $element->getValue();
        $escapeHtml = $this->getEscapeHtmlHelper();

        return sprintf(
            '<textarea %s>%s</textarea>',
            $this->createAttributesString(attributes: $attributes),
            Assert::nullOrScalar($escapeHtml(value: $content)),
        );
    }
}
