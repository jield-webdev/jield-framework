<?php

declare(strict_types=1);

namespace Jield\Search\Solr\Expression\Exception;

use LogicException as BaseLogicException;

/** @deprecated Legacy expression exception retained for compatibility. */
class LogicException extends BaseLogicException implements ExceptionInterface
{
}
