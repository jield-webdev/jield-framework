<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use BadFunctionCallException as BaseBadFunctionCallException;

/** @deprecated Legacy expression exception retained for compatibility. */
class BadFunctionCallException extends BaseBadFunctionCallException implements ExceptionInterface
{
}
