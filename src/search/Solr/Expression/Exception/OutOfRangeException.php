<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use OutOfRangeException as BaseOutOfRangeException;

/** @deprecated Legacy expression exception retained for compatibility. */
class OutOfRangeException extends BaseOutOfRangeException implements ExceptionInterface
{
}
