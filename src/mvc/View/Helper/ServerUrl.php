<?php

declare(strict_types=1);

namespace Jield\Mvc\View\Helper;

use Webmozart\Assert\Assert;

use function array_pop;
use function explode;
use function in_array;
use function is_string;
use function preg_match;
use function strtolower;
use function trim;

/**
 * Helper for returning the current server URL (optionally with request URI)
 *
 * Maintained here as part of the Jield MVC integration.
 *
 * @final
 */
// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
// @mago-expect lint:kan-defect(1)
// @mago-expect lint:too-many-methods(1)
class ServerUrl extends AbstractHelper
{
    /**
     * Host (including port)
     *
     * @var string|null
     */
    protected $host;

    /**
     * Port
     *
     * @var int|null
     */
    protected $port;

    /**
     * Scheme
     *
     * @var string|null
     */
    protected $scheme;

    /**
     * Whether or not to query proxy servers for address
     *
     * @var bool
     */
    protected $useProxy = false;

    /**
     * View helper entry point:
     * Returns the current host's URL like http://site.com
     *
     * @param  string|bool $requestUri  [optional] if true, the request URI
     *                                     found in $_SERVER will be appended
     *                                     as a path. If a string is given, it
     *                                     will be appended as a path. Default
     *                                     is to not append any path.
     * @return string
     */
    public function __invoke($requestUri = null)
    {
        $path = match (true) {
            $requestUri === true => $_SERVER['REQUEST_URI'],
            is_string($requestUri) => $requestUri,
            default => '',
        };

        return $this->getScheme() . '://' . $this->getHost() . $path;
    }

    /**
     * Detect the host based on headers
     *
     * @return void
     */
    protected function detectHost()
    {
        $matches = [];
        if ($this->setHostFromProxy()) {
            return;
        }

        if (($_SERVER['HTTP_HOST'] ?? null) !== null && !!$_SERVER['HTTP_HOST']) {
            // Detect if the port is set in SERVER_PORT and included in HTTP_HOST
            if (
                ($_SERVER['SERVER_PORT'] ?? null) !== null
                && preg_match('/^(?P<host>.*?):(?P<port>\d+)$/', $_SERVER['HTTP_HOST'], $matches)
            ) {
                // If they are the same, set the host to just the hostname
                // portion of the Host header.
                if ((int) $matches['port'] === (int) $_SERVER['SERVER_PORT']) {
                    $this->setHost($matches['host']);
                    return;
                }

                // At this point, we have a SERVER_PORT that differs from the
                // Host header, indicating we likely have a port-forwarding
                // situation. As such, we'll set the host and port from the
                // matched values.
                $this->setPort((int) $matches['port']);
                $this->setHost($matches['host']);
                return;
            }

            $this->setHost($_SERVER['HTTP_HOST']);

            return;
        }

        if (($_SERVER['SERVER_NAME'] ?? null) === null || ($_SERVER['SERVER_PORT'] ?? null) === null) {
            return;
        }

        $name = $_SERVER['SERVER_NAME'];
        $this->setHost($name);
    }

    /**
     * Detect the port
     */
    protected function detectPort(): void
    {
        if ($this->setPortFromProxy()) {
            return;
        }

        if (($_SERVER['SERVER_PORT'] ?? null) !== null && $_SERVER['SERVER_PORT']) {
            if ($this->isReversedProxy()) {
                $this->setPort(443);
                return;
            }
            /** @mago-var mixed $port */
            $port = $_SERVER['SERVER_PORT'];
            Assert::true(is_int($port) || is_string($port) && is_numeric($port));
            $this->setPort($port);
        }
    }

    /**
     * Detect the scheme
     */
    protected function detectScheme(): void
    {
        if ($this->setSchemeFromProxy()) {
            return;
        }

        $scheme = match (true) {
            ($_SERVER['HTTPS'] ?? null) !== null && $_SERVER['HTTPS'] === 'on',
            ($_SERVER['HTTP_SCHEME'] ?? null) !== null && $_SERVER['HTTP_SCHEME'] === 'https',
            443 === $this->getPort(),
            $this->isReversedProxy(),
                => 'https',
            default => 'http',
        };

        $this->setScheme($scheme);
    }

    protected function isReversedProxy(): bool
    {
        return ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null) !== null && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https';
    }

    /**
     * Detect if a proxy is in use, and, if so, set the host based on it
     *
     * @return bool
     */
    protected function setHostFromProxy()
    {
        if (!$this->useProxy) {
            return false;
        }

        if (($_SERVER['HTTP_X_FORWARDED_HOST'] ?? null) === null || !$_SERVER['HTTP_X_FORWARDED_HOST']) {
            return false;
        }

        $host = $_SERVER['HTTP_X_FORWARDED_HOST'];
        if (str_contains(Assert::string($host), ',')) {
            $hosts = explode(',', $host);
            $host = trim(array_pop($hosts));
        }
        if (!$host) {
            return false;
        }
        $this->setHost(Assert::string($host));

        return true;
    }

    /**
     * Set port based on detected proxy headers
     *
     * @return bool
     */
    protected function setPortFromProxy()
    {
        if (!$this->useProxy) {
            return false;
        }

        if (($_SERVER['HTTP_X_FORWARDED_PORT'] ?? null) === null || !$_SERVER['HTTP_X_FORWARDED_PORT']) {
            return false;
        }

        $port = $_SERVER['HTTP_X_FORWARDED_PORT'];
        Assert::true(is_int($port) || is_string($port) && is_numeric($port));
        $this->setPort($port);

        return true;
    }

    /**
     * Set the current scheme based on detected proxy headers
     *
     * @return bool
     */
    protected function setSchemeFromProxy()
    {
        if (!$this->useProxy) {
            return false;
        }

        if (($_SERVER['SSL_HTTPS'] ?? null) !== null) {
            $sslHttps = strtolower($_SERVER['SSL_HTTPS']);
            if (in_array($sslHttps, ['on', 1], strict: true)) {
                $this->setScheme('https');
                return true;
            }
        }

        if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null) === null || !$_SERVER['HTTP_X_FORWARDED_PROTO']) {
            return false;
        }

        $scheme = trim(strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']));
        if (!$scheme) {
            return false;
        }

        $this->setScheme($scheme);

        return true;
    }

    /**
     * Sets host
     *
     * @param  string $host
     * @return ServerUrl
     */
    public function setHost($host)
    {
        $port = $this->getPort();
        $scheme = $this->getScheme();

        if (
            $scheme === 'http'
            && (
                null === $port
                || $port === 80
            )
            || $scheme === 'https'
            && (
                null === $port
                || $port === 443
            )
        ) {
            $this->host = $host;
            return $this;
        }

        $this->host = $host . ':' . (string) $port;

        return $this;
    }

    /**
     * Returns host
     *
     * @return string
     */
    public function getHost()
    {
        if (null === $this->host) {
            $this->detectHost();
        }

        return $this->host;
    }

    /**
     * Set server port
     *
     * @param  int|numeric-string $port
     * @return ServerUrl
     */
    public function setPort($port)
    {
        $this->port = (int) $port;

        return $this;
    }

    /**
     * Retrieve the server port
     *
     * @return int|null
     */
    public function getPort()
    {
        if (null === $this->port) {
            $this->detectPort();
        }

        return $this->port;
    }

    /**
     * Sets scheme (typically http or https)
     *
     * @param  string $scheme
     * @return ServerUrl
     */
    public function setScheme($scheme)
    {
        $this->scheme = $scheme;

        return $this;
    }

    /**
     * Returns scheme (typically http or https)
     *
     * @return string
     */
    public function getScheme()
    {
        if (null === $this->scheme) {
            $this->detectScheme();
        }

        return $this->scheme;
    }

    /**
     * Set flag indicating whether or not to query proxy servers
     *
     * @param  bool $useProxy
     * @return ServerUrl
     */
    public function setUseProxy($useProxy = false)
    {
        $this->useProxy = $useProxy;

        return $this;
    }
}
