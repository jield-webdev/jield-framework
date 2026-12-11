<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use UnexpectedValueException as BaseUnexpectedValueException;

/** @deprecated Legacy expression exception retained for compatibility. */
class UnexpectedValueException extends BaseUnexpectedValueException implements ExceptionInterface
{
}
