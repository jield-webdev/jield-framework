<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use OutOfBoundsException as BaseOutOfBoundsException;

/** @deprecated Legacy expression exception retained for compatibility. */
class OutOfBoundsException extends BaseOutOfBoundsException implements ExceptionInterface
{
}
