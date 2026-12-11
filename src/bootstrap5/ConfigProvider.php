<?php

declare(strict_types=1);

namespace Jield\Bootstrap5;

use Jield\AssetMapper\View\Helper\Asset;
use Jield\Bootstrap5\Event\InjectJavascriptAndCss;
use Jield\Bootstrap5\Form\View\Helper as FormHelper;
use Jield\Bootstrap5\Navigation\View\NavigationHelperFactory;
use Jield\Bootstrap5\View\Helper as ViewHelper;
use Jield\Mvc\View\Renderer\PhpRenderer;
use Laminas\ServiceManager\AbstractFactory\ConfigAbstractFactory;
use Laminas\Translator\TranslatorInterface;
use Laminas\View\Helper\HeadLink;
use Laminas\View\Helper\HeadScript;
use Laminas\View\Helper\InlineScript;

final class ConfigProvider
{
    public function __invoke(): array
    {
        $bootstrapConfig = $this->getBootstrapConfig();

        return [
            'jield-bootstrap5' => $bootstrapConfig,
            'laminas-bootstrap5' => $bootstrapConfig,
            'view_helpers' => $this->getViewHelperConfig(),
            ConfigAbstractFactory::class => $this->getConfigAbstractFactory(),
            'service_manager' => $this->getServiceManagerConfig(),
            'dependencies' => $this->getServiceManagerConfig(),
            'asset_mapper' => [
                'paths' => [
                    dirname(__DIR__, 2) . '/resources/bootstrap5/public' => 'jield-bootstrap5',
                ],
            ],
        ];
    }

    private function getBootstrapConfig(): array
    {
        return [
            'inject_jquery' => true,
            'inject_jquery_ui' => true,
            'inject_bootstrap_js' => true,
        ];
    }

    public function getViewHelperConfig(): array
    {
        return [
            'aliases' => [
                'filterbarelement' => 'lbs5filterbarelement',
                'initHighlightJs' => 'lbs5initHighlightJs',

                'lbs5navigation' => ViewHelper\Navigation::class,
                'lbs5initHighlightJs' => ViewHelper\InitHighlightJs::class,
                'lbs5filterbarelement' => FormHelper\FilterBarElement::class,
                'lbs5filtercolumnelement' => FormHelper\FilterColumnElement::class,
                'lbs5formelement' => FormHelper\FormElement::class,
                'lbs5formcheckbox' => FormHelper\FormCheckbox::class,
            ],
            'factories' => [
                ViewHelper\Navigation::class => NavigationHelperFactory::class,
                FormHelper\FormElement::class => ConfigAbstractFactory::class,
                FormHelper\FormCheckbox::class => ConfigAbstractFactory::class,
                FormHelper\FilterBarElement::class => ConfigAbstractFactory::class,
                FormHelper\FilterColumnElement::class => ConfigAbstractFactory::class,
                ViewHelper\InitHighlightJs::class => ConfigAbstractFactory::class,
            ],
            'invokables' => [
                'lbs5formdescription' => FormHelper\FormDescription::class,
                'lbs5formdatetimelocal' => FormHelper\FormDateTimeLocal::class,
                'lbs5forminput' => FormHelper\FormInput::class,
                'lbs5formmultislider' => FormHelper\FormMultiSlider::class,
                'lbs5formfile' => FormHelper\FormFile::class,
                'lbs5formradio' => FormHelper\FormRadio::class,
                'lbs5formtextarea' => FormHelper\FormTextarea::class,
                'lbs5formselect' => FormHelper\FormSelect::class,
                'lbs5formmulticheckbox' => FormHelper\FormMultiCheckbox::class,
                'lbs5alert' => ViewHelper\Alert::class,
            ],
        ];
    }

    public function getConfigAbstractFactory(): array
    {
        return [
            FormHelper\FormElement::class => [
                'ViewHelperManager',
                TranslatorInterface::class,
            ],
            FormHelper\FormCheckbox::class => [
                'ViewHelperManager',
                TranslatorInterface::class,
            ],
            FormHelper\FilterBarElement::class => [
                'ViewHelperManager',
                TranslatorInterface::class,
            ],
            FormHelper\FilterColumnElement::class => [
                'ViewHelperManager',
                TranslatorInterface::class,
            ],
            ViewHelper\InitHighlightJs::class => [
                HeadScript::class,
                HeadLink::class,
                InlineScript::class,
                Asset::class,
            ],
            InjectJavascriptAndCss::class => [
                'Config',
                PhpRenderer::class,
                Asset::class,
            ],
        ];
    }

    public function getServiceManagerConfig(): array
    {
        return [
            'factories' => [
                InjectJavascriptAndCss::class => ConfigAbstractFactory::class,
            ],
        ];
    }
}
