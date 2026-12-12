<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codegen\Fixtures;

use Smithy\Codegen\Generator\GeneratedFile;

/**
 * Test fixture: writes a class that extends ApiException to a file, and
 * registers an autoloader for that one class, as a generator consumer
 * does. The class loads only when code asks for it.
 */
final class AutoloadedParentException
{
    public readonly GeneratedFile $file;

    private readonly \Closure $autoload;

    /**
     * @param string $className Fully qualified name of the class.
     * @param string $path File that holds the class.
     * @param string $body Class body, for example the property lines.
     */
    public function __construct(
        public readonly string $className,
        string $path,
        string $body
    ) {
        $separator = \strrpos($className, '\\');
        if ($separator === false) {
            throw new \InvalidArgumentException(
                "The class needs a namespace: {$className}"
            );
        }
        $this->file = new GeneratedFile(
            path: $path,
            content: \sprintf(
                <<<'PHP'
<?php

declare(strict_types=1);

namespace %s;

use Smithy\Core\Exception\ApiException;

class %s extends ApiException
{
%s
}
PHP,
                \substr($className, 0, $separator),
                \substr($className, $separator + 1),
                \rtrim($body)
            )
        );
        $this->file->writeToDisk();
        $file = $this->file;
        $this->autoload = static function (string $class) use (
            $className,
            $file
        ): void {
            if ($class === $className) {
                require $file->path;
            }
        };
        \spl_autoload_register($this->autoload);
    }

    /**
     * Unregister the autoloader and delete the file.
     */
    public function remove(): void
    {
        \spl_autoload_unregister($this->autoload);
        @\unlink($this->file->path);
    }
}
