<?php

declare(strict_types=1);

namespace Jield\ApiTools\Rpc;

use Closure;
use Exception;
use Jield\Mvc\Controller\AbstractActionController as BaseAbstractActionController;
use Jield\Mvc\MvcEvent;
use Jield\Mvc\View\Model\JsonModel;
use Override;
use Webmozart\Assert\Assert;

use function call_user_func_array;
use function is_array;
use function is_object;
use function lcfirst;
use function method_exists;
use function str_replace;
use function ucwords;

final class RpcController extends BaseAbstractActionController
{
    /** @var null|callable */
    protected $wrappedCallable;

    public function setWrappedCallable(callable $wrappedCallable): void
    {
        $this->wrappedCallable = $wrappedCallable;
    }

    /**
     * @throws Exception
     */
    #[Override]
    public function onDispatch(MvcEvent $e): mixed
    {
        $routeMatch = $e->getRouteMatch();

        /** @var \Jield\ApiTools\ContentNegotiation\ParameterDataContainer|null $contentNegotiationParams */
        $contentNegotiationParams = $e->getParam(name: 'LaminasContentNegotiationParameterData');
        /** @mago-var mixed $routeParameters */
        $routeParameters = $contentNegotiationParams
            ? $contentNegotiationParams->getRouteParams()
            : Assert::notNull($routeMatch)->getParams();

        $parameterMatcher = new ParameterMatcher(mvcEvent: $e);

        // match route params to dispatchable parameters
        // These alternatives are mutually exclusive; the following code consumes the selected state.
        // @mago-expect lint:no-else-clause(3)
        if ($this->wrappedCallable instanceof Closure) {
            $callable = $this->wrappedCallable;
        } elseif (is_array(value: $this->wrappedCallable)) {
            $callable = $this->wrappedCallable;
        } elseif (is_object(value: $this->wrappedCallable)) {
            /** @mago-var mixed $action */
            $action = Assert::notNull($routeMatch)->getParam(name: 'action', default: 'not-found');
            $method = static::getMethodFromAction(action: Assert::string($action));
            $callable = $this->wrappedCallable;
            if (!method_exists(object_or_class: $callable, method: $method)) {
                $method = 'notFoundAction';
            }

            $callable = [$callable, $method];
        } else {
            throw new Exception(message: 'RPC Controller Not Understood');
        }

        $dispatchParameters = $parameterMatcher->getMatchedParameters(
            callable: Assert::isCallable($callable),
            parameters: Assert::isArray($routeParameters ? $routeParameters : []),
        );
        /** @mago-var mixed $result */
        $result = call_user_func_array(callback: $callable, args: $dispatchParameters);

        $e->setParam(name: 'LaminasContentNegotiationFallback', value: [JsonModel::class => ['application/json']]);
        $e->setResult(result: $result);
        return null;
    }

    /**
     * Transform an "action" token into a method name
     *
     * @param string $action
     */
    #[Override]
    public static function getMethodFromAction($action): string
    {
        $method = str_replace(search: ['.', '-', '_'], replace: ' ', subject: $action);
        $method = ucwords(string: $method);
        $method = str_replace(search: ' ', replace: '', subject: $method);
        return lcfirst(string: $method);
    }
}
