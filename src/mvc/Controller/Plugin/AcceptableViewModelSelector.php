<?php

declare(strict_types=1);

namespace Jield\Mvc\Controller\Plugin;

use Jield\Mvc\Exception\DomainException;
use Jield\Mvc\Exception\InvalidArgumentException;
use Jield\Mvc\InjectApplicationEventInterface;
use Jield\Mvc\MvcEvent;
use Jield\Mvc\View\Model\ViewModel;
use Jield\Stdlib\ArrayValue;
use Laminas\Http\Header\Accept;
use Laminas\Http\Header\Accept\FieldValuePart\AbstractFieldValuePart;
use Laminas\Http\Headers;
use Laminas\Http\Request;
use Laminas\View\Model\ModelInterface;
use Webmozart\Assert\Assert;

use function class_exists;
use function str_replace;

/**
 * Controller Plugin to assist in selecting an appropriate View Model type based on the
 * User Agent's accept header.
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
class AcceptableViewModelSelector extends AbstractPlugin
{
    /**
     * @var string the Key to inject the name of a viewmodel with in an Accept Header
     */
    public const string INJECT_VIEWMODEL_NAME = '_internalViewModel';

    protected ?MvcEvent $event = null;

    protected ?Request $request = null;

    protected ?array $defaultMatchAgainst = null;

    /** @var string Default ViewModel */
    protected string $defaultViewModelName = ViewModel::class;

    /**
     * Detects an appropriate viewmodel for request.
     *
     * @param array|null $matchAgainst View model to media type mappings; null uses the defaults.
     * @param bool $returnDefault (optional) If no match is available. Return default instead
     * @param AbstractFieldValuePart|null $resultReference (optional) The object that was matched
     * @return ModelInterface|null
     * @throws InvalidArgumentException If the supplied and matched View Model could not be found.
     * @throws \ReflectionException
     */
    public function __invoke(
        ?array $matchAgainst = null,
        bool $returnDefault = true,
        ?AbstractFieldValuePart &$resultReference = null,
    ): ViewModel|ModelInterface|null {
        return $this->getViewModel($matchAgainst, $returnDefault, $resultReference);
    }

    /**
     * Detects an appropriate viewmodel for request.
     *
     * @param array|null $matchAgainst View model to media type mappings; null uses the defaults.
     * @param bool $returnDefault (optional) If no match is available. Return default instead
     * @param AbstractFieldValuePart|null $resultReference (optional) The object that was matched
     * @return ModelInterface|null
     * @throws InvalidArgumentException If the supplied and matched View Model could not be found.
     * @throws \ReflectionException
     */
    public function getViewModel(
        ?array $matchAgainst = null,
        bool $returnDefault = true,
        ?AbstractFieldValuePart &$resultReference = null,
    ): ViewModel|ModelInterface|null {
        $name = $this->getViewModelName($matchAgainst, $returnDefault, $resultReference);

        if ($name === null) {
            return null;
        }

        if (!class_exists($name)) {
            throw new InvalidArgumentException('The supplied View Model could not be found');
        }

        return Assert::isInstanceOf(
            new \ReflectionClass(Assert::objectish($name))->newInstance(),
            ModelInterface::class,
        );
    }

    /**
     * Detects an appropriate viewmodel name for request.
     *
     * @param array|null $matchAgainst View model to media type mappings; null uses the defaults.
     * @param bool $returnDefault (optional) If no match is available. Return default instead
     * @param AbstractFieldValuePart|null $resultReference (optional) The object that was matched.
     * @return string|null Returns null if $returnDefault = false and no match could be made
     */
    // Preserve the existing parameter contract used by callers and inherited interfaces.
    // @mago-expect lint:no-boolean-flag-parameter(1)
    public function getViewModelName(
        ?array $matchAgainst = null,
        bool $returnDefault = true,
        ?AbstractFieldValuePart &$resultReference = null,
    ): ?string {
        $res = $this->match($matchAgainst);
        if ($res) {
            $resultReference = $res;
            return $this->extractViewModelName($res);
        }

        if ($returnDefault) {
            return $this->defaultViewModelName;
        }

        return null;
    }

    /**
     * Detects an appropriate viewmodel name for request.
     *
     * @param array|null $matchAgainst View model to media type mappings; null uses the defaults.
     * @return AbstractFieldValuePart|null The object that was matched
     */
    public function match(?array $matchAgainst = null): ?AbstractFieldValuePart
    {
        $request = $this->getRequest();
        $headers = $request->getHeaders();

        if (
            !$matchAgainst
            && !$this->defaultMatchAgainst
            || !Assert::isInstanceOf($headers, Headers::class)->has('accept')
        ) {
            return null;
        }

        if (!$matchAgainst) {
            $matchAgainst = $this->defaultMatchAgainst;
        }

        $matchAgainstString = '';
        /** @mago-var mixed $modelStrings */
        foreach ($matchAgainst as $modelName => $modelStrings) {
            /** @mago-var mixed $modelString */
            foreach (ArrayValue::from($modelStrings) as $modelString) {
                $matchAgainstString .= $this->injectViewModelName(
                    Assert::string($modelString),
                    Assert::string($modelName),
                );
            }
        }

        /** @var Accept $accept */
        $accept = Assert::isInstanceOf($headers, Headers::class)->get('Accept');
        $res = $accept->match($matchAgainstString);
        if (!$res instanceof AbstractFieldValuePart) {
            return null;
        }

        return $res;
    }

    /**
     * Set the default View Model (name) to return if no match could be made
     *
     * @param string $defaultViewModelName The default View Model name
     */
    public function setDefaultViewModelName(string $defaultViewModelName): static
    {
        $this->defaultViewModelName = $defaultViewModelName;
        return $this;
    }

    /**
     * Set the default View Model (name) to return if no match could be made
     */
    public function getDefaultViewModelName(): string
    {
        return $this->defaultViewModelName;
    }

    /**
     * Set the default Accept Types and View Model combinations to match against if none are specified.
     *
     * @param array|null $matchAgainst Default view model to media type mappings; null clears the defaults.
     */
    public function setDefaultMatchAgainst(?array $matchAgainst = null): static
    {
        $this->defaultMatchAgainst = $matchAgainst;
        return $this;
    }

    /**
     * Get the default Accept Types and View Model combinations to match against if none are specified.
     */
    public function getDefaultMatchAgainst(): ?array
    {
        return $this->defaultMatchAgainst;
    }

    /**
     * Inject the viewmodel name into the accept header string
     */
    protected function injectViewModelName(string|array $modelAcceptString, string $modelName): string
    {
        $modelName = str_replace('\\', '|', $modelName);

        $modelAcceptString = is_array($modelAcceptString)
            ? implode(', ', array_map(Assert::nullOrScalar(...), $modelAcceptString))
            : $modelAcceptString;

        return $modelAcceptString . '; ' . self::INJECT_VIEWMODEL_NAME . '="' . $modelName . '", ';
    }

    /**
     * Extract the viewmodel name from a match
     */
    protected function extractViewModelName(AbstractFieldValuePart $res): string
    {
        $params = get_object_vars(Assert::notNull($res->getMatchedAgainst())->getParams());
        $modelName = Assert::string($params[self::INJECT_VIEWMODEL_NAME]);
        return str_replace('|', '\\', $modelName);
    }

    /**
     * Get the request
     *
     * @throws DomainException If unable to find request.
     */
    protected function getRequest(): Request
    {
        if ($this->request instanceof Request) {
            return $this->request;
        }

        $event = $this->getEvent();
        $request = $event->getRequest();
        if (!$request instanceof Request) {
            throw new DomainException('The event used does not contain a valid Request, but must.');
        }

        $this->request = $request;
        return $request;
    }

    /**
     * Get the event
     *
     * @throws DomainException If unable to find event.
     */
    protected function getEvent(): MvcEvent
    {
        if ($this->event instanceof MvcEvent) {
            return $this->event;
        }

        $controller = $this->getController();
        if (!$controller instanceof InjectApplicationEventInterface) {
            throw new DomainException('A controller that implements InjectApplicationEventInterface is required to use '
            . self::class);
        }

        $event = $controller->getEvent();
        if (!$event instanceof MvcEvent) {
            $params = $event->getParams();
            $event = new MvcEvent();
            $event->setParams($params);
        }
        $this->event = $event;

        return $this->event;
    }
}
