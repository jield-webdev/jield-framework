<?php

declare(strict_types=1);

namespace Jield\Mvc\ResponseSender;

use Laminas\EventManager\Event;
use Laminas\Stdlib\ResponseInterface;
use Webmozart\Assert\Assert;

use function spl_object_id;

/**
 * @extends \Laminas\EventManager\Event<object|string|null, array<string, mixed>>
 */
class SendResponseEvent extends Event
{
    /**#@+
     * Send response events triggered by eventmanager
     */
    public const string EVENT_SEND_RESPONSE = 'sendResponse';

    /** #@- */

    protected $name = 'sendResponse';

    protected ResponseInterface $response;

    protected array $headersSent = [];

    protected array $contentSent = [];

    public function setResponse(ResponseInterface $response): static
    {
        $this->setParam('response', $response);
        $this->response = $response;
        return $this;
    }

    public function getResponse(): ResponseInterface
    {
        return $this->response;
    }

    /**
     * Set content sent for current response
     */
    public function setContentSent(): static
    {
        $response = $this->getResponse();
        /** @mago-var mixed $contentSent */
        $contentSent = $this->getParam('contentSent', []);
        $contentSent = Assert::isArrayAccessible($contentSent === false ? [] : $contentSent ?? []);
        $responseId = spl_object_id($response);
        $contentSent[$responseId] = true;
        $this->setParam('contentSent', $contentSent);
        $this->contentSent[$responseId] = true;
        return $this;
    }

    public function contentSent(): bool
    {
        $response = $this->getResponse();
        if (($this->contentSent[spl_object_id($response)] ?? null) !== null) {
            return true;
        }
        return false;
    }

    /**
     * Set headers sent for current response object
     */
    public function setHeadersSent(): static
    {
        $response = $this->getResponse();
        /** @mago-var mixed $headersSent */
        $headersSent = $this->getParam('headersSent', []);
        $headersSent = Assert::isArrayAccessible($headersSent === false ? [] : $headersSent ?? []);
        $responseId = spl_object_id($response);
        $headersSent[$responseId] = true;
        $this->setParam('headersSent', $headersSent);
        $this->headersSent[$responseId] = true;
        return $this;
    }

    public function headersSent(): bool
    {
        $response = $this->getResponse();
        if (($this->headersSent[spl_object_id($response)] ?? null) !== null) {
            return true;
        }
        return false;
    }
}
