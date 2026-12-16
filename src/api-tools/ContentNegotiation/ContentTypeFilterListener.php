<?php

declare(strict_types=1);

namespace Jield\ApiTools\ContentNegotiation;

use Jield\ApiTools\ApiProblem\ApiProblem;
use Jield\ApiTools\ApiProblem\ApiProblemResponse;
use Jield\Mvc\MvcEvent;
use Laminas\EventManager\AbstractListenerAggregate;
use Laminas\EventManager\EventManagerInterface;
use Laminas\Http\Header\ContentType;
use Laminas\Stdlib\ArrayUtils;
use Override;
use Webmozart\Assert\Assert;

use function method_exists;

class ContentTypeFilterListener extends AbstractListenerAggregate
{
    /**
     * Whitelist configuration
     */
    protected array $config = [];

    /**
     * @param int                    $priority
     */
    #[Override]
    public function attach(EventManagerInterface $events, $priority = 1): void
    {
        $this->listeners[] = $events->attach(
            eventName: MvcEvent::EVENT_ROUTE,
            listener: $this->onRoute(...),
            priority: -625,
        );
    }

    /**
     * Set whitelist configuration
     */
    public function setConfig(array $config): static
    {
        $this->config = ArrayUtils::merge(a: $this->config, b: $config);
        return $this;
    }

    /**
     * Test if the content-type received is allowable.
     *
     * @throws \ReflectionException
     */
    public function onRoute(MvcEvent $e): ?ApiProblemResponse
    {
        if ($this->config === []) {
            return null;
        }

        /** @mago-var mixed $controllerName */
        $controllerName = Assert::notNull($e->getRouteMatch())->getParam(name: 'controller');
        if (($this->config[$controllerName] ?? null) === null) {
            return null;
        }

        // Only worry about content types on HTTP methods that submit content
        // via the request body.
        $request = $e->getRequest();
        if (!method_exists(object_or_class: $request, method: 'getHeaders')) {
            // Not an HTTP request; nothing to do
            return null;
        }

        $requestBody = (string) $request->getContent();

        if ($requestBody === '' || $requestBody === '0') {
            return null;
        }

        /** @var \Laminas\Http\Headers $headers */
        $headers = $request->getHeaders();
        if (!$headers->has('content-type')) {
            return new ApiProblemResponse(apiProblem: new ApiProblem(
                status: 415,
                detail: 'Invalid content-type specified',
            ));
        }

        /** @mago-var mixed $contentTypeHeader */
        $contentTypeHeader = $headers->get('content-type');
        if (!$contentTypeHeader instanceof ContentType) {
            return new ApiProblemResponse(apiProblem: new ApiProblem(
                status: 415,
                detail: 'Invalid content-type specified',
            ));
        }

        /** @mago-var mixed $types */
        $types = $this->config[$controllerName];
        Assert::true(is_array($types) || is_string($types));
        $matched = $contentTypeHeader->match($types);

        if (false === $matched) {
            return new ApiProblemResponse(apiProblem: new ApiProblem(
                status: 415,
                detail: 'Invalid content-type specified',
            ));
        }

        return null;
    }
}
