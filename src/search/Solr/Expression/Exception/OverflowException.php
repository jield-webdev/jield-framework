<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use OverflowException as BaseOverflowException;

/** @deprecated Legacy expression exception retained for compatibility. */
class OverflowException extends BaseOverflowException implements ExceptionInterface
{
}
