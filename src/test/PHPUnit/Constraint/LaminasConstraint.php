<?php

declare(strict_types=1);

namespace Jield\Test\PHPUnit\Constraint;

use Jield\Test\PHPUnit\Controller\AbstractControllerTestCase;
use Jield\Test\PHPUnit\FailureMessage;
use Override;
use PHPUnit\Framework\Constraint\Constraint;
use PHPUnit\Framework\ExpectationFailedException;
use SebastianBergmann\Comparator\ComparisonFailure;
use Webmozart\Assert\Assert;

// @codingStandardsIgnoreLine
abstract class LaminasConstraint extends Constraint
{
    /** @var AbstractControllerTestCase */
    protected $activeTestCase;

    public function __construct(AbstractControllerTestCase $activeTestCase)
    {
        $this->activeTestCase = $activeTestCase;
    }

    final public function getTestCase(): AbstractControllerTestCase
    {
        return $this->activeTestCase;
    }

    /**
     * @psalm-return never
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws ExpectationFailedException
     */
    #[Override]
    final public function fail(mixed $other, string $description, ?ComparisonFailure $comparisonFailure = null): never
    {
        try {
            parent::fail($other, $description, $comparisonFailure);
        } catch (ExpectationFailedException $failedException) {
            throw new ExpectationFailedException(
                $this->createFailureMessage($failedException->getMessage()),
                $failedException->getComparisonFailure(),
            );
        }
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \ReflectionException
     */
    final public function getControllerFullClassName(): string
    {
        $routeMatch = $this->activeTestCase->getApplication()->getMvcEvent()->getRouteMatch();
        /** @mago-var mixed $controllerIdentifier */
        $controllerIdentifier = Assert::notNull($routeMatch)->getParam('controller');

        /** @var \Jield\Mvc\Controller\ControllerManager $controllerManager */
        $controllerManager = $this->activeTestCase->getApplicationServiceLocator()->get('ControllerManager');

        return Assert::string($controllerManager->get(Assert::string($controllerIdentifier))::class);
    }

    /**
     * Create a failure message.
     *
     * If traceError is true, appends exception details, if any.
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    private function createFailureMessage(string $message): string
    {
        return FailureMessage::format($this->activeTestCase, $message);
    }
}
