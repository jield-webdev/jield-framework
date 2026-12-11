<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use RuntimeException as BaseRuntimeException;

/** @deprecated Legacy expression exception retained for compatibility. */
class RuntimeException extends BaseRuntimeException implements ExceptionInterface
{
}
