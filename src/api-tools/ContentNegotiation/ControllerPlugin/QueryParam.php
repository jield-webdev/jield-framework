<?php

declare(strict_types=1);

namespace Jield\ApiTools\ContentNegotiation\ControllerPlugin;

use Jield\ApiTools\ContentNegotiation\ParameterDataContainer;
use Jield\Mvc\Controller\AbstractController;
use Jield\Mvc\Controller\Plugin\AbstractPlugin;
use Webmozart\Assert\Assert;

class QueryParam extends AbstractPlugin
{
    /**
     * Grabs a param from route match by default.
     *
     * @throws \ReflectionException
     */
    public function __invoke(?string $param = null, mixed $default = null): mixed
    {
        $controller = Assert::object($this->getController());
        if ($controller instanceof AbstractController) {
            /** @mago-var mixed $parameterData */
            $parameterData = $controller->getEvent()->getParam(name: 'LaminasContentNegotiationParameterData');
            if ($parameterData instanceof ParameterDataContainer) {
                return $parameterData->getQueryParam(name: Assert::string($param), default: $default);
            }
        }

        if (!method_exists($controller, 'getRequest')) {
            return $default;
        }

        $request = Assert::objectish($controller->getRequest());
        if (!method_exists($request, 'getQuery')) {
            return $default;
        }

        return Assert::object($request)->getQuery($param, $default);
    }
}
