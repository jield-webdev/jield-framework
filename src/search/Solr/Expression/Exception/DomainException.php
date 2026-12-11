<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use DomainException as BaseDomainException;

/** @deprecated Legacy expression exception retained for compatibility. */
class DomainException extends BaseDomainException implements ExceptionInterface
{
}
