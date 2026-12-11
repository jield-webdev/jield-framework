<?php

declare(strict_types=1);

namespace Jield\ApiTools\ContentNegotiation\ControllerPlugin;

use Jield\ApiTools\ContentNegotiation\ParameterDataContainer;
use Jield\Mvc\Controller\AbstractController;
use Jield\Mvc\Controller\Plugin\AbstractPlugin;
use Webmozart\Assert\Assert;

class BodyParams extends AbstractPlugin
{
    /**
     * Grabs a param from body match after content-negotation
     *
     * @throws \ReflectionException
     */
    public function __invoke(): array
    {
        $controller = Assert::object($this->getController());
        if ($controller instanceof AbstractController) {
            /** @mago-var mixed $parameterData */
            $parameterData = $controller->getEvent()->getParam(name: 'LaminasContentNegotiationParameterData');
            if ($parameterData instanceof ParameterDataContainer) {
                return $parameterData->getBodyParams();
            }
        }

        if (!method_exists($controller, 'getRequest')) {
            return [];
        }

        $request = Assert::objectish($controller->getRequest());
        if (!method_exists($request, 'getPost')) {
            return [];
        }

        /** @var \Laminas\Stdlib\ParametersInterface $params */
        $params = Assert::object($request)->getPost();
        return \Webmozart\Assert\Assert::isArray($params->toArray());
    }
}
