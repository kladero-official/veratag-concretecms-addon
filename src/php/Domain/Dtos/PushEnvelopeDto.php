<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Dtos;

use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Domain\Enums\PushInstruction;

final readonly class PushEnvelopeDto
{
    private function __construct(public PushInstruction $instruction, public array $data)
    {
    }

    /** @param array<string, mixed> $payload */
    public static function fromJsonObject(array $payload): self
    {
        if (!isset($payload['instruction']) || !is_string($payload['instruction']) || trim($payload['instruction']) === '') {
            throw new ApiError('veratag_push_api_invalid_instruction', 'Push instruction is required.', 400);
        }
        $instruction = PushInstruction::tryFrom($payload['instruction']);
        if ($instruction === null) {
            throw new ApiError('veratag_push_api_unknown_instruction', 'Unsupported push instruction: ' . $payload['instruction'] . '.', 400);
        }
        if (!array_key_exists('data', $payload)) {
            throw new ApiError('veratag_push_api_invalid_data', 'Push data must be an object.', 400);
        }
        $data = $payload['data'];
        if ($data instanceof \stdClass) {
            $data = get_object_vars($data);
        } elseif (!is_array($data) || array_is_list($data)) {
            throw new ApiError('veratag_push_api_invalid_data', 'Push data must be an object.', 400);
        }
        return new self($instruction, $data);
    }
}
