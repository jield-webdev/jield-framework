<?php

declare(strict_types=1);

namespace Jield\Authorize\View\Helper;

use Jield\Authorize\Service\AuthorizeService as Authorize;

/**
 * IsAllowed View helper. Allows checking access to a resource/privilege in views.
 */
class IsAllowed
{
    public function __construct(
        protected Authorize $authorizeService,
    ) {
    }

    public function __invoke(
        \Laminas\Permissions\Acl\Resource\ResourceInterface|string $resource,
        mixed $privilege = null,
    ): bool {
        return $this->authorizeService->isAllowed(
            resource: $resource,
            privilege: \Webmozart\Assert\Assert::nullOrString($privilege),
        );
    }
}
