<?php

declare(strict_types=1);

namespace Jield\Form\Annotation;

use ArrayAccess;
use Jield\Form\Element\Collection;
use Jield\Form\Fieldset;
use Jield\Form\InputFilterProviderFieldset;
use Laminas\EventManager\EventInterface;
use Laminas\EventManager\EventManagerInterface;
use Laminas\InputFilter\InputFilter;
use Laminas\Stdlib\ArrayObject;
use Laminas\Stdlib\ArrayUtils;
use Webmozart\Assert\Assert;

use function array_merge;
use function assert;
use function is_array;

/**
 * Default listeners for element annotations
 *
 * Defines and attaches a set of default listeners for element annotations
 * (which are defined on object properties). These include:
 *
 * - AllowEmpty
 * - Attributes
 * - ErrorMessage
 * - Filter
 * - Flags
 * - Input
 * - Hydrator
 * - Object and Instance (the latter is preferred starting in 2.4)
 * - Required
 * - Type
 * - Validator
 *
 * See the individual annotation classes for more details. The handlers registered
 * work with the annotation values, as well as the element and input specification
 * passed in the event object.
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
// @mago-expect lint:kan-defect(1)
// @mago-expect lint:too-many-methods(1)
final class ElementAnnotationsListener extends AbstractAnnotationsListener
{
    /**
     * phpcs:disable Generic.Files.LineLength
     *
     * @inheritDoc
     */
    public function attach(EventManagerInterface $events, $priority = 1)
    {
        $this->listeners[] = $events->attach('configureElement', $this->handleAllowEmptyAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleAttributesAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleComposedObjectAnnotation(...), $priority);
        $this->listeners[] = $events->attach(
            'configureElement',
            $this->handleContinueIfEmptyAnnotation(...),
            $priority,
        );
        $this->listeners[] = $events->attach('configureElement', $this->handleErrorMessageAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleFilterAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleFlagsAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleHydratorAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleInputAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleInstanceAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleOptionsAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleRequiredAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleTypeAnnotation(...), $priority);
        $this->listeners[] = $events->attach('configureElement', $this->handleValidatorAnnotation(...), $priority);

        $this->listeners[] = $events->attach('discoverName', $this->handleNameAnnotation(...), $priority);
        $this->listeners[] = $events->attach('discoverName', $this->discoverFallbackName(...), $priority);

        $this->listeners[] = $events->attach('checkForExclude', $this->handleExcludeAnnotation(...), $priority);
    }

    /**
     * Handle the AllowEmpty annotation
     *
     * Sets the allow_empty flag on the input specification array.
     */
    public function handleAllowEmptyAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof AllowEmpty) {
            return;
        }

        $inputSpec = Assert::isArrayAccessible($e->getParam('inputSpec') ?? []);
        $inputSpec['allow_empty'] = true;
    }

    /**
     * Handle the Attributes annotation
     *
     * Sets the attributes array of the element specification.
     */
    public function handleAttributesAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Attributes) {
            return;
        }

        $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
        $spec = Assert::isArrayAccessible($elementSpec['spec'] ?? []);
        $spec['attributes'] = array_merge(Assert::isArray($spec['attributes'] ?? []), $annotation->getAttributes());
        $elementSpec['spec'] = $spec;
    }

    /**
     * Allow creating fieldsets from composed entity properties
     *
     * @throws \ReflectionException
     */
    public function handleComposedObjectAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof ComposedObject) {
            return;
        }

        $class = Assert::classExists($annotation->getComposedObject());
        $annotationManager = Assert::isInstanceOf($e->getTarget(), AbstractBuilder::class);
        $specification = ArrayUtils::iteratorToArray($annotationManager->getFormSpecification($class));

        /** @mago-var mixed $name */
        $name = $e->getParam('name');
        $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
        $spec = Assert::isArrayAccessible($elementSpec['spec'] ?? []);
        if ($annotation->isCollection()) {
            // Compose specification as a fieldset into parent form/fieldset
            if (($specification['type'] ?? null) === null) {
                //use input filter provider fieldset so we can compose the input filter into the fieldset
                //it is assumed that if someone uses a custom fieldset, they will take care of the input
                //filtering themselves or consume the input_filter_spec option.
                $specification['type'] = InputFilterProviderFieldset::class;
            }
            $inputFilter = Assert::isArrayAccessible($specification['input_filter'] ?? []);
            if (($inputFilter['type'] ?? null) === null) {
                $inputFilter['type'] = InputFilter::class;
            }
            unset($specification['input_filter']);
            $spec['type'] = Collection::class;
            $spec['name'] = $name;
            /** @mago-var mixed $targetElementOptions */
            $targetElementOptions = $specification['options'] ?? [];
            assert(is_array($targetElementOptions), 'Expected is_array($targetElementOptions).');
            $targetElementOptions['input_filter_spec'] = $inputFilter;
            $targetElementOptions['target_type'] = $class;
            $specification['options'] = $targetElementOptions;
            $options = new ArrayObject($this->mergeOptions($spec, $annotation));
            $options['target_element'] = $specification;
            $spec['options'] = $options;
            if (($specification['hydrator'] ?? null) !== null) {
                $spec['hydrator'] = $specification['hydrator'];
            }
            $elementSpec['spec'] = $spec;
            return;
        }
        $this->composeInputFilter($e, $specification);
        unset($specification['input_filter']);
        // Compose specification as a fieldset into parent form/fieldset
        if (($specification['type'] ?? null) === null) {
            $specification['type'] = Fieldset::class;
        }
        if (($spec['options'] ?? null) !== null) {
            $specification['options'] ??= [];
            $specification['options'] = array_merge(
                Assert::isArray($spec['options']),
                Assert::isArray($specification['options']),
            );
        }
        // Add element spec:
        $specification['name'] = $name;
        $specification['options'] = new ArrayObject($this->mergeOptions($specification, $annotation));
        $elementSpec['spec'] = $specification;
    }

    private function composeInputFilter(EventInterface $e, array $specification): void
    {
        // Compose input filter into parent input filter
        $composedInputFilter = Assert::isArrayAccessible($specification['input_filter'] ?? []);
        if (($composedInputFilter['type'] ?? null) === null) {
            $composedInputFilter['type'] = InputFilter::class;
        }
        $inputSpec = Assert::isInstanceOf($e->getParam('inputSpec'), \ArrayObject::class);
        $inputSpec->exchangeArray(match (true) {
            is_array($composedInputFilter) => $composedInputFilter,
            $composedInputFilter instanceof \ArrayObject,
            $composedInputFilter instanceof \ArrayIterator,
                => $composedInputFilter->getArrayCopy(),
            default => get_mangled_object_vars($composedInputFilter),
        });
    }

    /**
     * Handle the ContinueIfEmpty annotation
     *
     * Sets the continue_if_empty flag on the input specification array.
     */
    public function handleContinueIfEmptyAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof ContinueIfEmpty) {
            return;
        }

        $inputSpec = Assert::isArrayAccessible($e->getParam('inputSpec') ?? []);
        $inputSpec['continue_if_empty'] = true;
    }

    /**
     * Handle the ErrorMessage annotation
     *
     * Sets the error_message of the input specification.
     */
    public function handleErrorMessageAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof ErrorMessage) {
            return;
        }

        $inputSpec = Assert::isArrayAccessible($e->getParam('inputSpec') ?? []);
        $inputSpec['error_message'] = $annotation->getMessage();
    }

    /**
     * Determine if the element has been marked to exclude from the definition
     */
    public function handleExcludeAnnotation(EventInterface $e): bool
    {
        /** @mago-var mixed $annotations */
        $annotations = $e->getParam('annotations');
        assert($annotations instanceof AnnotationCollection, 'Expected $annotations instanceof AnnotationCollection.');

        if ($annotations->hasAnnotation(Exclude::class)) {
            return true;
        }
        return false;
    }

    /**
     * Handle the Filter annotation
     *
     * Adds a filter to the filter chain specification for the input.
     */
    public function handleFilterAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Filter) {
            return;
        }

        $inputSpec = Assert::isArrayAccessible($e->getParam('inputSpec') ?? []);
        $filters = Assert::isArrayAccessible($inputSpec['filters'] ?? []);
        $filters[] = $annotation->getFilterSpecification();
        $inputSpec['filters'] = $filters;
    }

    /**
     * Handle the Flags annotation
     *
     * Sets the element flags in the specification (used typically for setting
     * priority).
     */
    public function handleFlagsAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Flags) {
            return;
        }

        $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
        $elementSpec['flags'] = $annotation->getFlags();
    }

    /**
     * Handle the Hydrator annotation
     *
     * Sets the hydrator class to use in the fieldset specification.
     */
    public function handleHydratorAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Hydrator) {
            return;
        }

        $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
        $spec = Assert::isArrayAccessible($elementSpec['spec'] ?? []);
        $spec['hydrator'] = $annotation->getHydratorSpecification();
        $elementSpec['spec'] = $spec;
    }

    /**
     * Handle the Input annotation
     *
     * Sets the filter specification for the current element to the specified
     * input class name.
     */
    public function handleInputAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Input) {
            return;
        }

        $inputSpec = Assert::isArrayAccessible($e->getParam('inputSpec') ?? []);
        $inputSpec['type'] = $annotation->getInput();
    }

    /**
     * Handle the Instance annotations
     *
     * Sets the object to bind to the form or fieldset
     */
    public function handleInstanceAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Instance) {
            return;
        }

        $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
        $spec = Assert::isArrayAccessible($elementSpec['spec'] ?? []);
        $spec['object'] = $annotation->getInstance();
        $elementSpec['spec'] = $spec;
    }

    /**
     * Handle the Options annotation
     *
     * Sets the element options in the specification.
     */
    public function handleOptionsAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Options) {
            return;
        }

        $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
        $spec = Assert::isArrayAccessible($elementSpec['spec'] ?? []);
        $spec['options'] = $this->mergeOptions($spec, $annotation);
        $elementSpec['spec'] = $spec;
    }

    /**
     * Handle the Required annotation
     *
     * Sets the required flag on the input based on the annotation value.
     */
    public function handleRequiredAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Required) {
            return;
        }

        $required = $annotation->getRequired();
        $inputSpec = Assert::isArrayAccessible($e->getParam('inputSpec') ?? []);
        $inputSpec['required'] = $required;

        if ($required) {
            $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
            $spec = Assert::isArrayAccessible($elementSpec['spec'] ?? []);
            $attributes = Assert::isArrayAccessible($spec['attributes'] ?? []);
            $attributes['required'] = 'required';
            $spec['attributes'] = $attributes;
            $elementSpec['spec'] = $spec;
        }
    }

    /**
     * Handle the Type annotation
     *
     * Sets the element class type to use in the element specification.
     */
    public function handleTypeAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Type) {
            return;
        }

        $elementSpec = Assert::isArrayAccessible($e->getParam('elementSpec') ?? []);
        $spec = Assert::isArrayAccessible($elementSpec['spec'] ?? []);
        $spec['type'] = $annotation->getType();
        $elementSpec['spec'] = $spec;
    }

    /**
     * Handle the Validator annotation
     *
     * Adds a validator to the validator chain of the input specification.
     */
    public function handleValidatorAnnotation(EventInterface $e): void
    {
        /** @mago-var mixed $annotation */
        $annotation = $e->getParam('annotation');
        if (!$annotation instanceof Validator) {
            return;
        }

        $inputSpec = Assert::isArrayAccessible($e->getParam('inputSpec') ?? []);
        $validators = Assert::isArrayAccessible($inputSpec['validators'] ?? []);
        $validators[] = $annotation->getValidatorSpecification();
        $inputSpec['validators'] = $validators;
    }

    private function mergeOptions(array|ArrayAccess $spec, ComposedObject|Options $annotation): array
    {
        /** @mago-var mixed $options */
        $options = $spec['options'] ?? null;
        if ($options instanceof ArrayObject) {
            $options = $options->getArrayCopy();
        }

        return is_array($options) ? array_merge($options, $annotation->getOptions()) : $annotation->getOptions();
    }
}
