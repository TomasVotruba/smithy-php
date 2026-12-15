<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Core\Shape\Document;

use Psr\Http\Message\StreamInterface;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\ShapeType;

/**
 * Document holding a Smithy blob value as raw bytes.
 */
class BlobDocument extends AbstractDocument
{
    /**
     * Build a blob document.
     *
     * @param string|StreamInterface $bytes Blob payload, or a stream of it.
     * @param Schema|null $schema Schema to attach, or null for an untyped document.
     */
    public function __construct(
        public readonly string|StreamInterface $bytes,
        ?Schema $schema = null
    )
    {
        parent::__construct($schema);
    }

    /**
     * Return the document type.
     *
     * @return ShapeType Blob document type.
     */
    public function type(): ShapeType
    {
        return ShapeType::Blob;
    }

    /**
     * Return the raw blob bytes. A held seekable stream is rewound, then read in full. A held
     * non-seekable stream is read in full when its position is 0 or cannot be determined.
     *
     * @return string Blob payload.
     * @throws \LogicException When the held stream is non-seekable and already partly read.
     */
    public function asBlob(): string
    {
        if (\is_string($this->bytes)) {
            return $this->bytes;
        }
        if ($this->bytes->isSeekable()) {
            $this->bytes->rewind();
        } else {
            try {
                $position = $this->bytes->tell();
            } catch (\RuntimeException) {
                $position = 0;
            }
            if ($position > 0) {
                throw new \LogicException(
                    'Cannot read the full blob: the non-seekable stream was already partly read.'
                );
            }
        }

        return $this->bytes->getContents();
    }

    /**
     * Return the held stream, unread.
     *
     * @return StreamInterface Blob payload stream.
     * @throws IncompatibleDocumentTypeException When the document holds a string.
     */
    public function asStream(): StreamInterface
    {
        return \is_string($this->bytes)
            ? throw $this->incompatible('stream')
            : $this->bytes;
    }

    /**
     * Dispatch into {@see ShapeSerializerInterface::serializeBlob()}.
     *
     * @return void
     */
    public function serialize(ShapeSerializerInterface $serializer, int $idx): void
    {
        $serializer->serializeBlob(
            $this->schema ?? PreludeSchemas::for(ShapeType::Blob),
            $this->bytes,
            $idx
        );
    }
}
