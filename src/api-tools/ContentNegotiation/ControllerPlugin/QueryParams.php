<?php

declare(strict_types=1);

namespace Jield\ApiTools\ContentNegotiation\ControllerPlugin;

use Jield\ApiTools\ContentNegotiation\ParameterDataContainer;
use Jield\Mvc\Controller\AbstractController;
use Jield\Mvc\Controller\Plugin\AbstractPlugin;
use Webmozart\Assert\Assert;

class QueryParams extends AbstractPlugin
{
    /**
     * @throws \ReflectionException
     */
    public function __invoke(): array
    {
        $controller = Assert::object($this->getController());
        if ($controller instanceof AbstractController) {
            /** @mago-var mixed $parameterData */
            $parameterData = $controller->getEvent()->getParam(name: 'LaminasContentNegotiationParameterData');
            if ($parameterData instanceof ParameterDataContainer) {
                return $parameterData->getQueryParams();
            }
        }

        if (!method_exists($controller, 'getRequest')) {
            return [];
        }

        $request = Assert::objectish($controller->getRequest());
        if (!method_exists($request, 'getQuery')) {
            return [];
        }

        /** @var \Laminas\Stdlib\ParametersInterface $params */
        $params = Assert::object($request)->getQuery();
        return \Webmozart\Assert\Assert::isArray($params->toArray());
    }
}
