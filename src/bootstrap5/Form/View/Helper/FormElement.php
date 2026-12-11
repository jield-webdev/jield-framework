<?php

declare(strict_types=1);

namespace Jield\Bootstrap5\Form\View\Helper;

use Jield\AssetMapper\View\Helper\Asset;
use Jield\Form\ElementInterface;
use Jield\Form\LabelAwareInterface;
use Jield\Form\View\Helper;
use Jield\Stdlib\Service;
use Laminas\Translator\TranslatorInterface;
use Laminas\View\Helper\EscapeHtml;
use Laminas\View\HelperPluginManager;
use Webmozart\Assert\Assert;

use function sprintf;

/**
 * Class FormElement
 * @package Jield\Bootstrap5\Form\View\Helper
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
// @mago-expect lint:kan-defect(1)
// @mago-expect lint:too-many-methods(1)
class FormElement extends Helper\FormElement
{
    public const string TYPE_HORIZONTAL = 'horizontal';
    public const string TYPE_INLINE = 'inline';
    public const string TYPE_DEFAULT = 'default';
    public const string TYPE_FLOATING_LABEL = 'floating_label';
    public const string TYPE_ELEMENT_ONLY = 'element_only';

    public const int ELEMENT_COLS_DEFAULT = 9;
    public const int ELEMENT_COLS_SMALL = 3;

    protected bool $isSelectPicker = false;

    protected bool $isRendered = false;

    private int $elementCols = self::ELEMENT_COLS_DEFAULT;

    protected array $typeMap = [
        'text' => 'lbs5forminput',
        'email' => 'lbs5forminput',
        'number' => 'lbs5forminput',
        'color' => 'lbs5forminput',
        // This is a public protocol or form identifier, not a credential.
        // @mago-expect lint:no-literal-password(1)
        'password' => 'lbs5forminput',
        'url' => 'lbs5forminput',
        'checkbox' => 'lbs5formcheckbox',
        'file' => 'lbs5formfile',
        'textarea' => 'lbs5formtextarea',
        'datetime-local' => 'lbs5formdatetimelocal',
        'radio' => 'lbs5formradio',
        'datetime' => 'lbs5forminput',
        'date' => 'lbs5forminput',
        'select' => 'lbs5formselect',
        'multi_checkbox' => 'lbs5formmulticheckbox',
    ];

    protected string $type = self::TYPE_HORIZONTAL;

    private readonly Helper\FormLabel $formLabel;

    private readonly EscapeHtml $escapeHtml;

    private readonly FormDescription $formDescription;

    private readonly Helper\FormElementErrors $formElementErrors;

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function __construct(HelperPluginManager $viewHelperManager, TranslatorInterface $translator)
    {
        parent::__construct($viewHelperManager);
        $this->formLabel = Service::get($viewHelperManager, Helper\FormLabel::class, 'formlabel');
        $this->escapeHtml = Service::get($viewHelperManager, EscapeHtml::class, 'escapehtml');
        $this->formDescription = Service::get($viewHelperManager, FormDescription::class, 'lbs5formdescription');
        $this->formElementErrors = Service::get(
            $viewHelperManager,
            Helper\FormElementErrors::class,
            'formelementerrors',
        );

        $this->translator = $translator;
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Jield\Form\Exception\ExceptionInterface
     */
    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function __invoke(
        ?ElementInterface $element = null,
        string|bool $type = self::TYPE_HORIZONTAL,
        bool $formElementOnly = false,
    ): string|static {
        //We previously has the type a boolean with $inline
        // These alternatives are mutually exclusive; the following code consumes the selected state.
        // @mago-expect lint:no-else-clause(1)
        if ($type === true) {
            $type = self::TYPE_DEFAULT;
        } elseif ($type === false) {
            $type = self::TYPE_HORIZONTAL;
        }

        if ($formElementOnly) {
            $type = self::TYPE_ELEMENT_ONLY;
        }

        $this->type = $type;

        if ($element) {
            return $this->render(element: $element);
        }

        return $this;
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Jield\Form\Exception\ExceptionInterface
     */
    public function render(ElementInterface $element): string
    {
        if ($element->getAttribute(key: 'type') === 'select') {
            if ($element->getOption(option: 'searchable')) {
                $element->setAttribute(key: 'class', value: 'form-control selectpicker');
                $element->setAttribute(key: 'data-live-search', value: 'true');

                //Enable the selectpicker
                $this->setIsSelectPicker(isSelectPicker: true);
            }

            if ($this->isSelectPicker && !$this->isRendered) {
                $this->appendAssets([
                    'bootstrap-select-1.14-dev/dist/js/bootstrap-select.min.js',
                    'main/form-bootstrap-select.js',
                    'ajax-bootstrap-select/dist/js/ajax-bootstrap-select.min.js',
                ], [
                    'bootstrap-select-1.14-dev/dist/css/bootstrap-select.min.css',
                    'ajax-bootstrap-select/dist/css/ajax-bootstrap-select.css',
                ]);

                $this->isRendered = true;
            }

            if ($this->isSelectPicker) {
                $element->setAttribute(key: 'class', value: 'form-control selectpicker');
                $element->setAttribute(key: 'data-live-search', value: 'true');
            }
        }

        if ($element->getOption(option: 'is-date-range')) {
            $this->appendAssets([
                'date-range-picker/moment.min.js',
                'date-range-picker/daterangepicker.js',
                'main/form-datepicker.js',
            ], ['date-range-picker/daterangepicker.css']);

            $element->setAttribute(key: 'class', value: 'daterangepicker-element form-control');
            $element->setAttribute(key: 'placeholder', value: 'Click to set a date interval');
        }

        if ($element->getOption(option: 'has-codemirror')) {
            $this->appendAssets([
                'codemirror/codemirror.js',
                'main/form-codemirror.js',
                'codemirror/mode/xml/xml.js',
                'codemirror/mode/htmlmixed/htmlmixed.js',
                'codemirror/mode/css/css.js',
                'codemirror/mode/javascript/javascript.js',
                'codemirror/mode/sql/sql.js',
                'codemirror/mode/markdown/markdown.js',
                'codemirror/mode/twig/twig.js',
            ], ['codemirror/codemirror.css']);

            $element->setAttribute(key: 'class', value: 'codemirror-element form-control');
            $element->setAttribute(key: 'data-mode', value: Assert::nullOrScalar($element->getOption(option: 'mode')));
            $element->setAttribute(
                key: 'data-line-numbers',
                value: Assert::nullOrScalar($element->getOption(option: 'line-numbers')),
            );
            $element->setAttribute(
                key: 'data-height',
                value: Assert::nullOrScalar($element->getOption(option: 'height')),
            );
        }

        $renderedType = $this->renderType(element: $element);

        if ($renderedType !== null) {
            return $renderedType;
        }

        /** @mago-var mixed $value */
        $value = $element->getValue();
        if ($value !== null) {
            $translator = $this->translator;
            if (is_string($value) && $translator !== null) {
                $value = $translator->translate(message: $value);
            }

            $element->setValue($value);
        }

        return parent::render(element: $element);
    }

    /**
     * @param list<string> $scripts
     * @param list<string> $stylesheets
     */
    protected function appendAssets(array $scripts, array $stylesheets): void
    {
        $view = $this->getView();
        $asset = Service::get($view->getHelperPluginManager(), Asset::class);

        foreach ($scripts as $script) {
            $view->headScript()->appendFile($asset('jield-bootstrap5/' . $script), ['type' => 'text/javascript']);
        }

        foreach ($stylesheets as $stylesheet) {
            $view->headLink()->appendStylesheet($asset('jield-bootstrap5/' . $stylesheet));
        }
    }

    /**
     * @throws \Jield\Form\Exception\ExceptionInterface
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    protected function renderType(ElementInterface $element): ?string
    {
        $type = $element->getAttribute(key: 'type');

        if ($type !== null && ($this->typeMap[$type] ?? null) !== null) {
            //Produce the label
            $label = $this->findLabel(element: $element);
            $renderedElement = $this->renderHelper(name: $this->typeMap[$type], element: $element);
            $description = $this->parseDescription(element: $element);
            $error = $this->hasFormElementError(element: $element)
                ? $this->parseFormElementError(element: $element)
                : null;

            if ($this->type === self::TYPE_ELEMENT_ONLY) {
                return sprintf('%s%s', $renderedElement, $error);
            }

            $this->elementCols = self::ELEMENT_COLS_DEFAULT;
            if (in_array(needle: $type, haystack: ['date', 'datetime-local'], strict: true)) {
                $this->elementCols = self::ELEMENT_COLS_SMALL;
            }

            switch ($type) {
                case 'radio':
                    return $this->getRadioElement(
                        label: Assert::string($label),
                        element: $renderedElement,
                        error: $error,
                        description: $description,
                    );
                case 'multi_checkbox':
                    return $this->getMultiCheckboxElement(
                        label: Assert::string($label),
                        element: $renderedElement,
                        error: $error,
                        description: $description,
                    );
                case 'checkbox':
                    return $this->getCheckboxElement(
                        element: $renderedElement,
                        error: $error,
                        description: $description,
                    );
                case 'submit':
                case 'button':
                    return $renderedElement;
            }

            $label = $this->parseLabel(element: $element);
            return $this->getDefaultElement(
                label: $label,
                element: $renderedElement,
                error: $error,
                description: $description,
            );
        }

        return null;
    }

    private function findLabel(ElementInterface $element): ?string
    {
        $label = $element->getAttribute(key: 'label') ?? $element->getLabel();

        if ($label !== null && null !== ($translator = $this->formLabel->getTranslator())) {
            $label = $translator->translate(message: Assert::string($label));
        }

        return $label === null ? null : (string) $label;
    }

    protected function parseDescription(ElementInterface $element): string
    {
        return $this->formDescription->__invoke(element: $element);
    }

    /**
     * @throws \Jield\Form\Exception\ExceptionInterface
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    protected function hasFormElementError(ElementInterface $element): bool
    {
        return '' !== $this->parseFormElementError(element: $element);
    }

    /**
     * @throws \Jield\Form\Exception\ExceptionInterface
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    protected function parseFormElementError(ElementInterface $element): string
    {
        $this->formElementErrors->setMessageOpenFormat(messageOpenFormat: '<div class="invalid-feedback"><span%s>');
        $this->formElementErrors->setMessageSeparatorString(messageSeparatorString: '<br>');
        $this->formElementErrors->setMessageCloseString(messageCloseString: '</span></div>');

        return $this->formElementErrors->__invoke(element: $element);
    }

    private function getRadioElement(string $label, string $element, ?string $error, string $description): string
    {
        return match ($this->type) {
            self::TYPE_DEFAULT => sprintf('%s%s%s%s', $label, $element, $error, $description),
            default => sprintf(
                '<fieldset class="row mb-3">
                                    <legend class="col-form-label col-sm-3 pt-0">%s</legend>
                                    <div class="col-sm-%d">
                                        %s
                                        %s
                                        %s
                                    </div>
                             </fieldset>',
                $label,
                $this->elementCols,
                $element,
                $error,
                $description,
            ),
        };
    }

    private function getMultiCheckboxElement(
        string $label,
        string $element,
        ?string $error,
        string $description,
    ): string {
        return match ($this->type) {
            self::TYPE_DEFAULT => sprintf(
                '<div class="mb-3"><label class="form-label"><strong>%s</strong></label>%s%s%s</div>',
                $label,
                $element,
                $error,
                $description,
            ),
            default => sprintf(
                '<fieldset class="row mb-3">
                                    <legend class="col-form-label col-sm-3 pt-0">%s</legend>
                                    <div class="col-sm-%d">
                                        %s
                                        %s
                                        %s
                                    </div>
                             </fieldset>',
                $label,
                $this->elementCols,
                $element,
                $error,
                $description,
            ),
        };
    }

    private function getCheckboxElement(string $element, ?string $error, string $description): string
    {
        return match ($this->type) {
            self::TYPE_DEFAULT => sprintf('<div class="mb-3">%s%s%s</div>', $element, $error, $description),
            default => sprintf(
                '<div class="row mb-3">
                                    <div class="col-sm-%d offset-sm-3">
                                        %s
                                        %s
                                        %s
                                    </div>
                             </div>',
                $this->elementCols,
                $element,
                $error,
                $description,
            ),
        };
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    protected function parseLabel(ElementInterface $element): string
    {
        $label = $this->findLabel(element: $element);

        if (null === $label) {
            return '';
        }

        $openTagAttributes = ['for' => $element->getName()];

        if ($this->type === self::TYPE_HORIZONTAL) {
            $openTagAttributes['class'] = 'col-sm-3 col-form-label';
        }

        if ($element->hasAttribute(key: 'required')) {
            $openTagAttributes['class'] = ($openTagAttributes['class'] ?? '') . ' required';
        }

        $openTag = $this->formLabel->openTag(attributesOrElement: $openTagAttributes);

        if (!$element instanceof LabelAwareInterface || !$element->getLabelOption(key: 'disable_html_escape')) {
            /** @mago-var mixed $label */
            $label = $this->escapeHtml->__invoke(value: $label);
        }

        return $openTag . (string) $label . $this->formLabel->closeTag();
    }

    private function getDefaultElement(string $label, string $element, ?string $error, string $description): string
    {
        return match ($this->type) {
            self::TYPE_INLINE, self::TYPE_DEFAULT => sprintf('%s%s%s%s', $label, $element, $error, $description),
            self::TYPE_ELEMENT_ONLY => sprintf('%s%s%s', $element, $error, $description),
            self::TYPE_FLOATING_LABEL => sprintf(
                '<div class="form-floating mb-3">%s%s%s%s</div>',
                $element,
                $label,
                $error,
                $description,
            ),
            default => sprintf(
                '<div class="row mb-3">%s<div class="col-sm-%d">%s%s%s</div></div>',
                $label,
                $this->elementCols,
                $element,
                $error,
                $description,
            ),
        };
    }

    public function setIsSelectPicker(bool $isSelectPicker): FormElement
    {
        $this->isSelectPicker = $isSelectPicker;

        return $this;
    }
}
