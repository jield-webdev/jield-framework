<?php

declare(strict_types=1);

namespace Jield\Form;

use Jield\Form\Element\CollectionInterface;
use Jield\Stdlib\InputFilterValidator;
use Laminas\Hydrator\HydratorInterface;
use Laminas\InputFilter\CollectionInputFilter;
use Laminas\InputFilter\InputFilter;
use Laminas\InputFilter\InputFilterInterface;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\InputFilter\InputFilterValidationResult;
use Laminas\InputFilter\InputInterface;
use Laminas\InputFilter\InputProviderInterface;
use Laminas\InputFilter\MutableInputInterface;
use Laminas\InputFilter\ReplaceableInputInterface;
use Laminas\Stdlib\ArrayUtils;
use Traversable;
use Webmozart\Assert\Assert;

use function array_key_exists;
use function array_keys;
use function assert;
use function in_array;
use function is_array;
use function is_object;
use function iterator_to_array;
use function sprintf;

/**
 * @template TFilteredValues of array<array-key, mixed>
 * @implements FormInterface<TFilteredValues>
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
// @mago-expect lint:kan-defect(1)
// @mago-expect lint:too-many-methods(1)
// @mago-expect lint:too-many-properties(1)
class Form extends Fieldset implements FormInterface
{
    /** @var array<string, scalar|null> */
    protected array $attributes = [
        'method' => 'POST',
    ];

    /**
     * How to bind values to the attached object
     */
    protected int $bindAs = FormInterface::VALUES_NORMALIZED;

    /**
     * Whether or not to bind values to the bound object on successful validation
     */
    protected int $bindOnValidate = FormInterface::BIND_ON_VALIDATE;

    /**
     * Base fieldset to use for hydrating (if none specified, directly hydrate elements)
     */
    protected ?FieldsetInterface $baseFieldset = null;

    /**
     * Data being validated
     */
    protected ?array $data = null;

    protected ?InputFilterInterface $filter = null;

    /**
     * Whether or not to automatically scan for input filter defaults on
     * attached fieldsets and elements
     */
    protected bool $useInputFilterDefaults = true;

    /**
     * Has the input filter defaults been added already ?
     */
    protected bool $hasAddedInputFilterDefaults = false;

    /**
     * Whether or not validation has occurred
     */
    protected bool $hasValidated = false;

    /**
     * Result of last validation operation
     */
    protected bool $isValid = false;

    /** @var InputFilterValidationResult<array<array-key, mixed>>|null */
    protected ?InputFilterValidationResult $validationResult = null;

    /**
     * Is the form prepared ?
     */
    protected bool $isPrepared = false;

    /**
     * Prefer form input filter over input filter defaults
     */
    protected bool $preferFormInputFilter = true;

    /**
     * Has preferFormInputFilter been set with setPreferFormInputFilter?
     */
    protected bool $hasSetPreferFormInputFilter = false;

    /**
     * Are the form elements/fieldsets wrapped by the form name ?
     */
    protected bool $wrapElements = false;

    /**
     * Validation group, if any
     */
    protected ?array $validationGroup = null;

    /**
     * Set options for a form. Accepted options are:
     * - prefer_form_input_filter: is form input filter is preferred?
     *
     * @throws Exception\InvalidArgumentException
     */
    public function setOptions(iterable $options): static
    {
        parent::setOptions(options: $options);

        if (($this->options['prefer_form_input_filter'] ?? null) !== null) {
            $this->setPreferFormInputFilter(preferFormInputFilter: Assert::boolean(
                $this->options['prefer_form_input_filter'],
            ));
        }

        if (($this->options['use_input_filter_defaults'] ?? null) !== null) {
            $this->setUseInputFilterDefaults(useInputFilterDefaults: Assert::boolean(
                $this->options['use_input_filter_defaults'],
            ));
        }

        return $this;
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws Exception\ExceptionInterface
     * @throws \Laminas\InputFilter\Exception\RuntimeException
     * @throws \ReflectionException
     */
    public function add(Traversable|ElementInterface|array $elementOrFieldset, array $flags = []): static
    {
        // Resolve the factory specification here as well: if
        // $elementOrFieldset is an array, it is passed by value, and we don't get back the concrete ElementInterface
        if (
            is_array(value: $elementOrFieldset)
            || $elementOrFieldset instanceof Traversable
            && !$elementOrFieldset instanceof ElementInterface
        ) {
            $factory = $this->getFormFactory();
            $elementOrFieldset = $factory->create(spec: $elementOrFieldset);
        }

        parent::add(elementOrFieldset: $elementOrFieldset, flags: $flags);

        if ($elementOrFieldset instanceof Fieldset && $elementOrFieldset->useAsBaseFieldset()) {
            $this->baseFieldset = $elementOrFieldset;
        }

        return $this;
    }

    /**
     * Ensures state is ready for use
     *
     * Marshalls the input filter, to ensure validation error messages are
     * available, and prepares any elements and/or fieldsets that require
     * preparation.
     *
     * @throws \Exception
     */
    // Keep the coordinated parsing or rendering steps of this compatibility method together.
    // @mago-expect lint:halstead(1)
    public function prepare(): static
    {
        if ($this->isPrepared) {
            return $this;
        }

        $this->getInputFilter();

        // If the user wants to, elements names can be wrapped by the form's name
        // These alternatives are mutually exclusive; the following code consumes the selected state.
        // @mago-expect lint:no-else-clause(1)
        if ($this->wrapElements()) {
            $this->prepareElement(form: $this);
        } else {
            foreach ($this->getIterator() as $elementOrFieldset) {
                if ($elementOrFieldset instanceof Form) {
                    $elementOrFieldset->prepare();
                    continue;
                }
                if ($elementOrFieldset instanceof ElementPrepareAwareInterface) {
                    $elementOrFieldset->prepareElement(form: $this);
                    continue;
                }
            }
        }

        $this->isPrepared = true;
        return $this;
    }

    /**
     * Ensures state is ready for use. Here, we append the name of the fieldsets to every elements in order to avoid
     * name clashes if the same fieldset is used multiple times
     */
    public function prepareElement(FormInterface $form): void
    {
        $name = $this->getName();

        foreach ($this->iterator as $elementOrFieldset) {
            if ($form instanceof Form && $form->wrapElements()) {
                $elementOrFieldset->setName(name: (string) $name . '[' . (string) $elementOrFieldset->getName() . ']');
            }

            // Recursively prepare elements
            if ($elementOrFieldset instanceof ElementPrepareAwareInterface) {
                $elementOrFieldset->prepareElement(form: $form);
            }
        }
    }

    /**
     * Set data to validate and/or populate elements
     *
     * Typically, also passes data on to the composed input filter.
     *
     * @throws Exception\InvalidArgumentException
     */
    public function setData(iterable $data): static
    {
        if ($data instanceof Traversable) {
            $data = ArrayUtils::iteratorToArray(iterator: $data);
        }

        $this->hasValidated = false;
        $this->data = $data;
        $this->populateValues(data: $data);

        return $this;
    }

    /**
     * Bind an object to the form
     *
     * Ensures the object is populated with validated values.
     *
     * @throws Exception\InvalidArgumentException
     * @throws \ReflectionException
     */
    public function bind(object $object, int $flags = FormInterface::VALUES_NORMALIZED): static
    {
        if (
            !in_array(
                needle: $flags,
                haystack: [FormInterface::VALUES_NORMALIZED, FormInterface::VALUES_RAW],
                strict: true,
            )
        ) {
            throw new Exception\InvalidArgumentException(message: sprintf(
                '%s expects the $flags argument to be one of "%s" or "%s"; received "%s"',
                __METHOD__,
                'Jield\Form\FormInterface::VALUES_NORMALIZED',
                'Jield\Form\FormInterface::VALUES_RAW',
                $flags,
            ));
        }

        if ($this->baseFieldset !== null) {
            $this->baseFieldset->setObject(object: $object);
        }

        $this->bindAs = $flags;
        $this->setObject(object: $object);

        $data = $this->extract();

        $this->populateValues(data: $data, onlyBase: true);

        return $this;
    }

    /**
     * Set the hydrator to use when binding an object to the element
     */
    public function setHydrator(HydratorInterface $hydrator): static
    {
        if ($this->baseFieldset !== null) {
            $this->baseFieldset->setHydrator(hydrator: $hydrator);
        }

        return parent::setHydrator(hydrator: $hydrator);
    }

    /**
     * Bind values to the bound object
     *
     * @throws \Exception
     */
    // Keep the coordinated parsing or rendering steps of this compatibility method together.
    // @mago-expect lint:halstead(1)
    public function bindValues(array $values = [], ?array $validationGroup = null): mixed
    {
        if (!is_object(value: $this->object)) {
            if ($this->baseFieldset === null || $this->baseFieldset->allowValueBinding() === false) {
                return null;
            }
        }
        // These alternatives are mutually exclusive; the following code consumes the selected state.
        // @mago-expect lint:no-else-clause(1)
        if (!$this->hasValidated() && !($values === [])) {
            $this->setData(data: $values);
            if (!$this->isValid()) {
                return null;
            }
        } elseif (!$this->isValid) {
            return null;
        }

        $validationResult = $this->validationResult ?? throw new Exception\DomainException(
            'No validation result is available for binding.',
        );
        $data = match ($this->bindAs) {
            FormInterface::VALUES_RAW => $validationResult->rawValue(),
            default => $validationResult->value(),
        };

        $data = $this->prepareBindData(values: $data, match: Assert::isArray($this->data));
        $validationGroup = $this->getValidationGroup();
        // If there is a base fieldset, only hydrate beginning from the base fieldset
        if ($this->baseFieldset !== null) {
            $name = Assert::string($this->baseFieldset->getName());
            /** @mago-var mixed $object */
            $object = $this->baseFieldset->bindValues(
                Assert::isArray($data[$name] ?? []),
                Assert::nullOrIsArray($validationGroup[$name] ?? []),
            );
            Assert::true($object === null || is_array($object) || is_object($object));
            $this->object = $object;
            return null;
        }
        /** @mago-var mixed $object */
        $object = parent::bindValues(values: $data, validationGroup: $validationGroup);
        Assert::true($object === null || is_array($object) || is_object($object));
        $this->object = $object;
        return null;
    }

    /**
     * Parse filtered values and return only posted fields for binding
     */
    protected function prepareBindData(array $values, array $match): array
    {
        $data = [];
        /** @mago-var mixed $value */
        foreach ($values as $name => $value) {
            if (!array_key_exists(key: $name, array: $match)) {
                continue;
            }

            $data[$name] = is_array(value: $value) && is_array(value: $match[$name])
                ? $this->prepareBindData(values: $value, match: $match[$name])
                : $value;
        }
        return $data;
    }

    /**
     * Set flag indicating whether or not to bind values on successful validation
     *
     * @throws Exception\InvalidArgumentException
     */
    public function setBindOnValidate(int $bindOnValidateFlag): static
    {
        if (
            !in_array(needle: $bindOnValidateFlag, haystack: [self::BIND_ON_VALIDATE, self::BIND_MANUAL], strict: true)
        ) {
            throw new Exception\InvalidArgumentException(message: sprintf(
                '%s expects the flag to be one of %s::%s or %s::%s',
                __METHOD__,
                static::class,
                'BIND_ON_VALIDATE',
                static::class,
                'BIND_MANUAL',
            ));
        }
        $this->bindOnValidate = $bindOnValidateFlag;
        return $this;
    }

    /**
     * Will we bind values to the bound object on successful validation?
     */
    public function bindOnValidate(): bool
    {
        return static::BIND_ON_VALIDATE === $this->bindOnValidate;
    }

    /**
     * Set the base fieldset to use when hydrating
     *
     * @throws Exception\InvalidArgumentException
     */
    public function setBaseFieldset(FieldsetInterface $baseFieldset): static
    {
        $this->baseFieldset = $baseFieldset;
        return $this;
    }

    /**
     * Get the base fieldset to use when hydrating
     */
    public function getBaseFieldset(): ?FieldsetInterface
    {
        return $this->baseFieldset;
    }

    /**
     * Check if the form has been validated
     */
    public function hasValidated(): bool
    {
        return $this->hasValidated;
    }

    /**
     * Validate the form
     *
     * Typically, will proxy to the composed input filter.
     *
     * @throws \Exception
     */
    // Keep the coordinated parsing or rendering steps of this compatibility method together.
    // @mago-expect lint:halstead(1)
    public function isValid(): bool
    {
        if ($this->hasValidated) {
            return $this->isValid;
        }

        $this->isValid = false;

        if (!is_array(value: $this->data) && !is_object(value: $this->object)) {
            throw new Exception\DomainException(message: sprintf(
                '%s is unable to validate as there is no data currently set',
                __METHOD__,
            ));
        }

        if (!is_array(value: $this->data)) {
            $data = $this->extract();
            $this->populateValues(data: $data, onlyBase: true);
            $this->data = $data;
        }

        $filter = $this->getInputFilter();

        $validationGroup = $this->getValidationGroup();
        if ($validationGroup !== null) {
            $this->prepareValidationGroup(
                formOrFieldset: $this,
                data: Assert::isArray($this->data),
                validationGroup: $validationGroup,
            );
        }

        $this->validationResult = InputFilterValidator::validate(
            $filter,
            Assert::isArray($this->data),
            $validationGroup,
        );
        $result = $this->validationResult->valid();
        $this->isValid = $result;
        $this->hasValidated = true;

        if ($result && $this->bindOnValidate()) {
            $this->bindValues();
        }

        if (!$result) {
            $this->setMessages(messages: $this->validationResult->getMessages()->toArray());
        }

        return $result;
    }

    /**
     * Retrieve the validated data
     *
     * By default, retrieves normalized values; pass one of the
     * FormInterface::VALUES_* constants to shape the behavior.
     *
     * @inheritDoc
     * @throws Exception\DomainException
     */
    public function getData(int $flag = FormInterface::VALUES_NORMALIZED): array|object
    {
        if (!$this->hasValidated) {
            throw new Exception\DomainException(message: sprintf(
                '%s cannot return data as validation has not yet occurred',
                __METHOD__,
            ));
        }

        if ($flag !== FormInterface::VALUES_AS_ARRAY && is_object(value: $this->object)) {
            return $this->object;
        }

        $validationResult = $this->validationResult ?? throw new Exception\DomainException(
            'No validation result is available.',
        );
        if ($flag === FormInterface::VALUES_RAW) {
            return $validationResult->rawValue();
        }
        /** @var TFilteredValues $values The configured input filter defines the normalized data shape. */
        // Keep the local variable as the target of its generic type annotation.
        // @mago-expect lint:inline-variable-return(1)
        $values = $validationResult->value();
        return $values;
    }

    /**
     * Set the validation group (set of values to validate)
     *
     * Typically, proxies to the composed input filter
     */
    public function setValidationGroup(array $group): static
    {
        $this->hasValidated = false;
        $this->validationGroup = $group;
        return $this;
    }

    public function setValidateAll(): void
    {
        $this->hasValidated = false;
        $this->validationGroup = null;
    }

    /**
     * Retrieve the current validation group, if any
     */
    public function getValidationGroup(): ?array
    {
        return $this->validationGroup;
    }

    /**
     * Prepare the validation group in case Collection elements were used (this function also handle
     * the case where elements could have been dynamically added or removed from a collection using JavaScript)
     *
     * @throws \Exception
     */
    protected function prepareValidationGroup(Fieldset $formOrFieldset, array $data, array &$validationGroup): void
    {
        $this->prepareFieldsetValidationGroup(
            formOrFieldset: $formOrFieldset,
            data: $data,
            validationGroup: $validationGroup,
        );
    }

    /**
     * @fixme This is here to preserve BC on `prepareValidationGroup` and can be removed on next major if that method's
     *        signature is changed to accept a `FieldsetInterface`
     * @throws \Exception
     */
    private function prepareFieldsetValidationGroup(
        FieldsetInterface $formOrFieldset,
        array $data,
        array &$validationGroup,
    ): void {
        $elements = iterator_to_array(iterator: $formOrFieldset->getIterator());
        /** @mago-var mixed $value */
        foreach ($validationGroup as $key => &$value) {
            if (($elements[$key] ?? null) === null) {
                continue;
            }
            $fieldset = $elements[$key];

            if ($fieldset instanceof CollectionInterface) {
                if (($data[$key] ?? null) === null && $fieldset->getCount() === 0) {
                    unset($validationGroup[$key]);
                    continue;
                }

                $values = [];

                if (($data[$key] ?? null) !== null) {
                    foreach (array_keys(array: Assert::isArray($data[$key])) as $cKey) {
                        $values[$cKey] = $value;
                    }
                }

                $value = $values;
            }

            $data[$key] ??= [];
            $childGroup = Assert::isArray($validationGroup[$key]);
            $this->prepareFieldsetValidationGroup(
                formOrFieldset: Assert::isInstanceOf($fieldset, \Jield\Form\FieldsetInterface::class),
                data: Assert::isArray($data[$key]),
                validationGroup: $childGroup,
            );
            $validationGroup[$key] = $childGroup;
        }
    }

    /**
     * Set the input filter used by this form
     *
     * @param InputFilterInterface<TFilteredValues> $inputFilter
     */
    public function setInputFilter(InputFilterInterface $inputFilter): static
    {
        $this->hasValidated = false;
        $this->hasAddedInputFilterDefaults = false;
        $this->filter = $inputFilter;

        if (false === $this->hasSetPreferFormInputFilter) {
            $this->preferFormInputFilter = false;
        }

        return $this;
    }

    /**
     * Retrieve input filter used by this form
     *
     * @return InputFilterInterface<TFilteredValues>
     * @throws \Laminas\InputFilter\Exception\RuntimeException
     */
    // Keep the coordinated parsing or rendering steps of this compatibility method together.
    // @mago-expect lint:halstead(1)
    public function getInputFilter(): InputFilterInterface
    {
        if ($this->object instanceof InputFilterAwareInterface) {
            // These alternatives are mutually exclusive; the following code consumes the selected state.
            // @mago-expect lint:no-else-clause(1)
            if (null === $this->baseFieldset) {
                $this->filter = $this->object->getInputFilter();
            } else {
                $name = (string) $this->baseFieldset->getName();
                if (!$this->filter instanceof InputFilterInterface || !$this->filter->has($name)) {
                    $filter = new InputFilter($this->getFormFactory()->getInputFilterFactory());
                    $filter->add(input: $this->object->getInputFilter(), name: $name);
                    $this->filter = $filter;
                }
            }
        }

        $this->filter ??= new InputFilter($this->getFormFactory()->getInputFilterFactory());

        if (!$this->hasAddedInputFilterDefaults && $this->useInputFilterDefaults()) {
            $this->attachInputFilterDefaults(inputFilter: $this->filter, fieldset: $this);
            $this->hasAddedInputFilterDefaults = true;
        }

        /** @var InputFilterInterface<TFilteredValues> $filter */
        // Keep the local variable as the target of its generic type annotation.
        // @mago-expect lint:inline-variable-return(1)
        $filter = $this->filter;
        return $filter;
    }

    /**
     * Set flag indicating whether or not to scan elements and fieldsets for defaults
     */
    public function setUseInputFilterDefaults(bool $useInputFilterDefaults): static
    {
        $this->useInputFilterDefaults = $useInputFilterDefaults;
        return $this;
    }

    /**
     * Should we use input filter defaults from elements and fieldsets?
     */
    public function useInputFilterDefaults(): bool
    {
        return $this->useInputFilterDefaults;
    }

    /**
     * Set flag indicating whether or not to prefer the form input filter over element and fieldset defaults
     */
    public function setPreferFormInputFilter(bool $preferFormInputFilter): static
    {
        $this->preferFormInputFilter = $preferFormInputFilter;
        $this->hasSetPreferFormInputFilter = true;
        return $this;
    }

    /**
     * Should we use form input filter over element input filter defaults from elements and fieldsets?
     */
    public function getPreferFormInputFilter(): bool
    {
        return $this->preferFormInputFilter;
    }

    /**
     * Attach defaults provided by the elements to the input filter
     *
     * @param FieldsetInterface $fieldset Fieldset to traverse when looking for default inputs
     * @throws \Laminas\InputFilter\Exception\RuntimeException
     */
    // Keep the coordinated parsing or rendering steps of this compatibility method together.
    // @mago-expect lint:halstead(1)
    public function attachInputFilterDefaults(InputFilterInterface $inputFilter, FieldsetInterface $fieldset): void
    {
        $formFactory = $this->getFormFactory();
        $inputFactory = $formFactory->getInputFilterFactory();

        $elements =
            $fieldset instanceof CollectionInterface
            && ($targetElement = $fieldset->getTargetElement()) instanceof FieldsetInterface
                ? $targetElement->getElements()
                : $fieldset->getElements();

        if (
            !$fieldset instanceof CollectionInterface
            || !$fieldset->getTargetElement() instanceof FieldsetInterface
            || $inputFilter instanceof CollectionInputFilter
        ) {
            foreach ($elements as $name => $element) {
                $name = (string) $name;
                if ($this->preferFormInputFilter && $inputFilter->has($name)) {
                    continue;
                }

                // These alternatives are mutually exclusive; the following code consumes the selected state.
                // @mago-expect lint:no-else-clause(1)
                if (!$element instanceof InputProviderInterface) {
                    if ($inputFilter->has($name)) {
                        continue;
                    }
                    // Create a new empty default input for this element
                    $spec = ['name' => $name, 'required' => false];
                    $input = $inputFactory->createInput(inputSpecification: $spec);
                } else {
                    // Create an input based on the specification returned from the element
                    $spec = $element->getInputSpecification();
                    $input = $inputFactory->createInput(inputSpecification: $spec);

                    if (
                        $input instanceof MutableInputInterface
                        && $inputFilter->has($name)
                        && $inputFilter instanceof ReplaceableInputInterface
                    ) {
                        $input->merge(input: Assert::isInstanceOf($inputFilter->get($name), InputInterface::class));
                        $inputFilter->replace(input: $input, name: $name);
                        continue;
                    }

                    // If we are dealing with a collection input filter, check
                    // the input filter it composes for an element of the same
                    // name as was done above.
                    if (
                        $input instanceof MutableInputInterface
                        && $inputFilter instanceof CollectionInputFilter
                        && ($collectionInputFilter = $inputFilter->getInputFilter())
                            instanceof ReplaceableInputInterface
                        && $collectionInputFilter->has($name)
                    ) {
                        $input->merge(input: Assert::isInstanceOf(
                            $collectionInputFilter->get($name),
                            InputInterface::class,
                        ));
                        $collectionInputFilter->replace(input: $input, name: $name);
                        continue;
                    }
                }
                // Add element input filter to CollectionInputFilter
                if ($inputFilter instanceof CollectionInputFilter && !$inputFilter->getInputFilter()->has($name)) {
                    $inputFilter->getInputFilter()->add(input: $input, name: $name);
                    continue;
                }
                $inputFilter->add(input: $input, name: $name);
            }

            if ($fieldset === $this && $fieldset instanceof InputFilterProviderInterface) {
                $specification = $fieldset->getInputFilterSpecification();
                foreach ($specification as $name => $spec) {
                    if ($spec instanceof InputFilterInterface || $spec instanceof InputInterface) {
                        $inputFilter->add($spec, $name);
                        continue;
                    }
                    if (!is_array($spec)) {
                        continue;
                    }
                    $spec['name'] ??= $name;
                    $input = $inputFactory->createInput(inputSpecification: $spec);
                    $inputFilter->add(input: $input, name: $name);
                }
            }
        }

        foreach ($fieldset->getFieldsets() as $name => $childFieldset) {
            if (!$childFieldset instanceof InputFilterProviderInterface) {
                if (!$inputFilter->has($name)) {
                    // Add a new empty input filter if it does not exist (or the fieldset's object input filter),
                    // so that elements of nested fieldsets can be recursively added
                    /** @mago-var mixed $boundObject */
                    // These alternatives are mutually exclusive; the following code consumes the selected state.
                    // @mago-expect lint:no-else-clause(2)
                    if (($boundObject = $childFieldset->getObject()) instanceof InputFilterAwareInterface) {
                        $inputFilter->add(input: $boundObject->getInputFilter(), name: $name);
                    } elseif (
                        $childFieldset instanceof CollectionInterface
                        && null !== ($targetElement = $childFieldset->getTargetElement())
                        && $targetElement instanceof InputFilterProviderInterface
                    ) {
                        // Add input filter for collections via getInputFilterSpecification()
                        $collectionContainerFilter = new CollectionInputFilter(
                            \Jield\Form\InputFilterFactory::create(),
                        );

                        $spec = $targetElement->getInputFilterSpecification();
                        $filter = $inputFactory->createInputFilter(inputFilterSpecification: \Jield\Form\InputFilterFactory::normalizeSpecification(
                            $spec,
                        ));

                        $collectionContainerFilter->setInputFilter(inputFilter: $filter);

                        $inputFilter->add(input: $collectionContainerFilter, name: $name);

                        // We need to copy the inputs to the collection input filter
                        if ($inputFilter instanceof CollectionInputFilter) {
                            $inputFilter = $this->addInputsToCollectionInputFilter(inputFilter: $inputFilter);
                        }

                        // Add child elements from target element
                        $childFieldset = $targetElement;
                    } else {
                        $inputFilter->add(
                            input: new InputFilter($this->getFormFactory()->getInputFilterFactory()),
                            name: $name,
                        );
                    }
                }

                $fieldsetFilter = $inputFilter->get($name);

                if (!$fieldsetFilter instanceof InputFilterInterface) {
                    // Input attached for fieldset, not input filter; nothing more to do.
                    continue;
                }

                // Traverse the elements of the fieldset, and attach any
                // defaults to the fieldset's input filter
                $this->attachInputFilterDefaults(inputFilter: $fieldsetFilter, fieldset: Assert::isInstanceOf(
                    $childFieldset,
                    \Jield\Form\FieldsetInterface::class,
                ));
                continue;
            }

            if ($inputFilter->has($name)) {
                // if we already have an input/filter by this name, use it
                continue;
            }

            // Create an input filter based on the specification returned from the fieldset
            $spec = $childFieldset->getInputFilterSpecification();
            $filter = $inputFactory->createInputFilter(inputFilterSpecification: \Jield\Form\InputFilterFactory::normalizeSpecification(
                $spec,
            ));
            $inputFilter->add(input: $filter, name: $name);

            // Recursively attach sub filters
            $this->attachInputFilterDefaults(inputFilter: $filter, fieldset: $childFieldset);

            // We need to copy the inputs to the collection input filter to ensure that all sub filters are added
            if ($inputFilter instanceof CollectionInputFilter) {
                $inputFilter = $this->addInputsToCollectionInputFilter(inputFilter: $inputFilter);
            }
        }
    }

    /**
     * Add inputs to CollectionInputFilter
     */
    private function addInputsToCollectionInputFilter(CollectionInputFilter $inputFilter): CollectionInputFilter
    {
        foreach ($inputFilter->getInputs() as $name => $input) {
            if ($inputFilter->getInputFilter()->has($name)) {
                continue;
            }

            $inputFilter->getInputFilter()->add(input: $input, name: $name);
        }

        return $inputFilter;
    }

    /**
     * Are the form elements/fieldsets names wrapped by the form name ?
     */
    public function setWrapElements(bool $wrapElements): static
    {
        $this->wrapElements = $wrapElements;
        return $this;
    }

    /**
     * If true, form elements/fieldsets name's are wrapped around the form name itself
     */
    public function wrapElements(): bool
    {
        return $this->wrapElements;
    }

    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function populateValues(iterable $data, bool $onlyBase = false): void
    {
        if ($data instanceof Traversable) {
            $data = ArrayUtils::iteratorToArray(iterator: $data);
        }
        if ($onlyBase && $this->baseFieldset !== null) {
            $name = (string) $this->baseFieldset->getName();
            if (array_key_exists(key: $name, array: $data)) {
                $this->baseFieldset->populateValues(data: Assert::isIterable($data[$name]));
            }
            return;
        }
        parent::populateValues(data: $data);
    }

    /**
     * Recursively extract values for elements and sub-fieldsets
     */
    protected function extract(): array
    {
        if ($this->baseFieldset !== null) {
            assert(
                assertion: $this->baseFieldset instanceof Fieldset,
                description: 'Expected $this->baseFieldset instanceof Fieldset.',
            );
            $name = (string) $this->baseFieldset->getName();
            return [$name => $this->baseFieldset->extract()];
        }
        return parent::extract();
    }

    /**
     * Set the input filter by name to use when binding an object to the element.
     *
     * The input filter manager {@see InputFilterPluginManager} is used via the
     * form factory {@see Factory} and the input filter factory
     * {@see \Laminas\InputFilter\Factory} to fetch the input filter.
     * @throws \Laminas\InputFilter\Exception\RuntimeException
     */
    public function setInputFilterByName(string $inputFilterName): void
    {
        $inputFilter = $this
            ->getFormFactory()
            ->getInputFilterFactory()
            ->createInputFilter(['type' => $inputFilterName]);
        /** @var InputFilterInterface<TFilteredValues> $inputFilter */
        $this->setInputFilter(inputFilter: $inputFilter);
    }
}
