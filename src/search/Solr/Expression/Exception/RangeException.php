<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use RangeException as BaseRangeException;

/** @deprecated Legacy expression exception retained for compatibility. */
class RangeException extends BaseRangeException implements ExceptionInterface
{
}
