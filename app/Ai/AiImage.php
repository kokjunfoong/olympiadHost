<?php

namespace App\Ai;

/** One image sent along with a prompt, as base64 bytes and its mime type. */
final class AiImage
{
    public function __construct(
        public readonly string $mime,
        public readonly string $base64,
    ) {}

    public static function fromBytes(string $bytes, string $mime): self
    {
        return new self($mime, base64_encode($bytes));
    }
}
