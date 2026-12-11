<?php

declare(strict_types=1);

namespace DoctrineModule\Utils;

use Doctrine\Persistence\Proxy;

use function strrpos;
use function substr;

/**
 * Class and reflection related functionality for objects that
 * might or not be proxy objects at the moment.
 */
final readonly class ClassUtils
{
    /**
     * Gets the real class name of a class name that could be a proxy.
     *
     * @param string $className
     * @return string
     */
    public static function getRealClass(string $className): string
    {
        $pos = strrpos($className, '\\' . Proxy::MARKER . '\\');

        if ($pos === false) {
            return $className;
        }

        return substr($className, $pos + Proxy::MARKER_LENGTH + 2);
    }
}
