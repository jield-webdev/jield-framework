<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use BadMethodCallException as BaseBadMethodCallException;

/** @deprecated Legacy expression exception retained for compatibility. */
class BadMethodCallException extends BaseBadMethodCallException implements ExceptionInterface
{
}
